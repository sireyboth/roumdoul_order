<?php

namespace App\Services\Stock;

use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockBatch;
use App\Models\StockLevel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Stock alerts in three tabs:
 * - high:   expired, or out of stock (zero or below)
 * - medium: expires within `stock_warn_days` (default 3), or below the minimum level
 * - low:    expires within `stock_notice_days` (default 7), or below twice the minimum
 * One ingredient can have a stock alert and an expiry alert at the same time.
 */
class StockAlerts
{
    public const LEVELS = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];

    /**
     * @param  array<int, int>  $branchIds
     * @return Collection<int, array{level:string, kind:string, title:string, text:string, ingredient_id:int, ingredient:string, branch_id:int, branch:string, batch_id:int|null, batch_code:string|null, expires_on:string|null, quantity:int, quantity_text:string}>
     */
    public function forBranches(array $branchIds): Collection
    {
        $branches = Branch::query()->with('company')->whereIn('id', $branchIds)->get();

        return $branches->flatMap(fn (Branch $b) => $this->forBranch($b))->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function forBranch(Branch $branch): Collection
    {
        $company = $branch->company;
        $today = Carbon::parse($branch->businessDate());
        $warn = $today->copy()->addDays($company->stock_warn_days ?? 3);
        $notice = $today->copy()->addDays($company->stock_notice_days ?? 7);
        $alerts = collect();

        $levels = StockLevel::query()
            ->where('branch_id', $branch->id)
            ->whereHas('ingredient', fn ($q) => $q->where('is_active', true))
            ->with('ingredient.units')
            ->get();

        foreach ($levels as $level) {
            $ingredient = $level->ingredient;
            $min = $level->minLevel();
            [$tab, $kind, $title] = match (true) {
                $level->quantity <= 0 => ['high', 'out', 'Out of stock'],
                $min > 0 && $level->quantity < $min => ['medium', 'low_stock', 'Below minimum'],
                $min > 0 && $level->quantity < 2 * $min => ['low', 'low_stock', 'Running low'],
                default => [null, null, null],
            };

            if ($tab) {
                $alerts->push($this->row($branch, $ingredient, $tab, $kind, $title, $min > 0
                    ? 'Left: '.$ingredient->format($level->quantity).' · minimum '.$ingredient->format($min)
                    : 'Left: '.$ingredient->format($level->quantity), $level->quantity));
            }
        }

        $batches = StockBatch::query()
            ->where('branch_id', $branch->id)
            ->where('quantity_left', '>', 0)
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', $notice->toDateString())
            ->whereHas('ingredient', fn ($q) => $q->where('is_active', true))
            ->with('ingredient.units')
            ->orderBy('expires_on')
            ->get();

        foreach ($batches as $batch) {
            $days = (int) $today->diffInDays($batch->expires_on, false);
            [$tab, $kind, $title] = match (true) {
                $days < 0 => ['high', 'expired', 'Expired'],
                $batch->expires_on->lte($warn) => ['medium', 'expiring', $days === 0 ? 'Expires today' : "Expires in {$days} ".($days === 1 ? 'day' : 'days')],
                default => ['low', 'expiring', "Expires in {$days} days"],
            };

            $alerts->push($this->row($branch, $batch->ingredient, $tab, $kind, $title,
                "Batch {$batch->code} · ".$batch->ingredient->format($batch->quantity_left).' · use by '.$batch->expires_on->format('d M'),
                $batch->quantity_left, $batch));
        }

        $order = ['high' => 0, 'medium' => 1, 'low' => 2];

        return $alerts->sortBy(fn ($a) => [$order[$a['level']], $a['expires_on'] ?? '9999', $a['ingredient']])->values();
    }

    /** @return array<string, int> */
    public function counts(Collection $alerts): array
    {
        return collect(self::LEVELS)->map(fn ($label, $level) => $alerts->where('level', $level)->count())->all();
    }

    /** @return array<string, mixed> */
    private function row(Branch $branch, Ingredient $ingredient, string $level, string $kind, string $title, string $text, int $quantity, ?StockBatch $batch = null): array
    {
        return [
            'level' => $level,
            'kind' => $kind,
            'title' => $title,
            'text' => $text,
            'ingredient_id' => $ingredient->id,
            'ingredient' => $ingredient->name,
            'branch_id' => $branch->id,
            'branch' => $branch->name,
            'batch_id' => $batch?->id,
            'batch_code' => $batch?->code,
            'expires_on' => $batch?->expires_on?->toDateString(),
            'quantity' => $quantity,
            'quantity_text' => $ingredient->format($quantity),
        ];
    }
}
