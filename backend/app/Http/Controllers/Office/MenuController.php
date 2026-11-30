<?php

namespace App\Http\Controllers\Office;

use App\Enums\Feature;
use App\Enums\Station;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Category;
use App\Models\ComboChoice;
use App\Models\ComboStep;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\RecipeLine;
use App\Services\MenuSync;
use App\Services\Stock\StockService;
use App\Services\Stock\StockSpreadsheet;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use App\Support\MenuAccess;
use App\Support\MenuLanguages;
use App\Support\StockQty;
use App\Support\TenantScope;
use App\Support\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Menu: categories, menu items (single or set, options, "Goes well with", recipe, "Sold at"),
 * option groups with choices. Who may change what: App\Support\MenuAccess (owner: everything;
 * a manager: their own branches' rows, company rows read only).
 */
class MenuController extends OfficeController
{
    // ------------------------------------------------------------------ shared

    /** Multipart saves send the fields as one JSON `payload` next to the picture. */
    private function unpack(Request $request): void
    {
        if (is_string($request->input('payload'))) {
            $request->merge(json_decode($request->input('payload'), true) ?: []);
        }
    }

    /**
     * Rows an item of this owner may use (category, option groups, "Goes well with"): a company
     * item only company rows, a branch item the company's plus its own branch's.
     */
    public static function sameOwner(Builder $query, mixed $branchId): Builder
    {
        $query = TenantScope::apply($query);

        return filled($branchId) ? $query->forBranch((int) $branchId) : $query->whereNull($query->getModel()->qualifyColumn('branch_id'));
    }

    private function find(string $class, int $id): Model
    {
        return MenuAccess::visible(TenantScope::apply($class::query()))->findOrFail($id);
    }

    private function changeable(Model $record): void
    {
        abort_unless(MenuAccess::canChange($record), 403, $record->branch_id === null
            ? 'Company menu rows are changed by the owner.'
            : 'This belongs to a branch you do not manage.');
    }

    private function canCreate(): void
    {
        abort_unless($this->isOwner() || MenuAccess::branchOptions() !== [], 403, 'You have no branch to add menu rows to.');
    }

    /** "Belongs to" on create: the owner may leave it empty (company), a manager always gets one of their branches. */
    private function ownerBranch(Request $request): ?int
    {
        return MenuAccess::ownerBranchFor($request->input('branch_id'));
    }

    private function label(Model $record): string
    {
        $main = $record->nameIn(MenuLanguages::of($this->company())[0]);
        $english = $record->nameIn('en');

        return $main === $english ? $main : "{$english} · {$main}";
    }

    /** @param array<int, int> $ids */
    private function reorder(string $class, array $ids): void
    {
        DB::transaction(function () use ($class, $ids) {
            foreach (array_values($ids) as $i => $id) {
                $row = TenantScope::apply($class::query())->find($id);
                if ($row && (int) $row->sort_order !== $i + 1) {
                    $row->sort_order = $i + 1;
                    $row->save();
                }
            }
        });
    }

    private function hasBranches(): bool
    {
        return Branch::query()->where('company_id', $this->company()->id)->count() > 1;
    }

    /** Names of rows inside a list (choices, set steps): every language kept, the main one required. */
    private function listNameRules(string $field, int $max = 80): array
    {
        $rules = [$field => ['required', 'array']];
        foreach (array_keys(MenuLanguages::SUPPORTED) as $code) {
            $rules["{$field}.{$code}"] = ['nullable', 'string', 'max:'.$max];
        }
        $rules[$field.'.'.MenuLanguages::of($this->company())[0]] = ['required', 'string', 'max:'.$max];

        return $rules;
    }

    // ------------------------------------------------------------------ lookups

    /** Everything the menu forms pick from, in one call. The page filters by "belongs to". */
    public function lookups(): JsonResponse
    {
        $company = $this->company();
        $visible = fn (string $class) => MenuAccess::visible(TenantScope::apply($class::query()))->orderBy('sort_order')->get();
        $row = fn (Model $m) => ['id' => $m->id, 'label' => $this->label($m), 'branch_id' => $m->branch_id];

        return $this->ok([
            'categories' => $visible(Category::class)->map($row)->values()->all(),
            'option_groups' => $visible(OptionGroup::class)->map($row)->values()->all(),
            'items' => MenuAccess::visible(TenantScope::apply(MenuItem::query()))->orderBy('sort_order')->get()
                ->map(fn (MenuItem $m) => $row($m) + ['type' => $m->type, 'price' => (int) $m->price])->values()->all(),
            'all_items' => MenuItem::query()->where('company_id', $company->id)->orderBy('name->en')->get()
                ->map(fn (MenuItem $m) => ['id' => $m->id, 'label' => $this->label($m)])->values()->all(),
            'ingredients' => Ingredient::query()->where('company_id', $company->id)->where('is_active', true)->with('units')->orderBy('name')->get()
                ->map(fn (Ingredient $i) => [
                    'id' => $i->id,
                    'name' => $i->name,
                    'units' => collect($i->unitOptions())->map(fn ($u) => [
                        'id' => $u['id'] ?? 0,
                        'label' => $u['id'] ? $u['name'].' ('.StockQty::format($u['factor'], $i->base_unit).')' : $u['name'],
                    ])->values()->all(),
                ])->values()->all(),
            'branches' => Branch::query()->where('company_id', $company->id)->orderBy('sort_order')->get(['id', 'name'])->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->all(),
            'stations' => collect(Station::cases())->map(fn (Station $s) => ['value' => $s->value, 'label' => $s->getLabel()])->all(),
            'has_branches' => $this->hasBranches(),
        ]);
    }

    // ------------------------------------------------------------------ categories

    public function categories(Request $request): JsonResponse
    {
        $rows = $this->filtered(Category::class, $request)->withCount('menuItems')->orderBy('sort_order')->get();

        return $this->ok([
            'rows' => $rows->map(fn (Category $c) => [
                'id' => $c->id,
                'name' => $this->names($c->name),
                'label' => $this->label($c),
                'image_url' => Uploads::url($c->image_path),
                'image_path' => $c->image_path,
                'branch_id' => $c->branch_id,
                'branch' => $c->branch?->name,
                'items' => $c->menu_items_count,
                'is_active' => $c->is_active,
                'can_change' => MenuAccess::canChange($c),
                'can_delete' => MenuAccess::canChange($c) && ! $c->menuItems()->withTrashed()->exists(),
                'delete_hint' => match (true) {
                    $c->menu_items_count > 0 => 'Move or delete its items first',
                    $c->menuItems()->withTrashed()->exists() => 'Kept because old orders use its deleted items. Turn off "Shown" to hide it.',
                    default => null,
                },
            ])->values()->all(),
            'can_reorder' => $this->isOwner(),
            'can_create' => $this->isOwner() || MenuAccess::branchOptions() !== [],
        ]);
    }

    public function saveCategory(Request $request, ?int $id = null): JsonResponse
    {
        $this->unpack($request);
        $category = $id ? $this->find(Category::class, $id) : null;
        $category ? $this->changeable($category) : $this->canCreate();

        $data = $request->validate($this->nameRules() + [
            'is_active' => ['boolean'],
            'image' => $this->imageRule(2048),
        ], $this->nameMessages());

        $category ??= new Category(['company_id' => $this->company()->id, 'branch_id' => $this->ownerBranch($request), 'sort_order' => (int) Category::query()->where('company_id', $this->company()->id)->max('sort_order') + 1]);
        $category->name = MenuLanguages::normalize($data['name']);
        $category->is_active = $request->boolean('is_active', true);
        $category->image_path = $this->picture($request, 'image', $category->image_path, 'categories');
        $category->save();

        return $this->ok(['id' => $category->id], $id ? 200 : 201);
    }

    public function toggleCategory(Request $request, int $id): JsonResponse
    {
        $category = $this->find(Category::class, $id);
        $this->changeable($category);
        $category->update(['is_active' => $request->boolean('is_active')]);

        return $this->ok();
    }

    public function deleteCategory(int $id): JsonResponse
    {
        $category = $this->find(Category::class, $id);
        $this->changeable($category);

        // Deleted items are only soft-deleted and still point at the category (old orders need them).
        if ($category->menuItems()->withTrashed()->exists()) {
            throw ValidationException::withMessages(['category' => $category->menuItems()->exists()
                ? 'Move or delete its items first.'
                : 'Kept because old orders use its deleted items. Turn off "Shown" to hide it.']);
        }

        $category->delete();

        return $this->ok();
    }

    public function reorderCategories(Request $request): JsonResponse
    {
        $this->ownerOnly();
        $this->reorder(Category::class, array_map('intval', (array) $request->input('ids', [])));

        return $this->ok();
    }

    // ------------------------------------------------------------------ menu items

    /** Company rows + rows of my branches, filtered by "belongs to" (company / branch id) and search. */
    private function filtered(string $class, Request $request): Builder
    {
        $query = MenuAccess::visible(TenantScope::apply($class::query()))->with('branch');
        $owner = (string) $request->query('owner', '');

        return $query
            ->when($owner === 'company', fn (Builder $q) => $q->whereNull($q->getModel()->qualifyColumn('branch_id')))
            ->when(ctype_digit($owner), fn (Builder $q) => $q->where($q->getModel()->qualifyColumn('branch_id'), (int) $owner))
            ->when(trim((string) $request->query('search')), fn (Builder $q, string $s) => $q->where(fn (Builder $w) => $w->whereNameLike($s)
                ->when($class === MenuItem::class, fn (Builder $x) => $x->orWhere('sku', 'like', "%{$s}%"))));
    }

    public function items(Request $request): JsonResponse
    {
        $query = $this->filtered(MenuItem::class, $request)
            ->with(['category'])
            ->when($request->integer('category'), fn (Builder $q, int $id) => $q->where('category_id', $id))
            ->orderBy('sort_order');

        return $this->ok($this->paged($query->paginate($this->perPage($request, 20)), fn (MenuItem $m) => [
            'id' => $m->id,
            'name' => $this->names($m->name),
            'label' => $this->label($m),
            'image_url' => Uploads::url($m->image_path),
            'category' => $m->category ? $this->label($m->category) : null,
            'branch_id' => $m->branch_id,
            'branch' => $m->branch?->name,
            'price' => (int) $m->price,
            'type' => $m->type,
            'station' => $m->station?->value,
            'station_label' => $m->isCombo() ? 'Set menu' : $m->station?->getLabel(),
            'sku' => $m->sku,
            'is_active' => $m->is_active,
            'can_change' => MenuAccess::canChange($m),
            'can_share' => $this->isOwner() && ! $m->isCompanyWide(),
        ]) + [
            'can_reorder' => $this->isOwner(),
            'can_create' => $this->isOwner() || MenuAccess::branchOptions() !== [],
        ]);
    }

    public function item(int $id): JsonResponse
    {
        /** @var MenuItem $item */
        $item = $this->find(MenuItem::class, $id);
        $item->load(['optionGroups', 'suggestions', 'comboSteps.choices', 'recipeLines.unit', 'branch', 'category']);

        return $this->ok([
            'id' => $item->id,
            'branch_id' => $item->branch_id,
            'branch' => $item->branch?->name,
            'type' => $item->type,
            'name' => $this->names($item->name),
            'description' => $this->names($item->description),
            'category_id' => $item->category_id,
            'price' => (int) $item->price,
            'station' => $item->station?->value,
            'is_active' => $item->is_active,
            'sku' => $item->sku,
            'image_url' => Uploads::url($item->image_path),
            'sold_at' => $item->branchSettings()->where('is_available', true)->pluck('branch_id')->map(fn ($v) => (int) $v)->all(),
            'option_groups' => $item->optionGroups->pluck('id')->all(),
            'suggestions' => $item->suggestions->pluck('id')->all(),
            'combo_steps' => $item->comboSteps->sortBy('sort_order')->map(fn (ComboStep $s) => [
                'id' => $s->id,
                'name' => $this->names($s->name),
                'choices' => $s->choices->sortBy('sort_order')->map(fn (ComboChoice $c) => ['id' => $c->id, 'menu_item_id' => $c->menu_item_id, 'extra_price' => (int) $c->extra_price])->values()->all(),
            ])->values()->all(),
            'recipe' => $this->recipeOut($item->recipeLines),
            'can_change' => MenuAccess::canChange($item),
        ]);
    }

    public function saveItem(Request $request, ?int $id = null): JsonResponse
    {
        $this->unpack($request);
        /** @var MenuItem|null $item */
        $item = $id ? $this->find(MenuItem::class, $id) : null;
        $item ? $this->changeable($item) : $this->canCreate();

        $branchId = $item ? $item->branch_id : $this->ownerBranch($request);
        $combo = $request->input('type') === MenuItem::COMBO;
        if ($combo && ! FeatureGate::allows(Feature::Combos) && ! $item?->isCombo()) {
            throw ValidationException::withMessages(['type' => 'Set menus: '.FeatureGate::hint(Feature::Combos)]);
        }

        $currencyMax = 100_000_000;
        $data = $request->validate($this->nameRules() + $this->nameRules('description', 1000, false) + [
            'type' => ['required', 'in:'.MenuItem::SINGLE.','.MenuItem::COMBO],
            'category_id' => ['required', 'integer'],
            'price' => ['required', 'integer', 'min:0', 'max:'.$currencyMax],
            'station' => [$combo ? 'nullable' : 'required', 'in:kitchen,bar,counter'],
            'is_active' => ['boolean'],
            'sku' => ['nullable', 'string', 'max:40'],
            'image' => $this->imageRule(3072),
            'sold_at' => ['nullable', 'array'],
            'sold_at.*' => ['integer'],
            'option_groups' => ['nullable', 'array'],
            'option_groups.*' => ['integer'],
            'suggestions' => ['nullable', 'array', 'max:3'],
            'suggestions.*' => ['integer'],
            'combo_steps' => $combo ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'combo_steps.*.id' => ['nullable', 'integer'],
            ...$this->listNameRules('combo_steps.*.name'),
            'combo_steps.*.choices.*.id' => ['nullable', 'integer'],
            'combo_steps.*.choices' => ['required', 'array', 'min:1'],
            'combo_steps.*.choices.*.menu_item_id' => ['required', 'integer', 'distinct'],
            'combo_steps.*.choices.*.extra_price' => ['nullable', 'integer', 'min:0', 'max:'.$currencyMax],
            ...$this->recipeRules('recipe', false),
        ], $this->nameMessages() + [
            'category_id.required' => 'Pick a category.',
            'combo_steps.required' => 'A set needs at least one step.',
            'combo_steps.*.choices.required' => 'Each step needs at least one item to pick from.',
            'combo_steps.*.choices.*.menu_item_id.distinct' => 'An item is in the same step twice.',
            'combo_steps.*.name.*.required' => 'Each step needs a name.',
        ]);

        // Category of the same owner (company item: a company category).
        abort_unless(self::sameOwner(Category::query(), $branchId)->whereKey($data['category_id'])->exists(), 422, 'Pick a category of the same branch, or a company category.');

        $saved = DB::transaction(function () use ($request, $data, $item, $branchId, $combo) {
            $item ??= new MenuItem(['company_id' => $this->company()->id, 'branch_id' => $branchId, 'sort_order' => (int) MenuItem::query()->where('company_id', $this->company()->id)->max('sort_order') + 1]);
            $item->fill([
                'type' => $combo ? MenuItem::COMBO : MenuItem::SINGLE,
                'category_id' => (int) $data['category_id'],
                'price' => (int) $data['price'],
                'station' => $combo ? Station::Counter : Station::from($data['station']),
                'is_active' => $request->boolean('is_active', true),
                'sku' => $data['sku'] ?? null,
            ]);
            $item->name = MenuLanguages::normalize($data['name']);
            $item->description = MenuLanguages::normalize($data['description'] ?? []);
            $item->image_path = $this->picture($request, 'image', $item->image_path, 'menu');
            $item->save();

            // Option groups (single items only), same owner.
            if (! $combo) {
                $groups = self::sameOwner(OptionGroup::query(), $item->branch_id)->whereKey($data['option_groups'] ?? [])->pluck('id');
                $item->optionGroups()->sync(collect($data['option_groups'] ?? [])->filter(fn ($id) => $groups->contains($id))->values()->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
            } else {
                $item->optionGroups()->sync([]);
            }

            // "Goes well with": a plan feature; without it the old picks stay as they are.
            if (FeatureGate::allows(Feature::Upsell) && $request->has('suggestions')) {
                $ids = collect($data['suggestions'] ?? [])->map(fn ($v) => (int) $v)->unique()->values();
                $allowed = self::sameOwner(MenuItem::query(), $item->branch_id)->whereKey($ids)->whereKeyNot($item->getKey())->pluck('id')->all();
                $item->suggestions()->sync($ids->filter(fn ($id) => in_array($id, $allowed, true))->take(3)->values()->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
            }

            if ($combo) {
                $this->saveSteps($item, $data['combo_steps'] ?? []);
            }

            // Recipe (single items only): a plan feature.
            if (! $combo && FeatureGate::allows(Feature::Inventory) && $request->has('recipe')) {
                $this->saveRecipe($item->recipeLines(), ['menu_item_id' => $item->id], $data['recipe'] ?? []);
            }

            // "Sold at" for a company item (owner, more than one branch).
            if ($this->isOwner() && $item->isCompanyWide() && $request->has('sold_at') && $this->hasBranches()) {
                self::saveSoldAt($item, $data['sold_at'] ?? []);
            }

            $item->bumpMenuVersion();

            return $item;
        });

        return $this->ok(['id' => $saved->id], $id ? 200 : 201);
    }

    /** @param array<int, array<string, mixed>> $steps */
    private function saveSteps(MenuItem $item, array $steps): void
    {
        $allowed = self::sameOwner(MenuItem::query(), $item->branch_id)->where('type', MenuItem::SINGLE)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $keepSteps = [];

        foreach (array_values($steps) as $i => $stepData) {
            $step = isset($stepData['id']) ? $item->comboSteps()->find($stepData['id']) : null;
            $step ??= new ComboStep(['company_id' => $item->company_id, 'menu_item_id' => $item->id]);
            $step->name = MenuLanguages::normalize($stepData['name'] ?? []);
            $step->sort_order = $i;
            $step->save();
            $keepSteps[] = $step->id;

            $keepChoices = [];
            foreach (array_values($stepData['choices'] ?? []) as $j => $choiceData) {
                $menuItemId = (int) $choiceData['menu_item_id'];
                if (! in_array($menuItemId, $allowed, true)) {
                    throw ValidationException::withMessages(["combo_steps.{$i}.choices.{$j}.menu_item_id" => 'Pick an item of the same branch, or a company item.']);
                }
                $choice = isset($choiceData['id']) ? $step->choices()->find($choiceData['id']) : null;
                $choice ??= new ComboChoice(['company_id' => $item->company_id, 'combo_step_id' => $step->id]);
                $choice->fill(['menu_item_id' => $menuItemId, 'extra_price' => (int) ($choiceData['extra_price'] ?? 0), 'sort_order' => $j]);
                $choice->save();
                $keepChoices[] = $choice->id;
            }
            $step->choices()->whereNotIn('id', $keepChoices)->get()->each->delete();
        }

        $item->comboSteps()->whereNotIn('id', $keepSteps)->get()->each(function (ComboStep $step) {
            $step->choices()->get()->each->delete();
            $step->delete();
        });
    }

    public function toggleItem(Request $request, int $id): JsonResponse
    {
        $item = $this->find(MenuItem::class, $id);
        $this->changeable($item);
        $item->update(['is_active' => $request->boolean('is_active')]);

        return $this->ok();
    }

    public function deleteItem(int $id): JsonResponse
    {
        $item = $this->find(MenuItem::class, $id);
        $this->changeable($item);
        $item->delete();

        return $this->ok();
    }

    public function reorderItems(Request $request): JsonResponse
    {
        $this->ownerOnly();
        $this->reorder(MenuItem::class, array_map('intval', (array) $request->input('ids', [])));

        return $this->ok();
    }

    /** @param array<int|string> $branchIds */
    public static function saveSoldAt(MenuItem $record, array $branchIds): void
    {
        if (! $record->isCompanyWide()) {
            return;
        }
        $wanted = array_map('intval', $branchIds);
        app(MenuSync::class)->ensureRowsForItem($record);
        // One model save per changed row, so each branch's menu cache key moves.
        $record->branchSettings()->get()->each(function (BranchMenuItem $row) use ($wanted) {
            $row->is_available = in_array((int) $row->branch_id, $wanted, true);
            $row->save();
        });
    }

    /** Owner: a branch's own item becomes a company item; its branch-only option groups go with it. */
    public function shareItem(Request $request, int $id): JsonResponse
    {
        $this->ownerOnly();
        /** @var MenuItem $item */
        $item = $this->find(MenuItem::class, $id);
        abort_if($item->isCompanyWide(), 422, 'This is already a company item.');

        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'sold_at' => ['required', 'array', 'min:1'],
            'sold_at.*' => ['integer'],
        ], ['sold_at.required' => 'Tick at least one branch.', 'category_id.required' => 'Pick a company category.']);

        abort_unless(Category::query()->where('company_id', $this->company()->id)->whereNull('branch_id')->whereKey($data['category_id'])->exists(), 422, 'Pick a company category.');

        DB::transaction(function () use ($item, $data) {
            $item->optionGroups()->whereNotNull('option_groups.branch_id')->get()->each(fn ($group) => $group->update(['branch_id' => null]));
            $item->update(['branch_id' => null, 'category_id' => (int) $data['category_id']]);
            self::saveSoldAt($item, $data['sold_at']);
        });

        return $this->ok(['message' => "{$item->name_en} is now a company item."]);
    }

    // ------------------------------------------------------------------ option groups

    public function groups(Request $request): JsonResponse
    {
        $rows = $this->filtered(OptionGroup::class, $request)->withCount(['options', 'menuItems'])->orderBy('sort_order')->get();

        return $this->ok([
            'rows' => $rows->map(fn (OptionGroup $g) => [
                'id' => $g->id,
                'name' => $this->names($g->name),
                'label' => $this->label($g),
                'branch_id' => $g->branch_id,
                'branch' => $g->branch?->name,
                'min_select' => (int) $g->min_select,
                'max_select' => (int) $g->max_select,
                'rule' => match (true) {
                    $g->min_select === 1 && $g->max_select === 1 => 'Pick 1 (required)',
                    $g->min_select === 0 && $g->max_select === 1 => 'Pick 0 or 1',
                    default => "Pick {$g->min_select} to {$g->max_select}",
                },
                'options' => $g->options_count,
                'items' => $g->menu_items_count,
                'can_change' => MenuAccess::canChange($g),
            ])->values()->all(),
            'can_reorder' => $this->isOwner(),
            'can_create' => $this->isOwner() || MenuAccess::branchOptions() !== [],
        ]);
    }

    public function group(int $id): JsonResponse
    {
        /** @var OptionGroup $group */
        $group = $this->find(OptionGroup::class, $id);
        $group->load(['options' => fn ($q) => $q->orderBy('sort_order'), 'options.recipeLines.unit', 'branch']);

        return $this->ok([
            'id' => $group->id,
            'branch_id' => $group->branch_id,
            'branch' => $group->branch?->name,
            'name' => $this->names($group->name),
            'min_select' => (int) $group->min_select,
            'max_select' => (int) $group->max_select,
            'options' => $group->options->map(fn (Option $o) => [
                'id' => $o->id,
                'name' => $this->names($o->name),
                'price_delta' => (int) $o->price_delta,
                'is_default' => (bool) $o->is_default,
                'is_active' => (bool) $o->is_active,
                'recipe' => $this->recipeOut($o->recipeLines),
            ])->values()->all(),
            'can_change' => MenuAccess::canChange($group),
        ]);
    }

    public function saveGroup(Request $request, ?int $id = null): JsonResponse
    {
        /** @var OptionGroup|null $group */
        $group = $id ? $this->find(OptionGroup::class, $id) : null;
        $group ? $this->changeable($group) : $this->canCreate();
        $data = $request->validate($this->nameRules(max: 80) + [
            'min_select' => ['required', 'integer', 'min:0', 'max:10'],
            'max_select' => ['required', 'integer', 'min:1', 'max:20', 'gte:min_select'],
            'options' => ['required', 'array', 'min:1'],
            'options.*.id' => ['nullable', 'integer'],
            ...$this->listNameRules('options.*.name'),
            'options.*.price_delta' => ['nullable', 'integer', 'min:-100000000', 'max:100000000'],
            'options.*.is_default' => ['boolean'],
            'options.*.is_active' => ['boolean'],
            ...$this->recipeRules('options.*.recipe', true),
        ], $this->nameMessages() + [
            'options.required' => 'Add at least one choice.',
            'options.*.name.*.required' => 'Each choice needs a name.',
            'max_select.gte' => '"At most" must be at least "at least".',
        ]);

        $group = DB::transaction(function () use ($request, $data, $group) {
            $group ??= new OptionGroup(['company_id' => $this->company()->id, 'branch_id' => $this->ownerBranch($request), 'sort_order' => (int) OptionGroup::query()->where('company_id', $this->company()->id)->max('sort_order') + 1]);
            $group->name = MenuLanguages::normalize($data['name']);
            $group->min_select = (int) $data['min_select'];
            $group->max_select = (int) $data['max_select'];
            $group->save();

            $keep = [];
            foreach (array_values($data['options']) as $i => $row) {
                $option = isset($row['id']) ? $group->options()->find($row['id']) : null;
                $option ??= new Option(['company_id' => $group->company_id, 'option_group_id' => $group->id]);
                $option->name = MenuLanguages::normalize($row['name']);
                $option->fill([
                    'price_delta' => (int) ($row['price_delta'] ?? 0),
                    'is_default' => (bool) ($row['is_default'] ?? false),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'sort_order' => $i,
                ]);
                $option->save();
                $keep[] = $option->id;

                if (FeatureGate::allows(Feature::Inventory) && array_key_exists('recipe', $row)) {
                    $this->saveRecipe($option->recipeLines(), ['option_id' => $option->id], $row['recipe'] ?? []);
                }
            }
            $group->options()->whereNotIn('id', $keep)->get()->each(function (Option $option) {
                $option->recipeLines()->delete();
                $option->delete();
            });
            $group->bumpMenuVersion();

            return $group;
        });

        return $this->ok(['id' => $group->id], $id ? 200 : 201);
    }

    public function deleteGroup(int $id): JsonResponse
    {
        $group = $this->find(OptionGroup::class, $id);
        $this->changeable($group);
        DB::transaction(function () use ($group) {
            $group->menuItems()->detach();
            $group->delete();
        });

        return $this->ok();
    }

    public function reorderGroups(Request $request): JsonResponse
    {
        $this->ownerOnly();
        $this->reorder(OptionGroup::class, array_map('intval', (array) $request->input('ids', [])));

        return $this->ok();
    }

    // ------------------------------------------------------------------ recipes

    private function recipeRules(string $prefix, bool $forOption): array
    {
        return [
            $prefix => ['nullable', 'array'],
            "{$prefix}.*.ingredient_id" => ['required', 'integer'],
            "{$prefix}.*.quantity" => ['required', 'numeric', 'min:0.001'],
            "{$prefix}.*.unit_id" => ['nullable', 'integer'],
        ] + ($forOption ? [
            "{$prefix}.*.menu_item_id" => ['nullable', 'integer'],
            "{$prefix}.*.replaces_ingredient_id" => ['nullable', 'integer'],
        ] : []);
    }

    /** Recipe lines as the form shows them: the amount in the unit it was typed in. */
    private function recipeOut($lines): array
    {
        return collect($lines)->sortBy('sort_order')->map(fn (RecipeLine $line) => [
            'id' => $line->id,
            'ingredient_id' => $line->ingredient_id,
            'quantity' => StockQty::decimal((int) $line->quantity, $line->unit?->factor ?? StockQty::ONE),
            'unit_id' => $line->ingredient_unit_id ?? 0,
            'menu_item_id' => $line->menu_item_id && $line->option_id ? $line->menu_item_id : null,
            'replaces_ingredient_id' => $line->replaces_ingredient_id,
        ])->values()->all();
    }

    /**
     * Replaces the recipe lines (amounts saved in milli base units, so stock maths stays exact).
     *
     * @param  array<string, int>  $owner  menu_item_id or option_id
     * @param  array<int, array<string, mixed>>  $lines
     */
    private function saveRecipe($relation, array $owner, array $lines): void
    {
        $companyId = $this->company()->id;
        $ingredients = Ingredient::query()->where('company_id', $companyId)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $relation->get()->each->delete();

        foreach (array_values($lines) as $i => $line) {
            $ingredientId = (int) $line['ingredient_id'];
            abort_unless(in_array($ingredientId, $ingredients, true), 422, 'Pick an item from your stock list.');
            $unitId = (int) ($line['unit_id'] ?? 0) ?: null;
            $factor = $unitId ? (IngredientUnit::query()->whereKey($unitId)->where('ingredient_id', $ingredientId)->value('factor') ?? StockQty::ONE) : StockQty::ONE;
            $replaces = (int) ($line['replaces_ingredient_id'] ?? 0) ?: null;
            $onlyOn = (int) ($line['menu_item_id'] ?? 0) ?: null;

            RecipeLine::query()->create($owner + [
                'company_id' => $companyId,
                'ingredient_id' => $ingredientId,
                'ingredient_unit_id' => $unitId,
                'quantity' => StockQty::toMilli((string) $line['quantity'], $factor),
                'replaces_ingredient_id' => $replaces && in_array($replaces, $ingredients, true) ? $replaces : null,
                'menu_item_id' => $owner['menu_item_id'] ?? ($onlyOn && MenuItem::query()->where('company_id', $companyId)->whereKey($onlyOn)->exists() ? $onlyOn : null),
                'sort_order' => $i,
            ]);
        }
    }

    /** "Cost of one (at the last purchase price)" while the recipe is typed. */
    public function recipeCost(Request $request, StockService $stock): JsonResponse
    {
        $lines = (array) $request->input('lines', []);
        $branch = BranchScope::branches(Branch::query())->orderBy('sort_order')->first();
        $total = 0;

        foreach ($lines as $line) {
            if (blank($line['ingredient_id'] ?? null) || ! is_numeric($line['quantity'] ?? null) || ! $branch) {
                continue;
            }
            $unitId = (int) ($line['unit_id'] ?? 0) ?: null;
            $factor = $unitId ? (IngredientUnit::query()->whereKey($unitId)->value('factor') ?? StockQty::ONE) : StockQty::ONE;
            try {
                $total += $stock->lastCost($branch->id, (int) $line['ingredient_id'], StockQty::toMilli((string) $line['quantity'], $factor));
            } catch (\Throwable) {
                continue;
            }
        }

        $price = (int) $request->input('price', 0);

        return $this->ok(['cost' => $total, 'percent' => $price > 0 ? (int) round($total * 100 / $price) : null]);
    }

    public function importRecipes(Request $request): JsonResponse
    {
        $this->ownerOnly();
        FeatureGate::authorize($this->company(), Feature::Inventory);
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx,xls']]);

        $file = $request->file('file');
        $sheet = new StockSpreadsheet($this->company(), BranchScope::ids());
        $count = $sheet->importRecipes($sheet->read($file->getRealPath(), $file->getClientOriginalName()));

        return $this->ok(['count' => $count, 'message' => "{$count} recipe lines saved."]);
    }

    public function exportRecipes(Request $request): BinaryFileResponse
    {
        FeatureGate::authorize($this->company(), Feature::Inventory);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        return (new StockSpreadsheet($this->company(), BranchScope::ids()))->download('recipes', $format);
    }

    public function recipeColumns(): JsonResponse
    {
        return $this->ok(['columns' => StockSpreadsheet::RECIPE_COLUMNS]);
    }
}
