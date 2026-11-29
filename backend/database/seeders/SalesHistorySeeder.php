<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Jobs\RebuildDailySales;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Company;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Billing\BillService;
use App\Services\Billing\ShiftService;
use App\Services\Ordering\OrderPlacer;
use App\Services\Reports\DailySales;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

/**
 * Local demo only: about a month of café life for Demo Café, so the dashboard,
 * reports, shifts and order history have something to show.
 *
 *   php artisan db:seed --class=SalesHistorySeeder
 *
 * Everything goes through the real services (OrderPlacer, Order::moveTo,
 * BillService, ShiftService) with the clock moved by Carbon::setTestNow, so
 * totals, business dates and audit logs are exactly what the app would write.
 * Today ends with a few tables still eating (kitchen, waiter and cashier
 * screens have work) and the cash drawer shift still open.
 */
class SalesHistorySeeder extends Seeder
{
    private const DAYS = 30;

    private Company $company;

    private Branch $branch;

    private User $cashier;

    private User $waiter;

    private User $kitchen;

    /** @var array<int, array{item: MenuItem, weight: int}> */
    private array $menu = [];

    public function run(OrderPlacer $placer, BillService $bills, ShiftService $shifts, DailySales $reports): void
    {
        $this->company = Company::query()->where('slug', 'demo-cafe')->firstOrFail();
        $this->branch = $this->company->branches()->with('company')->firstOrFail();

        if ($this->branch->orders()->exists()) {
            $this->command?->warn('Demo Café already has orders. Run `php artisan migrate:fresh --seed` first for a clean history.');

            return;
        }

        // No live broadcasts and no per-payment report rebuilds while replaying history.
        config(['broadcasting.default' => 'null']);
        Bus::fake([RebuildDailySales::class]);
        mt_srand(20261124);

        $this->cashier = User::query()->where('email', 'cashier@roumdoul.test')->firstOrFail();
        $this->waiter = User::query()->where('email', 'waiter@roumdoul.test')->firstOrFail();
        $this->kitchen = User::query()->where('email', 'kitchen@roumdoul.test')->firstOrFail();

        $weights = [
            'Iced Khmer coffee' => 30, 'Iced latte' => 20, 'Hot Americano' => 10, 'Bubble milk tea' => 15,
            'Iced lemon tea' => 12, 'Fried rice' => 10, 'Khmer rice noodles' => 8, 'Num pang (baguette)' => 14,
        ];
        foreach (MenuItem::query()->where('company_id', $this->company->id)->with('optionGroups.options')->get() as $item) {
            $this->menu[] = ['item' => $item, 'weight' => $weights[$item->name_en] ?? 5];
        }

        $tables = $this->branch->diningTables()->get()->all();
        $tz = $this->company->timezone ?? 'Asia/Phnom_Penh';
        $realNow = Carbon::now();
        $today = $this->branch->businessDate($realNow);
        $dates = [];

        for ($d = self::DAYS; $d >= 0; $d--) {
            $date = Carbon::parse($today, $tz)->subDays($d)->toDateString();
            $isToday = $date === $today;
            $at = fn (string $time) => Carbon::parse("$date $time", $tz)->utc();

            $open = $at('07:00');
            if ($open->gte($realNow)) {
                break; // too early today for the café to be open
            }

            Carbon::setTestNow($open);
            $shift = $shifts->open($this->branch, $this->cashier, 5000, 100000, 'Morning float');

            // Busier at weekends; times between 07:15 and 21:00, in order.
            $weekend = Carbon::parse($date)->isWeekend();
            $count = mt_rand($weekend ? 28 : 16, $weekend ? 42 : 26);
            $starts = collect(range(1, $count))
                ->map(fn () => $at('07:15')->addMinutes($this->busyMinute()))
                ->sort()
                ->values();

            if ($isToday) {
                $starts = $starts->filter(fn (Carbon $t) => $t->lt($realNow->copy()->subMinutes(5)))->values();
            }

            $live = $isToday ? min(3, $starts->count()) : 0;

            foreach ($starts as $i => $start) {
                $leaveOpen = $i >= $starts->count() - $live;
                $table = $tables[$i % count($tables)];

                if ($leaveOpen) {
                    $this->liveVisit($placer, $table, $start, $i);
                } else {
                    $this->paidVisit($placer, $bills, $table, $start);
                }
            }

            if (! $isToday) {
                Carbon::setTestNow($at('21:45'));
                $summary = ShiftService::summary($shift->fresh());
                // Mostly exact; now and then the drawer is a little short.
                $short = mt_rand(1, 8) === 1 ? mt_rand(1, 4) * 25 : 0;
                $shifts->close($shift->fresh(), max(0, $summary['expected_usd'] - $short), max(0, $summary['expected_khr']), $short ? 'Small difference, recounted' : null, $this->cashier);
            }

            $dates[] = $date;
        }

        Carbon::setTestNow();

        foreach ($dates as $date) {
            $reports->rebuild($this->branch->id, $date);
        }

        $orders = Order::query()->where('branch_id', $this->branch->id)->count();
        $paid = Bill::query()->where('branch_id', $this->branch->id)->where('status', 'paid')->count();
        $this->command?->info("Sales history ready: {$orders} orders, {$paid} paid bills over ".count($dates).' days (today has live tables and an open shift).');
    }

