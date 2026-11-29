<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What ONE menu item (menu_item_id) or ONE chosen option (option_id) uses from stock.
 * Option lines add to the item's recipe; with replaces_ingredient_id they swap one
 * ingredient for another ("Oat milk" instead of milk).
 */
class RecipeLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'menu_item_id', 'option_id', 'ingredient_id', 'quantity', 'ingredient_unit_id', 'replaces_ingredient_id', 'sort_order'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $line) {
            if (! $line->company_id && $line->ingredient_id) {
                $line->company_id = Ingredient::query()->withTrashed()->whereKey($line->ingredient_id)->value('company_id');
            }
        });
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(IngredientUnit::class, 'ingredient_unit_id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }

    public function replaces(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'replaces_ingredient_id');
    }
}
