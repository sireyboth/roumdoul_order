<?php

namespace App\Filament\App;

use App\Support\MenuLanguages;
use App\Support\Tenant;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One input per language the restaurant uses (Restaurant settings > Menu languages), for the
 * JSON name columns of categories, menu items, option groups and options. The first language
 * is the main one and is required; the others fall back to it on the guest's phone.
 */
final class MenuNameFields
{
    /** @return list<string> */
    public static function languages(): array
    {
        return MenuLanguages::of(Tenant::current());
    }

    /**
     * @param  array<string, string>  $placeholders  language => example
     */
    public static function name(string $field = 'name', string $label = 'Name', int $maxLength = 120, array $placeholders = []): Grid
    {
        return self::grid(array_map(
            fn (string $lang, int $i) => TextInput::make("{$field}.{$lang}")
                ->label($label.' ('.MenuLanguages::LABELS[$lang].')')
                ->placeholder($placeholders[$lang] ?? null)
                ->required($i === 0)
                ->maxLength($maxLength)
                ->helperText($i === 0 ? null : self::fallbackHint()),
            self::languages(),
            array_keys(self::languages()),
        ));
    }

    public static function description(): Grid
    {
        return self::grid(array_map(
            fn (string $lang) => Textarea::make("description.{$lang}")
                ->label('Description ('.MenuLanguages::LABELS[$lang].')')
                ->rows(2)
                ->maxLength(1000),
            self::languages(),
        ));
    }

    /** "Latte · ឡាតេ": the label a dropdown shows for a menu row. */
    public static function label(Model $record): string
    {
        $main = $record->nameIn(self::languages()[0]);
        $english = $record->nameIn('en');

        return $main === $english ? $main : "{$english} · {$main}";
    }

    /**
     * id => label for a dropdown, in the query's order (sort_order when it has none).
     *
     * @return Collection<int, string>
     */
    public static function options(Builder $query): Collection
    {
        if (empty($query->getQuery()->orders)) {
            $query->orderBy('sort_order');
        }

        return $query->get()->mapWithKeys(fn (Model $record) => [$record->getKey() => self::label($record)]);
    }

    /** Back-office search boxes look in every language. */
    public static function search(Builder $query, string $search): Builder
    {
        return $query->whereNameLike($search);
    }

    /** @return list<string> */
    public static function globalSearchAttributes(): array
    {
        return array_map(fn (string $code) => "name->{$code}", array_keys(MenuLanguages::SUPPORTED));
    }

    private static function fallbackHint(): string
    {
        $main = MenuLanguages::LABELS[self::languages()[0]];

        return "Empty: guests see the {$main} name.";
    }

    /** @param  array<int, mixed>  $fields */
    private static function grid(array $fields): Grid
    {
        return Grid::make(['default' => 1, 'sm' => min(count($fields), 3)])
            ->schema($fields)
            ->columnSpanFull();
    }
}
