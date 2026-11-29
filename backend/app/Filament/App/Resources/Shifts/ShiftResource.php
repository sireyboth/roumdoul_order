<?php

namespace App\Filament\App\Resources\Shifts;

use Filament\Support\Facades\FilamentTimezone;
use App\Enums\PaymentMethod;
use App\Filament\App\Resources\Shifts\Pages\ListShifts;
use App\Models\Shift;
use App\Services\Billing\ShiftService;
use App\Support\BranchScope;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Cash drawer shifts, read-only. Cashiers open and close them on the cashier screen. */
class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Cash shifts';

    /** Managers see only their own branches; owners see all (BranchScope). */
    public static function getEloquentQuery(): Builder
    {
        return BranchScope::apply(parent::getEloquentQuery(), 'branch_id');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /** "$18.00 · 81,500៛" (a minus sign when the drawer is short) */
    public static function both(?int $usd, ?int $khr): string
    {
        if ($usd === null && $khr === null) {
            return '—';
        }

        return self::signed($usd ?? 0, 'USD').' · '.self::signed($khr ?? 0, 'KHR');
    }

    private static function signed(int $amount, string $currency): string
    {
        return ($amount < 0 ? '−' : '').Money::format(abs($amount), $currency);
    }

    /** "+$11.00", "−2,400៛", "$0.00": a difference always shows its direction. */
    private static function plusMinus(int $amount, string $currency): string
    {
        return ($amount > 0 ? '+' : '').self::signed($amount, $currency);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedBanknotes)
            ->emptyStateHeading('No cash shifts yet')
            ->emptyStateDescription('The cashier opens the cash drawer on the staff Cashier screen. Each shift shows here with its totals.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'openedBy', 'closedBy']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('opened_at')->label('Opened')->dateTime('d M H:i')->sortable(),
                TextColumn::make('closed_at')->label('Closed')->dateTime('d M H:i')->placeholder('Still open')->visibleFrom('md'),
                TextColumn::make('branch.name')->label('Branch')->visibleFrom('lg'),
                TextColumn::make('openedBy.name')->label('Cashier')->placeholder('—')->visibleFrom('md'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'warning' : 'gray'),
                TextColumn::make('expected')
                    ->label('Expected cash')
                    ->state(fn (Shift $record) => self::both($record->expected_cash_usd, $record->expected_cash_khr))
                    ->visibleFrom('lg'),
                TextColumn::make('counted')
                    ->label('Counted')
                    ->state(fn (Shift $record) => self::both($record->counted_cash_usd, $record->counted_cash_khr))
                    ->visibleFrom('lg'),
                TextColumn::make('difference')
                    ->label('Difference')
                    ->state(fn (Shift $record) => self::both($record->difference_usd, $record->difference_khr))
                    ->color(fn (Shift $record) => ($record->difference_usd ?? 0) < 0 || ($record->difference_khr ?? 0) < 0 ? 'danger' : null)
                    ->weight('bold'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['open' => 'Open', 'closed' => 'Closed']),
                SelectFilter::make('branch')->relationship('branch', 'name', fn (Builder $query) => BranchScope::branches($query)),
            ])
            ->recordActions([
                ViewAction::make()
                    ->modalHeading(fn (Shift $record) => 'Shift '.$record->opened_at->copy()->timezone(FilamentTimezone::get())->format('d M H:i'))
                    ->modalWidth(Width::FiveExtraLarge)
                    ->modalAutofocus(false),
            ]);
    }

    /** The view modal is one Blade view: facts, big numbers, then real tables (resources/views/filament/app/modals/shift.blade.php). */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.app.modals.shift')
                ->viewData(fn (Shift $record) => self::detail($record))
                ->columnSpanFull(),
        ]);
    }

    /**
     * Everything the shift modal shows, already formatted.
     *
     * @return array<string, mixed>
     */
    public static function detail(Shift $record): array
    {
        $record->loadMissing(['branch.company', 'openedBy', 'closedBy']);
        $summary = ShiftService::summary($record);
        $currency = $record->branch?->company?->currency ?? 'USD';
        $open = $record->status === 'open';

        // One money cell: "—" (muted) for zero, so the real amounts stand out.
        $cell = fn (int $amount, string $cur, string $sign = '') => $amount === 0
            ? ['text' => '—', 'tone' => 'muted']
            : ['text' => $sign.Money::format(abs($amount), $cur)];
        $line = fn (string $label, string $key, string $sign = '') => [
            $label,
            $cell($summary[$key.'_usd'], 'USD', $sign),
            $cell($summary[$key.'_khr'], 'KHR', $sign),
        ];

        // Short = red, over = amber, exact = green, not counted yet = grey. Dollars and riel are judged separately.
        $diffUsd = $record->difference_usd;
        $diffKhr = $record->difference_khr;
        $word = fn (?int $diff, string $what) => match (true) {
            $diff === null || $diff === 0 => null,
            $diff < 0 => "{$what} short",
            default => "{$what} over",
        };
        $words = array_filter([$word($diffUsd, 'Dollars'), $word($diffKhr, 'Riel')]);
        [$diffTone, $diffWord] = match (true) {
            $diffUsd === null && $diffKhr === null => ['muted', $open ? 'Counted when the shift closes' : 'Not counted'],
            ($diffUsd ?? 0) < 0 || ($diffKhr ?? 0) < 0 => ['danger', implode(', ', $words)],
            $words !== [] => ['warning', implode(', ', $words)],
            default => ['success', 'Exact'],
        };

        $byMethod = collect($summary['by_method']);
        $takings = (int) $byMethod->sum('amount');

        $movements = $record->movements()->with('user')->orderBy('created_at')->get();

        return [
            'facts' => [
                ['label' => 'Status', 'value' => $open ? 'Open' : 'Closed', 'badge' => $open ? 'warning' : 'gray'],
                ['label' => 'Branch', 'value' => $record->branch?->name],
                ['label' => 'Opened', 'value' => $record->opened_at?->copy()->timezone(FilamentTimezone::get())->format('d M Y H:i'), 'sub' => $record->openedBy?->name],
                ['label' => 'Closed', 'value' => $record->closed_at?->copy()->timezone(FilamentTimezone::get())->format('d M Y H:i') ?? 'Still open', 'sub' => $record->closedBy?->name],
                ['label' => 'Note', 'value' => $record->note],
            ],
            'stats' => [
                ['label' => 'Expected in drawer', 'value' => Money::format($summary['expected_usd'], 'USD'), 'sub' => Money::format($summary['expected_khr'], 'KHR')],
                [
                    'label' => 'Counted',
                    'value' => $record->counted_cash_usd === null ? 'Not yet' : Money::format($record->counted_cash_usd, 'USD'),
                    'sub' => $record->counted_cash_khr === null ? null : Money::format($record->counted_cash_khr, 'KHR'),
                    'tone' => $record->counted_cash_usd === null ? 'muted' : null,
                ],
                [
                    'label' => 'Difference',
                    'value' => $diffUsd === null ? '—' : self::plusMinus($diffUsd, 'USD'),
                    'sub' => $diffKhr === null ? $diffWord : self::plusMinus($diffKhr, 'KHR').' · '.$diffWord,
                    'tone' => $diffTone,
                ],
                ['label' => 'Takings, all methods', 'value' => Money::format($takings, $currency), 'sub' => $byMethod->sum('count').' payments'],
            ],
            'drawer' => [
                $line('Opening count', 'opening'),
                $line('Cash received', 'cash_received', '+ '),
                $line('Change given', 'change_given', '− '),
                $line('Cash in', 'cash_in', '+ '),
                $line('Cash out', 'cash_out', '− '),
                $line('Cash refunded', 'refunded', '− '),
            ],
            'drawerFoot' => ['= Expected in drawer', Money::format($summary['expected_usd'], 'USD'), Money::format($summary['expected_khr'], 'KHR')],
            'methods' => $byMethod->map(fn (array $row, string $method) => [
                PaymentMethod::tryFrom($method)?->getLabel() ?? ucfirst($method),
                (string) $row['count'],
                Money::format($row['amount'], $currency),
            ])->values()->all(),
            'methodsFoot' => ['Total', (string) $byMethod->sum('count'), Money::format($takings, $currency)],
            'movements' => $movements->map(fn ($movement) => [
                $movement->created_at->copy()->timezone(FilamentTimezone::get())->format('H:i'),
                ['text' => $movement->type === 'in' ? 'In' : 'Out', 'badge' => $movement->type === 'in' ? 'success' : 'warning'],
                ['text' => $movement->reason ?: '—', 'sub' => $movement->user?->name],
                [
                    'text' => ($movement->type === 'in' ? '+ ' : '− ').Money::format($movement->amount, $movement->currency),
                    'tone' => $movement->type === 'in' ? 'success' : 'danger',
                    'strong' => true,
                ],
            ])->all(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShifts::route('/'),
        ];
    }
}
