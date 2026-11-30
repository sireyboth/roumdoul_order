<?php

namespace App\Http\Controllers\Office;

use App\Enums\Feature;
use App\Models\Branch;
use App\Models\DailyItemSale;
use App\Models\Order;
use App\Models\TableSession;
use App\Services\Reports\SalesReport;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use App\Support\MenuAccess;
use App\Support\MenuLanguages;
use App\Support\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/** What every back-office page needs first (who, which plan features, which branches), and the "Today" dashboard. */
class ContextController extends OfficeController
{
    public function show(): JsonResponse
    {
        $company = $this->company();
        $user = $this->user();
        $owner = $this->isOwner();
        $branches = BranchScope::branches(Branch::query())->orderBy('sort_order')->get(['id', 'name', 'code', 'is_active']);
        $allBranches = Branch::query()->where('company_id', $company->id)->count();
        $late = $company->overdueInvoice();
        $due = $late ? null : $company->planInvoices()->pending()->where('kind', '!=', 'upgrade')->orderBy('due_at')->first();

        return $this->ok([
            'company' => [
                'slug' => $company->slug,
                'name' => $company->name,
                'logo_url' => Uploads::url($company->logo_path),
                'currency' => $company->currency,
                'khr_per_usd' => (int) $company->khr_per_usd,
                'timezone' => $company->timezone ?? 'Asia/Phnom_Penh',
                'status' => $company->status->value,
                'trial_ends_at' => $this->iso($company->trial_ends_at),
                'trial_days_left' => $company->status->value === 'trial' && $company->trial_ends_at ? max(0, (int) now()->diffInDays($company->trial_ends_at, false)) : null,
                'languages' => MenuLanguages::of($company),
            ],
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone],
            'role' => $user->roleIn($company)?->value,
            'is_owner' => $owner,
            // Branches I may see; `all` = how many the restaurant has (company-wide choices show from 2).
            'branches' => $branches->map(fn (Branch $b) => ['id' => $b->id, 'name' => $b->name, 'code' => $b->code, 'is_active' => $b->is_active])->values()->all(),
            'branch_count' => $allBranches,
            // Branches whose own menu rows I may change (owner: all).
            'menu_branches' => collect(MenuAccess::branchOptions())->map(fn ($name, $id) => ['id' => (int) $id, 'name' => $name])->values()->all(),
            'features' => collect(Feature::cases())->filter(fn (Feature $f) => $f->isBuilt())->mapWithKeys(fn (Feature $f) => [$f->value => [
                'allowed' => $company->hasFeature($f),
                'hint' => $company->hasFeature($f) ? null : FeatureGate::hint($f),
            ]])->all(),
            'limits' => [
                'branches' => $company->hasReachedLimit('branches'),
                'tables' => $company->hasReachedLimit('tables'),
                'staff' => $company->hasReachedLimit('staff'),
            ],
            'can' => [
                'compare_branches' => count($branches) > 1,
                'create_menu' => $owner || MenuAccess::branchOptions() !== [],
            ],
            'read_only' => $company->isReadOnly(),
            // Plan payment due soon or late: a banner on every page.
            'billing' => ($late || $due) ? [
                'late' => (bool) $late,
                'amount' => ($late ?? $due)->amount(),
                'due_at' => ($late ?? $due)->due_at->toDateString(),
                'proof_sent' => (bool) ($late ?? $due)->proof_sent_at,
            ] : null,
            'pending_invoices' => $owner ? $company->planInvoices()->pending()->count() : 0,
            'staff_url' => config('tok.frontend_url').'/staff',
        ]);
    }

    /** "Today": greeting data, setup checklist, sales numbers, 14-day chart, payment methods, best sellers. */
    public function dashboard(): JsonResponse
    {
        $company = $this->company();
        $ids = BranchScope::ids();
        $report = new SalesReport($company, $ids);
        $today = $report->today();
        $week = $report->days(Carbon::parse($today)->subDays(6)->toDateString(), $today);
        $fortnight = $report->days(Carbon::parse($today)->subDays(13)->toDateString(), $today);
        $before = $report->total(Carbon::parse($today)->subDays(13)->toDateString(), Carbon::parse($today)->subDays(7)->toDateString());
        $now = $week[$today];
        $weekNet = (int) $week->sum('net');

        // Live, not from the report copy: tables with an open visit and what they have ordered so far.
        $open = BranchScope::apply(TableSession::query()->where('company_id', $company->id))->where('status', '!=', 'closed')->pluck('id');
        $unpaid = (int) Order::query()->whereIn('table_session_id', $open)->where('status', '!=', 'cancelled')->sum('subtotal');
        $weekTotal = $report->total(Carbon::parse($today)->subDays(6)->toDateString(), $today);

        $best = BranchScope::apply(DailyItemSale::query())
            ->where('company_id', $company->id)
            ->whereDate('business_date', '>=', Carbon::parse($today)->subDays(6)->toDateString())
            ->whereDate('business_date', '<=', $today)
            ->selectRaw('menu_item_id, name_en, MAX(name_km) as name_km, SUM(quantity) as quantity, SUM(amount) as amount')
            ->groupBy('menu_item_id', 'name_en')
            ->orderByDesc('quantity')
            ->limit(10)
            ->get();

        return $this->ok([
            'today' => $today,
            'now' => Carbon::now($company->timezone ?? 'Asia/Phnom_Penh')->format('Y-m-d H:i'),
            'setup' => $this->setupSteps(),
            'stats' => [
                'today_net' => $now['net'],
                'today_bills' => $now['bills_count'],
                'week_net' => $weekNet,
                'week_bills' => (int) $week->sum('bills_count'),
                'week_change' => $before['net'] > 0 ? (int) round(($weekNet - $before['net']) * 100 / $before['net']) : null,
                'open_tables' => $open->count(),
                'unpaid' => $unpaid,
                'today_cash' => $now['cash'],
                'today_khqr' => $now['khqr'],
                'today_card' => $now['card'],
                'today_refunds' => $now['refunds'],
                'week_spark' => $week->pluck('net')->values()->all(),
            ],
            'chart' => $fortnight->map(fn ($d, $date) => ['date' => $date, 'net' => $d['net'], 'bills' => $d['bills_count']])->values()->all(),
            'methods' => collect(['cash' => 'Cash', 'khqr' => 'KHQR', 'card' => 'Card', 'other' => 'Other'])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'amount' => $weekTotal[$key]])->values()->all(),
            'best' => $best->map(fn ($row) => [
                'name' => $row->name_en,
                'name_km' => $row->name_km,
                'quantity' => (int) $row->quantity,
                'amount' => (int) $row->amount,
            ])->values()->all(),
        ]);
    }

    /** The six setup steps in order; `page` is the back-office page that does it. */
    private function setupSteps(): array
    {
        $company = $this->company();
        $owner = $this->isOwner();
        $hasAddress = $company->branches()->where('is_active', true)->whereNotNull('address')->where('address', '!=', '')->exists();

        return [
            ['key' => 'details', 'name' => 'Restaurant details', 'hint' => 'Logo, cover photo and the KHQR code printed on bills.', 'done' => filled($company->logo_path), 'page' => $owner ? 'settings' : null, 'go' => 'Open settings'],
            ['key' => 'branch', 'name' => 'Branch', 'hint' => 'Address, phone, and when the business day ends.', 'done' => $hasAddress, 'page' => 'branches', 'go' => 'Open branches'],
            ['key' => 'menu', 'name' => 'Menu', 'hint' => 'Categories first, then items with prices and photos.', 'done' => $company->menuItems()->where('is_active', true)->exists(), 'page' => 'menu-items', 'go' => 'Add menu items'],
            ['key' => 'tables', 'name' => 'Tables & QR codes', 'hint' => 'Add your tables, then print a QR code for each one.', 'done' => $company->diningTables()->where('is_counter', false)->where('is_active', true)->exists(), 'page' => 'tables', 'go' => 'Add tables'],
            ['key' => 'staff', 'name' => 'Staff logins', 'hint' => 'Kitchen, waiter and cashier accounts for the staff screens.', 'done' => $company->memberships()->count() > 1, 'page' => 'staff', 'go' => 'Add staff'],
            ['key' => 'order', 'name' => 'First order', 'hint' => 'Scan a table QR code with your phone and send a test order.', 'done' => $company->orders()->exists(), 'page' => 'tables', 'go' => 'Find a QR code'],
        ];
    }
}
