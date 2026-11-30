<?php

namespace App\Services;

use App\Enums\Feature;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends restaurant alerts to the Telegram chat set in Restaurant settings.
 * Needs TELEGRAM_BOT_TOKEN in .env; silently does nothing without it.
 */
class TelegramNotifier
{
    public function newOrder(Order $order): void
    {
        $order->loadMissing(['items', 'table', 'branch.company']);
        $company = $order->branch->company;

        if (! $company->telegram_chat_id || ! $company->hasFeature(Feature::Telegram)) {
            return;
        }

        // At most one "new order" push per branch per window, so a flood of orders
        // can't flood the owner's phone. The kitchen screen stays the live view.
        $debounce = (int) config('ordering.telegram_debounce_seconds');
        if ($debounce > 0 && ! Cache::add('tg-order|'.$order->branch_id, true, $debounce)) {
            return;
        }

        $esc = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES);

        $lines = [
            "🧾 <b>New order #{$order->number}</b> · Table {$esc($order->table?->name)} · {$esc($order->branch->name)}",
            '',
        ];

        foreach ($order->items as $item) {
            $options = collect($item->options ?? [])->pluck('name_en')->implode(', ');
            // A part of a set: under the set, without its own count.
            $lines[] = ($item->parent_id ? '   ↳ ' : "{$item->quantity} × ").$esc($item->name_en).($options ? " ({$esc($options)})" : '');
            if ($item->note) {
                $lines[] = '   📝 '.$esc($item->note);
            }
        }

        $lines[] = '';
        $lines[] = '💰 '.Money::format($order->subtotal, $order->currency);

        $this->send($company->telegram_chat_id, implode("\n", $lines));
    }

    public function send(string $chatId, string $html, ?string $token = null): void
    {
        $token = $token ?: config('services.telegram.bot_token');

        if (! $token) {
            return;
        }

        try {
            $post = fn (string $chat) => Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chat,
                'text' => $html,
                'parse_mode' => 'HTML',
            ]);
            $response = $post($chatId);

            // A group that became a "supergroup" gets a new id: send there, and say which id to set.
            if ($newId = $response->json('parameters.migrate_to_chat_id')) {
                Log::warning("Telegram chat {$chatId} moved to {$newId}: update the chat ID setting.");
                $response = $post((string) $newId);
            }

            $response->throw();
        } catch (\Throwable $e) {
            Log::warning('Telegram alert failed: '.$e->getMessage());
        }
    }
}
