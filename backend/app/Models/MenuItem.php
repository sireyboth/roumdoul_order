<?php

namespace App\Models;

use App\Casts\TranslatedText;
use App\Enums\Station;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\BranchMenuOwner;
use App\Models\Concerns\BumpsMenuVersion;
use App\Models\Concerns\HasTranslatedName;
use App\Services\MenuSync;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MenuItem extends Model
{
    use Auditable, BelongsToCompany, BranchMenuOwner, BumpsMenuVersion, HasTranslatedName, SoftDeletes;

    protected $fillable = [
        'company_id', 'branch_id', 'category_id', 'type', 'description', 'description_km', 'description_en', 'image_path', 'price', 'sku', 'station', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'description' => TranslatedText::class,
            'price' => 'integer',
            'station' => Station::class,
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // A company item becomes available in every branch (the owner unticks branches under "Sold at");
        // a branch's own item gets a row in that branch only.
        static::created(fn (self $item) => app(MenuSync::class)->ensureRowsForItem($item));

        // A company item in one branch's category would be missing from every other branch.
        static::saving(function (self $item) {
            // A set has no ticket of its own: each part goes to its own screen.
            $item->type ??= self::SINGLE;
            if ($item->isCombo()) {
                $item->station = Station::Counter;
            }

            $categoryBranch = $item->category_id ? Category::query()->whereKey($item->category_id)->value('branch_id') : null;
            if ($categoryBranch !== null && (int) $categoryBranch !== (int) $item->branch_id) {
                throw new \DomainException('This category belongs to another branch. Pick a company category or one of this branch.');
            }
        });
    }

    /** Description in one language, no fallback (empty = none written). Stored in `description`. */
    protected function descriptionKm(): Attribute
    {
        return Attribute::make(
            get: fn () => ($this->description ?? [])['km'] ?? null,
            set: fn ($value) => ['description' => $this->withLanguage('description', 'km', $value)],
        );
    }

    protected function descriptionEn(): Attribute
    {
        return Attribute::make(
            get: fn () => ($this->description ?? [])['en'] ?? null,
            set: fn ($value) => ['description' => $this->withLanguage('description', 'en', $value)],
        );
    }

    public const SINGLE = 'single';

    /** A set menu: its own price, steps of choices (comboSteps), no option groups or recipe of its own. */
    public const COMBO = 'combo';

    public function isCombo(): bool
    {
        return $this->type === self::COMBO;
    }

    /** Steps of a set ("Pick a drink"), in order, each with its choices. */
    public function comboSteps(): HasMany
    {
        return $this->hasMany(ComboStep::class)->orderBy('sort_order');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function optionGroups(): BelongsToMany
    {
        return $this->belongsToMany(OptionGroup::class)
            ->withPivot('sort_order')
            ->orderByPivot('sort_order');
    }

    /**
     * "Goes well with": items offered in a small pop-up after this one is added.
     * Pivot changes fire no model events, so whoever edits them calls bumpMenuVersion().
     */
    public function suggestions(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class, 'menu_item_suggestions', 'menu_item_id', 'suggested_item_id')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order')
            ->withTimestamps();
    }

    /** What one of this item uses from stock (see RecipeResolver). */
    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->whereNull('option_id')->orderBy('sort_order');
    }

    public function branchSettings(): HasMany
    {
        return $this->hasMany(BranchMenuItem::class);
    }
}
