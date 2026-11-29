<?php

namespace App\Http\Controllers\Api;

use App\Enums\Feature;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockBatch;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Services\Stock\StockAlerts;
use App\Services\Stock\StockService;
use App\Support\FeatureGate;
use App\Support\StaffAccess;
use App\Support\StockQty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The staff Stock screen: stock list with alerts, stock in (delivery), waste and counts.
 * Owners, managers, stock keepers, cashiers and kitchen may use it, without a PIN (who may
 * do what will come from owner-set permissions later). Items, suppliers, the full history
 * and import / export are in StaffStockSetupController.
 */
class StaffStockController extends Controller
{
    public const ROLES = [StaffRole::Owner, StaffRole::Manager, StaffRole::Stock, StaffRole::Cashier, StaffRole::Kitchen];

    public const WASTE_REASONS = ['Expired', 'Spoiled / bad quality', 'Spilled or broken', 'Wrong order made', 'Staff meal / drink', 'Other'];

    public function __construct(private StockService $stock, private StockAlerts $alerts) {}

    /** Everything the screen needs in one call (polled every 30 s). */
    public function index(Request $request, Branch $branch): JsonResponse
    {
        $membership = $this->authorize($request, $branch);

        $levels = StockLevel::query()->where('branch_id', $branch->id)->get()->keyBy('ingredient_id');
        $batches = StockBatch::query()->where('branch_id', $branch->id)->useFirst()->get()->groupBy('ingredient_id');

        $ingredients = Ingredient::query()
            ->where('company_id', $branch->company_id)
            ->where('is_active', true)
            ->with('units')
            ->orderBy('group')->orderBy('sort_order')->orderBy('name')
            ->get()
            ->map(fn (Ingredient $i) => $this->presentIngredient($i, $levels->get($i->id), $batches->get($i->id, collect())));

        $suppliers = Supplier::query()->where('company_id', $branch->company_id)->where('is_active', true)->orderBy('name')->get();
        $alerts = $this->alerts->forBranch($branch);

        return response()->json(['data' => [
            'currency' => $branch->company->currency,
            'today' => $branch->businessDate(),
            // Items, suppliers, import / export (the Items and Suppliers tabs).
            'can_manage' => in_array($membership->role, StaffStockSetupController::MANAGE, true),
            'waste_reasons' => self::WASTE_REASONS,
            'ingredients' => $ingredients->values()->all(),
            'suppliers' => $suppliers->map(fn (Supplier $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'phone' => $s->phone,
                'usual' => $this->usual($branch, $s),
            ])->values()->all(),
            'alerts' => $alerts->all(),
            'alert_counts' => $this->alerts->counts($alerts),
            'printing' => $branch->company->hasFeature(Feature::Printing),
        ]])->header('Cache-Control', 'no-store');
    }

    /** Stock in: one delivery with any number of lines. */
    public function receive(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch);

        $data = $request->validate([
            'supplier_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.ingredient_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.cost' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.expires_on' => ['nullable', 'date'],
        ]);

        $supplier = isset($data['supplier_id'])
            ? Supplier::query()->where('company_id', $branch->company_id)->findOrFail($data['supplier_id'])
            : null;

        $receipt = $this->stock->receive($branch, $data['lines'], $request->user(), $supplier, $data['reference'] ?? null, $data['note'] ?? null, $data['idempotency_key']);

