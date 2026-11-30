<?php

namespace App\Http\Controllers\Office;

use App\Enums\Feature;
use App\Enums\InvoiceStatus;
use App\Filament\Shared\PlanChangeForm;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\Plan;
use App\Models\PlanInvoice;
use App\Models\PlatformSetting;
use App\Models\StockMovement;
use App\Services\Stock\StockAlerts;
use App\Services\Stock\StockReport;
use App\Services\Stock\StockSpreadsheet;
use App\Services\Subscriptions\PlanQuote;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use App\Support\Money;
use App\Support\Terms;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Stock for the owner (view only: staff do the stock work on /staff/stock) and "Your plan"
 * (owner: plan, invoices, "I have paid", change plan). The plan page works even when the
 * back office is read-only, so a late restaurant can always pay.
 */
class StockPlanController extends OfficeController
{
    // ------------------------------------------------------------------ stock dashboard

    /** @return array{0: int, 1: array<int,int>|null, 2: string} days, branch ids (null = all), today */
    private function stockFilters(Request $request): array
    {
        $days = (int) $request->query('days', 7);
        $days = in_array($days, [7, 14, 30, 90], true) ? $days : 7;
        $picked = $request->integer('branch');
        $mine = BranchScope::ids();
        $ids = $picked && ($mine === null || in_array($picked, $mine, true)) ? [$picked] : $mine;

        $branch = Branch::query()->with('company')->where('company_id', $this->company()->id)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('sort_order')->first();

        return [$days, $ids, $branch?->businessDate() ?? Carbon::now()->toDateString()];
    }

    public function stock(Request $request): JsonResponse
    {
        if (! FeatureGate::allows(Feature::Inventory)) {
            return $this->ok(['locked' => true, 'hint' => FeatureGate::hint(Feature::Inventory)]);
        }

        [$days, $ids, $to] = $this->stockFilters($request);
        $companyId = $this->company()->id;
        $report = new StockReport($companyId, $ids);
        $alertIds = $ids ?? Branch::query()->where('company_id', $companyId)->pluck('id')->all();
        $service = app(StockAlerts::class);
        $alerts = $service->forBranches($alertIds);

        return $this->ok([
            'locked' => false,
            'days' => $days,
            'summary' => $report->summary($to, $days),
            'daily' => $report->daily($to, $days),
            'top' => $report->topUsed($to, $days, 10),
            'alerts' => $alerts->values()->all(),
            'alert_counts' => $service->counts($alerts),
            'many_branches' => count($alertIds) > 1,
        ]);
    }

