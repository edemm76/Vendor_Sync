<?php

use App\Http\Controllers\{HomeController, DashboardController, ProductController, StockController, SupplierController, SupplierOrderController, SupplierPortalController};
use App\Http\Controllers\Auth\{LoginController, RegisterController};
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Manager: catalogue and prices, suppliers and their logins.
    Route::middleware('role:manager')->group(function () {
        Route::post('/products/{product}/suppliers', [ProductController::class, 'linkSupplier'])->name('products.suppliers.store');
        Route::delete('/products/{product}/suppliers/{supplier}', [ProductController::class, 'unlinkSupplier'])->name('products.suppliers.destroy');
        Route::resource('products', ProductController::class)->except(['index', 'show']);
        Route::resource('suppliers', SupplierController::class)->except(['index', 'show']);
        Route::delete('/stocks/{stock}', [StockController::class, 'destroy'])->name('stocks.destroy');
    });

    // Cafe team (managers and staff): stock and ordering.
    Route::middleware('role:manager,staff')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::resource('products', ProductController::class)->only(['index', 'show']);
        Route::resource('suppliers', SupplierController::class)->only(['index', 'show']);
        Route::get('/stocks/low-stock', [StockController::class, 'index'])->name('stocks.low-stock');
        Route::post('/stocks/{stock}/adjust', [StockController::class, 'adjust'])->name('stocks.adjust');
        Route::post('/stocks/{stock}/stock-in', [StockController::class, 'stockIn'])->name('stocks.stock-in');
        Route::post('/stocks/{stock}/stock-out', [StockController::class, 'stockOut'])->name('stocks.stock-out');
        Route::resource('stocks', StockController::class)->except(['destroy']);
        Route::post('/supplier-orders/{supplier_order}/cancel', [SupplierOrderController::class, 'cancel'])->name('supplier-orders.cancel');
        Route::post('/supplier-orders/{supplier_order}/deliver', [SupplierOrderController::class, 'deliver'])->name('supplier-orders.deliver');
        Route::post('/supplier-orders/{supplier_order}/receive', [SupplierOrderController::class, 'receive'])->name('supplier-orders.receive');
        Route::resource('supplier-orders', SupplierOrderController::class);
    });

    // Supplier portal: a supplier sees only its own orders and accepts or declines them.
    Route::middleware('role:supplier')->prefix('portal')->name('portal.')->group(function () {
        Route::get('/orders', [SupplierPortalController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [SupplierPortalController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/accept', [SupplierPortalController::class, 'accept'])->name('orders.accept');
        Route::post('/orders/{order}/decline', [SupplierPortalController::class, 'decline'])->name('orders.decline');
    });
});
