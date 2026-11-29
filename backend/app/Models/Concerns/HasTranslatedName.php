<?php

namespace App\Models\Concerns;

use App\Casts\TranslatedText;
use App\Support\MenuLanguages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Menu names in several languages, stored in one JSON column `name` ({"km", "en", "zh"}).
 *
 * `name_km`, `name_en`, `name_zh` are shortcuts: reading gives the best name for that language
 * (Khmer and English fall back to each other, so staff screens and exports always get text),
 * writing sets that one language. Database queries must use `name->en` (or whereNameLike()),
 * because those columns no longer exist.
 */
trait HasTranslatedName
{
    public function initializeHasTranslatedName(): void
    {
        $this->mergeCasts(['name' => TranslatedText::class]);
        $this->mergeFillable(['name', 'name_km', 'name_en', 'name_zh']);
    }

    public function nameIn(string $lang): string
    {
        return MenuLanguages::pick($this->name, $lang);
    }

    protected function nameKm(): Attribute
    {
        return $this->nameShortcut('km');
    }

    protected function nameEn(): Attribute
    {
        return $this->nameShortcut('en');
    }

    /** Chinese only: no fallback, empty means "not translated". */
    protected function nameZh(): Attribute
    {
        return Attribute::make(
            get: fn () => ($this->name ?? [])['zh'] ?? null,
            set: fn ($value) => ['name' => $this->withLanguage('name', 'zh', $value)],
        );
    }

    /** Search every language (back-office search boxes). */
    public function scopeWhereNameLike(Builder $query, string $search): Builder
    {
        $like = '%'.$search.'%';

        return $query->where(function (Builder $q) use ($like) {
            foreach (array_keys(MenuLanguages::SUPPORTED) as $code) {
                $q->orWhere($q->qualifyColumn('name').'->'.$code, 'like', $like);
            }
        });
    }

    /**
     * No return type on purpose: Laravel treats every method declared as returning Attribute
     * as an accessor of its own.
     *
     * @return Attribute<string, string|null>
     */
    private function nameShortcut(string $lang)
    {
        return Attribute::make(
            get: fn () => MenuLanguages::pick($this->name, $lang),
            set: fn ($value) => ['name' => $this->withLanguage('name', $lang, $value)],
        );
    }

    /** The JSON column with one language changed (empty removes it). */
    protected function withLanguage(string $column, string $lang, $value): string
    {
        $names = $this->{$column} ?? [];
        $names = is_array($names) ? $names : [];
        $names[$lang] = $value;

        return json_encode(MenuLanguages::normalize($names), JSON_UNESCAPED_UNICODE);
    }
}
