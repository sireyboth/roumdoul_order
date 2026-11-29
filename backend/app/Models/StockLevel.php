<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How much of one ingredient one branch has now. Changed only by StockService. */
class StockLevel extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'branch_id', 'ingredient_id', 'quantity', 'value', 'min_level', 'last_counted_at'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'value' => 'integer',
            'min_level' => 'integer',
            'last_counted_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function minLevel(): int
    {
        return $this->min_level ?? $this->ingredient?->min_level ?? 0;
    }
}
