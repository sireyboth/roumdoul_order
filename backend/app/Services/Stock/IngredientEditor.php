<?php

namespace App\Services\Stock;

use App\Models\Company;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\RecipeLine;
use App\Models\Supplier;
use App\Support\StockQty;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and edits stock items from the staff Stock screen (staff do the stock work, the
 * owner only watches in the back office). One item = name, smallest unit, bigger units
 * smallest first ("bottle holds 1000 ml", "box holds 12 bottle"), minimum, use-by days.
 *
 * - The smallest unit is fixed once stock has moved, so history stays right.
 * - Units are matched by id; units left out are removed (recipe lines keep their base
 *   amount, they only lose the unit they were typed in).
 * - Items are never deleted: "not in use" hides them everywhere.
 */
final class IngredientEditor
{
    /** @return array<string, mixed> validation rules for one item */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'name_km' => ['nullable', 'string', 'max:120'],
            'group' => ['nullable', 'string', 'max:60'],
            'sku' => ['nullable', 'string', 'max:60'],
            'default_supplier_id' => ['nullable', 'integer'],
            'base_unit' => ['required', 'string', 'max:20'],
            'min_level' => ['nullable', 'numeric', 'min:0'],
            'track_expiry' => ['boolean'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'is_active' => ['boolean'],
            'units' => ['array', 'max:8'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.name' => ['required', 'string', 'max:20'],
            'units.*.size' => ['required', 'numeric', 'gt:0'],
            'units.*.size_unit' => ['nullable', 'string', 'max:20'],
            'units.*.is_purchase' => ['boolean'],
        ];
    }

    /** @param  array<string, mixed>  $data  validated with rules() */
    public function save(Company $company, array $data, ?Ingredient $ingredient = null): Ingredient
    {
        $name = trim($data['name']);
        $base = trim($data['base_unit']);
        $units = collect($data['units'] ?? [])->map(fn ($u) => [
            'id' => isset($u['id']) ? (int) $u['id'] : null,
            'name' => trim((string) $u['name']),
            'size' => (string) $u['size'],
            'size_unit' => filled($u['size_unit'] ?? null) && trim($u['size_unit']) !== $base ? trim($u['size_unit']) : null,
            'is_purchase' => (bool) ($u['is_purchase'] ?? false),
        ])->values();

        $this->check($company, $name, $base, $units->all(), $ingredient);

        if ($ingredient && $ingredient->is_active && ! (bool) ($data['is_active'] ?? true)) {
            $this->refuseHidingWhileInRecipes($ingredient);
        }

        $supplierId = filled($data['default_supplier_id'] ?? null)
            ? Supplier::query()->where('company_id', $company->id)->findOrFail($data['default_supplier_id'])->id
            : null;

        return DB::transaction(function () use ($company, $data, $ingredient, $name, $base, $units, $supplierId) {
            $fields = [
                'name' => $name,
                'name_km' => filled($data['name_km'] ?? null) ? trim($data['name_km']) : null,
                'group' => filled($data['group'] ?? null) ? trim($data['group']) : null,
                'sku' => filled($data['sku'] ?? null) ? trim($data['sku']) : null,
                'default_supplier_id' => $supplierId,
                'min_level' => filled($data['min_level'] ?? null) ? StockQty::toMilli((string) $data['min_level'], StockQty::ONE, 'min_level') : 0,
                'track_expiry' => (bool) ($data['track_expiry'] ?? false),
                'shelf_life_days' => ($data['track_expiry'] ?? false) && filled($data['shelf_life_days'] ?? null) ? (int) $data['shelf_life_days'] : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ];

            if ($ingredient) {
                if (! $this->baseLocked($ingredient)) {
                    $fields['base_unit'] = $base;
                }
                $ingredient->update($fields);
            } else {
                $ingredient = Ingredient::query()->create($fields + [
                    'company_id' => $company->id,
                    'base_unit' => $base,
                    'sort_order' => (int) Ingredient::query()->where('company_id', $company->id)->max('sort_order') + 1,
                ]);
            }

            $this->syncUnits($ingredient, $units->all());

            return $ingredient->fresh('units');
        });
    }

    /**
     * "Not in use" hides an item from the stock list and alerts. If a recipe still used it,
     * every sale would keep taking it out where nobody sees it (silently below zero), so
     * the recipes must drop it first (menu items and options in the back office).
     */
    private function refuseHidingWhileInRecipes(Ingredient $ingredient): void
    {
        $lines = RecipeLine::query()
            ->where(fn ($q) => $q->where('ingredient_id', $ingredient->id)->orWhere('replaces_ingredient_id', $ingredient->id))
            ->with(['menuItem:id,name_en', 'option:id,name_en'])
            ->get();

        // Lines of a deleted menu item can't be ordered any more, so they don't count.
        $names = $lines->map(fn (RecipeLine $l) => $l->menuItem?->name_en ?? $l->option?->name_en)->filter()->unique()->values();
        if ($names->isEmpty()) {
            return;
        }
        $list = $names->take(3)->implode(', ').($names->count() > 3 ? ' and '.($names->count() - 3).' more' : '');

        throw ValidationException::withMessages([
            'is_active' => "\"{$ingredient->name}\" is still in the recipe of {$list}. Ask the owner to take it out of those recipes first (back office > Menu items), then mark it not in use.",
        ]);
    }

