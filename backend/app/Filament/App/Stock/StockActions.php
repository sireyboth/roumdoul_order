<?php

namespace App\Filament\App\Stock;

use App\Enums\Feature;
use App\Models\Branch;
use App\Models\Ingredient;
use App\Services\Stock\StockSpreadsheet;
use App\Support\BranchScope;
use App\Support\FeatureGate;
use App\Support\StockQty;
use App\Support\Tenant;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * What is left of stock in the back office: the owner only watches (Stock dashboard, Stock
 * movements) and downloads; staff do the stock work on /staff/stock. Recipes stay with the
 * menu, so their import / export is here too.
 */
final class StockActions
{
    public static function allowed(): bool
    {
        return FeatureGate::allows(Feature::Inventory);
    }

    /** Locks an action when the plan has no stock. */
    private static function gate(Action $action): Action
    {
        return $action
            ->disabled(fn () => ! self::allowed())
            ->tooltip(fn () => self::allowed() ? null : FeatureGate::hint(Feature::Inventory));
    }

    /** @return array<int, string> id => name, the branches I may see */
    public static function branchOptions(): array
    {
        return BranchScope::branches(Branch::query())->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    /** "Unit" select for one ingredient: base unit + its bigger units. @return array<string, string> */
    public static function unitOptions(?int $ingredientId): array
    {
        $ingredient = $ingredientId ? Ingredient::query()->with('units')->find($ingredientId) : null;

        if (! $ingredient) {
            return [];
        }

        return collect($ingredient->unitOptions())->mapWithKeys(fn ($u) => [
            (string) ($u['id'] ?? 0) => $u['id'] ? $u['name'].' ('.StockQty::format($u['factor'], $ingredient->base_unit).')' : $u['name'],
        ])->all();
    }

    // ---------------------------------------------------------------- import / export

    public const EXPORT_TYPES = [
        'items' => 'Stock items with stock per branch',
        'recipes' => 'Recipes',
        'movements' => 'Stock movements (every change)',
    ];

    /**
     * Recipes from Excel (on the Menu items list). Stock items and deliveries are imported by
     * staff on the Stock screen.
     */
    public static function importRecipes(): Action
    {
        return self::gate(Action::make('importRecipes'))
            ->label('Import recipes')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading('Import recipes from Excel or CSV')
            ->modalDescription(new HtmlString('Replaces the recipe of each menu item in the file. Tip: <strong>Export recipes</strong> first, edit it in Excel, then import it back.'))
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Import')
            ->schema([
                Placeholder::make('columns')->label('Columns')->content(implode(', ', StockSpreadsheet::RECIPE_COLUMNS)),
                FileUpload::make('file')
                    ->label('File (.xlsx or .csv)')
                    ->storeFiles(false)
                    ->acceptedFileTypes([
                        'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->maxSize(5120)
                    ->required(),
            ])
            ->action(function (array $data) {
                $file = $data['file'];
                $sheet = new StockSpreadsheet(Tenant::current(), BranchScope::ids());
                $count = $sheet->importRecipes($sheet->read($file->getRealPath(), $file->getClientOriginalName()));

                Notification::make()->success()->title('Imported')->body("{$count} recipe lines saved.")->send();
            });
    }

    /** Download recipes only (Menu items list). */
    public static function exportRecipes(): Action
    {
        return self::gate(Action::make('exportRecipes'))
            ->label('Export recipes')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->color('gray')
            ->modalHeading('Export recipes')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Download')
            ->schema([
                Select::make('format')->options(['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV'])->default('xlsx')->required(),
            ])
            ->action(fn (array $data) => (new StockSpreadsheet(Tenant::current(), BranchScope::ids()))->download('recipes', $data['format']));
    }

    public static function export(): Action
    {
        return self::gate(Action::make('export'))
            ->label('Export')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->color('gray')
            ->modalHeading('Export to Excel or CSV')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Download')
            ->schema([
                Select::make('type')->label('What')->options(self::EXPORT_TYPES)->default('items')->required()->live(),
                Select::make('format')->options(['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV'])->default('xlsx')->required(),
                Grid::make(2)->columnSpanFull()->visible(fn (Get $get) => $get('type') === 'movements')->schema([
                    DatePicker::make('from')->native(false)->default(now()->subDays(29)->toDateString())->required(),
                    DatePicker::make('to')->native(false)->default(now()->toDateString())->required(),
                ]),
            ])
            ->action(function (array $data) {
                $from = isset($data['from']) ? Carbon::parse($data['from'])->toDateString() : null;
                $to = isset($data['to']) ? Carbon::parse($data['to'])->toDateString() : null;

                return (new StockSpreadsheet(Tenant::current(), BranchScope::ids()))->download($data['type'], $data['format'], $from, $to);
            });
    }
}
