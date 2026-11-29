<?php

namespace App\Filament\App\Resources\OptionGroups;

use App\Enums\Feature;
use App\Filament\App\MenuNameFields;
use App\Filament\App\MenuOwnerFields;
use App\Filament\App\Resources\OptionGroups\Pages\ListOptionGroups;
use App\Filament\App\Stock\RecipeFields;
use App\Models\OptionGroup;
use App\Support\FeatureGate;
use App\Support\MenuAccess;
use App\Support\Money;
use App\Support\Tenant;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class OptionGroupResource extends Resource
{
    protected static ?string $model = OptionGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Option groups';

    protected static ?string $recordTitleAttribute = 'name_en';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return MenuNameFields::globalSearchAttributes();
    }

    /** One line for a folded choice: "50% sugar · ស្ករ ៥០% · +$0.50 · Pre-selected · Hidden". */
    private static function choiceSummary(array $state, string $currency): string
    {
        // The label can see the stored value (an int in minor units) or the form value (dollars:
        // a float, or the text being typed). For riel both are the same number.
        $price = $state['price_delta'] ?? 0;
        $minor = match (true) {
            is_int($price) => $price,
            is_numeric($price) => Money::toMinor($price, $currency),
            default => 0,
        };

        return collect([
            ...array_values(array_filter((array) ($state['name'] ?? []), 'filled')),
            $minor ? '+'.Money::format($minor, $currency) : null,
            ! empty($state['is_default']) ? 'Pre-selected' : null,
            array_key_exists('is_active', $state) && ! $state['is_active'] ? 'Hidden' : null,
        ])->filter()->implode(' · ') ?: 'New choice';
    }

    public static function form(Schema $schema): Schema
    {
        $currency = Tenant::currency();

        return $schema->components([
            Grid::make(2)->columnSpanFull()->schema([
                MenuOwnerFields::belongsTo('option group')->columnSpanFull(),
                MenuNameFields::name(maxLength: 80, placeholders: ['km' => 'កម្រិតស្ករ', 'en' => 'Sugar level', 'zh' => '甜度']),
                TextInput::make('min_select')
                    ->label('Customer must pick at least')
                    ->numeric()->integer()->minValue(0)->maxValue(10)->default(1)->required()
                    ->helperText('0 = optional, 1 = required'),
                TextInput::make('max_select')
                    ->label('Customer can pick at most')
                    ->numeric()->integer()->maxValue(20)->default(1)->required()
                    ->minValue(fn (Get $get) => max(1, (int) $get('min_select'))),
            ]),
            Repeater::make('options')
                ->relationship()
                ->orderColumn('sort_order')
                ->label('Choices')
                ->addActionLabel('Add choice')
                ->minItems(1)
                ->columnSpanFull()
                // Two choices side by side on wide screens, so a group of 6 is 3 rows, not 6 tall cards.
                ->grid(['default' => 1, 'lg' => 2])
                ->columns(['default' => 1, 'sm' => 2])
                // Editing a group: choices start folded to one line each ("Large · +$0.50 · Pre-selected"); tap to open.
                ->collapsible()
                ->collapsed(fn (string $operation) => $operation === 'edit')
                ->itemLabel(fn (array $state) => self::choiceSummary($state, $currency))
                ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => [...$data, 'company_id' => Tenant::id()])
                ->schema([
                    MenuNameFields::name(label: 'Choice', maxLength: 80, placeholders: ['km' => 'ស្ករ ៥០%', 'en' => '50% sugar', 'zh' => '半糖']),
                    TextInput::make('price_delta')
                        ->label('Extra price')
                        ->prefix($currency === 'KHR' ? '៛' : '$')
                        ->numeric()
                        ->default(0)
                        ->step($currency === 'KHR' ? 100 : 0.01)
                        ->formatStateUsing(fn ($state) => Money::fromMinor($state, $currency))
                        ->dehydrateStateUsing(fn ($state) => Money::toMinor($state, $currency) ?? 0),
                    // The two switches side by side, lined up with the inputs.
                    Grid::make(2)->schema([
                        Toggle::make('is_default')->label('Pre-selected')->inline(false),
                        Toggle::make('is_active')->label('Available')->default(true)->inline(false),
                    ]),
                    // Extra stock this choice uses, or a swap ("Oat milk" instead of milk).
                    RecipeFields::repeater(true)
                        ->visible(fn () => FeatureGate::allows(Feature::Inventory))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->emptyStateHeading('No option groups yet')
            ->emptyStateDescription('Choices customers make, like Size or Sugar level. Make one, then pick it on a menu item.')
            ->defaultSort('sort_order')
            ->reorderable(MenuAccess::isOwner() ? 'sort_order' : null)
            ->columns([
                TextColumn::make('name_km')->label('Group')
                    ->description(fn (OptionGroup $record) => $record->name_en === $record->name_km ? null : $record->name_en)
                    ->searchable(query: fn (Builder $query, string $search) => MenuNameFields::search($query, $search))
                    ->weight('bold'),
                TextColumn::make('rule')
                    ->label('Rule')
                    ->state(fn (OptionGroup $record) => match (true) {
                        $record->min_select === 1 && $record->max_select === 1 => 'Pick 1 (required)',
                        $record->min_select === 0 && $record->max_select === 1 => 'Pick 0 or 1',
                        default => "Pick {$record->min_select} to {$record->max_select}",
                    })
                    ->visibleFrom('md'),
                MenuOwnerFields::column(),
                TextColumn::make('options_count')->label('Choices')->counts('options')->badge(),
                TextColumn::make('menu_items_count')->label('Used by items')->counts('menuItems')->visibleFrom('lg'),
            ])
            ->filters([MenuOwnerFields::filter()])
            ->recordActions([
                ViewAction::make()
                    ->modalWidth(Width::FiveExtraLarge)
                    ->visible(fn (OptionGroup $record) => ! MenuAccess::canChange($record)),
                EditAction::make()
                    ->modalWidth(Width::FiveExtraLarge)
                    ->visible(fn (OptionGroup $record) => MenuAccess::canChange($record))
                    ->after(fn (OptionGroup $record) => $record->bumpMenuVersion()),
                DeleteAction::make()->visible(fn (OptionGroup $record) => MenuAccess::canChange($record)),
            ]);
    }

    /** Company option groups + those of my branches (owners: everything). */
    public static function getEloquentQuery(): Builder
    {
        return MenuAccess::visible(parent::getEloquentQuery());
    }

    public static function canCreate(): bool
    {
        return MenuAccess::isOwner() || MenuAccess::branchOptions() !== [];
    }

    public static function canEdit(Model $record): bool
    {
        return MenuAccess::canChange($record);
    }

    public static function canDelete(Model $record): bool
    {
        return MenuAccess::canChange($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOptionGroups::route('/'),
        ];
    }
}
