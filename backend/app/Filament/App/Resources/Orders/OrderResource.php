<?php

namespace App\Filament\App\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\App\Resources\Orders\Pages\ListOrders;
use App\Models\Order;
use App\Support\BranchScope;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/** Every order, for owners and managers. Orders are changed on the staff screens; here you can only cancel. */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'number';

    /** Managers see only their own branches; owners see all (BranchScope). */
    public static function getEloquentQuery(): Builder
    {
        return BranchScope::apply(parent::getEloquentQuery(), 'branch_id');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel order')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Order $record) => $record->status->canMoveTo(OrderStatus::Cancelled))
            ->schema([
                Textarea::make('reason')->label('Reason')->required()->maxLength(255)->placeholder('e.g. Customer changed their mind'),
                // Only once the kitchen or bar has started: decides waste vs back to stock.
                Radio::make('made')
                    ->label('Was it already made?')
                    ->options([
                        '0' => 'No, not made yet (ingredients go back to stock)',
                        '1' => 'Yes, already made (ingredients count as waste)',
                    ])
                    ->required()
                    ->visible(fn (Order $record) => $record->needsMadeAnswer()),
            ])
            ->modalDescription('The kitchen stops preparing it. The reason is saved in the audit log.')
            ->action(fn (Order $record, array $data) => $record->moveTo(
                OrderStatus::Cancelled,
                Auth::user(),
                $data['reason'],
                isset($data['made']) ? (bool) (int) $data['made'] : null,
            ));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedReceiptPercent)
            ->emptyStateHeading('No orders yet')
            ->emptyStateDescription('Orders from QR codes and waiters appear here as soon as they are sent.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'table']))
            ->defaultSort('id', 'desc')
            ->poll('15s')
            ->columns([
                TextColumn::make('number')->label('#')->weight('bold')->prefix('#'),
                TextColumn::make('created_at')->label('Time')->dateTime('d M H:i')->sortable()->visibleFrom('sm'),
                TextColumn::make('branch.name')->label('Branch')->visibleFrom('lg'),
                TextColumn::make('table.name')->label('Table')->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('source')->badge()->color('gray')->visibleFrom('lg'),
                TextColumn::make('subtotal')
                    ->label('Amount')
                    ->formatStateUsing(fn (Order $record) => Money::format($record->subtotal, $record->currency))
                    ->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('branch')->relationship('branch', 'name', fn (Builder $query) => BranchScope::branches($query)),
                Filter::make('business_date')
                    ->schema([DatePicker::make('date')->label('Business day')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['date'] ?? null, fn ($q, $date) => $q->whereDate('business_date', $date))),
            ])
            ->recordActions([
                ViewAction::make()
                    ->modalHeading(fn (Order $record) => 'Order #'.$record->number)
                    ->modalWidth(Width::FiveExtraLarge)
                    ->modalAutofocus(false)
                    ->extraModalFooterActions([self::cancelAction()->cancelParentActions()]),
                self::cancelAction(),
            ]);
    }

    /** The view modal is one Blade view: facts, notes, then the items as a table (resources/views/filament/app/modals/order.blade.php). */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.app.modals.order')
                ->viewData(fn (Order $record) => self::detail($record))
                ->columnSpanFull(),
        ]);
    }

    /**
     * Everything the order modal shows, already formatted (snapshot names and prices from the order lines).
     *
     * @return array<string, mixed>
     */
    public static function detail(Order $record): array
    {
        $record->loadMissing(['branch', 'table', 'items']);
        $money = fn (int $minor) => Money::format($minor, $record->currency);
        $status = $record->status instanceof OrderStatus ? $record->status : OrderStatus::tryFrom((string) $record->status);
        $minutes = $record->ready_at ? (int) $record->created_at->diffInMinutes($record->ready_at) : null;

        return [
            'facts' => [
                ['label' => 'Status', 'value' => $status?->getLabel() ?? (string) $record->status, 'badge' => $status?->getColor() ?? 'gray'],
                ['label' => 'Table', 'value' => $record->table?->name ?? '—', 'sub' => $record->branch?->name],
                ['label' => 'Sent by', 'value' => $record->source === 'qr' ? 'Customer (QR)' : ucfirst((string) $record->source)],
                ['label' => 'Placed', 'value' => $record->created_at?->copy()->timezone(FilamentTimezone::get())->format('d M Y H:i'), 'sub' => 'Business day '.$record->business_date?->format('d M')],
                ['label' => 'Ready', 'value' => $record->ready_at?->copy()->timezone(FilamentTimezone::get())->format('H:i'), 'sub' => $minutes === null ? null : "after {$minutes} min"],
                ['label' => 'Served', 'value' => $record->served_at?->copy()->timezone(FilamentTimezone::get())->format('H:i')],
                [
                    'label' => 'Phone was',
                    'value' => $record->source === 'qr' ? ($record->customer_distance_m === null ? 'Not checked' : $record->customer_distance_m.' m from the shop') : null,
                ],
            ],
            'cancelReason' => $record->cancel_reason,
            'note' => $record->note,
            'items' => $record->items->sortBy('id')->map(fn ($item) => $item->parent_id ? [
                // A part of the set above: indented, no price of its own.
                ['text' => '↳ '.$item->name_km, 'sub' => $item->name_en.' · in the set'],
                ['text' => collect($item->options ?? [])->pluck('name_en')->filter()->implode(', ') ?: '—', 'tone' => empty($item->options) ? 'muted' : null],
                ['text' => '× '.$item->quantity, 'tone' => 'muted'],
                ['text' => '—', 'tone' => 'muted'],
                ['text' => '—', 'tone' => 'muted'],
            ] : [
                ['text' => $item->name_km, 'sub' => $item->name_en, 'strong' => true],
                [
                    'text' => collect($item->options ?? [])->pluck('name_en')->filter()->implode(', ') ?: '—',
                    'sub' => $item->note ? 'Note: '.$item->note : null,
                    'tone' => empty($item->options) && ! $item->note ? 'muted' : null,
                ],
                '× '.$item->quantity,
                ['text' => $money((int) $item->unit_price), 'tone' => 'muted'],
                ['text' => $money((int) $item->line_total), 'strong' => true],
            ])->values()->all(),
            'itemsFoot' => ['Subtotal', '', '× '.$record->items->whereNull('parent_id')->sum('quantity'), '', $money((int) $record->subtotal)],
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
        ];
    }
}
