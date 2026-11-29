<?php

namespace App\Filament\App;

use App\Models\Branch;
use App\Support\MenuAccess;
use App\Support\Tenant;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * "Belongs to" on menu items, categories and option groups: the company's (owner) or one
 * branch's own (its manager). Shown only when the restaurant has more than one branch.
 */
final class MenuOwnerFields
{
    private static function hasBranches(): bool
    {
        return Branch::query()->where('company_id', Tenant::id())->count() > 1;
    }

    /**
     * The owner picks the whole company (default) or one branch; a manager's rows always go
     * to one of their branches. Fixed after creating.
     *
     * @param  string  $noun  item, category, option group (for the help text)
     */
    public static function belongsTo(string $noun): Group
    {
        $owner = MenuAccess::isOwner();
        $branches = MenuAccess::branchOptions();
        // One branch and you are the owner: everything is the company's, nothing to pick.
        $nothingToPick = count($branches) <= 1 && $owner;

        return Group::make([
            self::branchSelect($noun, $owner, $branches)->hidden(fn (string $operation) => $nothingToPick || $operation !== 'create'),
            // Fixed after creating. Filament draws a disabled select with an empty value as a
            // blank box, so edit / view say it in words instead. The hidden select above still
            // holds branch_id for the fields that depend on it (category, option groups).
            TextEntry::make('belongs_to_label')
                ->label('Belongs to')
                ->state(fn (?Model $record) => $record?->branch?->name ?? 'Whole company')
                ->badge()
                ->color(fn (?Model $record) => $record?->branch_id ? 'warning' : 'gray')
                ->helperText('Set when it was created. It cannot be changed.')
                ->hidden(fn (string $operation) => $nothingToPick || $operation === 'create'),
        ]);
    }

    /** @param  array<int, string>  $branches */
    private static function branchSelect(string $noun, bool $owner, array $branches): Select
    {
        return Select::make('branch_id')
            ->label('Belongs to')
            ->options($branches)
            // Empty = a company row. Always say so (a manager viewing a company item saw a
            // blank box), but only the owner may pick it.
            ->placeholder('Whole company')
            ->selectablePlaceholder($owner)
            ->default($owner ? null : array_key_first($branches))
            ->required(! $owner)
            ->helperText($owner
                ? "Whole company: every branch can use this {$noun}, only you change it. A branch: only that branch has it and its manager can change it."
                : "Your branch only. Company {$noun}s are set up by the owner.")
            ->live()
            ->dehydrateStateUsing(fn ($state) => MenuAccess::ownerBranchFor($state));
    }

    public static function column(): TextColumn
    {
        return TextColumn::make('branch.name')
            ->label('Belongs to')
            ->badge()
            ->color(fn ($state) => $state ? 'warning' : 'gray')
            ->placeholder('Company')
            ->visibleFrom('md')
            ->hidden(fn () => ! self::hasBranches());
    }

    public static function filter(): SelectFilter
    {
        return SelectFilter::make('branch_id')
            ->label('Belongs to')
            ->options(fn () => ['company' => 'Company'] + MenuAccess::branchOptions())
            ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                null, '' => $query,
                'company' => $query->whereNull($query->getModel()->qualifyColumn('branch_id')),
                default => $query->where($query->getModel()->qualifyColumn('branch_id'), (int) $data['value']),
            })
            ->hidden(fn () => ! self::hasBranches());
    }
}
