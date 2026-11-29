<?php

namespace App\Filament\App\Stock\Widgets;

use App\Filament\App\Stock\StockFilters;
use App\Services\Stock\StockReport;
use App\Support\Tenant;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** The items sales used most, with the period before for comparison. */
class TopUsedWidget extends Widget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 3;

    protected static bool $isDiscovered = false;

    protected string $view = 'filament.app.stock.top-used-widget';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $f = new StockFilters($this->pageFilters);

        return [
            'rows' => (new StockReport(Tenant::id(), $f->branchIds()))->topUsed($f->to(), $f->days(), 10),
            'currency' => Tenant::currency(),
            'label' => $f->label(),
        ];
    }
}
