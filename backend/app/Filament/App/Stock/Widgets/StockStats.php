<?php

namespace App\Filament\App\Stock\Widgets;

use App\Filament\App\Stock\StockFilters;
use App\Services\Stock\StockReport;
use App\Support\Money;
use App\Support\Tenant;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Stock value, food cost, waste and deliveries: this period against the one before. */
class StockStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 0;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '60s';

    protected int|array|null $columns = ['default' => 2, '@xl' => 4, '!@lg' => 4];

    protected function getStats(): array
    {
        $company = Tenant::current();
        if (! $company) {
            return [];
        }

        $f = new StockFilters($this->pageFilters);
        $s = (new StockReport($company->id, $f->branchIds()))->summary($f->to(), $f->days());
        $money = fn (int $minor) => Money::format($minor, $company->currency);
        $vs = function (int $now, int $prev, bool $upIsBad = true) use ($f): array {
            if ($prev === 0) {
                return [$now === 0 ? 'Same as the '.$f->days().' days before' : 'Nothing the '.$f->days().' days before', 'gray'];
            }
            $pct = (int) round(($now - $prev) * 100 / $prev);

            return [($pct >= 0 ? '+' : '').$pct.'% vs the '.$f->days().' days before', $pct === 0 ? 'gray' : (($pct > 0) === $upIsBad ? 'danger' : 'success')];
        };

        [$usedText, $usedColor] = $vs($s['used'], $s['used_prev'], false);
        [$wasteText, $wasteColor] = $vs($s['waste'], $s['waste_prev']);
        [$buyText] = $vs($s['purchases'], $s['purchases_prev']);
        $foodCost = $s['food_cost_bp'] === null ? '—' : number_format($s['food_cost_bp'] / 100, 1).'%';
        $foodPrev = $s['food_cost_bp_prev'] === null ? null : number_format($s['food_cost_bp_prev'] / 100, 1).'%';

        return [
            Stat::make('Stock value now', $money($s['stock_value']))
                ->description($s['items_tracked'].' items · '.$s['out_of_stock'].' out of stock')
                ->color($s['out_of_stock'] > 0 ? 'warning' : 'success'),
            Stat::make('Used by sales ('.$f->label().')', $money($s['used']))
                ->description($usedText)->color($usedColor),
            Stat::make('Food cost', $foodCost)
                ->description($foodPrev ? "Was {$foodPrev} · what was used ÷ what guests paid" : 'What was used ÷ what guests paid'),
            Stat::make('Waste', $money($s['waste']))
                ->description($wasteText)->color($wasteColor),
            Stat::make('Bought (stock in)', $money($s['purchases']))
                ->description($buyText),
            Stat::make('Count differences', ($s['count_fix'] < 0 ? '-' : '').$money(abs($s['count_fix'])))
                ->description($s['count_fix'] < 0 ? 'Missing on the shelf' : ($s['count_fix'] > 0 ? 'Found more than the system had' : 'Counts matched'))
                ->color($s['count_fix'] < 0 ? 'danger' : 'gray'),
        ];
    }
}
