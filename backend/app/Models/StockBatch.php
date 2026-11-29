<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One delivery of one ingredient, with its own expiry date. Used first-to-expire, first-out. */
class StockBatch extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'branch_id', 'ingredient_id', 'stock_receipt_id', 'supplier_id', 'code',
        'received_on', 'expires_on', 'quantity_in', 'quantity_left', 'cost',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'expires_on' => 'date',
            'quantity_in' => 'integer',
            'quantity_left' => 'integer',
            'cost' => 'integer',
        ];
    }

    /** Batches that still hold stock, the one to use first on top (FEFO). */
    public function scopeUseFirst(Builder $query): Builder
    {
        return $query->where('quantity_left', '>', 0)
            ->orderByRaw('expires_on IS NULL')
            ->orderBy('expires_on')
            ->orderBy('received_on')
            ->orderBy('id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(StockReceipt::class, 'stock_receipt_id');
    }

    /** Cost of $milli of this batch (its own purchase price). */
    public function costOf(int $milli): int
    {
        return $this->quantity_in > 0 ? intdiv($this->cost * $milli + intdiv($this->quantity_in, 2), $this->quantity_in) : 0;
    }
}