    /** The smallest unit can't change once stock has moved. */
    public function baseLocked(Ingredient $ingredient): bool
    {
        return $ingredient->exists && $ingredient->movements()->exists();
    }

    /** @param  array<int, array{id:int|null, name:string, size:string, size_unit:string|null, is_purchase:bool}>  $units */
    private function check(Company $company, string $name, string $base, array $units, ?Ingredient $ingredient): void
    {
        $taken = Ingredient::query()->where('company_id', $company->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ingredient, fn ($q) => $q->whereKeyNot($ingredient->id))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => "There is already a stock item called \"{$name}\"."]);
        }

        if ($ingredient && $this->baseLocked($ingredient) && $base !== $ingredient->base_unit) {
            throw ValidationException::withMessages(['base_unit' => "The smallest unit stays \"{$ingredient->base_unit}\" because stock has already moved."]);
        }

        $seen = [mb_strtolower($ingredient && $this->baseLocked($ingredient) ? $ingredient->base_unit : $base)];
        foreach ($units as $i => $u) {
            $key = mb_strtolower($u['name']);
            if (in_array($key, $seen, true)) {
                throw ValidationException::withMessages(["units.{$i}.name" => "The unit \"{$u['name']}\" is there twice."]);
            }
            // A unit can only be made of the smallest unit or a unit above it in the list.
            if ($u['size_unit'] !== null && ! in_array(mb_strtolower($u['size_unit']), $seen, true)) {
                throw ValidationException::withMessages(["units.{$i}.size_unit" => "Put \"{$u['size_unit']}\" above \"{$u['name']}\" (smallest first)."]);
            }
            $seen[] = $key;
        }

        if ($ingredient) {
            $own = $ingredient->units()->pluck('id')->all();
            foreach ($units as $i => $u) {
                if ($u['id'] !== null && ! in_array($u['id'], $own, true)) {
                    throw ValidationException::withMessages(["units.{$i}.id" => 'This unit belongs to another item.']);
                }
            }
        }
    }

    /** @param  array<int, array{id:int|null, name:string, size:string, size_unit:string|null, is_purchase:bool}>  $units */
    private function syncUnits(Ingredient $ingredient, array $units): void
    {
        $keep = array_values(array_filter(array_column($units, 'id')));
        $ingredient->units()->whereNotIn('id', $keep ?: [0])->delete();

        // Give kept units a temporary name first, so renames that swap names don't clash
        // while each unit works out its size from the one above it.
        IngredientUnit::query()->whereIn('id', $keep)->get()->each(
            fn (IngredientUnit $u) => IngredientUnit::query()->whereKey($u->id)->update(['name' => '~'.$u->id]),
        );

        foreach ($units as $i => $u) {
            $unit = $u['id'] ? IngredientUnit::query()->findOrFail($u['id']) : new IngredientUnit(['ingredient_id' => $ingredient->id, 'company_id' => $ingredient->company_id]);
            $unit->fill([
                'name' => $u['name'],
                'size' => $u['size'],
                'size_unit' => $u['size_unit'],
                'is_purchase' => $u['is_purchase'],
                'sort_order' => $i + 1,
            ])->save();
        }
    }

    /**
     * Unit names to suggest: the usual ones plus every unit this restaurant typed before.
     *
     * @return array{base: array<int, string>, pack: array<int, string>}
     */
    public static function unitSuggestions(Company $company): array
    {
        $merge = fn (array $defaults, $own) => collect($defaults)->merge($own)->filter()->unique(fn ($u) => mb_strtolower($u))->values()->all();

        return [
            'base' => $merge(array_keys(StockQty::BASE_UNITS), Ingredient::query()->where('company_id', $company->id)->distinct()->pluck('base_unit')),
            'pack' => $merge(StockQty::PACK_UNITS, IngredientUnit::query()->where('company_id', $company->id)->where('name', 'not like', '~%')->distinct()->pluck('name')),
        ];
    }

    /** @return array<string, mixed> the edit form's data for one item */
    public function present(Ingredient $i): array
    {
        $i->loadMissing('units');

        return [
            'id' => $i->id,
            'name' => $i->name,
            'name_km' => $i->name_km,
            'group' => $i->group,
            'sku' => $i->sku,
            'default_supplier_id' => $i->default_supplier_id,
            'base_unit' => $i->base_unit,
            'base_locked' => $this->baseLocked($i),
            'min_level' => $i->min_level ? StockQty::decimal($i->min_level) : '',
            'track_expiry' => $i->track_expiry,
            'shelf_life_days' => $i->shelf_life_days,
            'is_active' => $i->is_active,
            // Smallest first, so each unit is made of one above it.
            'units' => $i->units->sortBy('factor')->map(fn (IngredientUnit $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'size' => filled($u->size) ? (string) $u->size : StockQty::decimal($u->factor),
                'size_unit' => $u->size_unit,
                'is_purchase' => $u->is_purchase,
                'text' => $u->describe($i->base_unit),
            ])->values()->all(),
            'units_text' => $i->units->map(fn ($u) => $u->describe($i->base_unit))->implode(' · ') ?: null,
        ];
    }
}
