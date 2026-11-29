<?php

namespace App\Filament\App\Resources\MenuItems;

use App\Enums\Feature;
use App\Enums\Station;
use App\Filament\App\MenuNameFields;
use App\Filament\App\MenuOwnerFields;
use App\Filament\App\Resources\MenuItems\Pages\ListMenuItems;
use App\Filament\App\Stock\RecipeFields;
use App\Filament\Shared\Locked;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Category;
use App\Models\MenuItem;
use App\Services\MenuSync;
use App\Support\FeatureGate;
use App\Support\MenuAccess;
use App\Support\Money;
use App\Support\Tenant;
use App\Support\TenantScope;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class MenuItemResource extends Resource
{
    protected static ?string $model = MenuItem::class;

    protected static ?string $navigationLabel = 'Menu items';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name_en';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return [...MenuNameFields::globalSearchAttributes(), 'sku'];
    }

    public static function form(Schema $schema): Schema
    {
        $currency = Tenant::currency();

        // Tabs instead of one long scroll: what customers see first, then settings, options, recipe.
        // A tab with an error opens by itself on Save (Filament sends "expand" to it).
        return $schema->components([
            Tabs::make('menu-item')
                ->columnSpanFull()
                ->tabs([
                    Tab::make('Item')
                        ->icon(Heroicon::OutlinedBookOpen)
                        ->columns(['default' => 1, 'lg' => 3])
                        ->schema([
                            Group::make()
                                ->columnSpan(['lg' => 2])
                                ->columns(['default' => 1, 'sm' => 2])
                                ->schema([
                                    Group::make([MenuOwnerFields::belongsTo('item')])->columnSpanFull(),
                                    ToggleButtons::make('type')
                                        ->label('This is')
                                        ->options([MenuItem::SINGLE => 'One item', MenuItem::COMBO => 'A set menu'])
                                        ->icons([MenuItem::SINGLE => Heroicon::OutlinedCube, MenuItem::COMBO => Heroicon::OutlinedSquares2x2])
                                        ->default(MenuItem::SINGLE)
                                        ->inline()
                                        ->live()
                                        // Sets are a plan feature: without it only "One item" can be picked.
                                        ->disableOptionWhen(fn (string $value) => $value === MenuItem::COMBO && ! FeatureGate::allows(Feature::Combos))
                                        ->helperText(fn (Get $get) => $get('type') === MenuItem::COMBO
                                            ? 'One price for a few items the guest picks, e.g. any coffee + any pastry. Add the steps in the "Set" tab.'
                                            : (FeatureGate::allows(Feature::Combos) ? null : 'Set menus: '.FeatureGate::hint(Feature::Combos)))
                                        ->columnSpanFull(),
                                    MenuNameFields::name(placeholders: ['km' => 'កាហ្វេទឹកដោះគោ', 'en' => 'Iced latte', 'zh' => '冰拿铁']),
                                    Select::make('category_id')
                                        ->label('Category')
                                        ->relationship('category', 'name', fn (Builder $query, Get $get) => self::sameOwner($query, $get('branch_id'))->orderBy('sort_order'))
                                        ->getOptionLabelFromRecordUsing(fn (Model $record) => MenuNameFields::label($record))
                                        ->required()
                                        ->preload(),
                                    TextInput::make('price')
                                        ->label('Price')
                                        ->prefix($currency === 'KHR' ? '៛' : '$')
                                        ->numeric()
                                        ->minValue(0)
                                        ->step($currency === 'KHR' ? 100 : 0.01)
                                        ->required()
                                        ->formatStateUsing(fn ($state) => Money::fromMinor($state, $currency))
                                        ->dehydrateStateUsing(fn ($state) => Money::toMinor($state, $currency)),
                                    MenuNameFields::description(),
                                ]),
                            Group::make()
                                ->schema([
                                    FileUpload::make('image_path')
                                        ->label('Photo')
                                        ->image()
                                        ->imageEditor()
                                        ->disk(Uploads::disk())
                                        ->directory('menu')
                                        ->maxSize(3072),
                                ]),
                        ]),
                    Tab::make('Settings')
                        ->icon(Heroicon::OutlinedCog6Tooth)
                        ->columns(['default' => 1, 'sm' => 2])
                        ->schema([
                            Select::make('station')
                                // A set has no ticket of its own: each part goes to its own screen.
                                ->hidden(fn (Get $get) => $get('type') === MenuItem::COMBO)
                                ->label('Ticket goes to')
                                ->options(Station::class)
                                ->default(Station::Kitchen)
                                ->helperText('"No preparation" = taken straight from the counter (bottled water, cake): never on a screen. A branch can also switch its Kitchen or Bar screen off.')
                                ->required(),
                            Toggle::make('is_active')->label('Show on menu')->default(true),
                            self::soldAtField(),
                            TextInput::make('sku')->label('SKU / code')->maxLength(40),
                        ]),
                    Tab::make('Set')
                        ->icon(Heroicon::OutlinedSquares2x2)
                        ->visible(fn (Get $get) => $get('type') === MenuItem::COMBO)
                        ->schema([
                            Locked::callout(Feature::Combos),
                            Text::make('Each step is one pick, e.g. "Pick a drink" then "Pick a pastry". The guest picks one item per step, with its own choices (size, sugar...). Extra price = added to the set price for that pick.')->color('gray'),
                            Repeater::make('comboSteps')
                                ->relationship()
                                ->orderColumn('sort_order')
                                ->label('Steps')
                                ->addActionLabel('Add step')
                                ->minItems(1)
                                ->required(fn (Get $get) => $get('type') === MenuItem::COMBO)
                                ->collapsible()
                                ->itemLabel(fn (array $state) => collect($state['name'] ?? [])->filter()->first() ?: 'New step')
                                ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => [...$data, 'company_id' => Tenant::id()])
                                ->schema([
                                    MenuNameFields::name(label: 'Step', maxLength: 80, placeholders: ['km' => 'ជ្រើសភេសជ្ជៈ', 'en' => 'Pick a drink', 'zh' => '选择饮品']),
                                    Repeater::make('choices')
                                        ->relationship()
                                        ->orderColumn('sort_order')
                                        ->label('Guest picks one of')
                                        ->addActionLabel('Add choice')
                                        ->minItems(1)
                                        ->grid(['default' => 1, 'lg' => 2])
                                        ->columns(['default' => 1, 'sm' => 3])
                                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => [...$data, 'company_id' => Tenant::id()])
                                        ->schema([
                                            Select::make('menu_item_id')
                                                ->label('Item')
                                                ->options(fn (Get $get, ?Model $record) => MenuNameFields::options(
                                                    self::sameOwner(MenuItem::query(), $get('../../../../branch_id'))
                                                        ->where('type', MenuItem::SINGLE)
                                                        ->orderBy('sort_order'),
                                                ))
                                                ->searchable()
                                                ->required()
                                                ->distinct()
                                                ->columnSpan(['sm' => 2]),
                                            TextInput::make('extra_price')
                                                ->label('Extra price')
                                                ->prefix($currency === 'KHR' ? '៛' : '$')
                                                ->numeric()
                                                ->minValue(0)
                                                ->default(0)
                                                ->step($currency === 'KHR' ? 100 : 0.01)
                                                ->formatStateUsing(fn ($state) => Money::fromMinor($state, $currency))
                                                ->dehydrateStateUsing(fn ($state) => Money::toMinor($state, $currency) ?? 0),
                                        ]),
                                ]),
                        ]),
                    Tab::make('Options & suggestions')
                        ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                        ->schema([
                            Text::make('Choices the customer makes, like size or sugar level. Create them under Menu > Option groups.')->color('gray')
                                ->hidden(fn (Get $get) => $get('type') === MenuItem::COMBO),
                            Select::make('optionGroups')
                                ->hidden(fn (Get $get) => $get('type') === MenuItem::COMBO)
                                ->label('Option groups')
                                ->multiple()
                                ->relationship('optionGroups', 'name', fn (Builder $query, Get $get) => self::sameOwner($query, $get('branch_id'))->orderBy('option_groups.sort_order'))
                                ->getOptionLabelFromRecordUsing(fn (Model $record) => MenuNameFields::label($record))
                                ->preload(),
                            Locked::callout(Feature::Upsell),
                            Group::make()
                                ->disabled(fn () => ! FeatureGate::allows(Feature::Upsell))
                                ->schema([
                                    Select::make('suggestions')
                                        ->label('Suggest with (Goes well with)')
                                        ->helperText('After a customer adds this item, these are suggested in a small pop-up. Pick up to 3, e.g. a pastry for a coffee.')
                                        ->multiple()
                                        ->maxItems(3)
                                        ->relationship(
                                            'suggestions',
                                            'name',
                                            fn (Builder $query, ?Model $record, Get $get) => self::sameOwner($query, $get('branch_id'))
                                                ->when($record, fn (Builder $q) => $q->whereKeyNot($record->getKey()))
                                                ->orderBy('menu_items.sort_order'),
                                        )
                                        ->getOptionLabelFromRecordUsing(fn (Model $record) => MenuNameFields::label($record))
                                        ->saveRelationshipsUsing(function (Model $record, $state) {
                                            $ids = collect($state ?? [])->map(fn ($id) => (int) $id)->unique()->values();
                                            // Only items of this restaurant, never the item itself.
                                            $allowed = self::sameOwner(MenuItem::query(), $record->branch_id)
                                                ->whereKey($ids)
                                                ->whereKeyNot($record->getKey())
                                                ->pluck('id')
                                                ->all();
                                            $record->suggestions()->sync(
                                                $ids->filter(fn ($id) => in_array($id, $allowed))
                                                    ->take(3)
                                                    ->values()
                                                    ->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])
                                                    ->all(),
                                            );
                                        })
                                        ->preload(),
                                ]),
                        ]),
                    Tab::make('Recipe')
                        // A set uses no stock itself: each part takes its own recipe.
                        ->visible(fn (Get $get) => $get('type') !== MenuItem::COMBO)
                        ->icon(Heroicon::OutlinedBeaker)
                        ->schema([RecipeFields::menuItemSection()]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $currency = Tenant::currency();

        return $table
            ->emptyStateIcon(Heroicon::OutlinedBookOpen)
            ->emptyStateHeading('No menu items yet')
            ->emptyStateDescription('Add your first item with a name, price and photo. Make a category first if you have none.')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'branch']))
            ->defaultSort('sort_order')
            // The order is shared by every branch: only the owner changes it.
            ->reorderable(MenuAccess::isOwner() ? 'sort_order' : null)
            ->columns([
                ImageColumn::make('image_path')->label('')->disk(Uploads::disk())->square()->size(44),
                TextColumn::make('name_km')
                    ->label('Item')
                    ->description(fn (MenuItem $record) => $record->name_en)
                    ->searchable(query: fn (Builder $query, string $search) => MenuNameFields::search($query, $search)->orWhere('sku', 'like', "%{$search}%"))
                    ->weight('bold'),
                TextColumn::make('category.name_en')->label('Category')->visibleFrom('md'),
                MenuOwnerFields::column(),
                TextColumn::make('price')
                    ->formatStateUsing(fn ($state) => Money::format($state, $currency))
                    ->sortable(),
                TextColumn::make('station')
                    ->badge()
                    ->state(fn (MenuItem $record) => $record->isCombo() ? 'Set menu' : $record->station)
                    ->color(fn (MenuItem $record) => $record->isCombo() ? 'warning' : 'gray')
                    ->visibleFrom('lg'),
                ToggleColumn::make('is_active')->label('Shown')
                    ->disabled(fn (MenuItem $record) => ! MenuAccess::canChange($record)),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->relationship('category', 'name', fn (Builder $query) => MenuAccess::visible(TenantScope::apply($query))->orderBy('sort_order'))
                    ->getOptionLabelFromRecordUsing(fn (Model $record) => MenuNameFields::label($record)),
                MenuOwnerFields::filter(),
            ])
            ->recordActions([
                // Managers look at company items; the owner changes them.
                ViewAction::make()
                    ->modalWidth(Width::SixExtraLarge)
                    ->visible(fn (MenuItem $record) => ! MenuAccess::canChange($record)),
                ActionGroup::make([
                    self::editAction(),
                    self::shareAction(),
                    DeleteAction::make()->visible(fn (MenuItem $record) => MenuAccess::canChange($record)),
                ]), // hides itself when none of its buttons show
            ]);
    }

    /** Edit opens in a large modal. Option groups and suggestions are saved through pivots, so bump the menu cache key afterwards. */
    public static function editAction(): EditAction
    {
        return EditAction::make()
            ->modalWidth(Width::SixExtraLarge)
            ->visible(fn (MenuItem $record) => MenuAccess::canChange($record))
            ->after(fn (MenuItem $record) => $record->bumpMenuVersion());
    }

    /** Company items + items of my branches (owners: everything). */
    public static function getEloquentQuery(): Builder
    {
        return MenuAccess::visible(parent::getEloquentQuery());
    }

    /** A manager with no branch ticked has nowhere to put an item. */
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

    /**
     * Rows an item of this owner may use (category, option groups, "Goes well with"):
     * a company item only company rows (every branch must have them), a branch item
     * the company's plus its own branch's.
     */
    public static function sameOwner(Builder $query, mixed $branchId): Builder
    {
        $query = TenantScope::apply($query);

        return filled($branchId) ? $query->forBranch((int) $branchId) : $query->whereNull($query->getModel()->qualifyColumn('branch_id'));
    }

    /** "Sold at" for a company item: one tick per branch (= "Sold here" on the branch page). */
    public static function soldAtField(): CheckboxList
    {
        return CheckboxList::make('sold_at')
            ->label('Sold at')
            ->options(fn () => Branch::query()->where('company_id', Tenant::id())->orderBy('sort_order')->pluck('name', 'id')->all())
            ->default(fn () => Branch::query()->where('company_id', Tenant::id())->pluck('id')->all())
            ->bulkToggleable()
            ->visible(fn (Get $get) => MenuAccess::isOwner() && blank($get('branch_id')) && Branch::query()->where('company_id', Tenant::id())->count() > 1)
            ->dehydrated(false)
            ->loadStateFromRelationshipsUsing(fn (CheckboxList $component, MenuItem $record) => $component->state(
                $record->branchSettings()->where('is_available', true)->pluck('branch_id')->all(),
            ))
            ->saveRelationshipsUsing(fn (MenuItem $record, $state) => self::saveSoldAt($record, $state ?? []));
    }

    /** @param  array<int|string>  $branchIds */
    public static function saveSoldAt(MenuItem $record, array $branchIds): void
    {
        if (! $record->isCompanyWide()) {
            return;
        }
        $wanted = array_map('intval', $branchIds);
        app(MenuSync::class)->ensureRowsForItem($record);
        // One model save per changed row, so each branch's menu cache key moves.
        $record->branchSettings()->get()->each(function (BranchMenuItem $row) use ($wanted) {
            $row->is_available = in_array((int) $row->branch_id, $wanted, true);
            $row->save();
        });
    }

    /**
     * Owner: a branch's own item that sells well becomes a company item, then the owner
     * ticks where it is sold. Its category and option groups must be company ones too.
     */
    public static function shareAction(): Action
    {
        return Action::make('share')
            ->label('Make it a company item')
            ->icon(Heroicon::OutlinedBuildingStorefront)
            ->visible(fn (MenuItem $record) => MenuAccess::isOwner() && ! $record->isCompanyWide())
            ->modalDescription('Every branch can then sell it. Only you can change it afterwards; branches can still set their own price or mark it sold out.')
            ->schema(fn (MenuItem $record) => [
                Select::make('category_id')
                    ->label('Company category')
                    ->helperText($record->category?->isCompanyWide() ? null : '"'.$record->category?->name_en.'" belongs to one branch. Pick a company category.')
                    ->options(fn () => Category::query()->where('company_id', Tenant::id())->whereNull('branch_id')->orderBy('sort_order')->get()->mapWithKeys(fn (Category $c) => [$c->id => MenuNameFields::label($c)]))
                    ->default($record->category?->isCompanyWide() ? $record->category_id : null)
                    ->required(),
                CheckboxList::make('sold_at')
                    ->label('Sold at')
                    ->options(fn () => Branch::query()->where('company_id', Tenant::id())->orderBy('sort_order')->pluck('name', 'id')->all())
                    ->default([(int) $record->branch_id])
                    ->bulkToggleable()
                    ->required(),
            ])
            ->action(function (MenuItem $record, array $data) {
                // Branch-only option groups go with it, or other branches could not take the order.
                $record->optionGroups()->whereNotNull('option_groups.branch_id')->get()
                    ->each(fn ($group) => $group->update(['branch_id' => null]));
                $record->update(['branch_id' => null, 'category_id' => (int) $data['category_id']]);
                self::saveSoldAt($record, $data['sold_at'] ?? []);
                Notification::make()->success()->title("{$record->name_en} is now a company item")->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenuItems::route('/'),
        ];
    }
}
