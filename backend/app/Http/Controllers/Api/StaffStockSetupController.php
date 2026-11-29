<?php

namespace App\Http\Controllers\Api;

use App\Enums\Feature;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\Stock\IngredientEditor;
use App\Services\Stock\StockSpreadsheet;
use App\Support\FeatureGate;
use App\Support\StaffAccess;
use App\Support\StockQty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Stock setup on the staff Stock screen: stock items (with units), suppliers, the full
 * history and Excel import / export. Staff do the stock work; the owner only watches the
 * Stock dashboard and Stock movements in the back office.
 *
 * Items and suppliers are shared by every branch of the restaurant (each branch keeps its
 * own amounts). Nothing is deleted: "not in use" / "stopped buying" hides it, so history
 * stays complete.
 */
class StaffStockSetupController extends Controller
{
    /** May add and edit items and suppliers, import and export. */
    public const MANAGE = [StaffRole::Owner, StaffRole::Manager, StaffRole::Stock];

    public const HISTORY_PAGE = 30;

    public function __construct(private IngredientEditor $editor) {}

    // ---------------------------------------------------------------- items

    /** Every item (also the hidden ones) with what the edit form needs. */
    public function items(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch, self::MANAGE);
        $company = $branch->company;

        $items = Ingredient::query()->where('company_id', $company->id)->with('units')
            ->orderByDesc('is_active')->orderBy('group')->orderBy('name')->get()
            ->map(fn (Ingredient $i) => $this->editor->present($i));

