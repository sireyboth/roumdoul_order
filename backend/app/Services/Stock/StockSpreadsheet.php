<?php

namespace App\Services\Stock;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\RecipeLine;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReceipt;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Money;
use App\Support\StockQty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Stock in and out of spreadsheets, CSV or Excel (.xlsx). The same columns go out and come
 * back in, so an owner can export, edit in Excel and import again.
 *
 * - items:     the stock list (units like "bottle=500; box=24 bottle"), + stock per branch on export
 * - recipes:   what each menu item / option uses
 * - stock_in:  a delivery (import only; becomes one stock-in)
 * - movements: every change in a date range (export only)
 *
 * Every query is limited to one company (and the branches the person may see).
 */
class StockSpreadsheet
{
    public const ITEM_COLUMNS = ['Name', 'Khmer name', 'Group', 'SKU', 'Base unit', 'Units', 'Minimum', 'Track expiry', 'Shelf life (days)', 'Supplier'];

    public const RECIPE_COLUMNS = ['Menu item', 'Option', 'Uses', 'Quantity', 'Unit', 'Instead of'];

    public const STOCK_IN_COLUMNS = ['Item', 'Quantity', 'Unit', 'Cost', 'Expires on'];

    /** @param  array<int, int>|null  $branchIds  null = every branch */
    public function __construct(private Company $company, private ?array $branchIds = null) {}

    // ---------------------------------------------------------------- export

    public function download(string $type, string $format, ?string $from = null, ?string $to = null): BinaryFileResponse
    {
        $rows = match ($type) {
            'items' => $this->itemRows(),
            'recipes' => $this->recipeRows(),
            'movements' => $this->movementRows($from ?? now()->subDays(30)->toDateString(), $to ?? now()->toDateString()),
            'stock_in_template' => $this->stockInTemplate(),
        };

        $name = Str::slug($this->company->slug.'-stock-'.$type.($type === 'movements' ? "-{$from}-to-{$to}" : '-'.now()->format('Y-m-d')));

        return $this->write($rows, $format, $name);
    }

    /** @param  iterable<array<int, mixed>>  $rows */
    public function write(iterable $rows, string $format, string $name): BinaryFileResponse
    {
        $format = $format === 'csv' ? 'csv' : 'xlsx';
        $path = tempnam(sys_get_temp_dir(), 'stock').'.'.$format;
        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
        }

        $writer->close();

