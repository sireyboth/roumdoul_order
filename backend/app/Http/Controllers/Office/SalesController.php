<?php

namespace App\Http\Controllers\Office;

use App\Enums\Feature;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\DailyBranchSale;
use App\Models\Feedback;
use App\Models\Order;
use App\Models\Shift;
use App\Services\Billing\ShiftService;
use App\Services\Ordering\OrderPresenter;
use App\Services\Reports\BranchComparison;
use App\Services\Reports\CsvExport;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sales menu: orders, daily sales (+ CSV), cash shifts, guest feedback, compare branches. Read-only except cancelling an order. */
class SalesController extends OfficeController
{
    // ------------------------------------------------------------------ orders

    public function orders(Request $request): JsonResponse
    {
        $statuses = array_filter((array) $request->query('status', []), fn ($s) => OrderStatus::tryFrom((string) $s));
        $query = BranchScope::apply(Order::query()->where('company_id', $this->company()->id))
            ->with(['branch', 'table'])
            ->when($statuses, fn (Builder $q) => $q->whereIn('status', $statuses))
            ->when($request->integer('branch'), fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->when($request->query('date'), fn (Builder $q, string $date) => $q->whereDate('business_date', $date))
            ->when(trim((string) $request->query('search')), function (Builder $q, string $search) {
                $search = ltrim($search, '#');
                $q->where(fn (Builder $w) => $w->where('number', ctype_digit($search) ? (int) $search : -1)
                    ->orWhereHas('table', fn (Builder $t) => $t->where('name', 'like', "%{$search}%")));
            })
            ->orderByDesc('id');

        return $this->ok($this->paged($query->paginate($this->perPage($request)), fn (Order $o) => [
            'id' => $o->id,
            'number' => $o->number,
            'status' => $o->status->value,
            'source' => $o->source,
            'branch' => $o->branch?->name,
            'table' => $o->table?->name,
            'subtotal' => (int) $o->subtotal,
            'currency' => $o->currency,
            'created_at' => $this->iso($o->created_at),
            'can_cancel' => $o->status->canMoveTo(OrderStatus::Cancelled),
        ]) + ['statuses' => collect(OrderStatus::cases())->mapWithKeys(fn (OrderStatus $s) => [$s->value => $s->getLabel()])->all()]);
    }

    public function order(int $id): JsonResponse
    {
        $order = $this->findOrder($id)->load(['branch', 'table', 'items', 'placedBy']);
        $minutes = $order->ready_at ? (int) $order->created_at->diffInMinutes($order->ready_at) : null;

        return $this->ok([
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status->value,
            'source' => $order->source,
            'placed_by' => $order->placedBy?->name,
            'branch' => $order->branch?->name,
            'table' => $order->table?->name,
            'currency' => $order->currency,
            'subtotal' => (int) $order->subtotal,
            'note' => $order->note,
            'cancel_reason' => $order->cancel_reason,
            'business_date' => $order->business_date?->toDateString(),
            'created_at' => $this->iso($order->created_at),
            'ready_at' => $this->iso($order->ready_at),
            'ready_minutes' => $minutes,
            'served_at' => $this->iso($order->served_at),
            'distance_m' => $order->source === 'qr' ? $order->customer_distance_m : null,
            'items' => OrderPresenter::items($order->items),
            'can_cancel' => $order->status->canMoveTo(OrderStatus::Cancelled),
            'needs_made_answer' => $order->needsMadeAnswer(),
        ]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $order = $this->findOrder($id);
        abort_unless($order->status->canMoveTo(OrderStatus::Cancelled), 422, 'This order can no longer be cancelled.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'made' => [$order->needsMadeAnswer() ? 'required' : 'nullable', 'boolean'],
        ], ['made.required' => 'Please say whether it was already made.']);

        $order->moveTo(OrderStatus::Cancelled, $this->user(), $data['reason'], array_key_exists('made', $data) && $data['made'] !== null ? (bool) $data['made'] : null);

        return $this->ok(['ok' => true]);
    }

    private function findOrder(int $id): Order
    {
        return BranchScope::apply(Order::query()->where('company_id', $this->company()->id))->findOrFail($id);
    }

    // ------------------------------------------------------------------ daily sales

    public function daily(Request $request): JsonResponse
    {
        $query = BranchScope::apply(DailyBranchSale::query()->where('company_id', $this->company()->id))
            ->with('branch')
            ->when($request->integer('branch'), fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->when($request->query('from'), fn (Builder $q, string $d) => $q->whereDate('business_date', '>=', $d))
            ->when($request->query('to'), fn (Builder $q, string $d) => $q->whereDate('business_date', '<=', $d));

        $fields = ['bills_count', 'orders_count', 'net', 'cash', 'khqr', 'card', 'discounts', 'refunds', 'service_charge', 'vat', 'cancelled_count'];
        $totals = collect($fields)->mapWithKeys(fn ($f) => [$f => (int) (clone $query)->sum($f)])->all();

        $page = $query->orderByDesc('business_date')->orderBy('branch_id')->paginate($this->perPage($request, 20));

        return $this->ok($this->paged($page, fn (DailyBranchSale $r) => ['id' => $r->id, 'business_date' => $r->business_date->toDateString(), 'branch' => $r->branch?->name]
            + collect($fields)->mapWithKeys(fn ($f) => [$f => (int) $r->{$f}])->all()) + [
                'totals' => $totals,
                'exports' => CsvExport::TYPES,
                'can_export' => FeatureGate::allows(Feature::Export),
            ]);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        FeatureGate::authorize($this->company(), Feature::Export);

        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', array_keys(CsvExport::TYPES))],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'branch' => ['nullable', 'integer'],
        ]);

        $branch = filled($data['branch'] ?? null) ? (int) $data['branch'] : null;
        abort_if($branch && ! BranchScope::branches(Branch::query())->whereKey($branch)->exists(), 403);

        return (new CsvExport($this->company(), BranchScope::ids()))->download($data['type'], substr($data['from'], 0, 10), substr($data['to'], 0, 10), $branch);
    }

