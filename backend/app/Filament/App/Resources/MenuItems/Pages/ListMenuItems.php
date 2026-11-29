<?php

namespace App\Filament\App\Resources\MenuItems\Pages;

use App\Filament\App\Resources\MenuItems\MenuItemResource;
use App\Filament\App\Stock\StockActions;
use App\Models\MenuItem;
use App\Support\MenuAccess;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListMenuItems extends ListRecords
{
    protected static string $resource = MenuItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->modalWidth(Width::SixExtraLarge)
                // Option groups are attached after the item is saved; refresh the menu cache key again.
                ->after(fn (MenuItem $record) => $record->bumpMenuVersion()),
            // Recipes (what each item uses from stock) belong to the menu, so they stay here.
            // Import rewrites recipes of company items too: owner only. Everyone may export.
            ActionGroup::make([StockActions::importRecipes()->visible(fn () => MenuAccess::isOwner()), StockActions::exportRecipes()])
                ->label('Recipes')->icon('heroicon-o-beaker')->button()->color('gray')
                ->visible(fn () => StockActions::allowed()),
        ];
    }
}
