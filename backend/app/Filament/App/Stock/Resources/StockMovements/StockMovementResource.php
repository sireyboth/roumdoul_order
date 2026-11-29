<?php

namespace App\Filament\App\Stock\Resources\StockMovements;

use App\Filament\App\Stock\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\App\Stock\StockActions;
use App\Models\StockMovement;
use App\Support\BranchScope;
use App\Support\Money;
use App\Support\Tenant;
use App\Support\TenantScope;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Every change to stock, read-only. Sales, stock in, waste, counts, cancelled orders. */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static ?string $navigationLabel = 'Stock movements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Stock';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return BranchScope::apply(parent::getEloquentQuery(), 'branch_id');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $currency = Tenant::currency();
        $tz = Tenant::current()?->timezone ?? config('app.timezone');

        return $table
            ->emptyStateIcon(Heroicon::OutlinedArrowsRightLeft)
            ->emptyStateHeading('No stock movements yet')
            ->emptyStateDescription('Deliveries, sales, waste and counts show here once staff use the Stock screen.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['ingredient.units', 'branch', 'user', 'approvedBy', 'batch', 'order', 'supplier']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M H:i', $tz)->sortable(),
                TextColumn::make('ingredient.name')->label('Item')->weight('bold')->searchable()
                    ->description(fn (StockMovement $record) => $record->typeLabel()),
                TextColumn::make('quantity')->label('Change')
                    ->formatStateUsing(fn (StockMovement $record) => ($record->quantity >= 0 ? '+' : '-').$record->ingredient?->format(abs($record->quantity)))
                    ->color(fn (StockMovement $record) => $record->quantity >= 0 ? 'success' : 'danger'),
                TextColumn::make('balance_after')->label('After')
                    ->formatStateUsing(fn (StockMovement $record) => $record->ingredient?->format($record->balance_after))
                    ->visibleFrom('md'),
                TextColumn::make('value')->formatStateUsing(fn ($state) => Money::format((int) $state, $currency))->visibleFrom('md'),
                TextColumn::make('details')->label('Details')
                    ->state(fn (StockMovement $record) => collect([
                        $record->order ? 'Order #'.$record->order->number : null,
                        $record->batch?->code,
                        $record->supplier?->name,
                        $record->order ? null : $record->reason,
                        $record->user?->name,
                        $record->approvedBy ? 'approved by '.$record->approvedBy->name : null,
                    ])->filter()->implode(' · '))
                    ->wrap()
                    ->visibleFrom('lg'),
                TextColumn::make('branch.name')->label('Branch')->visible(fn () => count(StockActions::branchOptions()) > 1)->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('type')->options(StockMovement::TYPES)->multiple(),
                SelectFilter::make('ingredient_id')->label('Item')->relationship('ingredient', 'name', fn (Builder $query) => TenantScope::apply($query))->searchable()->preload(),
                SelectFilter::make('branch_id')->label('Branch')->relationship('branch', 'name', fn (Builder $query) => BranchScope::branches($query))
                    ->visible(fn () => count(StockActions::branchOptions()) > 1),
                Filter::make('days')
                    ->schema([DatePicker::make('from')->native(false), DatePicker::make('until')->native(false)])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('business_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('business_date', '<=', $d))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStockMovements::route('/')];
    }
}
