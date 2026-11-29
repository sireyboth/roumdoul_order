<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Menu rows (categories, items, option groups) are either the company's (branch_id empty:
 * the owner manages them, every branch can sell them) or one branch's own (branch_id set:
 * made by that branch's manager, only that branch sees them). See App\Support\MenuAccess.
 */
trait BranchMenuOwner
{
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isCompanyWide(): bool
    {
        return $this->branch_id === null;
    }

    /** Rows a branch may use: the company's plus its own. */
    public function scopeForBranch(Builder $query, int $branchId): Builder
    {
        $column = $query->getModel()->qualifyColumn('branch_id');

        return $query->where(fn (Builder $q) => $q->whereNull($column)->orWhere($column, $branchId));
    }

    /**
     * Rows of these branches plus the company's. null = every row (owners).
     *
     * @param  array<int, int>|null  $branchIds
     */
    public function scopeForBranches(Builder $query, ?array $branchIds): Builder
    {
        if ($branchIds === null) {
            return $query;
        }
        $column = $query->getModel()->qualifyColumn('branch_id');

        return $query->where(fn (Builder $q) => $q->whereNull($column)->orWhereIn($column, $branchIds));
    }
}
