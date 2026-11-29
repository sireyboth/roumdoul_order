<?php

namespace App\Http\Controllers\Api;

use App\Enums\Feature;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Ordering\OrderPresenter;
use App\Support\StaffAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The staff "History" screen: one business day of bills (cashiers and up) or orders (everyone).
 * Cashiers and other staff see today and yesterday; owners and managers any day.
 * Older days and totals over many days stay in the back office reports.
 */
class StaffHistoryController extends Controller
{
    private const CASHIER = [StaffRole::Owner, StaffRole::Manager, StaffRole::Cashier];

    public function bills(Request $request, Branch $branch): JsonResponse
    {
        $membership = StaffAccess::authorize($request->user(), $branch, self::CASHIER);
        $data = $this->validated($request, ['open', 'paid', 'void']);
        $date = $this->day($branch, $membership->role, $data['date'] ?? null);

        $base = Bill::query()->where('branch_id', $branch->id)->whereDate('business_date', $date);

        $query = (clone $base)
            ->when($data['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when(trim((string) ($data['q'] ?? '')), function (Builder $q, string $search) {
                $like = '%'.$search.'%';
                $q->where(function (Builder $q) use ($search, $like) {
                    if (ctype_digit(ltrim($search, '#'))) {
                        $q->orWhere('number', (int) ltrim($search, '#'));
                    }
                    $q->orWhereHas('session.table', fn (Builder $t) => $t->where('name', 'like', $like))
                        ->orWhereIn('table_session_id', Order::query()
                            ->select('table_session_id')
                            ->whereHas('items', fn (Builder $i) => $i->where('name_en', 'like', $like)->orWhere('name_km', 'like', $like)));
                });
            })
            ->with(['session.table.area', 'payments'])
            ->orderByDesc('id');

        $page = $query->paginate($data['per_page'] ?? 10);

        $rows = collect($page->items())->map(fn (Bill $bill) => [
            'id' => $bill->id,
            'number' => $bill->number,
            'status' => $bill->status->value,
            'table' => $bill->session?->table?->name,
            'area' => $bill->session?->table?->area?->name,
            'total' => $bill->total,
            'paid_total' => $bill->paid_total,
            'opened_at' => $bill->created_at?->toIso8601String(),
            'paid_at' => $bill->paid_at?->toIso8601String(),
            'void_reason' => $bill->void_reason,
            'methods' => $bill->payments->where('status', 'confirmed')->pluck('method')->map(fn ($m) => $m instanceof \BackedEnum ? $m->value : $m)->unique()->values()->all(),
            'refunded' => $bill->payments->contains(fn ($p) => $p->status === 'refunded'),
        ]);

        $paid = (clone $base)->where('status', 'paid');

        return response()->json(['data' => [
            'date' => $date,
            'today' => $branch->businessDate(),
            'any_day' => $this->anyDay($membership->role),
            'currency' => $branch->company->currency,
            'printing' => $branch->company->hasFeature(Feature::Printing),
            'summary' => [
                'paid_count' => (clone $paid)->count(),
                'paid_total' => (int) (clone $paid)->sum('total'),
                'open_count' => (clone $base)->where('status', 'open')->count(),
                'void_count' => (clone $base)->where('status', 'void')->count(),
            ],
            'rows' => $rows,
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'total' => $page->total(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function orders(Request $request, Branch $branch): JsonResponse
    {
        $membership = StaffAccess::authorize($request->user(), $branch);
        $data = $this->validated($request, ['active', 'done', 'cancelled']);
        $date = $this->day($branch, $membership->role, $data['date'] ?? null);

        $query = Order::query()
            ->where('branch_id', $branch->id)
            ->whereDate('business_date', $date)
            ->when($data['status'] ?? null, fn (Builder $q, string $s) => match ($s) {
                'active' => $q->whereIn('status', ['placed', 'accepted', 'preparing', 'ready']),
                'done' => $q->whereIn('status', ['served', 'completed']),
                'cancelled' => $q->where('status', 'cancelled'),
            })
            ->when(trim((string) ($data['q'] ?? '')), function (Builder $q, string $search) {
                $like = '%'.$search.'%';
                $q->where(function (Builder $q) use ($search, $like) {
                    if (ctype_digit(ltrim($search, '#'))) {
                        $q->orWhere('number', (int) ltrim($search, '#'));
                    }
                    $q->orWhereHas('table', fn (Builder $t) => $t->where('name', 'like', $like))
                        ->orWhereHas('items', fn (Builder $i) => $i->where('name_en', 'like', $like)->orWhere('name_km', 'like', $like))
                        ->orWhere('cancel_reason', 'like', $like);
                });
            })
            ->with(['items', 'table.area', 'placedBy:id,name'])
            ->orderByDesc('id');

        $page = $query->paginate($data['per_page'] ?? 10);

        $names = User::query()
            ->whereIn('id', collect($page->items())->pluck('cancelled_by_user_id')->filter()->unique())
            ->pluck('name', 'id');

        $rows = collect($page->items())->map(fn (Order $order) => OrderPresenter::order($order, forStaff: true) + [
            'cancelled_by' => $names[$order->cancelled_by_user_id] ?? null,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
        ]);

        return response()->json(['data' => [
            'date' => $date,
            'today' => $branch->businessDate(),
            'any_day' => $this->anyDay($membership->role),
            'currency' => $branch->company->currency,
            'summary' => Order::query()
                ->where('branch_id', $branch->id)
                ->whereDate('business_date', $date)
                ->select('status', DB::raw('count(*) as n'))
                ->groupBy('status')
                ->pluck('n', 'status'),
            'rows' => $rows,
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'total' => $page->total(),
        ]])->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, array $statuses): array
    {
        return $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in($statuses)],
            'q' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
    }

    private function anyDay(StaffRole $role): bool
    {
        return in_array($role, [StaffRole::Owner, StaffRole::Manager], true);
    }

    /** The business day to show. Staff other than owners/managers: today or yesterday only. */
    private function day(Branch $branch, StaffRole $role, ?string $date): string
    {
        $today = $branch->businessDate();
        $date ??= $today;

        abort_if($date > $today, 422, 'That day has not happened yet.');

        if (! $this->anyDay($role)) {
            $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
            abort_if($date < $yesterday, 403, 'You can see today and yesterday. Ask a manager for older days.');
        }

        return $date;
    }
}