        return response()->json(['data' => $this->presentReceipt($receipt)], 201);
    }

    public function waste(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch);

        $data = $request->validate([
            'ingredient_id' => ['required', 'integer'],
            'quantity' => ['required'],
            'unit_id' => ['nullable', 'integer'],
            'batch_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $ingredient = $this->ingredient($branch, $data['ingredient_id']);
        $quantity = StockQty::toMilli($data['quantity'], $ingredient->factorFor($data['unit_id'] ?? null));
        $this->stock->waste($branch, $ingredient, $quantity, $data['reason'], $request->user(), null, $data['batch_id'] ?? null);

        return response()->json(['data' => ['ok' => true]], 201);
    }

    /**
     * A count. Total as parts in any units ("2 box + 3 bottle + 120 ml"), or per batch.
     */
    public function count(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch);

        $data = $request->validate([
            'ingredient_id' => ['required', 'integer'],
            'parts' => ['array', 'max:6'],
            'parts.*.quantity' => ['nullable'],
            'parts.*.unit_id' => ['nullable', 'integer'],
            'batches' => ['array', 'max:50'],
            'batches.*.id' => ['required', 'integer'],
            'batches.*.quantity' => ['required'],
            'batches.*.unit_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $ingredient = $this->ingredient($branch, $data['ingredient_id']);
        $batches = collect($data['batches'] ?? [])->mapWithKeys(fn ($b) => [(int) $b['id'] => StockQty::toMilli($b['quantity'], $ingredient->factorFor($b['unit_id'] ?? null), 'batches')])->all();
        $parts = collect($data['parts'] ?? [])->filter(fn ($p) => ($p['quantity'] ?? '') !== '' && $p['quantity'] !== null);
        $counted = $batches === [] ? $parts->sum(fn ($p) => StockQty::toMilli($p['quantity'], $ingredient->factorFor($p['unit_id'] ?? null), 'parts')) : null;

        if ($batches === [] && $parts->isEmpty()) {
            throw ValidationException::withMessages(['parts' => 'Please type how much you counted (0 if none).']);
        }

        // Same as the system: only note that it was counted.
        $level = StockLevel::query()->where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->value('quantity') ?? 0;
        $changes = $batches !== []
            ? StockBatch::query()->whereIn('id', array_keys($batches))->get()->contains(fn ($b) => $b->quantity_left !== $batches[$b->id])
            : $counted !== $level;
        $difference = $changes ? $this->stock->count($branch, $ingredient, $counted, $batches, $request->user(), null, $data['reason'] ?? null) : 0;

        if (! $changes) {
            StockLevel::query()->where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->update(['last_counted_at' => now()]);
        }

        return response()->json(['data' => [
            'difference' => $difference,
            'difference_text' => ($difference > 0 ? '+' : ($difference < 0 ? '-' : '')).$ingredient->format(abs($difference)),
        ]]);
    }

    /** Recent changes of one item at this branch. */
    public function movements(Request $request, Branch $branch, int $ingredientId): JsonResponse
    {
        $this->authorize($request, $branch);
        $ingredient = $this->ingredient($branch, $ingredientId);

        $rows = StockMovement::query()
            ->where('branch_id', $branch->id)
            ->where('ingredient_id', $ingredient->id)
            ->with(['user', 'approvedBy', 'batch', 'order', 'supplier'])
            ->latest('id')
            ->limit(60)
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'type' => $m->type,
                'type_label' => $m->typeLabel(),
                'quantity' => $m->quantity,
                'quantity_text' => ($m->quantity >= 0 ? '+' : '-').$ingredient->format(abs($m->quantity)),
                'balance_text' => $ingredient->format($m->balance_after),
                'value' => $m->value,
                'batch' => $m->batch?->code,
                'order' => $m->order?->number,
                'supplier' => $m->supplier?->name,
                'user' => $m->user?->name,
                'approved_by' => $m->approvedBy?->name,
                'reason' => $m->reason,
                'at' => $m->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows->values()->all()])->header('Cache-Control', 'no-store');
    }

    /**
     * Add a unit to an item from the stock sheets ("1 gallon holds 3785 ml", "1 sack holds
     * 20 bag"). Existing units never change, so past numbers stay right.
     */
    public function addUnit(Request $request, Branch $branch, int $ingredientId): JsonResponse
    {
        $this->authorize($request, $branch);
        $ingredient = $this->ingredient($branch, $ingredientId);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:20'],
            'size' => ['required', 'numeric', 'gt:0'],
            'size_unit' => ['nullable', 'string', 'max:20'],
            'is_purchase' => ['boolean'],
        ]);

        $name = trim($data['name']);
        $taken = collect([$ingredient->base_unit])->concat($ingredient->units->pluck('name'))
            ->contains(fn ($n) => mb_strtolower($n) === mb_strtolower($name));
        if ($taken) {
            throw ValidationException::withMessages(['name' => "{$ingredient->name} already has the unit \"{$name}\"."]);
        }

        $ingredient->units()->create([
            'company_id' => $ingredient->company_id,
            'name' => $name,
            'size' => (string) $data['size'],
            'size_unit' => filled($data['size_unit'] ?? null) && $data['size_unit'] !== $ingredient->base_unit ? $data['size_unit'] : null,
            'is_purchase' => (bool) ($data['is_purchase'] ?? false),
            'sort_order' => (int) $ingredient->units->max('sort_order') + 1,
        ]);

        \App\Services\AuditLogger::record('stock.unit_added', $ingredient, [
            'unit' => $name, 'size' => (string) $data['size'], 'of' => $data['size_unit'] ?? $ingredient->base_unit,
        ]);

        $ingredient->load('units');
        $unit = $ingredient->units->first(fn ($u) => $u->name === $name);

        return response()->json(['data' => ['unit_id' => $unit?->id, 'units' => $ingredient->unitOptions()]], 201);
    }

    /** "Use by" labels for a delivery (80 mm printer). */
    public function labels(Request $request, StockReceipt $receipt): JsonResponse
    {
        $this->authorize($request, $receipt->branch);

        return response()->json(['data' => $this->presentReceipt($receipt)]);
    }

    // ---------------------------------------------------------------- helpers

    private function authorize(Request $request, Branch $branch)
    {
        $membership = StaffAccess::authorize($request->user(), $branch, self::ROLES);
        FeatureGate::authorize($branch->company, Feature::Inventory);

        return $membership;
    }

    private function ingredient(Branch $branch, int $id): Ingredient
    {
        return Ingredient::query()->where('company_id', $branch->company_id)->with('units')->findOrFail($id);
    }

    /** The supplier's last delivery to this branch, to repeat with one tap. @return array<int, array<string, mixed>> */
    private function usual(Branch $branch, Supplier $supplier): array
    {
        $receipt = StockReceipt::query()->where('branch_id', $branch->id)->where('supplier_id', $supplier->id)->latest('id')->with('batches.ingredient.units')->first();

        if (! $receipt) {
            // No delivery yet: the items that name this supplier as theirs.
            return $supplier->ingredients()->where('is_active', true)->with('units')->get()->map(fn (Ingredient $i) => [
                'ingredient_id' => $i->id,
                'unit_id' => $i->units->firstWhere('is_purchase', true)?->id,
                'quantity' => '',
                'cost' => null,
            ])->values()->all();
        }

        return $receipt->batches->map(function (StockBatch $b) {
            [$unitId, $factor] = $b->ingredient?->wholeUnitFor($b->quantity_in) ?? [null, StockQty::ONE];

            return [
                'ingredient_id' => $b->ingredient_id,
                'unit_id' => $unitId,
                'quantity' => StockQty::decimal($b->quantity_in, $factor),
                'cost' => $b->cost,
            ];
        })->values()->all();
    }

    /** @param  Collection<int, StockBatch>  $batches */
    private function presentIngredient(Ingredient $i, ?StockLevel $level, Collection $batches): array
    {
        $quantity = $level?->quantity ?? 0;
        $min = $level?->min_level ?? $i->min_level;
        $first = $batches->first();

        return [
            'id' => $i->id,
            'name' => $i->name,
            'name_km' => $i->name_km,
            'group' => $i->group,
            'base_unit' => $i->base_unit,
            'units' => $i->unitOptions(),
            'quantity' => $quantity,
            'quantity_text' => $i->format($quantity),
            'min_level' => $min,
            'min_text' => $min ? $i->format($min) : null,
            'status' => match (true) {
                $quantity <= 0 => 'out',
                $min > 0 && $quantity < $min => 'low',
                $min > 0 && $quantity < 2 * $min => 'watch',
                default => 'ok',
            },
            'value' => $level?->value ?? 0,
            'track_expiry' => $i->track_expiry,
            'shelf_life_days' => $i->shelf_life_days,
            'default_supplier_id' => $i->default_supplier_id,
            'last_counted_at' => $level?->last_counted_at?->toIso8601String(),
            'use_first' => $first && $batches->count() > 1 || ($first && $first->expires_on) ? [
                'code' => $first->code,
                'received_on' => $first->received_on->toDateString(),
                'expires_on' => $first->expires_on?->toDateString(),
            ] : null,
            'batches' => $batches->map(fn (StockBatch $b) => [
                'id' => $b->id,
                'code' => $b->code,
                'received_on' => $b->received_on->toDateString(),
                'expires_on' => $b->expires_on?->toDateString(),
                'quantity_left' => $b->quantity_left,
                'text' => $i->format($b->quantity_left),
            ])->values()->all(),
        ];
    }

    private function presentReceipt(StockReceipt $receipt): array
    {
        $receipt->loadMissing(['batches.ingredient.units', 'supplier', 'user', 'branch.company']);

        return [
            'id' => $receipt->id,
            'reference' => $receipt->reference,
            'supplier' => $receipt->supplier?->name,
            'by' => $receipt->user?->name,
            'total_cost' => $receipt->total_cost,
            'currency' => $receipt->currency,
            'business_date' => $receipt->business_date->toDateString(),
            'company' => $receipt->branch->company->name,
            'branch' => $receipt->branch->name,
            'batches' => $receipt->batches->map(fn (StockBatch $b) => [
                'id' => $b->id,
                'code' => $b->code,
                'ingredient' => $b->ingredient?->name,
                'ingredient_km' => $b->ingredient?->name_km,
                'quantity_text' => $b->ingredient?->format($b->quantity_in),
                'received_on' => $b->received_on->toDateString(),
                'expires_on' => $b->expires_on?->toDateString(),
            ])->values()->all(),
        ];
    }
}
