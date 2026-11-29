<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BumpsMenuVersion;
use App\Models\Concerns\HasTranslatedName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Option extends Model
{
    use BelongsToCompany, BumpsMenuVersion, HasTranslatedName;

    protected $fillable = ['company_id', 'option_group_id', 'price_delta', 'is_default', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'price_delta' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $option) {
            if (! $option->company_id && $option->option_group_id) {
                $option->company_id = OptionGroup::query()->whereKey($option->option_group_id)->value('company_id');
            }
        });
    }

    /** Extra stock this choice uses (or swaps), on top of the item recipe. */
    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->orderBy('sort_order');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'option_group_id');
    }
}
