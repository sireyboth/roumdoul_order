<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BumpsMenuVersion;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One step of a set menu ("Pick a drink"): the guest picks exactly one of its choices. */
class ComboStep extends Model
{
    use BelongsToCompany, BumpsMenuVersion, HasTranslatedName;

    protected $fillable = ['company_id', 'menu_item_id', 'sort_order'];

    protected static function booted(): void
    {
        static::creating(function (self $step) {
            if (! $step->company_id && $step->menu_item_id) {
                $step->company_id = MenuItem::query()->withTrashed()->whereKey($step->menu_item_id)->value('company_id');
            }
        });
    }

    public function set(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class, 'menu_item_id');
    }

    public function choices(): HasMany
    {
        return $this->hasMany(ComboChoice::class)->orderBy('sort_order');
    }
}
