<?php

namespace App\Filament\App\Stock\Pages;

use App\Enums\Feature;
use App\Filament\App\Stock\StockActions;
use App\Filament\App\Stock\Widgets\StockAlertsWidget;
use App\Filament\App\Stock\Widgets\StockStats;
use App\Filament\App\Stock\Widgets\StockUsageChart;
use App\Filament\App\Stock\Widgets\TopUsedWidget;
use App\Support\FeatureGate;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Stock at a glance for the owner (view only): value, food cost, waste and deliveries
 * against the period before, daily use chart, alerts (High / Medium / Low), most used items.
 * Staff do the stock work (items, suppliers, stock in, waste, counts) on /staff → Stock.
 */
class StockDashboard extends Dashboard
{
    use HasFiltersForm;

    protected static string $routePath = 'stock';

    protected static ?string $slug = 'stock';

    protected static ?string $title = 'Stock';

    protected static ?string $navigationLabel = 'Stock dashboard';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static string|UnitEnum|null $navigationGroup = 'Stock';

    protected static ?int $navigationSort = 0;

    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return FeatureGate::allows(Feature::Inventory)
            ? 'Staff add items, stock in, waste and counts on the staff Stock screen. Here you only watch.'
            : 'Locked. '.FeatureGate::hint(Feature::Inventory);
    }

    public function filtersForm(Schema $schema): Schema
    {
        $branches = StockActions::branchOptions();

        return $schema->components([
            Select::make('days')
                ->label('Period')
                ->options([7 => 'Last 7 days', 14 => 'Last 14 days', 30 => 'Last 30 days', 90 => 'Last 90 days'])
                ->default(7)
                ->selectablePlaceholder(false),
            Select::make('branch_id')
                ->label('Branch')
                ->options($branches)
                ->placeholder('All my branches')
                ->hidden(count($branches) <= 1),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [StockActions::export()];
    }

    public function getWidgets(): array
    {
        if (! FeatureGate::allows(Feature::Inventory)) {
            return [];
        }

        return [StockStats::class, StockUsageChart::class, StockAlertsWidget::class, TopUsedWidget::class];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
