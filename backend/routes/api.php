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
