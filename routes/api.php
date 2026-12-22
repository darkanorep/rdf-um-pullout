<?php

use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('login', [\App\Http\Controllers\AuthController::class, 'login']);
Route::group(['middleware' => ['auth:sanctum']], function () {

    Route::prefix('truncate')->group(function () {
        Route::post('stocks', [\App\Http\Controllers\StockController::class, 'truncate']);
    });

    Route::resource('users', \App\Http\Controllers\UserController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('roles', \App\Http\Controllers\RoleController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('items', \App\Http\Controllers\ItemController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('categories', \App\Http\Controllers\CategoryController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('units-of-measurement', \App\Http\Controllers\UnitOfMeasurementController::class)->only(['index', 'store', 'show', 'update', 'destroy'])
        ->parameters(['units-of-measurement' => 'unitOfMeasurement']);
    Route::resource('warehouses', \App\Http\Controllers\WarehouseController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('customers', \App\Http\Controllers\CustomerController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('suppliers', \App\Http\Controllers\SupplierController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::post('account-titles/sync', [\App\Http\Controllers\AccountTitleController::class, 'sync']);
    Route::get('account-titles', [\App\Http\Controllers\AccountTitleController::class, 'index']);
    Route::post('charges/sync', [\App\Http\Controllers\ChargeController::class, 'sync']);
    Route::get('charges', [\App\Http\Controllers\ChargeController::class, 'index']);

    Route::resource('stocks', \App\Http\Controllers\StockController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('misc-receipts', \App\Http\Controllers\MiscellaneousReceiptController::class)
        ->parameters(['misc-receipts' => 'miscellaneousReceipt'])
        ->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::resource('move-orders', \App\Http\Controllers\MoveOrderController::class)
//        ->parameters(['move-orders' => 'moveOrder'])
        ->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::get('stock-on-hand', [\App\Http\Controllers\StockController::class, 'getStockOnHand']);
    Route::get('warehouse-stock-on-hand', [\App\Http\Controllers\StockController::class, 'getWarehouseStockOnHand']);
    Route::get('stock-on-hand-summary', [StockController::class, 'stockOnHandSummary']);
    Route::get('warehouse-stock-on-hand-summary', [StockController::class, 'stockOnHandWarehouseSummary']);
    Route::get('/stock-on-hand-summary/export', [StockController::class, 'exportStockHistory']);
    Route::get('/warehouse-stock-on-hand-summary/export', [StockController::class, 'exportStockWarehouseSummary']);
    Route::resource('misc-issues', \App\Http\Controllers\MiscellaneousController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);

    Route::prefix('transfers')->controller(
        \App\Http\Controllers\TransferController::class
    )->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::post('/{bondedWarehouse}/accept', 'accept')
            ->whereNumber('bondedWarehouse');
        Route::post('/{bondedWarehouse}/reject', 'reject')
            ->whereNumber('bondedWarehouse');
    });

    Route::post('logout', [\App\Http\Controllers\AuthController::class, 'logout']);
});
