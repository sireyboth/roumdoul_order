<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BumpsMenuVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A normal menu item offered in a set step, optionally with an extra charge (minor units). */
class ComboChoice extends Model
{
    use BelongsToCompany, BumpsMenuVersion;

    protected $fillable = ['company_id', 'combo_step_id', 'menu_item_id', 'extra_price', 'sort_order'];

    protected function casts(): array
    {
        return ['extra_price' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $choice) {
            if (! $choice->company_id && $choice->combo_step_id) {
                $choice->company_id = ComboStep::query()->whereKey($choice->combo_step_id)->value('company_id');
            }
        });
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ComboStep::class, 'combo_step_id');
    }

    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
