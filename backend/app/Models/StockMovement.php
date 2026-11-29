<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every change to stock. Never edited or deleted: a cancelled order adds "return" rows,
 * a wrong count is fixed by the next count.
 */
class StockMovement extends Model
{
    use BelongsToCompany;

    public const PURCHASE = 'purchase';

    public const SALE = 'sale';

    public const RETURN = 'return';

    public const WASTE = 'waste';

    public const COUNT = 'count';

    public const OPENING = 'opening';

    public const TYPES = [
        self::PURCHASE => 'Stock in',
        self::SALE => 'Sold',
        self::RETURN => 'Order cancelled',
        self::WASTE => 'Waste',
        self::COUNT => 'Count fix',
        self::OPENING => 'Opening stock',
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'ingredient_id', 'stock_batch_id', 'stock_receipt_id', 'type', 'quantity',
        'value', 'balance_after', 'order_id', 'order_item_id', 'supplier_id', 'user_id', 'approved_by_user_id',
        'reason', 'business_date',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'value' => 'integer',
            'balance_after' => 'integer',
            'business_date' => 'date',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class, 'stock_batch_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
