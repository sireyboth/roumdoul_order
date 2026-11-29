<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id', 'order_id', 'parent_id', 'menu_item_id', 'name_km', 'name_en', 'names', 'station',
        'unit_price', 'quantity', 'line_total', 'options', 'note',
    ];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'names' => 'array',
            'unit_price' => 'integer',
            'quantity' => 'integer',
            'line_total' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** The set this row is a part of (null for normal lines and for the set itself). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** The chosen parts of a set. */
    public function parts(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
