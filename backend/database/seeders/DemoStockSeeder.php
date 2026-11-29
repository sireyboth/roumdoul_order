<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Ingredient;
use App\Models\IngredientUnit;
use App\Models\MenuItem;
use App\Models\Option;
use App\Models\RecipeLine;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Stock\StockService;
use App\Support\StockQty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Demo café stock: ingredients with bigger units, recipes, a delivery, a stock keeper. */
class DemoStockSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->where('slug', 'demo-cafe')->first();
        if (! $company || Ingredient::query()->where('company_id', $company->id)->exists()) {
            return;
        }

        $branch = $company->branches()->first();

        $user = User::query()->firstOrCreate(['email' => 'stock@roumdoul.test'], ['name' => 'Demo Stock', 'password' => 'password']);
        if (! $company->memberships()->where('user_id', $user->id)->exists()) {
            $company->memberships()->create(['user_id' => $user->id, 'role' => 'stock', 'is_active' => true]);
        }

        $dairy = Supplier::query()->create(['company_id' => $company->id, 'name' => 'Phnom Penh Dairy', 'phone' => '012 345 678']);
        $market = Supplier::query()->create(['company_id' => $company->id, 'name' => 'Orussey Market', 'telegram' => '@orussey_fresh']);
        $coffeeCo = Supplier::query()->create(['company_id' => $company->id, 'name' => 'Mondulkiri Coffee Co.']);

        // name => [km, group, base, min, track expiry, shelf days, supplier, units [name, size, of, buy]]
        $defs = [
            'Fresh milk' => ['ទឹកដោះគោស្រស់', 'Dairy', 'ml', 4000, true, 7, $dairy, [['bottle', '1000', null, false], ['box', '12', 'bottle', true]]],
            'Condensed milk' => ['ទឹកដោះគោខាប់', 'Dairy', 'g', 1200, true, 180, $dairy, [['can', '390', null, false], ['box', '48', 'can', true]]],
            'Coffee beans' => ['គ្រាប់កាហ្វេ', 'Coffee', 'g', 1000, true, 90, $coffeeCo, [['kg', '1000', null, false], ['bag', '1', 'kg', true]]],
            'Tea leaves' => ['ស្លឹកតែ', 'Tea', 'g', 300, false, null, $market, [['pack', '500', null, true]]],
            'Sugar syrup' => ['ទឹកស្ករ', 'Syrup', 'ml', 750, false, null, $market, [['bottle', '750', null, true]]],
            'Tapioca pearls' => ['គ្រាប់ពពុះ', 'Tea', 'g', 500, true, 30, $market, [['bag', '1000', null, true]]],
            'Lemon' => ['ក្រូចឆ្មា', 'Fruit', 'pcs', 10, true, 10, $market, [['bag', '50', null, true]]],
            'Cup 16oz' => ['កែវ 16oz', 'Packaging', 'pcs', 100, false, null, $market, [['sleeve', '50', null, false], ['box', '20', 'sleeve', true]]],
            'Rice' => ['អង្ករ', 'Kitchen', 'g', 5000, false, null, $market, [['kg', '1000', null, false], ['sack', '25', 'kg', true]]],
            'Egg' => ['ពងមាន់', 'Kitchen', 'pcs', 30, true, 14, $market, [['tray', '30', null, true]]],
            'Pork' => ['សាច់ជ្រូក', 'Kitchen', 'g', 1000, true, 3, $market, [['kg', '1000', null, true]]],
            'Baguette' => ['នំប៉័ង', 'Kitchen', 'pcs', 10, true, 2, $market, [['bag', '10', null, true]]],
        ];

        $ing = [];
        foreach ($defs as $name => [$km, $group, $base, $min, $expiry, $shelf, $supplier, $units]) {
            $ingredient = Ingredient::query()->create([
                'company_id' => $company->id, 'name' => $name, 'name_km' => $km, 'group' => $group, 'base_unit' => $base,
                'min_level' => $min * StockQty::ONE, 'track_expiry' => $expiry, 'shelf_life_days' => $shelf,
                'default_supplier_id' => $supplier->id, 'is_active' => true,
            ]);
            foreach ($units as $i => [$unit, $size, $of, $buy]) {
                IngredientUnit::query()->create(['ingredient_id' => $ingredient->id, 'name' => $unit, 'size' => $size, 'size_unit' => $of, 'is_purchase' => $buy, 'sort_order' => $i]);
            }
            $ing[$name] = $ingredient;
        }

        $item = fn (string $en) => MenuItem::query()->where('company_id', $company->id)->where('name->en', $en)->first();
        $option = fn (string $en) => Option::query()->where('company_id', $company->id)->where('name->en', $en)->first();
        $line = function (?MenuItem $menuItem, ?Option $opt, string $ingredient, string $qty) use ($ing, $company) {
            RecipeLine::query()->create([
                'company_id' => $company->id, 'menu_item_id' => $menuItem?->id, 'option_id' => $opt?->id,
                'ingredient_id' => $ing[$ingredient]->id, 'quantity' => StockQty::toMilli($qty),
            ]);
        };

        $recipes = [
            'Iced Khmer coffee' => ['Coffee beans' => '20', 'Condensed milk' => '40', 'Cup 16oz' => '1'],
            'Iced latte' => ['Coffee beans' => '18', 'Fresh milk' => '180', 'Sugar syrup' => '15', 'Cup 16oz' => '1'],
            'Hot Americano' => ['Coffee beans' => '18', 'Cup 16oz' => '1'],
            'Bubble milk tea' => ['Tea leaves' => '10', 'Fresh milk' => '150', 'Tapioca pearls' => '50', 'Sugar syrup' => '20', 'Cup 16oz' => '1'],
            'Iced lemon tea' => ['Tea leaves' => '8', 'Lemon' => '1', 'Sugar syrup' => '20', 'Cup 16oz' => '1'],
            'Fried rice' => ['Rice' => '200', 'Egg' => '1', 'Pork' => '80'],
            'Num pang (baguette)' => ['Baguette' => '1', 'Pork' => '60'],
        ];
        foreach ($recipes as $en => $uses) {
            foreach ($uses as $name => $qty) {
                $line($item($en), null, $name, $qty);
            }
        }

        // Choices: on any drink, or only on one item.
        $line(null, $option('Extra shot'), 'Coffee beans', '18');
        $line(null, $option('Milk foam'), 'Fresh milk', '40');
        $line($item('Iced latte'), $option('Large'), 'Fresh milk', '60');
        $line($item('Iced Khmer coffee'), $option('Large'), 'Condensed milk', '15');
        $line($item('Bubble milk tea'), $option('Large'), 'Fresh milk', '60');
        $line($item('Bubble milk tea'), $option('Large'), 'Tapioca pearls', '20');

        // One delivery so the screens have something to show; a few items low or expiring.
        $stock = app(StockService::class);
        $today = Carbon::parse($branch->businessDate());
        $unit = fn (string $name, string $u) => $ing[$name]->units()->where('name', $u)->value('id');
        $stock->receive($branch, [
            ['ingredient_id' => $ing['Fresh milk']->id, 'quantity' => '1', 'unit_id' => $unit('Fresh milk', 'box'), 'cost' => 2400, 'expires_on' => $today->copy()->addDays(5)->toDateString()],
            ['ingredient_id' => $ing['Condensed milk']->id, 'quantity' => '12', 'unit_id' => $unit('Condensed milk', 'can'), 'cost' => 1500],
        ], $user, $dairy, 'INV-1024');
        $stock->receive($branch, [
            ['ingredient_id' => $ing['Coffee beans']->id, 'quantity' => '3', 'unit_id' => $unit('Coffee beans', 'bag'), 'cost' => 4500],
        ], $user, $coffeeCo);
        $stock->receive($branch, [
            ['ingredient_id' => $ing['Tea leaves']->id, 'quantity' => '2', 'unit_id' => $unit('Tea leaves', 'pack'), 'cost' => 600],
            ['ingredient_id' => $ing['Sugar syrup']->id, 'quantity' => '4', 'unit_id' => $unit('Sugar syrup', 'bottle'), 'cost' => 800],
            ['ingredient_id' => $ing['Tapioca pearls']->id, 'quantity' => '1', 'unit_id' => $unit('Tapioca pearls', 'bag'), 'cost' => 250, 'expires_on' => $today->copy()->addDays(2)->toDateString()],
            ['ingredient_id' => $ing['Lemon']->id, 'quantity' => '12', 'unit_id' => null, 'cost' => 300],
            ['ingredient_id' => $ing['Cup 16oz']->id, 'quantity' => '1', 'unit_id' => $unit('Cup 16oz', 'box'), 'cost' => 3000],
            ['ingredient_id' => $ing['Rice']->id, 'quantity' => '1', 'unit_id' => $unit('Rice', 'sack'), 'cost' => 2500],
            ['ingredient_id' => $ing['Egg']->id, 'quantity' => '1', 'unit_id' => $unit('Egg', 'tray'), 'cost' => 450],
            ['ingredient_id' => $ing['Pork']->id, 'quantity' => '1.5', 'unit_id' => $unit('Pork', 'kg'), 'cost' => 900, 'expires_on' => $today->copy()->subDay()->toDateString()],
            ['ingredient_id' => $ing['Baguette']->id, 'quantity' => '1', 'unit_id' => $unit('Baguette', 'bag'), 'cost' => 300],
        ], $user, $market);

        $this->command?->info('Stock screen (/staff/stock): stock@roumdoul.test / password');
    }
}