        return response()->json(['data' => [
            'items' => $items->values()->all(),
            'groups' => Ingredient::query()->where('company_id', $company->id)->whereNotNull('group')->distinct()->orderBy('group')->pluck('group')->all()
                ?: ['Coffee', 'Dairy', 'Tea', 'Syrup', 'Fruit', 'Kitchen', 'Packaging', 'Cleaning'],
            'unit_suggestions' => IngredientEditor::unitSuggestions($company),
            'known_sizes' => StockQty::KNOWN,
            'suppliers' => Supplier::query()->where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])->all(),
        ]])->header('Cache-Control', 'no-store');
    }

    public function createItem(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch, self::MANAGE);
        $item = $this->editor->save($branch->company, $request->validate(IngredientEditor::rules()));

        return response()->json(['data' => $this->editor->present($item)], 201);
    }

    public function updateItem(Request $request, Branch $branch, int $ingredientId): JsonResponse
    {
        $this->authorize($request, $branch, self::MANAGE);
        $item = Ingredient::query()->where('company_id', $branch->company_id)->findOrFail($ingredientId);
        $item = $this->editor->save($branch->company, $request->validate(IngredientEditor::rules()), $item);

        return response()->json(['data' => $this->editor->present($item)]);
    }

    // ---------------------------------------------------------------- suppliers

    public function suppliers(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch, self::MANAGE);

        $rows = Supplier::query()->where('company_id', $branch->company_id)
            ->withCount('ingredients')
            ->withMax(['receipts' => fn ($q) => $q->where('branch_id', $branch->id)], 'business_date')
            ->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (Supplier $s) => $this->presentSupplier($s));

        return response()->json(['data' => $rows->values()->all()])->header('Cache-Control', 'no-store');
    }

    /** New supplier (also the quick add on the stock-in sheet: a name already there is reused). */
    public function createSupplier(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch, StaffStockController::ROLES);
        $data = $request->validate($this->supplierRules());

        $supplier = Supplier::query()->firstOrCreate(
            ['company_id' => $branch->company_id, 'name' => trim($data['name'])],
            $this->supplierFields($data) + ['is_active' => true],
        );

        return response()->json(['data' => $this->presentSupplier($supplier) + ['usual' => []]], 201);
    }

    public function updateSupplier(Request $request, Branch $branch, int $supplierId): JsonResponse
    {
        $this->authorize($request, $branch, self::MANAGE);
        $supplier = Supplier::query()->where('company_id', $branch->company_id)->findOrFail($supplierId);
        $data = $request->validate($this->supplierRules() + ['is_active' => ['boolean']]);

        $name = trim($data['name']);
        if (Supplier::query()->where('company_id', $branch->company_id)->where('name', $name)->whereKeyNot($supplier->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => "There is already a supplier called \"{$name}\"."]);
        }

        $supplier->update(['name' => $name] + $this->supplierFields($data) + ['is_active' => (bool) ($data['is_active'] ?? $supplier->is_active)]);

        return response()->json(['data' => $this->presentSupplier($supplier->fresh())]);
    }

    // ---------------------------------------------------------------- history

    /** Every stock change at this branch, newest first, filtered and paged on the server. */
    public function history(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch, StaffStockController::ROLES);

        $data = $request->validate([
            'item' => ['nullable', 'integer'],
            'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(StockMovement::TYPES))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = StockMovement::query()
            ->where('branch_id', $branch->id)
            ->when($data['item'] ?? null, fn ($q, $id) => $q->where('ingredient_id', $id))
            ->when($data['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('business_date', '>=', $d))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('business_date', '<=', $d))
            ->with(['ingredient.units', 'user', 'approvedBy', 'batch', 'order', 'supplier'])
            ->orderByDesc('id')
            ->paginate(self::HISTORY_PAGE, ['*'], 'page', (int) ($data['page'] ?? 1));

        return response()->json(['data' => [
            'types' => StockMovement::TYPES,
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'total' => $page->total(),
            'rows' => collect($page->items())->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'ingredient_id' => $m->ingredient_id,
                'ingredient' => $m->ingredient?->name,
                'type' => $m->type,
                'type_label' => $m->typeLabel(),
                'quantity' => $m->quantity,
                'quantity_text' => ($m->quantity >= 0 ? '+' : '-').($m->ingredient?->format(abs($m->quantity)) ?? ''),
                'balance_text' => $m->ingredient?->format($m->balance_after),
                'value' => $m->value,
                'batch' => $m->batch?->code,
                'order' => $m->order?->number,
                'supplier' => $m->supplier?->name,
                'user' => $m->user?->name,
                'approved_by' => $m->approvedBy?->name,
                'reason' => $m->reason,
                'at' => $m->created_at?->toIso8601String(),
            ])->values()->all(),
        ]])->header('Cache-Control', 'no-store');
    }

    // ---------------------------------------------------------------- import / export

    public const IMPORT_TYPES = ['items', 'stock_in'];

    public const EXPORT_TYPES = ['items', 'movements', 'stock_in_template'];

    /** Excel / CSV: stock items (add new, update by name) or a delivery. */
    public function import(Request $request, Branch $branch): JsonResponse
    {
        $this->authorize($request, $branch, self::MANAGE);
        $company = $branch->company;

        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', self::IMPORT_TYPES)],
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx'],
            'supplier_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);

        $file = $data['file'];
        $sheet = new StockSpreadsheet($company, [$branch->id]);
        $rows = $sheet->read($file->getRealPath(), $file->getClientOriginalName());

        if ($data['type'] === 'items') {
            [$created, $updated] = $sheet->importItems($rows);

            return response()->json(['data' => ['message' => "{$created} new, {$updated} updated."]]);
        }

        $supplier = filled($data['supplier_id'] ?? null) ? Supplier::query()->where('company_id', $company->id)->findOrFail($data['supplier_id']) : null;
        $receipt = $sheet->importStockIn($branch, $rows, $request->user(), $supplier, $data['reference'] ?? null);

        return response()->json(['data' => ['message' => $receipt->batches()->count().' items added to stock.']]);
    }

    public function export(Request $request, Branch $branch): BinaryFileResponse
    {
        $this->authorize($request, $branch, self::MANAGE);

        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', self::EXPORT_TYPES)],
            'format' => ['required', 'in:xlsx,csv'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to'])->toDateString() : $branch->businessDate();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->toDateString() : Carbon::parse($to)->subDays(29)->toDateString();

        return (new StockSpreadsheet($branch->company, [$branch->id]))->download($data['type'], $data['format'], $from, $to);
    }

    // ---------------------------------------------------------------- helpers

    /** @param  array<int, StaffRole>  $roles */
    private function authorize(Request $request, Branch $branch, array $roles): void
    {
        StaffAccess::authorize($request->user(), $branch, $roles);
        FeatureGate::authorize($branch->company, Feature::Inventory);
    }

    /** @return array<string, mixed> */
    private function supplierRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'telegram' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string|null> */
    private function supplierFields(array $data): array
    {
        return collect(['contact_name', 'phone', 'telegram', 'note'])
            ->mapWithKeys(fn ($k) => [$k => filled($data[$k] ?? null) ? trim($data[$k]) : null])
            ->all();
    }

    /** @return array<string, mixed> */
    private function presentSupplier(Supplier $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'contact_name' => $s->contact_name,
            'phone' => $s->phone,
            'telegram' => $s->telegram,
            'note' => $s->note,
            'is_active' => (bool) $s->is_active,
            'items_count' => (int) ($s->ingredients_count ?? 0),
            'last_delivery' => $s->receipts_max_business_date ? Carbon::parse($s->receipts_max_business_date)->toDateString() : null,
        ];
    }
}