    /** Minutes after 07:15, with a breakfast, lunch and afternoon-coffee rush. */
    private function busyMinute(): int
    {
        $peaks = [[60, 50], [300, 60], [480, 70], [600, 90]]; // ~08:15, 12:15, 15:15, 17:15
        [$centre, $spread] = $peaks[array_rand($peaks)];

        return max(0, min(825, $centre + (int) round((mt_rand(0, 1000) / 1000 - 0.5) * 2 * $spread)));
    }

    /** One table visit from first order to paid bill. */
    private function paidVisit(OrderPlacer $placer, BillService $bills, DiningTable $table, Carbon $start): void
    {
        $byWaiter = mt_rand(1, 4) === 1;
        $orders = [$this->place($placer, $table, $start, $byWaiter)];
        $this->cook($orders[0], $start, OrderStatus::Served);

        // Some tables order a second round; now and then it is cancelled.
        if (mt_rand(1, 3) === 1) {
            $second = $start->copy()->addMinutes(mt_rand(15, 30));
            $order = $this->place($placer, $table, $second, $byWaiter);

            if (mt_rand(1, 12) === 1) {
                Carbon::setTestNow($second->copy()->addMinutes(2));
                $order->moveTo(OrderStatus::Cancelled, $this->waiter, collect(['Customer changed their mind', 'Item ran out', 'Ordered twice by mistake'])->random());
            } else {
                $this->cook($order, $second, OrderStatus::Served);
            }
            $orders[] = $order;
        }

        $last = end($orders);
        $payAt = Carbon::parse($last->created_at)->addMinutes(mt_rand(20, 45));
        Carbon::setTestNow($payAt);
        $bill = $bills->openFor($last->session, $this->cashier);

        if (mt_rand(1, 20) === 1) {
            [$type, $value, $reason] = collect([
                ['percent', 1000, 'Regular customer 10%'],
                ['percent', 500, 'Staff meal'],
                ['fixed', 50, 'Drink came out late'],
            ])->random();
            $bills->addDiscount($bill, $type, $value, $reason, '1234', $this->cashier);
            $bill->refresh();
        }

        if ($bill->total <= 0 || ! $bill->isOpen()) {
            return;
        }

        $roll = mt_rand(1, 100);
        $key = (string) Str::uuid();

        if ($roll <= 35) {
            // KHQR (ABA / Bakong), exact amount with a bank reference.
            $bills->addPayment($bill, ['idempotency_key' => $key, 'method' => 'khqr', 'reference' => 'ABA'.mt_rand(10000000, 99999999).mt_rand(100, 999)], $this->cashier);
        } elseif ($roll <= 42) {
            $bills->addPayment($bill, ['idempotency_key' => $key, 'method' => 'card'], $this->cashier);
        } elseif ($roll <= 60) {
            // Paid in riel, rounded up to the next 1,000៛, change in riel.
            $riel = (int) (ceil($bill->total * $bill->khr_per_usd / 100 / 1000) * 1000);
            $bills->addPayment($bill, ['idempotency_key' => $key, 'method' => 'cash', 'tendered_amount' => $riel, 'tendered_currency' => 'KHR', 'change_currency' => 'KHR'], $this->cashier);
        } else {
            // Dollars: exact, next $1, $5 or $10; change in riel like most cafés.
            $step = collect([100, 100, 500, 1000])->random();
            $tendered = (int) (ceil($bill->total / $step) * $step);
            $bills->addPayment($bill, ['idempotency_key' => $key, 'method' => 'cash', 'tendered_amount' => $tendered, 'tendered_currency' => 'USD', 'change_currency' => 'KHR'], $this->cashier);
        }
    }