    public function stockExport(Request $request): BinaryFileResponse
    {
        FeatureGate::authorize($this->company(), Feature::Inventory);
        $data = $request->validate([
            'type' => ['required', 'in:items,recipes,movements'],
            'format' => ['nullable', 'in:xlsx,csv'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return (new StockSpreadsheet($this->company(), BranchScope::ids()))->download(
            $data['type'],
            $data['format'] ?? 'xlsx',
            isset($data['from']) ? Carbon::parse($data['from'])->toDateString() : Carbon::now()->subDays(29)->toDateString(),
            isset($data['to']) ? Carbon::parse($data['to'])->toDateString() : Carbon::now()->toDateString(),
        );
    }

    /** Every change to stock, read-only: sales, stock in, waste, counts, cancelled orders. */
    public function movements(Request $request): JsonResponse
    {
        $company = $this->company();
        $types = array_values(array_filter((array) $request->query('type', []), fn ($t) => isset(StockMovement::TYPES[$t])));

        $query = BranchScope::apply(StockMovement::query()->where('company_id', $company->id))
            ->with(['ingredient.units', 'branch', 'user', 'approvedBy', 'batch', 'order', 'supplier'])
            ->when($types, fn (Builder $q) => $q->whereIn('type', $types))
            ->when($request->integer('ingredient'), fn (Builder $q, int $id) => $q->where('ingredient_id', $id))
            ->when($request->integer('branch'), fn (Builder $q, int $id) => $q->where('branch_id', $id))
            ->when($request->query('from'), fn (Builder $q, string $d) => $q->whereDate('business_date', '>=', $d))
            ->when($request->query('until'), fn (Builder $q, string $d) => $q->whereDate('business_date', '<=', $d))
            ->when(trim((string) $request->query('search')), fn (Builder $q, string $s) => $q->whereHas('ingredient', fn (Builder $i) => $i->where('name', 'like', "%{$s}%")))
            ->orderByDesc('id');

        return $this->ok($this->paged($query->paginate($this->perPage($request, 20)), fn (StockMovement $m) => [
            'id' => $m->id,
            'at' => $this->iso($m->created_at),
            'type' => $m->type,
            'type_label' => $m->typeLabel(),
            'ingredient' => $m->ingredient?->name,
            'quantity' => (int) $m->quantity,
            'quantity_text' => ($m->quantity >= 0 ? '+' : '-').$m->ingredient?->format(abs((int) $m->quantity)),
            'balance_text' => $m->ingredient?->format((int) $m->balance_after),
            'value' => (int) $m->value,
            'branch' => $m->branch?->name,
            'details' => collect([
                $m->order ? 'Order #'.$m->order->number : null,
                $m->batch?->code,
                $m->supplier?->name,
                $m->order ? null : $m->reason,
                $m->user?->name,
                $m->approvedBy ? 'approved by '.$m->approvedBy->name : null,
            ])->filter()->implode(' · '),
        ]) + [
            'types' => StockMovement::TYPES,
            'ingredients' => Ingredient::query()->where('company_id', $company->id)->orderBy('name')->get(['id', 'name'])->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->all(),
            'locked' => ! FeatureGate::allows(Feature::Inventory),
        ]);
    }

    // ------------------------------------------------------------------ your plan (owner)

    public function plan(): JsonResponse
    {
        $this->ownerOnly();
        $company = $this->company();
        $sub = $company->subscription()->with('plan', 'scheduledPlan')->first();
        $pending = $company->planInvoices()->pending()->with('plan')->orderBy('due_at')->get();
        $history = $company->planInvoices()->where('status', '!=', InvoiceStatus::Pending->value)->with('plan')->latest('id')->limit(12)->get();
        $settings = PlatformSetting::allValues();

        $invoice = fn (PlanInvoice $i) => [
            'id' => $i->id,
            'number' => $i->number(),
            'amount' => $i->amount(),
            'kind' => $i->kindLabel(),
            'plan' => $i->plan?->name,
            'interval' => $i->interval,
            'description' => $i->description,
            'status' => $i->status->value,
            'status_label' => $i->status->getLabel(),
            'due_at' => $i->due_at?->toDateString(),
            'period_starts_at' => $i->period_starts_at?->toDateString(),
            'period_ends_at' => $i->period_ends_at?->toDateString(),
            'proof_sent_at' => $this->iso($i->proof_sent_at),
            'paid_at' => $i->paid_at?->toDateString(),
            'void_reason' => $i->void_reason,
        ];

        return $this->ok([
            'subscription' => $sub ? [
                'plan' => $sub->plan?->name,
                'plan_id' => $sub->plan_id,
                'interval' => $sub->interval,
                'price' => $sub->plan?->isPerOrder() ? $sub->plan->priceLabel('monthly') : $sub->price(),
                'is_trial' => $sub->isTrial(),
                'ends_at' => $sub->ends_at?->toDateString(),
                'scheduled_plan' => $sub->scheduledPlan?->name,
            ] : null,
            'pending' => $pending->map($invoice)->values()->all(),
            'history' => $history->map($invoice)->values()->all(),
            'payment' => [
                'qr_url' => Uploads::url($settings['payment_qr_path']),
                'account_name' => $settings['payment_account_name'],
                'account_number' => $settings['payment_account_number'],
                'note' => $settings['payment_note'],
                'support_phone' => $settings['support_phone'],
                'support_telegram' => $settings['support_telegram'],
            ],
            'plans' => Plan::query()->where('is_active', true)->whereNull('price_per_order_cents')->orderBy('sort_order')->get()->map(fn (Plan $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'monthly' => $p->priceLabel('monthly'),
                'yearly' => $p->priceLabel('yearly'),
            ])->values()->all(),
            'terms_url' => Terms::url(),
            'terms_version' => Terms::version(),
        ]);
    }

    /** What happens if the owner picks this plan: kind, amount, and the terms to agree to. */
    public function quote(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $this->ownerOnly();
        $plan = Plan::query()->where('is_active', true)->whereNull('price_per_order_cents')->findOrFail($request->integer('plan_id'));
        $quote = $subscriptions->quote($this->company(), $plan, $request->query('interval') === 'yearly' ? 'yearly' : 'monthly');

        return $this->ok([
            'kind' => $quote->kind,
            'summary' => $quote->summary(),
            'amount' => $quote->amount,
            'currency' => $quote->currency,
            'reminders' => $quote->kind === PlanQuote::NONE ? [] : PlanChangeForm::reminderLines($quote),
            'needs_terms' => $quote->kind !== PlanQuote::NONE,
        ]);
    }

    public function changePlan(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $this->ownerOnly();
        $company = $this->company();
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'interval' => ['required', 'in:monthly,yearly'],
            'accept_terms' => ['nullable', 'boolean'],
        ]);

        $plan = Plan::query()->where('is_active', true)->whereNull('price_per_order_cents')->findOrFail($data['plan_id']);
        $quote = $subscriptions->quote($company, $plan, $data['interval']);

        if ($quote->kind !== PlanQuote::NONE) {
            if (! $request->boolean('accept_terms')) {
                throw ValidationException::withMessages(['accept_terms' => 'Please read and tick the Terms to continue.']);
            }
            Terms::record($company, $this->user(), Terms::PLAN_CHANGE, ($quote->from?->name ?? '—').' → '.$plan->name." ({$data['interval']}), "
                .($quote->kind === PlanQuote::UPGRADE ? Money::format($quote->amount, $quote->currency).' now' : $quote->kind));
        }

        $invoice = $subscriptions->change($company, $plan, $data['interval'], $this->user());

        return $this->ok(['message' => match ($quote->kind) {
            PlanQuote::NONE => 'That is already your plan.',
            PlanQuote::DOWNGRADE => "You move to {$plan->name} on {$quote->startsAt?->format('j M Y')}.",
            PlanQuote::UPGRADE => $invoice?->status === InvoiceStatus::Pending
                ? "Please pay {$invoice->amount()}. {$plan->name} starts as soon as we confirm it."
                : "You are now on {$plan->name}.",
            default => "You are now on {$plan->name}.",
        }]);
    }

    /** "I have paid": the screenshot of the transfer. */
    public function sendProof(Request $request, SubscriptionService $subscriptions): JsonResponse
    {
        $this->ownerOnly();
        $data = $request->validate([
            'invoice_id' => ['required', 'integer'],
            'proof' => ['required', 'image', 'max:4096'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['proof.required' => 'Add the screenshot of your transfer.']);

        $invoice = $this->company()->planInvoices()->pending()->findOrFail($data['invoice_id']);
        // Payment proof is money evidence: kept even when a new screenshot is sent.
        $path = Uploads::store($request->file('proof'), 'payment-proofs', 'proof');
        $subscriptions->sendProof($invoice, $path, $data['note'] ?? null, $this->user());

        return $this->ok(['message' => 'Thank you! We will confirm your payment soon.']);
    }

    public function cancelDowngrade(SubscriptionService $subscriptions): JsonResponse
    {
        $this->ownerOnly();
        $subscriptions->cancelScheduledDowngrade($this->company(), $this->user());

        return $this->ok(['message' => 'Downgrade cancelled. Your plan stays the same.']);
    }
}
