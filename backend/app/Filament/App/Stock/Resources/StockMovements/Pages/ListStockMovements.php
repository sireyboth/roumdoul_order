<?php

namespace App\Filament\App\Stock\Resources\StockMovements\Pages;

use App\Filament\App\Stock\Resources\StockMovements\StockMovementResource;
use App\Filament\App\Stock\StockActions;
use Filament\Resources\Pages\ListRecords;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [StockActions::export()];
    }
}
