<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One delivery / stock-in: the header of its batches and purchase movements. */
class StockReceipt extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'branch_id', 'supplier_id', 'user_id', 'reference', 'note', 'total_cost',
        'currency', 'business_date', 'source', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return ['total_cost' => 'integer', 'business_date' => 'date'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
