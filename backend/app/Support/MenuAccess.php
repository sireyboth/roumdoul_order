<?php

namespace App\Support;

use App\Enums\StaffRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Who may change which menu rows in the back office.
 *
 * - Owner: everything. Company rows (no branch) and every branch's own rows.
 * - Manager: sees the company rows (read only: name, recipe, options are the owner's) and
 *   creates / edits / deletes rows of their own branches. Price, "Sold here" and sold out of
 *   company items stay editable per branch on the branch's "Areas & menu" page.
 */
final class MenuAccess
{
    public static function isOwner(): bool
    {
        $user = Auth::user();
        $company = Tenant::current();

        return $company && $user instanceof User && $user->roleIn($company) === StaffRole::Owner;
    }

    /** Branch ids whose own rows I may change. null = all (owner). @return array<int, int>|null */
    public static function branchIds(): ?array
    {
        if (self::isOwner()) {
            return null;
        }
        // A manager of a one-branch restaurant has no ticks: that one branch is theirs.
        return BranchScope::ids() ?? Branch::query()->where('company_id', Tenant::id())->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** List query: company rows + rows of my branches. */
    public static function visible(Builder $query): Builder
    {
        return $query->forBranches(self::branchIds());
    }

    public static function canChange(Model $record): bool
    {
        if (self::isOwner()) {
            return true;
        }

        return $record->branch_id !== null && in_array((int) $record->branch_id, self::branchIds() ?? [], true);
    }

    /** Branches I may put a new row in. @return array<int, string> */
    public static function branchOptions(): array
    {
        return BranchScope::branches(Branch::query())->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    /**
     * Which branch a row being saved belongs to. Owners may leave it empty (company row);
     * a manager's row always goes to one of their branches, never the company.
     */
    public static function ownerBranchFor(mixed $wanted): ?int
    {
        $wanted = filled($wanted) ? (int) $wanted : null;
        if (self::isOwner()) {
            return $wanted;
        }
        $mine = array_keys(self::branchOptions());

        return in_array($wanted, $mine, true) ? $wanted : ($mine[0] ?? null);
    }
}
