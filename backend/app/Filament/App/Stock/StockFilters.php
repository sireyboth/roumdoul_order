<?php

namespace App\Filament\App\Stock;

use App\Models\Branch;
use App\Support\BranchScope;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/** Reads the Stock dashboard filters (branch, period) for its widgets. */
final class StockFilters
{
    /** @param  array<string, mixed>|null  $filters */
    public function __construct(private ?array $filters) {}

    public function days(): int
    {
        $days = (int) ($this->filters['days'] ?? 7);

        return in_array($days, [7, 14, 30, 90], true) ? $days : 7;
    }

    /** @return array<int, int>|null null = every branch */
    public function branchIds(): ?array
    {
        $picked = (int) ($this->filters['branch_id'] ?? 0);
        $mine = BranchScope::ids();

        if ($picked && ($mine === null || in_array($picked, $mine, true))) {
            return [$picked];
        }

        return $mine;
    }

    /** Today's business date of the first branch in view. */
    public function to(): string
    {
        $ids = $this->branchIds();
        $branch = Branch::query()->with('company')->where('company_id', Tenant::id())
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('sort_order')->first();

        return $branch?->businessDate() ?? Carbon::now()->toDateString();
    }

    public function label(): string
    {
        return "last {$this->days()} days";
    }
}
