<?php

use App\Http\Controllers\{HomeController, DashboardController, ProductController, StockController, SupplierController, SupplierOrderController};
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
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    #products
    Route::post('/products/{product}/suppliers', [ProductController::class, 'linkSupplier'])->name('products.suppliers.store');
    Route::delete('/products/{product}/suppliers/{supplier}', [ProductController::class, 'unlinkSupplier'])->name('products.suppliers.destroy');
    Route::resource('products', ProductController::class);

    
    Route::resource('suppliers', SupplierController::class);
    Route::get('/stocks/low-stock', [StockController::class, 'index'])->name('stocks.low-stock');
    Route::post('/stocks/{stock}/adjust', [StockController::class, 'adjust'])->name('stocks.adjust');
    Route::resource('stocks', StockController::class);
    Route::post('/supplier-orders/{supplier_order}/submit', [SupplierOrderController::class, 'submit'])->name('supplier-orders.submit');
    Route::post('/supplier-orders/{supplier_order}/receive', [SupplierOrderController::class, 'receive'])->name('supplier-orders.receive');
    Route::post('/supplier-orders/{supplier_order}/cancel', [SupplierOrderController::class, 'cancel'])->name('supplier-orders.cancel');
    Route::patch('/supplier-orders/{supplier_order}/quick-update', [SupplierOrderController::class, 'quickUpdate'])->name('supplier-orders.quick-update');
    Route::resource('supplier-orders', SupplierOrderController::class);
});
