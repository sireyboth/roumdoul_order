<?php

namespace App\Services\Feedback;

use App\Enums\BillStatus;
use App\Enums\Feature;
use App\Models\DiningTable;
use App\Models\Feedback;
use App\Models\TableSession;
use App\Services\TelegramNotifier;
use Illuminate\Validation\ValidationException;

/**
 * Guest feedback after paying. Rules:
 * - only for a paid bill, and only from a phone that was at the table during that visit
 *   (it kept the visit's private reference, TableSession::visitRef());
 * - one per bill: sending again returns the first one unchanged;
 * - 1-3 stars stay private (Telegram alert to the restaurant), 4-5 stars get the Google review link.
 */
class FeedbackService
{
    /** How long after paying a guest can still rate the visit. */
    public const WINDOW_HOURS = 6;

    /** @return array{feedback: Feedback, created: bool} */
    public function submit(DiningTable $table, string $visitRef, int $rating, ?string $comment, ?string $language): array
    {
        $session = TableSession::query()
            ->where('dining_table_id', $table->id)
            ->where('status', 'closed')
            ->where('closed_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->latest('closed_at')
            ->limit(50)
            ->with('bill')
            ->get()
            ->first(fn (TableSession $s) => hash_equals($s->visitRef(), $visitRef));

        if (! $session || $session->bill?->status !== BillStatus::Paid) {
            throw ValidationException::withMessages(['visit_ref' => 'This visit can no longer be rated.']);
        }

        $bill = $session->bill;
        $existing = Feedback::query()->where('bill_id', $bill->id)->first();
        if ($existing) {
            return ['feedback' => $existing, 'created' => false];
        }

        $feedback = Feedback::query()->create([
            'company_id' => $bill->company_id,
            'branch_id' => $bill->branch_id,
            'bill_id' => $bill->id,
            'dining_table_id' => $table->id,
            'rating' => max(1, min(5, $rating)),
            'comment' => filled($comment) ? mb_substr(trim($comment), 0, 500) : null,
            'language' => $language,
            'business_date' => $bill->business_date,
        ]);

        if ($feedback->isLow()) {
            dispatch(fn () => $this->alert($feedback))->afterResponse();
        }

        return ['feedback' => $feedback, 'created' => true];
    }

    /** The Google review link for a happy guest, or null. */
    public static function reviewUrl(Feedback $feedback): ?string
    {
        $url = $feedback->isLow() ? null : $feedback->branch?->company?->google_review_url;

        return filled($url) ? $url : null;
    }

    /** Low stars go straight to the restaurant's Telegram chat, so a manager can make it right. */
    public function alert(Feedback $feedback): void
    {
        $feedback->loadMissing(['branch.company', 'table', 'bill']);
        $company = $feedback->branch?->company;

        if (! $company?->telegram_chat_id || ! $company->hasFeature(Feature::Telegram)) {
            return;
        }

        $esc = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES);
        $stars = str_repeat('★', $feedback->rating).str_repeat('☆', 5 - $feedback->rating);

        $lines = [
            "⚠️ <b>{$stars} from a guest</b> · Table {$esc($feedback->table?->name)} · {$esc($feedback->branch->name)}",
            'Bill #'.$feedback->bill?->number,
        ];
        if ($feedback->comment) {
            $lines[] = '';
            $lines[] = '“'.$esc($feedback->comment).'”';
        }

        app(TelegramNotifier::class)->send($company->telegram_chat_id, implode("\n", $lines));
    }
}
