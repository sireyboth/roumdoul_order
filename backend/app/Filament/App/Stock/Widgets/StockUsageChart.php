<?php

namespace App\Filament\App\Stock\Widgets;

use App\Filament\App\Stock\StockFilters;
use App\Services\Stock\StockReport;
use App\Support\Money;
use App\Support\Tenant;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/** What sales used per day, this period against the one before. */
class StockUsageChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected static bool $isDiscovered = false;

    protected ?string $maxHeight = '280px';

    public function getHeading(): string
    {
        return 'Stock used per day ('.(new StockFilters($this->pageFilters))->label().' vs before)';
    }

    protected function getData(): array
    {
        $company = Tenant::current();
        if (! $company) {
            return ['datasets' => [], 'labels' => []];
        }

        $f = new StockFilters($this->pageFilters);
        $d = (new StockReport($company->id, $f->branchIds()))->daily($f->to(), $f->days());
        $money = fn (array $values) => array_map(fn ($v) => Money::fromMinor($v, $company->currency), $values);

        return [
            'datasets' => [
                ['label' => 'This period', 'data' => $money($d['now']), 'borderColor' => '#0f7a5c', 'backgroundColor' => 'rgba(15,122,92,.15)', 'fill' => true, 'tension' => .3],
                ['label' => 'Period before', 'data' => $money($d['prev']), 'borderColor' => '#9ca3af', 'borderDash' => [6, 4], 'fill' => false, 'tension' => .3],
            ],
            'labels' => $d['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
