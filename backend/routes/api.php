<?php

use App\Http\Controllers\Api\PublicMenuController;
use App\Http\Controllers\Api\PublicOrderController;
use App\Http\Controllers\Api\PublicPlanController;
use App\Http\Controllers\Api\StaffAuthController;
use App\Http\Controllers\Api\StaffBoardController;
use App\Http\Controllers\Api\StaffCashierController;
use App\Http\Controllers\Api\StaffFloorController;
use App\Http\Controllers\Api\StaffHistoryController;
use App\Http\Controllers\Api\StaffPrintController;
use App\Http\Controllers\Api\StaffShiftController;
use App\Http\Controllers\Api\StaffStockController;
use App\Http\Controllers\Api\StaffStockSetupController;
use App\Http\Controllers\Office\ContextController;
use App\Http\Controllers\Office\MenuController;
use App\Http\Controllers\Office\OfficeAuthController;
use App\Http\Controllers\Office\SalesController;
use App\Http\Controllers\Office\SetupController;
use App\Http\Controllers\Office\StockPlanController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['ok' => true]);

// Price list for the public start page.
Route::get('/public/plans', [PublicPlanController::class, 'index'])->middleware('throttle:public-site');

// Customers: no login. Everything is found from the table's QR token.
Route::prefix('public/tables/{token}')
    ->where(['token' => '[A-Za-z0-9]{16,40}'])
    ->group(function () {
        Route::get('/', [PublicMenuController::class, 'show'])->middleware('throttle:public-read');
        Route::get('/session', [PublicOrderController::class, 'session'])->middleware('throttle:public-read');
        Route::post('/orders', [PublicOrderController::class, 'store'])->middleware('throttle:public-write');
        Route::post('/requests', [PublicOrderController::class, 'requestService'])->middleware('throttle:public-write');
        Route::post('/feedback', [PublicOrderController::class, 'feedback'])->middleware('throttle:public-write');
    });

// Staff screens (kitchen, waiter, cashier): Sanctum bearer tokens.
Route::prefix('staff')->group(function () {
    Route::post('/login', [StaffAuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [StaffAuthController::class, 'me']);
        Route::post('/logout', [StaffAuthController::class, 'logout']);
        Route::post('/broadcasting/auth', [StaffAuthController::class, 'broadcastAuth']);
        Route::get('/branches/{branch}/board', [StaffBoardController::class, 'board']);
        Route::get('/branches/{branch}/menu', [StaffBoardController::class, 'menu']);
        Route::post('/branches/{branch}/menu/{menuItemId}/sold-out', [StaffBoardController::class, 'soldOut'])->whereNumber('menuItemId');
        Route::post('/orders/{order}/status', [StaffBoardController::class, 'updateStatus']);
        Route::post('/requests/{serviceRequest}/done', [StaffBoardController::class, 'resolveRequest']);

        // Cashier: tables, bills, payments (B2)
        Route::get('/branches/{branch}/tables', [StaffCashierController::class, 'tables']);
        Route::post('/sessions/{session}/bill', [StaffCashierController::class, 'openBill']);
        Route::get('/bills/{bill}', [StaffCashierController::class, 'showBill']);
        Route::post('/bills/{bill}/discounts', [StaffCashierController::class, 'addDiscount']);
        Route::post('/bills/{bill}/discounts/{adjustment}/remove', [StaffCashierController::class, 'removeDiscount']);
        Route::post('/bills/{bill}/payments', [StaffCashierController::class, 'pay']);
        Route::post('/bills/{bill}/void', [StaffCashierController::class, 'void']);
        Route::post('/payments/{payment}/refund', [StaffCashierController::class, 'refund']);

        // Cash drawer shifts (B3)
        Route::get('/branches/{branch}/shift', [StaffShiftController::class, 'current']);
        Route::post('/branches/{branch}/shift', [StaffShiftController::class, 'open']);
        Route::post('/shifts/{shift}/movements', [StaffShiftController::class, 'movement']);
        Route::post('/shifts/{shift}/close', [StaffShiftController::class, 'close']);

        // Printing (B4)
        Route::get('/bills/{bill}/receipt', [StaffPrintController::class, 'receipt']);
        Route::get('/orders/{order}/ticket', [StaffPrintController::class, 'ticket']);

        // Floor plan (table layout): everyone at the branch sees it, owners/managers edit it
        Route::get('/branches/{branch}/floor-plan', [StaffFloorController::class, 'show']);
        Route::put('/branches/{branch}/floor-plan', [StaffFloorController::class, 'update']);

        // History: one business day of bills (cashiers and up) or orders (everyone)
        Route::get('/branches/{branch}/history/bills', [StaffHistoryController::class, 'bills']);
        Route::get('/branches/{branch}/history/orders', [StaffHistoryController::class, 'orders']);

        // Stock: list + alerts, stock in, waste, counts (Feature::Inventory), no PIN
        Route::get('/branches/{branch}/stock', [StaffStockController::class, 'index']);
        Route::post('/branches/{branch}/stock/receive', [StaffStockController::class, 'receive']);
        Route::post('/branches/{branch}/stock/waste', [StaffStockController::class, 'waste']);
        Route::post('/branches/{branch}/stock/count', [StaffStockController::class, 'count']);
        Route::post('/branches/{branch}/stock/items/{ingredientId}/units', [StaffStockController::class, 'addUnit'])->whereNumber('ingredientId');
        Route::get('/branches/{branch}/stock/items/{ingredientId}/movements', [StaffStockController::class, 'movements'])->whereNumber('ingredientId');
        Route::get('/stock-receipts/{receipt}/labels', [StaffStockController::class, 'labels']);

        // Stock setup (staff do it, the owner only watches): items, suppliers, history, Excel
        Route::get('/branches/{branch}/stock/items', [StaffStockSetupController::class, 'items']);
        Route::post('/branches/{branch}/stock/items', [StaffStockSetupController::class, 'createItem']);
        Route::put('/branches/{branch}/stock/items/{ingredientId}', [StaffStockSetupController::class, 'updateItem'])->whereNumber('ingredientId');
        Route::get('/branches/{branch}/stock/suppliers', [StaffStockSetupController::class, 'suppliers']);
        Route::post('/branches/{branch}/stock/suppliers', [StaffStockSetupController::class, 'createSupplier']);
        Route::put('/branches/{branch}/stock/suppliers/{supplierId}', [StaffStockSetupController::class, 'updateSupplier'])->whereNumber('supplierId');
        Route::get('/branches/{branch}/stock/history', [StaffStockSetupController::class, 'history']);
        Route::post('/branches/{branch}/stock/import', [StaffStockSetupController::class, 'import']);
        Route::get('/branches/{branch}/stock/export', [StaffStockSetupController::class, 'export']);

        // Waiter takes an order for a table (B2)
        Route::get('/branches/{branch}/order-menu', [StaffCashierController::class, 'orderMenu']);
        Route::post('/branches/{branch}/tables/{table}/orders', [StaffCashierController::class, 'placeOrder']);
    });
});

