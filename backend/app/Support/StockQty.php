<?php

namespace App\Support;

use App\Models\IngredientUnit;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Stock quantities, like Money for amounts: integers, never floats.
 *
 * Every quantity is stored in THOUSANDTHS of the ingredient's base unit ("milli"):
 * base ml → 30 ml = 30000, 0.5 ml = 500. A unit's factor is how many milli base units
 * ONE of it holds: bottle of 500 ml = 500000; box of 24 bottles = 12000000.
 */
final class StockQty
{
    /** One base unit. */
    public const ONE = 1000;

    /** Base units we suggest (the smallest unit you count in). */
    public const BASE_UNITS = [
        'g' => 'g (gram) - beans, sugar, powder, meat',
        'ml' => 'ml (millilitre) - milk, syrup, sauce',
        'pcs' => 'pcs (piece) - cups, eggs, bread, straws',
        'kg' => 'kg (kilogram)',
        'L' => 'L (litre)',
        'slice' => 'slice',
        'sheet' => 'sheet',
        'portion' => 'portion',
    ];

    /** Bigger units we suggest when adding one (any other name can be typed). */
    public const PACK_UNITS = [
        'kg', 'L', 'bottle', 'can', 'box', 'carton', 'pack', 'bag', 'sack', 'tray', 'jar', 'tub',
        'sachet', 'roll', 'dozen', 'case', 'gallon', 'shot', 'scoop', 'slice', 'cup', 'tbsp', 'tsp',
    ];

    /**
     * Units whose size we know from the base unit: base => [unit => base units in one].
     * Used to fill in "1 kg = 1000 g" for the owner.
     */
    public const KNOWN = [
        'g' => ['kg' => '1000', 'mg' => '0.001', 'lb' => '453.592', 'oz' => '28.35'],
        'kg' => ['g' => '0.001'],
        'ml' => ['L' => '1000', 'l' => '1000', 'cl' => '10', 'gallon' => '3785.41', 'tbsp' => '15', 'tsp' => '5', 'shot' => '30'],
        'L' => ['ml' => '0.001'],
        'pcs' => ['dozen' => '12'],
    ];

    /** "2.5" (in a unit of $factor) → milli base units. Up to 3 decimals; refuses anything else. */
    public static function toMilli(string|int|float|null $amount, int $factor = self::ONE, string $field = 'quantity'): int
    {
        $amount = trim((string) $amount);

        if (! preg_match('/^-?\d{1,12}(\.\d{1,3})?$/', $amount)) {
            throw ValidationException::withMessages([$field => 'Please type a number like 2 or 2.5.']);
        }

        // Thousandths of the typed number, then × factor / 1000, rounded.
        $negative = str_starts_with($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '-')), 2, '');
        $thousandths = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
        $milli = intdiv($thousandths * $factor + 500, 1000);

        return $negative ? -$milli : $milli;
    }

    /** Milli → "12.5" (in units of $factor), no trailing zeros. */
    public static function decimal(int $milli, int $factor = self::ONE): string
    {
        $negative = $milli < 0;
        // Thousandths of the unit, rounded.
        $thousandths = intdiv(abs($milli) * 1000 + intdiv($factor, 2), max(1, $factor));
        $text = intdiv($thousandths, 1000).'.'.str_pad((string) ($thousandths % 1000), 3, '0', STR_PAD_LEFT);
        $text = rtrim(rtrim($text, '0'), '.');

        return ($negative && $text !== '0' ? '-' : '').$text;
    }

    /** A known size for a unit, as a decimal of base units ("1000" for kg on g), or null. */
    public static function knownSize(string $base, string $unit): ?string
    {
        return self::KNOWN[$base][$unit] ?? null;
    }

    /** "1,250 ml" */
    public static function format(int $milli, string $baseUnit): string
    {
        $text = self::decimal($milli);
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-')), 2, null);

        return (str_starts_with($text, '-') ? '-' : '').number_format((int) $whole).($fraction ? '.'.$fraction : '').' '.$baseUnit;
    }

    /**
     * The stock in whole big units first: "1 box 2 bottle 120 ml". Below zero or with no
     * bigger units it is just the base amount.
     *
     * @param  Collection<int, IngredientUnit>|iterable<IngredientUnit>  $units
     */
    public static function breakdown(int $milli, string $baseUnit, iterable $units): string
    {
        $units = collect($units)->filter(fn ($u) => $u->factor > self::ONE)->sortByDesc('factor');

        if ($milli <= 0 || $units->isEmpty()) {
            return self::format($milli, $baseUnit);
        }

        $parts = [];
        $left = $milli;

        foreach ($units as $unit) {
            $count = intdiv($left, $unit->factor);
            if ($count > 0) {
                $parts[] = number_format($count).' '.$unit->name;
                $left -= $count * $unit->factor;
            }
        }

        if ($left > 0 || $parts === []) {
            $parts[] = self::format($left, $baseUnit);
        }

        return implode(' ', $parts);
    }
}
