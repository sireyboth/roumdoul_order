<?php

namespace App\Filament\App\Stock\Widgets;

use App\Filament\App\Stock\StockFilters;
use App\Models\Branch;
use App\Services\Stock\StockAlerts;
use App\Support\Tenant;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** Alerts in three tabs: High (expired, out), Medium (expires soon, below minimum), Low. */
class StockAlertsWidget extends Widget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 2;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '60s';

    protected string $view = 'filament.app.stock.alerts-widget';

    protected int|string|array $columnSpan = 'full';

    public string $tab = 'high';

    protected function getViewData(): array
    {
        $f = new StockFilters($this->pageFilters);
        $ids = $f->branchIds() ?? Branch::query()->where('company_id', Tenant::id())->pluck('id')->all();
        $service = app(StockAlerts::class);
        $alerts = $service->forBranches($ids);

        return [
            'alerts' => $alerts,
            'counts' => $service->counts($alerts),
            'levels' => StockAlerts::LEVELS,
            'manyBranches' => count($ids) > 1,
        ];
    }
}
