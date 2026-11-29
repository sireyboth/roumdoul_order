<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DailyBranchSale;
use App\Models\DailyItemSale;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "Compare branches" (Chain plan, Feature::MultiBranchReports): each branch side by side for a
 * period and the same length of time before it. Money and counts come from the report copies
 * (daily_branch_sales, daily_item_sales); busy hours are counted from the orders themselves.
 */
class BranchComparison
{
    /** Periods the owner can pick: key => [label, days]. */
    public const PERIODS = [
        '7' => ['Last 7 days', 7],
        '30' => ['Last 30 days', 30],
        '90' => ['Last 90 days', 90],
    ];

    /** @param  array<int, int>|null  $branchIds  null = every branch (owners) */
    public function __construct(private Company $company, private ?array $branchIds = null) {}

    /** @return Collection<int, Branch> */
    public function branches(): Collection
    {
        return $this->company->branches()
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('id', $this->branchIds))
            ->orderBy('name')
            ->get();
    }

    /** @return array{from: string, to: string, before_from: string, before_to: string} */
    public function range(int $days): array
    {
        $to = Carbon::parse((new SalesReport($this->company, $this->branchIds))->today());
        $from = $to->copy()->subDays($days - 1);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'before_from' => $from->copy()->subDays($days)->toDateString(),
            'before_to' => $from->copy()->subDay()->toDateString(),
        ];
    }

    /**
     * Totals per branch id: net, bills, orders, cancelled, discounts, items, average bill.
     *
     * @return Collection<int, array<string, int>>
     */
    public function totals(string $from, string $to): Collection
    {
        return DailyBranchSale::query()
            ->where('company_id', $this->company->id)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $this->branchIds))
            ->whereDate('business_date', '>=', $from)
            ->whereDate('business_date', '<=', $to)
            ->get()
            ->groupBy('branch_id')
            ->map(function (Collection $rows) {
                $sum = fn (string $f) => (int) $rows->sum($f);
                $bills = $sum('bills_count');

                return [
                    'net' => $sum('net'),
                    'bills' => $bills,
                    'orders' => $sum('orders_count'),
                    'cancelled' => $sum('cancelled_count'),
                    'discounts' => $sum('discounts'),
                    'items' => $sum('items_count'),
                    // Whole minor units, rounded down: an average is never shown with fractions of a cent.
                    'average' => $bills > 0 ? intdiv($sum('net'), $bills) : 0,
                ];
            });
    }

    /**
     * Best sellers per branch id, most sold first.
     *
     * @return Collection<int, Collection<int, array{name: string, quantity: int, amount: int}>>
     */
    public function bestSellers(string $from, string $to, int $limit = 5): Collection
    {
        return DailyItemSale::query()
            ->where('company_id', $this->company->id)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $this->branchIds))
            ->whereDate('business_date', '>=', $from)
            ->whereDate('business_date', '<=', $to)
            ->get()
            ->groupBy('branch_id')
            ->map(fn (Collection $rows) => $rows
                ->groupBy(fn (DailyItemSale $r) => $r->menu_item_id ?? 'deleted:'.$r->name_en)
                ->map(fn (Collection $item) => [
                    'name' => $item->first()->name_en,
                    'quantity' => (int) $item->sum('quantity'),
                    'amount' => (int) $item->sum('amount'),
                ])
                ->sortByDesc('quantity')
                ->take($limit)
                ->values());
    }

    /**
     * Orders per weekday (1 = Monday) and hour, per branch id, in the company's time zone.
     *
     * @return Collection<int, array<int, array<int, int>>>
     */
    public function busyHours(string $from, string $to): Collection
    {
        $tz = $this->company->timezone ?: config('app.timezone');

        return Order::query()
            ->where('company_id', $this->company->id)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $this->branchIds))
            ->whereDate('business_date', '>=', $from)
            ->whereDate('business_date', '<=', $to)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->get(['branch_id', 'created_at'])
            ->groupBy('branch_id')
            ->map(function (Collection $orders) use ($tz) {
                $grid = [];
                foreach ($orders as $order) {
                    $at = $order->created_at->copy()->timezone($tz);
                    $grid[$at->dayOfWeekIso][$at->hour] = ($grid[$at->dayOfWeekIso][$at->hour] ?? 0) + 1;
                }

                return $grid;
            });
    }

    /** Percent change, or null when there is nothing to compare with. */
    public static function change(int $now, int $before): ?int
    {
        return $before > 0 ? (int) round(($now - $before) * 100 / $before) : null;
    }
}
