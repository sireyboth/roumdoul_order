<?php

namespace App\Filament\App\Stock;

use App\Enums\Feature;
use App\Filament\App\MenuNameFields;
use App\Filament\Shared\Locked;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\MenuItem;
use App\Services\Stock\StockService;
use App\Support\FeatureGate;
use App\Support\Money;
use App\Support\StockQty;
use App\Support\Tenant;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * "Uses from stock" on a menu item (its recipe) and on each option (extra or swap).
 * The owner types the amount in any unit of the ingredient (30 ml, 1 bottle); it is
 * saved in milli base units, so stock maths stays exact.
 */
final class RecipeFields
{
    public static function menuItemSection(): Section
    {
        // Has its own "Recipe" tab on the menu item form, so it is not collapsible any more.
        return Section::make('Recipe (uses from stock)')
            ->description('What ONE of this item uses. Each order takes it out of stock automatically. Extras for sizes and add-ons go on the option (Menu > Option groups).')
            ->columnSpanFull()
            ->schema([
                Locked::callout(Feature::Inventory),
                Group::make()
                    ->disabled(fn () => ! FeatureGate::allows(Feature::Inventory))
                    ->schema([
                        self::repeater(false),
                        Placeholder::make('recipe_cost')
                            ->label('Cost of one (at the last purchase price)')
                            ->content(fn (Get $get) => self::costText($get('recipeLines') ?? [], (string) $get('price'))),
                    ]),
            ]);
    }

    public static function repeater(bool $forOption): Repeater
    {
        $fields = [
            Select::make('ingredient_id')
                ->label('Item from stock')
                ->options(fn () => Ingredient::query()->where('company_id', Tenant::id())->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('ingredient_unit_id', '0'))
                ->columnSpan(['lg' => $forOption ? 3 : 5]),
            TextInput::make('quantity')
                ->label('Amount')
                ->numeric()
                ->minValue(0.001)
                ->required()
                ->live(onBlur: true)
                ->formatStateUsing(fn ($state, $record) => $record && $state !== null ? StockQty::decimal((int) $state, $record->unit?->factor ?? StockQty::ONE) : $state)
                ->columnSpan(['lg' => 2]),
            Select::make('ingredient_unit_id')
                ->label('Unit')
                ->options(fn (Get $get) => StockActions::unitOptions((int) $get('ingredient_id')))
                ->default('0')
                ->selectablePlaceholder(false)
                ->live()
                ->formatStateUsing(fn ($state) => (string) ($state ?? 0))
                ->columnSpan(['lg' => $forOption ? 2 : 3]),
        ];

        if ($forOption) {
            $fields[] = Select::make('menu_item_id')
                ->label('Only on')
                ->placeholder('Any item')
                ->options(fn () => MenuItem::query()->where('company_id', Tenant::id())->orderBy('name->en')->get()->mapWithKeys(fn (MenuItem $m) => [$m->id => MenuNameFields::label($m)]))
                ->searchable()
                ->columnSpan(['lg' => 3]);
            $fields[] = Select::make('replaces_ingredient_id')
                ->label('Instead of')
                ->placeholder('Nothing (it is extra)')
                ->options(fn () => Ingredient::query()->where('company_id', Tenant::id())->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->columnSpan(['lg' => 2]);
        }

        $toMilli = function (array $data): array {
            $unitId = (int) ($data['ingredient_unit_id'] ?? 0) ?: null;
            $factor = $unitId ? (IngredientUnit::query()->whereKey($unitId)->where('ingredient_id', $data['ingredient_id'])->value('factor') ?? StockQty::ONE) : StockQty::ONE;

            return [
                ...$data,
                'company_id' => Tenant::id(),
                'ingredient_unit_id' => $unitId && $factor !== StockQty::ONE ? $unitId : ($unitId ?: null),
                'quantity' => StockQty::toMilli((string) $data['quantity'], $factor),
            ];
        };

        return Repeater::make('recipeLines')
            ->relationship()
            ->hiddenLabel(! $forOption)
            ->label($forOption ? 'Uses from stock' : null)
            ->addActionLabel($forOption ? 'Add stock used by this choice' : 'Add ingredient')
            ->defaultItems(0)
            ->orderColumn('sort_order')
            ->collapsible($forOption)
            ->collapsed($forOption)
            ->columns(['default' => 2, 'lg' => $forOption ? 12 : 10])
            ->itemLabel(fn (array $state) => self::lineLabel($state))
            ->mutateRelationshipDataBeforeCreateUsing($toMilli)
            ->mutateRelationshipDataBeforeSaveUsing($toMilli)
            ->schema($fields);
    }

    /** "Fresh milk · 180 ml" */
    private static function lineLabel(array $state): ?string
    {
        $ingredient = filled($state['ingredient_id'] ?? null) ? Ingredient::query()->with('units')->find($state['ingredient_id']) : null;

        if (! $ingredient) {
            return null;
        }

        $unit = collect($ingredient->unitOptions())->firstWhere('id', (int) ($state['ingredient_unit_id'] ?? 0) ?: null);

        return $ingredient->name.(filled($state['quantity'] ?? null) ? ' · '.$state['quantity'].' '.($unit['name'] ?? $ingredient->base_unit) : '');
    }

    /** "$0.42 · 19% of the price" */
    public static function costText(array $lines, ?string $price): string
    {
        $branch = Branch::query()->where('company_id', Tenant::id())->orderBy('sort_order')->first();
        if (! $branch || $lines === []) {
            return '—';
        }

        $currency = Tenant::currency();
        $stock = app(StockService::class);
        $total = 0;

        foreach ($lines as $line) {
            if (blank($line['ingredient_id'] ?? null) || blank($line['quantity'] ?? null) || ! is_numeric($line['quantity'])) {
                continue;
            }
            $unitId = (int) ($line['ingredient_unit_id'] ?? 0) ?: null;
            $factor = $unitId ? (IngredientUnit::query()->whereKey($unitId)->value('factor') ?? StockQty::ONE) : StockQty::ONE;
            $total += $stock->lastCost($branch->id, (int) $line['ingredient_id'], StockQty::toMilli((string) $line['quantity'], $factor));
        }

        $priceMinor = is_numeric($price) ? Money::toMinor($price, $currency) : null;

        return Money::format($total, $currency).($priceMinor ? ' · '.round($total * 100 / $priceMinor).'% of the price' : '').' (sizes and extras not included)';
    }
}