// Back office for owners and managers (Next.js /office): Sanctum bearer tokens with the `office` ability.
Route::prefix('office')->group(function () {
    Route::post('/login', [OfficeAuthController::class, 'login'])->middleware('throttle:office-auth');
    Route::post('/register', [OfficeAuthController::class, 'register'])->middleware('throttle:office-auth');
    Route::post('/forgot-password', [OfficeAuthController::class, 'forgot'])->middleware('throttle:office-auth');
    Route::post('/reset-password', [OfficeAuthController::class, 'reset'])->middleware('throttle:office-auth');

    Route::middleware(['auth:sanctum', 'abilities:office'])->group(function () {
        Route::get('/me', [OfficeAuthController::class, 'me']);
        Route::post('/logout', [OfficeAuthController::class, 'logout']);
        Route::put('/profile', [OfficeAuthController::class, 'profile']);
        Route::post('/companies', [OfficeAuthController::class, 'createCompany']);

        Route::prefix('c/{company}')->where(['company' => '[a-z0-9\-]+'])->middleware('office')->group(function () {
            Route::get('/context', [ContextController::class, 'show']);
            Route::get('/dashboard', [ContextController::class, 'dashboard']);

            // Sales
            Route::get('/orders', [SalesController::class, 'orders']);
            Route::get('/orders/{id}', [SalesController::class, 'order'])->whereNumber('id');
            Route::post('/orders/{id}/cancel', [SalesController::class, 'cancel'])->whereNumber('id');
            Route::get('/daily-sales', [SalesController::class, 'daily']);
            Route::get('/daily-sales/export', [SalesController::class, 'export']);
            Route::get('/shifts', [SalesController::class, 'shifts']);
            Route::get('/shifts/{id}', [SalesController::class, 'shift'])->whereNumber('id');
            Route::get('/feedback', [SalesController::class, 'feedback']);
            Route::get('/compare', [SalesController::class, 'compare']);

            // Menu
            Route::get('/menu/lookups', [MenuController::class, 'lookups']);
            Route::post('/menu/recipe-cost', [MenuController::class, 'recipeCost']);
            Route::get('/categories', [MenuController::class, 'categories']);
            Route::post('/categories', [MenuController::class, 'saveCategory']);
            Route::post('/categories/reorder', [MenuController::class, 'reorderCategories']);
            Route::post('/categories/{id}', [MenuController::class, 'saveCategory'])->whereNumber('id');
            Route::post('/categories/{id}/active', [MenuController::class, 'toggleCategory'])->whereNumber('id');
            Route::delete('/categories/{id}', [MenuController::class, 'deleteCategory'])->whereNumber('id');
            Route::get('/menu-items', [MenuController::class, 'items']);
            Route::post('/menu-items', [MenuController::class, 'saveItem']);
            Route::post('/menu-items/reorder', [MenuController::class, 'reorderItems']);
            Route::get('/menu-items/recipes/columns', [MenuController::class, 'recipeColumns']);
            Route::get('/menu-items/recipes/export', [MenuController::class, 'exportRecipes']);
            Route::post('/menu-items/recipes/import', [MenuController::class, 'importRecipes']);
            Route::get('/menu-items/{id}', [MenuController::class, 'item'])->whereNumber('id');
            Route::post('/menu-items/{id}', [MenuController::class, 'saveItem'])->whereNumber('id');
            Route::post('/menu-items/{id}/active', [MenuController::class, 'toggleItem'])->whereNumber('id');
            Route::post('/menu-items/{id}/share', [MenuController::class, 'shareItem'])->whereNumber('id');
            Route::delete('/menu-items/{id}', [MenuController::class, 'deleteItem'])->whereNumber('id');
            Route::get('/option-groups', [MenuController::class, 'groups']);
            Route::post('/option-groups', [MenuController::class, 'saveGroup']);
            Route::post('/option-groups/reorder', [MenuController::class, 'reorderGroups']);
            Route::get('/option-groups/{id}', [MenuController::class, 'group'])->whereNumber('id');
            Route::put('/option-groups/{id}', [MenuController::class, 'saveGroup'])->whereNumber('id');
            Route::delete('/option-groups/{id}', [MenuController::class, 'deleteGroup'])->whereNumber('id');

            // Stock (view only) and the plan
            Route::get('/stock', [StockPlanController::class, 'stock']);
            Route::get('/stock/export', [StockPlanController::class, 'stockExport']);
            Route::get('/stock/movements', [StockPlanController::class, 'movements']);
            Route::get('/plan', [StockPlanController::class, 'plan']);
            Route::get('/plan/quote', [StockPlanController::class, 'quote']);
            Route::post('/plan/change', [StockPlanController::class, 'changePlan']);
            Route::post('/plan/proof', [StockPlanController::class, 'sendProof']);
            Route::post('/plan/keep', [StockPlanController::class, 'cancelDowngrade']);

            // Setup
            Route::get('/branches', [SetupController::class, 'branches']);
            Route::post('/branches', [SetupController::class, 'saveBranch']);
            Route::post('/branches/reorder', [SetupController::class, 'reorderBranches']);
            Route::post('/branches/map-link', [SetupController::class, 'mapLink']);
            Route::get('/branches/{id}', [SetupController::class, 'branch'])->whereNumber('id');
            Route::put('/branches/{id}', [SetupController::class, 'saveBranch'])->whereNumber('id');
            Route::post('/branches/{id}/active', [SetupController::class, 'toggleBranch'])->whereNumber('id');
            Route::delete('/branches/{id}', [SetupController::class, 'deleteBranch'])->whereNumber('id');
            Route::get('/branches/{branchId}/areas', [SetupController::class, 'areas'])->whereNumber('branchId');
            Route::post('/branches/{branchId}/areas', [SetupController::class, 'saveArea'])->whereNumber('branchId');
            Route::post('/branches/{branchId}/areas/reorder', [SetupController::class, 'reorderAreas'])->whereNumber('branchId');
            Route::put('/branches/{branchId}/areas/{id}', [SetupController::class, 'saveArea'])->whereNumber(['branchId', 'id']);
            Route::delete('/branches/{branchId}/areas/{id}', [SetupController::class, 'deleteArea'])->whereNumber(['branchId', 'id']);
            Route::get('/branches/{branchId}/menu', [SetupController::class, 'branchMenu'])->whereNumber('branchId');
            Route::put('/branches/{branchId}/menu/{id}', [SetupController::class, 'updateBranchMenu'])->whereNumber(['branchId', 'id']);
            Route::get('/tables', [SetupController::class, 'tables']);
            Route::post('/tables', [SetupController::class, 'saveTable']);
            Route::post('/tables/many', [SetupController::class, 'addManyTables']);
            Route::post('/tables/delete', [SetupController::class, 'deleteTables']);
            Route::post('/tables/reorder', [SetupController::class, 'reorderTables']);
            Route::put('/tables/{id}', [SetupController::class, 'saveTable'])->whereNumber('id');
            Route::post('/tables/{id}/active', [SetupController::class, 'toggleTable'])->whereNumber('id');
            Route::post('/tables/{id}/new-qr', [SetupController::class, 'newQr'])->whereNumber('id');
            Route::get('/tables/{id}/qr', [SetupController::class, 'qr'])->whereNumber('id');
            Route::get('/staff', [SetupController::class, 'staff']);
            Route::post('/staff', [SetupController::class, 'saveStaff']);
            Route::put('/staff/{id}', [SetupController::class, 'saveStaff'])->whereNumber('id');
            Route::post('/staff/{id}/active', [SetupController::class, 'toggleStaff'])->whereNumber('id');
            Route::delete('/staff/{id}', [SetupController::class, 'removeStaff'])->whereNumber('id');
            Route::get('/settings', [SetupController::class, 'settings']);
            Route::post('/settings', [SetupController::class, 'saveSettings']);
        });
    });
});