    // ------------------------------------------------------------------ cash shifts

    public function shifts(Request $request): JsonResponse
    {
        $query = BranchScope::apply(Shift::query()->where('company_id', $this->company()->id))
            ->with(['branch', 'openedBy'])
            ->when($request->query('status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($request->integer('branch'), fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->orderByDesc('id');

        return $this->ok($this->paged($query->paginate($this->perPage($request)), fn (Shift $s) => [
            'id' => $s->id,
            'status' => $s->status,
            'branch' => $s->branch?->name,
            'cashier' => $s->openedBy?->name,
            'opened_at' => $this->iso($s->opened_at),
            'closed_at' => $this->iso($s->closed_at),
            'expected_usd' => $s->expected_cash_usd,
            'expected_khr' => $s->expected_cash_khr,
            'counted_usd' => $s->counted_cash_usd,
            'counted_khr' => $s->counted_cash_khr,
            'difference_usd' => $s->difference_usd,
            'difference_khr' => $s->difference_khr,
        ]));
    }

    public function shift(int $id): JsonResponse
    {
        $shift = BranchScope::apply(Shift::query()->where('company_id', $this->company()->id))->with(['branch', 'openedBy', 'closedBy'])->findOrFail($id);
        $summary = ShiftService::summary($shift);
        $byMethod = collect($summary['by_method']);

        return $this->ok([
            'id' => $shift->id,
            'status' => $shift->status,
            'branch' => $shift->branch?->name,
            'opened_at' => $this->iso($shift->opened_at),
            'opened_by' => $shift->openedBy?->name,
            'closed_at' => $this->iso($shift->closed_at),
            'closed_by' => $shift->closedBy?->name,
            'note' => $shift->note,
            'summary' => $summary,
            'counted_usd' => $shift->counted_cash_usd,
            'counted_khr' => $shift->counted_cash_khr,
            'difference_usd' => $shift->difference_usd,
            'difference_khr' => $shift->difference_khr,
            'methods' => $byMethod->map(fn (array $row, string $method) => [
                'method' => $method,
                'label' => PaymentMethod::tryFrom($method)?->getLabel() ?? ucfirst($method),
                'count' => (int) $row['count'],
                'amount' => (int) $row['amount'],
            ])->values()->all(),
            'movements' => $shift->movements()->with('user')->orderBy('created_at')->get()->map(fn ($m) => [
                'id' => $m->id,
                'type' => $m->type,
                'amount' => (int) $m->amount,
                'currency' => $m->currency,
                'reason' => $m->reason,
                'user' => $m->user?->name,
                'at' => $this->iso($m->created_at),
            ])->all(),
        ]);
    }

    // ------------------------------------------------------------------ guest feedback

    public function feedback(Request $request): JsonResponse
    {
        $company = $this->company();
        $base = fn () => BranchScope::apply(Feedback::query()->where('company_id', $company->id));

        $query = $base()
            ->with(['branch', 'table', 'bill'])
            ->when($request->query('rating') === 'low', fn (Builder $q) => $q->where('rating', '<=', Feedback::LOW))
            ->when($request->query('rating') === 'high', fn (Builder $q) => $q->where('rating', '>', Feedback::LOW))
            ->when($request->integer('branch'), fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->when(trim((string) $request->query('search')), fn (Builder $q, string $s) => $q->where('comment', 'like', "%{$s}%"))
            ->orderByDesc('id');

        $week = $base()->where('created_at', '>=', now()->subDays(7));
        $average = (clone $week)->avg('rating');
        $before = $base()->whereBetween('created_at', [now()->subDays(14), now()->subDays(7)])->avg('rating');

        return $this->ok($this->paged($query->paginate($this->perPage($request)), fn (Feedback $f) => [
            'id' => $f->id,
            'rating' => (int) $f->rating,
            'comment' => $f->comment,
            'table' => $f->table?->name,
            'bill' => $f->bill?->number,
            'branch' => $f->branch?->name,
            'created_at' => $this->iso($f->created_at),
        ]) + [
            'stats' => [
                'average' => $average === null ? null : round((float) $average, 1),
                'change' => $average !== null && $before !== null ? round((float) $average - (float) $before, 1) : null,
                'count' => (clone $week)->count(),
                'low' => (clone $week)->where('rating', '<=', Feedback::LOW)->count(),
                'all_time' => ($all = $base()->avg('rating')) === null ? null : round((float) $all, 1),
            ],
        ]);
    }

    // ------------------------------------------------------------------ compare branches

    public function compare(Request $request): JsonResponse
    {
        $company = $this->company();
        $ids = BranchScope::ids();
        abort_unless(($ids === null ? $company->branches()->count() : count($ids)) > 1, 403, 'Compare branches needs two or more branches.');
        FeatureGate::authorize($company, Feature::MultiBranchReports);

        $key = array_key_exists((string) $request->query('period'), BranchComparison::PERIODS) ? (string) $request->query('period') : '7';
        [, $days] = BranchComparison::PERIODS[$key];
        $report = new BranchComparison($company, $ids);
        $range = $report->range($days);
        $branches = $report->branches();
        $now = $report->totals($range['from'], $range['to']);
        $before = $report->totals($range['before_from'], $range['before_to']);
        $best = $report->bestSellers($range['from'], $range['to']);
        $hours = $report->busyHours($range['from'], $range['to']);
        $empty = ['net' => 0, 'bills' => 0, 'orders' => 0, 'cancelled' => 0, 'discounts' => 0, 'items' => 0, 'average' => 0];

        $used = collect($hours)->flatMap(fn (array $grid) => collect($grid)->flatMap(fn (array $byHour) => array_keys($byHour)));
        $hourRange = range(min(8, (int) ($used->min() ?? 8)), max(20, (int) ($used->max() ?? 20)));

        $totalNow = (int) $now->sum('net');

        return $this->ok([
            'period' => $key,
            'periods' => collect(BranchComparison::PERIODS)->map(fn ($p) => $p[0])->all(),
            'range' => ['from' => $range['from'], 'to' => $range['to'], 'before_from' => $range['before_from'], 'before_to' => $range['before_to']],
            'days' => $days,
            'total' => ['net' => $totalNow, 'bills' => (int) $now->sum('bills'), 'cancelled' => (int) $now->sum('cancelled'), 'discounts' => (int) $now->sum('discounts'), 'change' => BranchComparison::change($totalNow, (int) $before->sum('net'))],
            'branches' => $branches->map(function (Branch $branch) use ($now, $before, $best, $hours, $empty, $hourRange) {
                $n = $now->get($branch->id, $empty);
                $b = $before->get($branch->id, $empty);
                $grid = $hours->get($branch->id, []);

                return [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'is_active' => $branch->is_active,
                    'now' => $n,
                    'before' => $b,
                    'change' => BranchComparison::change($n['net'], $b['net']),
                    'best' => ($best->get($branch->id) ?? collect())->values()->all(),
                    'heat' => collect(range(1, 7))->map(fn ($day) => collect($hourRange)->map(fn ($h) => (int) ($grid[$day][$h] ?? 0))->all())->all(),
                ];
            })->values()->all(),
            'hours' => $hourRange,
        ]);
    }

    /** Small helper for the period labels: "3 Nov – 9 Nov 2026". */
    public static function rangeLabel(string $from, string $to): string
    {
        return Carbon::parse($from)->format('j M').' – '.Carbon::parse($to)->format('j M Y');
    }
}