    /** Today's last tables: still in the kitchen, ready, or served and waiting for the bill. */
    private function liveVisit(OrderPlacer $placer, DiningTable $table, Carbon $start, int $i): void
    {
        $order = $this->place($placer, $table, $start, false);
        $this->cook($order, $start, [OrderStatus::Placed, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Served][$i % 4]);
    }

    private function place(OrderPlacer $placer, DiningTable $table, Carbon $at, bool $byWaiter): Order
    {
        Carbon::setTestNow($at);
        $lines = [];

        foreach (range(1, mt_rand(1, 4)) as $_) {
            $item = $this->pickItem();
            $options = [];

            foreach ($item->optionGroups as $group) {
                $choices = $group->options->where('is_active', true)->values();
                $take = $group->min_select === $group->max_select
                    ? $group->min_select
                    : (mt_rand(1, 5) === 1 ? mt_rand(max(1, $group->min_select), $group->max_select) : $group->min_select);
                // Defaults are picked most often (normal sugar, small, ...).
                $picked = mt_rand(1, 3) > 1 && $take === 1 && $choices->firstWhere('is_default', true)
                    ? collect([$choices->firstWhere('is_default', true)])
                    : $choices->shuffle()->take($take);
                $options = array_merge($options, $picked->pluck('id')->all());
            }

            $lines[] = [
                'menu_item_id' => $item->id,
                'quantity' => mt_rand(1, 6) === 1 ? 2 : 1,
                'option_ids' => $options,
                'note' => mt_rand(1, 15) === 1 ? collect(['No onions please', 'Take away', 'Less sweet'])->random() : null,
            ];
        }

        return $placer->place($table, $lines, null, (string) Str::uuid(), $byWaiter ? $this->waiter : null);
    }

    /** Walks an order through the kitchen up to $until, a few minutes per step. */
    private function cook(Order $order, Carbon $placedAt, OrderStatus $until): void
    {
        $t = $placedAt->copy();
        $steps = [
            [OrderStatus::Accepted, 1, 3, $this->kitchen],
            [OrderStatus::Preparing, 0, 2, $this->kitchen],
            [OrderStatus::Ready, 4, 14, $this->kitchen],
            [OrderStatus::Served, 1, 4, $this->waiter],
        ];

        foreach ($steps as [$status, $min, $max, $by]) {
            if ($until === OrderStatus::Placed) {
                return;
            }
            $t->addMinutes(mt_rand($min, $max));
            Carbon::setTestNow($t);
            $order->moveTo($status, $by);
            if ($status === $until) {
                return;
            }
        }
    }

    private function pickItem(): MenuItem
    {
        $roll = mt_rand(1, array_sum(array_column($this->menu, 'weight')));

        foreach ($this->menu as $row) {
            if (($roll -= $row['weight']) <= 0) {
                return $row['item'];
            }
        }

        return $this->menu[0]['item'];
    }
}
