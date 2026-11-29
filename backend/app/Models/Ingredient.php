<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Support\StockQty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/**
 * Something the restaurant keeps in stock (milk, coffee beans, cups). Counted in one base
 * unit (ml, g, pcs); bigger units (bottle, box) are rows in ingredient_units.
 * Quantities are integers in thousandths of the base unit (see StockQty).
 */
class Ingredient extends Model
{
    use Auditable, BelongsToCompany, SoftDeletes;

    protected $fillable = [
        'company_id', 'default_supplier_id', 'name', 'name_km', 'sku', 'group', 'base_unit',
        'min_level', 'track_expiry', 'shelf_life_days', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'min_level' => 'integer',
            'track_expiry' => 'boolean',
            'shelf_life_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(IngredientUnit::class)->orderBy('factor');
    }

    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class);
    }

    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id');
    }

    /** Milli base units in one of $unitId (null or unknown = the base unit). */
    public function factorFor(?int $unitId): int
    {
        if (! $unitId) {
            return StockQty::ONE;
        }

        $unit = $this->relationLoaded('units') ? $this->units->firstWhere('id', $unitId) : $this->units()->whereKey($unitId)->first();

        // Never guess: a unit removed while a screen was open (or one of another item) would
        // otherwise turn "2 box" into 2 of the smallest unit without anyone noticing.
        if (! $unit) {
            throw ValidationException::withMessages([
                'unit_id' => "This unit is no longer on \"{$this->name}\" (it was changed or removed). Please pick the unit again.",
            ]);
        }

        return $unit->factor;
    }

    /**
     * The unit to show $milli in without decimals: the "used when buying" unit if it fits
     * evenly, else the biggest unit that does, else the base unit. Returns [unit id|null, factor].
     *
     * @return array{0:int|null, 1:int}
     */
    public function wholeUnitFor(int $milli): array
    {
        $units = $this->relationLoaded('units') ? $this->units : $this->units()->get();
        $fits = $units->filter(fn (IngredientUnit $u) => $u->factor > 0 && $milli % $u->factor === 0)
            ->sortByDesc(fn (IngredientUnit $u) => [$u->is_purchase ? 1 : 0, $u->factor]);
        $unit = $fits->first();

        return [$unit?->id, $unit?->factor ?? StockQty::ONE];
    }

    /** "1 box 2 bottle 120 ml" */
    public function format(int $milli): string
    {
        return StockQty::breakdown($milli, $this->base_unit, $this->relationLoaded('units') ? $this->units : $this->units()->get());
    }

    /** @return array<int, array{id:int|null, name:string, factor:int, is_purchase:bool}> base unit first */
    public function unitOptions(): array
    {
        $units = $this->relationLoaded('units') ? $this->units : $this->units()->get();

        return collect([['id' => null, 'name' => $this->base_unit, 'factor' => StockQty::ONE, 'is_purchase' => false]])
            ->concat($units->map(fn (IngredientUnit $u) => ['id' => $u->id, 'name' => $u->name, 'factor' => $u->factor, 'is_purchase' => $u->is_purchase]))
            ->values()
            ->all();
    }
}
