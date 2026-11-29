<?php

namespace App\Services\Stock;

use App\Models\DailyBranchSale;
use App\Models\Ingredient;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Support\Carbon;

/**
 * Numbers for the stock dashboard: this period against the one before it (same length).
 * Money in minor units; "used" = what sales cost (food cost), from stock_movements.
 */
class StockReport
{
    /** @param  array<int, int>|null  $branchIds  null = every branch of the company */
    public function __construct(private int $companyId, private ?array $branchIds = null) {}

    /** @return array{from:string, to:string, prev_from:string, prev_to:string} */
    public static function period(string $to, int $days): array
    {
        $end = Carbon::parse($to);
        $start = $end->copy()->subDays($days - 1);

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'prev_from' => $start->copy()->subDays($days)->toDateString(),
            'prev_to' => $start->copy()->subDay()->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public function summary(string $to, int $days = 7): array
    {
        $p = self::period($to, $days);
        $now = $this->totals($p['from'], $p['to']);
        $prev = $this->totals($p['prev_from'], $p['prev_to']);

        $value = (int) $this->levels()->where('quantity', '>', 0)->sum('value');

        $sales = $this->revenue($p['from'], $p['to']);
        $prevSales = $this->revenue($p['prev_from'], $p['prev_to']);

        return $p + [
            'stock_value' => $value,
            'used' => $now['sale'], 'used_prev' => $prev['sale'],
            'waste' => $now['waste'], 'waste_prev' => $prev['waste'],
            'purchases' => $now['purchase'], 'purchases_prev' => $prev['purchase'],
            'count_fix' => $now['count'], 'count_fix_prev' => $prev['count'],
            'revenue' => $sales, 'revenue_prev' => $prevSales,
            // Food cost: what was used / what was sold, in basis points (3150 = 31.5%).
            'food_cost_bp' => $sales > 0 ? intdiv($now['sale'] * 10000, $sales) : null,
            'food_cost_bp_prev' => $prevSales > 0 ? intdiv($prev['sale'] * 10000, $prevSales) : null,
            'items_tracked' => Ingredient::query()->where('company_id', $this->companyId)->where('is_active', true)->count(),
            'out_of_stock' => $this->levels()->where('quantity', '<=', 0)->whereHas('ingredient', fn ($q) => $q->where('is_active', true))->count(),
        ];
    }

    /** Value per type (positive numbers) for a date range. @return array<string, int> */
    public function totals(string $from, string $to): array
    {
        $rows = $this->movements()
            ->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to)
            ->selectRaw('type, SUM(value) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return [
            'sale' => -(int) ($rows[StockMovement::SALE] ?? 0) - (int) ($rows[StockMovement::RETURN] ?? 0),
            'waste' => -(int) ($rows[StockMovement::WASTE] ?? 0),
            'purchase' => (int) ($rows[StockMovement::PURCHASE] ?? 0),
            'count' => (int) ($rows[StockMovement::COUNT] ?? 0),
        ];
    }

    /** Daily used value, this period and the one before (same weekday positions). @return array{labels:array<int,string>, now:array<int,int>, prev:array<int,int>} */
    public function daily(string $to, int $days = 7): array
    {
        $p = self::period($to, $days);
        $series = fn (string $from, string $until) => $this->movements()
            ->whereIn('type', [StockMovement::SALE, StockMovement::RETURN])
            ->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $until)
            ->selectRaw('business_date as day, SUM(value) as total')
            ->groupBy('business_date')
            ->pluck('total', 'day')
            ->mapWithKeys(fn ($v, $k) => [substr((string) $k, 0, 10) => -(int) $v]);

        $now = $series($p['from'], $p['to']);
        $prev = $series($p['prev_from'], $p['prev_to']);
        $labels = $current = $before = [];

        for ($i = 0; $i < $days; $i++) {
            $day = Carbon::parse($p['from'])->addDays($i);
            $labels[] = $day->format($days > 14 ? 'd M' : 'D d');
            $current[] = (int) ($now[$day->toDateString()] ?? 0);
            $before[] = (int) ($prev[Carbon::parse($p['prev_from'])->addDays($i)->toDateString()] ?? 0);
        }

        return ['labels' => $labels, 'now' => $current, 'prev' => $before];
    }

    /**
     * Most used ingredients this period, with last period's use for the comparison.
     *
     * @return array<int, array{ingredient_id:int, name:string, used:int, used_prev:int, used_text:string, value:int, value_prev:int}>
     */
    public function topUsed(string $to, int $days = 7, int $limit = 8): array
    {
        $p = self::period($to, $days);
        $sum = fn (string $from, string $until) => $this->movements()
            ->whereIn('type', [StockMovement::SALE, StockMovement::RETURN])
            ->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $until)
            ->selectRaw('ingredient_id, SUM(quantity) as qty, SUM(value) as val')
            ->groupBy('ingredient_id')
            ->get()
            ->keyBy('ingredient_id');

        $now = $sum($p['from'], $p['to']);
        $prev = $sum($p['prev_from'], $p['prev_to']);
        $ingredients = Ingredient::query()->withTrashed()->with('units')->whereIn('id', $now->keys())->get()->keyBy('id');

        return $now->sortBy('val')->take($limit)->map(function ($row) use ($prev, $ingredients) {
            $ingredient = $ingredients->get($row->ingredient_id);

            return [
                'ingredient_id' => (int) $row->ingredient_id,
                'name' => $ingredient?->name ?? '?',
                'used' => -(int) $row->qty,
                'used_prev' => -(int) ($prev[$row->ingredient_id]->qty ?? 0),
                'used_text' => $ingredient?->format(-(int) $row->qty) ?? '',
                'value' => -(int) $row->val,
                'value_prev' => -(int) ($prev[$row->ingredient_id]->val ?? 0),
            ];
        })->values()->all();
    }

    private function movements()
    {
        return StockMovement::query()
            ->where('company_id', $this->companyId)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $this->branchIds));
    }

    private function levels()
    {
        return StockLevel::query()
            ->where('company_id', $this->companyId)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $this->branchIds));
    }

    private function revenue(string $from, string $to): int
    {
        // What guests paid for the food, before VAT and service charge.
        $row = DailyBranchSale::query()
            ->where('company_id', $this->companyId)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $this->branchIds))
            ->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to)
            ->selectRaw('COALESCE(SUM(gross), 0) - COALESCE(SUM(discounts), 0) as total')
            ->first();

        return (int) ($row->total ?? 0);
    }
}