        return response()->download($path, "{$name}.{$format}")->deleteFileAfterSend();
    }

    /** @return iterable<array<int, mixed>> */
    public function itemRows(): iterable
    {
        $branches = $this->branches();
        $header = self::ITEM_COLUMNS;
        foreach ($branches as $branch) {
            $header[] = "Stock {$branch->name} (base unit)";
            $header[] = "Stock {$branch->name} (shown)";
            $header[] = "Value {$branch->name}";
        }
        yield $header;

        $levels = StockLevel::query()->whereIn('branch_id', $branches->pluck('id'))->get()->groupBy('ingredient_id');

        foreach (Ingredient::query()->where('company_id', $this->company->id)->with(['units', 'defaultSupplier'])->orderBy('group')->orderBy('name')->cursor() as $ingredient) {
            $row = [
                $ingredient->name,
                $ingredient->name_km,
                $ingredient->group,
                $ingredient->sku,
                $ingredient->base_unit,
                self::unitsText($ingredient),
                $ingredient->min_level ? (float) StockQty::decimal($ingredient->min_level) : '',
                $ingredient->track_expiry ? 'yes' : 'no',
                $ingredient->shelf_life_days,
                $ingredient->defaultSupplier?->name,
            ];

            foreach ($branches as $branch) {
                $level = $levels->get($ingredient->id)?->firstWhere('branch_id', $branch->id);
                $row[] = (float) StockQty::decimal($level?->quantity ?? 0);
                $row[] = $ingredient->format($level?->quantity ?? 0);
                $row[] = (float) Money::fromMinor($level?->value ?? 0, $this->company->currency);
            }

            yield $row;
        }
    }

    /** @return iterable<array<int, mixed>> */
    public function recipeRows(): iterable
    {
        yield self::RECIPE_COLUMNS;

        $lines = RecipeLine::query()
            ->where('company_id', $this->company->id)
            ->with(['menuItem', 'option.group', 'ingredient.units', 'unit', 'replaces'])
            ->orderBy('menu_item_id')->orderBy('option_id')->orderBy('sort_order')
            ->get();

        foreach ($lines as $line) {
            $factor = $line->unit?->factor ?? StockQty::ONE;
            yield [
                $line->menuItem?->name_en,
                $line->option ? $line->option->group?->name_en.': '.$line->option->name_en : null,
                $line->ingredient?->name,
                (float) StockQty::decimal($line->quantity, $factor),
                $line->unit?->name ?? $line->ingredient?->base_unit,
                $line->replaces?->name,
            ];
        }
    }

    /** @return iterable<array<int, mixed>> */
    public function movementRows(string $from, string $to): iterable
    {
        yield ['Business day', 'Time', 'Branch', 'Item', 'Type', 'Change', 'Unit', 'Change (shown)', 'Stock after', 'Value', 'Batch', 'Expires on', 'Order', 'Supplier', 'By', 'Approved by', 'Reason'];

        $query = StockMovement::query()
            ->where('company_id', $this->company->id)
            ->whereIn('branch_id', $this->branches()->pluck('id'))
            ->whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to)
            ->with(['branch', 'ingredient.units', 'batch', 'order', 'supplier', 'user', 'approvedBy'])
            ->orderBy('id');

        foreach ($query->cursor() as $m) {
            yield [
                $m->business_date->toDateString(),
                $m->created_at?->setTimezone($this->company->timezone)->format('Y-m-d H:i'),
                $m->branch?->name,
                $m->ingredient?->name,
                $m->typeLabel(),
                (float) StockQty::decimal($m->quantity),
                $m->ingredient?->base_unit,
                ($m->quantity > 0 ? '+' : '-').$m->ingredient?->format(abs($m->quantity)),
                (float) StockQty::decimal($m->balance_after),
                (float) Money::fromMinor($m->value, $this->company->currency),
                $m->batch?->code,
                $m->batch?->expires_on?->toDateString(),
                $m->order ? '#'.$m->order->number : null,
                $m->supplier?->name,
                $m->user?->name,
                $m->approvedBy?->name,
                $m->reason,
            ];
        }
    }

    /** @return iterable<array<int, mixed>> */
    public function stockInTemplate(): iterable
    {
        yield self::STOCK_IN_COLUMNS;

        foreach (Ingredient::query()->where('company_id', $this->company->id)->where('is_active', true)->with('units')->orderBy('group')->orderBy('name')->get() as $ingredient) {
            $unit = $ingredient->units->firstWhere('is_purchase', true) ?? $ingredient->units->sortByDesc('factor')->first();
            yield [$ingredient->name, '', $unit?->name ?? $ingredient->base_unit, '', ''];
        }
    }

    /** "bottle=500; box=24 bottle" */
    public static function unitsText(Ingredient $ingredient): string
    {
        return $ingredient->units->sortBy('factor')->map(function (IngredientUnit $u) use ($ingredient) {
            $size = $u->size ?: StockQty::decimal($u->factor);
            $of = $u->size && $u->size_unit && $u->size_unit !== $ingredient->base_unit ? ' '.$u->size_unit : '';

            return "{$u->name}={$size}{$of}".($u->is_purchase ? ' (buy)' : '');
        })->implode('; ');
    }

    // ---------------------------------------------------------------- import

    /** @return array<int, array<string, string>> rows keyed by lower-case header */
    public function read(string $path, ?string $originalName = null): array
    {
        $ext = strtolower(pathinfo($originalName ?? $path, PATHINFO_EXTENSION));
        $reader = $ext === 'csv' || $ext === 'txt' ? new CsvReader : new XlsxReader;

        try {
            $reader->open($path);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'Could not open this file. Please use .xlsx or .csv.']);
        }

        $rows = [];
        $header = null;

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $values = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : trim((string) $v), $row->toArray());

                if ($header === null) {
                    $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))), $values);

                    continue;
                }

                if (implode('', $values) === '') {
                    continue;
                }

                $rows[] = array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), ''));
            }
            break; // first sheet only
        }

        $reader->close();

        if ($rows === [] || count($rows) > 5000) {
            throw ValidationException::withMessages(['file' => $rows === [] ? 'The file has no rows under the header.' : 'Please import at most 5,000 rows at a time.']);
        }

        return $rows;
    }

    /**
     * Adds new items and updates existing ones (matched by name). Returns [created, updated].
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array{0:int, 1:int}
     */
    public function importItems(array $rows): array
    {
        $created = $updated = 0;

        DB::transaction(function () use ($rows, &$created, &$updated) {
            foreach ($rows as $i => $row) {
                $line = $i + 2;
                $name = mb_substr($row['name'] ?? '', 0, 120);
                $base = mb_substr($row['base unit'] ?? '', 0, 20);

                if ($name === '' || $base === '') {
                    throw ValidationException::withMessages(['file' => "Row {$line}: Name and Base unit are needed."]);
                }

                $supplier = filled($row['supplier'] ?? null)
                    ? Supplier::query()->firstOrCreate(['company_id' => $this->company->id, 'name' => mb_substr($row['supplier'], 0, 120)])
                    : null;

                $ingredient = Ingredient::query()->where('company_id', $this->company->id)->where('name', $name)->first();
                $data = [
                    'company_id' => $this->company->id,
                    'name' => $name,
                    'name_km' => ($row['khmer name'] ?? '') ?: null,
                    'group' => ($row['group'] ?? '') ?: null,
                    'sku' => ($row['sku'] ?? '') ?: null,
                    'base_unit' => $base,
                    'min_level' => filled($row['minimum'] ?? null) ? StockQty::toMilli($row['minimum'], StockQty::ONE, 'file') : 0,
                    'track_expiry' => in_array(strtolower($row['track expiry'] ?? ''), ['yes', 'y', '1', 'true'], true),
                    'shelf_life_days' => filled($row['shelf life (days)'] ?? null) ? (int) $row['shelf life (days)'] : null,
                    'default_supplier_id' => $supplier?->id,
                ];

                if ($ingredient) {
                    $ingredient->update($data);
                    $updated++;
                } else {
                    $ingredient = Ingredient::query()->create($data + ['is_active' => true]);
                    $created++;
                }

                if (filled($row['units'] ?? null)) {
                    $this->importUnits($ingredient, $row['units'], $line);
                }
            }
        });

        return [$created, $updated];
    }

    /** "bottle=500; box=24 bottle (buy)" → unit rows (kept in that order so a box can use bottle). */
    private function importUnits(Ingredient $ingredient, string $text, int $line): void
    {
        foreach (array_filter(array_map('trim', explode(';', $text))) as $part) {
            if (! preg_match('/^(.+?)\s*=\s*([\d.]+)\s*([^()]*?)\s*(\(buy\))?$/i', $part, $m)) {
                throw ValidationException::withMessages(['file' => "Row {$line}: write units like \"bottle=500; box=24 bottle\"."]);
            }

            IngredientUnit::query()->updateOrCreate(
                ['ingredient_id' => $ingredient->id, 'name' => trim($m[1])],
                ['company_id' => $ingredient->company_id, 'size' => $m[2], 'size_unit' => trim($m[3]) ?: null, 'is_purchase' => ! empty($m[4])],
            );
        }
    }

    /**
     * Replaces the recipe of every menu item / option named in the file. Returns lines written.
     *
     * @param  array<int, array<string, string>>  $rows
     */
    public function importRecipes(array $rows): int
    {
        $items = MenuItem::query()->where('company_id', $this->company->id)->get();
        $options = Option::query()->where('company_id', $this->company->id)->with('group')->get();
        $ingredients = Ingredient::query()->where('company_id', $this->company->id)->with('units')->get()->keyBy(fn ($i) => mb_strtolower($i->name));
        $count = 0;

        DB::transaction(function () use ($rows, $items, $options, $ingredients, &$count) {
            $cleared = [];

            foreach ($rows as $i => $row) {
                $line = $i + 2;
                $item = $items->first(fn ($m) => mb_strtolower($m->name_en) === mb_strtolower($row['menu item'] ?? '') || $m->name_km === ($row['menu item'] ?? ''));
                $optionText = $row['option'] ?? '';
                $option = null;

                if ($optionText !== '') {
                    [$groupName, $optionName] = str_contains($optionText, ':') ? array_map('trim', explode(':', $optionText, 2)) : [null, trim($optionText)];
                    $option = $options->first(fn (Option $o) => mb_strtolower($o->name_en) === mb_strtolower($optionName) && ($groupName === null || mb_strtolower((string) $o->group?->name_en) === mb_strtolower($groupName)));
                }

                if (! $item && ! $option) {
                    throw ValidationException::withMessages(['file' => "Row {$line}: no menu item or option called \"".($row['menu item'] ?: $optionText).'".']);
                }

                $ingredient = $ingredients->get(mb_strtolower($row['uses'] ?? ''));
                if (! $ingredient) {
                    throw ValidationException::withMessages(['file' => "Row {$line}: \"{$row['uses']}\" is not in your stock list. Import the items first."]);
                }

                $unitName = $row['unit'] ?? '';
                $unit = $unitName === '' || $unitName === $ingredient->base_unit ? null : $ingredient->units->firstWhere('name', $unitName);
                if ($unitName !== '' && $unitName !== $ingredient->base_unit && ! $unit) {
                    throw ValidationException::withMessages(['file' => "Row {$line}: {$ingredient->name} has no unit \"{$unitName}\"."]);
                }

                // Item + option = that choice on that item only; option alone = on any item.
                $key = ($option ? "o{$option->id}" : '').($item ? "m{$item->id}" : '');
                if (! isset($cleared[$key])) {
                    RecipeLine::query()
                        ->where(fn ($q) => $option ? $q->where('option_id', $option->id) : $q->whereNull('option_id'))
                        ->where(fn ($q) => $item ? $q->where('menu_item_id', $item->id) : $q->whereNull('menu_item_id'))
                        ->delete();
                    $cleared[$key] = 0;
                }

                $replaces = filled($row['instead of'] ?? null) ? $ingredients->get(mb_strtolower($row['instead of'])) : null;

                RecipeLine::query()->create([
                    'company_id' => $this->company->id,
                    'menu_item_id' => $item?->id,
                    'option_id' => $option?->id,
                    'ingredient_id' => $ingredient->id,
                    'quantity' => StockQty::toMilli($row['quantity'] ?? '', $unit?->factor ?? StockQty::ONE, 'file'),
                    'ingredient_unit_id' => $unit?->id,
                    'replaces_ingredient_id' => $replaces?->id,
                    'sort_order' => $cleared[$key]++,
                ]);
                $count++;
            }
        });

        return $count;
    }

    /**
     * A delivery from a file: one stock-in at $branch. Empty quantity rows are skipped, so the
     * template (every item listed) can be filled in partly.
     *
     * @param  array<int, array<string, string>>  $rows
     */
    public function importStockIn(Branch $branch, array $rows, ?User $by, ?Supplier $supplier, ?string $reference): StockReceipt
    {
        abort_unless($branch->company_id === $this->company->id, 403);

        $ingredients = Ingredient::query()->where('company_id', $this->company->id)->with('units')->get()->keyBy(fn ($i) => mb_strtolower($i->name));
        $lines = [];

        foreach ($rows as $i => $row) {
            if (($row['quantity'] ?? '') === '') {
                continue;
            }

            $line = $i + 2;
            $ingredient = $ingredients->get(mb_strtolower($row['item'] ?? ''));
            if (! $ingredient) {
                throw ValidationException::withMessages(['file' => "Row {$line}: \"{$row['item']}\" is not in your stock list."]);
            }

            $unitName = $row['unit'] ?? '';
            $unit = $unitName === '' || $unitName === $ingredient->base_unit ? null : $ingredient->units->firstWhere('name', $unitName);
            if ($unitName !== '' && $unitName !== $ingredient->base_unit && ! $unit) {
                throw ValidationException::withMessages(['file' => "Row {$line}: {$ingredient->name} has no unit \"{$unitName}\"."]);
            }

            $lines[] = [
                'ingredient_id' => $ingredient->id,
                'quantity' => $row['quantity'],
                'unit_id' => $unit?->id,
                'cost' => filled($row['cost'] ?? null) ? Money::toMinor($row['cost'], $this->company->currency) : 0,
                'expires_on' => filled($row['expires on'] ?? null) ? Carbon::parse($row['expires on'])->toDateString() : null,
            ];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['file' => 'Type a quantity on at least one row.']);
        }

        return app(StockService::class)->receive($branch, $lines, $by, $supplier, $reference, 'Imported from a file', null, 'import');
    }

    /** @return Collection<int, Branch> */
    private function branches()
    {
        return Branch::query()->where('company_id', $this->company->id)
            ->when($this->branchIds !== null, fn ($q) => $q->whereIn('id', $this->branchIds))
            ->orderBy('sort_order')->get();
    }
}
