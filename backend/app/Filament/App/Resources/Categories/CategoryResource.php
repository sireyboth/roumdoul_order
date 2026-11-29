<?php

namespace App\Filament\App\Resources\Categories;

use App\Filament\App\MenuNameFields;
use App\Filament\App\MenuOwnerFields;
use App\Filament\App\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Support\MenuAccess;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name_en';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return MenuNameFields::globalSearchAttributes();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            MenuOwnerFields::belongsTo('category'),
            MenuNameFields::name(placeholders: ['km' => 'កាហ្វេ', 'en' => 'Coffee', 'zh' => '咖啡']),
            FileUpload::make('image_path')->label('Image')->image()->disk(Uploads::disk())->directory('categories')->maxSize(2048),
            Toggle::make('is_active')->label('Show on menu')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->emptyStateIcon(Heroicon::OutlinedRectangleStack)
            ->emptyStateHeading('No categories yet')
            ->emptyStateDescription('Start with groups like Coffee, Tea and Food. Then add menu items to them.')
            ->defaultSort('sort_order')
            // The order is shared by every branch: only the owner changes it.
            ->reorderable(MenuAccess::isOwner() ? 'sort_order' : null)
            ->columns([
                ImageColumn::make('image_path')->label('')->disk(Uploads::disk())->square()->size(40),
                TextColumn::make('name_km')->label('Name')
                    ->description(fn (Category $record) => $record->name_en === $record->name_km ? null : $record->name_en)
                    ->searchable(query: fn (Builder $query, string $search) => MenuNameFields::search($query, $search))
                    ->weight('bold'),
                MenuOwnerFields::column(),
                TextColumn::make('menu_items_count')->label('Items')->counts('menuItems')->badge(),
                ToggleColumn::make('is_active')->label('Shown')
                    ->disabled(fn (Category $record) => ! MenuAccess::canChange($record)),
            ])
            ->filters([MenuOwnerFields::filter()])
            ->recordActions([
                ViewAction::make()->visible(fn (Category $record) => ! MenuAccess::canChange($record)),
                EditAction::make()->visible(fn (Category $record) => MenuAccess::canChange($record)),
                DeleteAction::make()
                    ->visible(fn (Category $record) => MenuAccess::canChange($record))
                    // Deleted items are only soft-deleted and still point at the category (old orders need
                    // them), so the database refuses the delete. Count them too, or the owner gets a crash.
                    ->disabled(fn (Category $record) => $record->menuItems()->withTrashed()->exists())
                    ->tooltip(fn (Category $record) => match (true) {
                        $record->menuItems()->exists() => 'Move or delete its items first',
                        $record->menuItems()->withTrashed()->exists() => 'Kept because old orders use its deleted items. Turn off "Shown" to hide it.',
                        default => null,
                    }),
            ]);
    }

    /** Company categories + those of my branches (owners: everything). */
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
            'index' => ListCategories::route('/'),
        ];
    }
}
