<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\StockQty;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * A bigger unit of one ingredient. The owner types "1 box = 24 bottle" (size, size_unit);
 * `factor` = milli base units in one box, worked out on save (bottle 500 ml → box 12000000).
 */
class IngredientUnit extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'ingredient_id', 'name', 'factor', 'size', 'size_unit', 'is_purchase', 'sort_order'];

    protected function casts(): array
    {
        return ['factor' => 'integer', 'is_purchase' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $unit) {
            $unit->name = trim((string) $unit->name);
            if (! $unit->company_id && $unit->ingredient_id) {
                $unit->company_id = Ingredient::query()->withTrashed()->whereKey($unit->ingredient_id)->value('company_id');
            }
            if ($unit->size !== null && $unit->size !== '') {
                $unit->factor = $unit->computeFactor();
            }
            if (! $unit->factor || $unit->factor <= 0) {
                throw ValidationException::withMessages(['size' => "Please say how much one {$unit->name} holds."]);
            }
        });
    }

    /** Milli base units in one of this unit, from size + size_unit. */
    public function computeFactor(): int
    {
        $ingredient = Ingredient::query()->withTrashed()->find($this->ingredient_id);
        $sizeUnit = trim((string) $this->size_unit);

        if ($sizeUnit === '' || $sizeUnit === $ingredient?->base_unit) {
            return StockQty::toMilli($this->size, StockQty::ONE, 'size');
        }

        if ($sizeUnit === $this->name) {
            throw ValidationException::withMessages(['size_unit' => "A {$this->name} can't be made of {$this->name}s."]);
        }

        $inner = self::query()->where('ingredient_id', $this->ingredient_id)->where('name', $sizeUnit)->first();

        if (! $inner) {
            throw ValidationException::withMessages(['size_unit' => "Add the unit \"{$sizeUnit}\" first, then say how many go in one {$this->name}."]);
        }

        return StockQty::toMilli($this->size, $inner->factor, 'size');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /** "box = 24 bottle (12,000 ml)" */
    public function describe(string $baseUnit): string
    {
        $size = $this->size ? $this->size.' '.($this->size_unit ?: $baseUnit) : null;
        $base = StockQty::format($this->factor, $baseUnit);

        return "1 {$this->name} = ".($size && ($this->size_unit && $this->size_unit !== $baseUnit) ? "{$size} ({$base})" : $base);
    }
}
