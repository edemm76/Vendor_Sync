<?php
namespace App\Http\Controllers;

use App\Models\{Product, Stock, Supplier, SupplierOrder, StockMovement};

class DashboardController extends Controller
{
    public function index()
    {
        return view('dashboard.index', [
            'productCount' => Product::count(), 'supplierCount' => Supplier::where('status', 'active')->count(),
            'lowCount' => Stock::whereColumn('quantity', '<=', 'reorder_level')->count(),
            'pendingCount' => SupplierOrder::whereIn('status', SupplierOrderController::OPEN_STATUSES)->count(),
            'waitingCount' => SupplierOrder::where('status', 'requested')->count(),
            'lowStocks' => Stock::with('product')->whereColumn('quantity', '<=', 'reorder_level')->orderBy('quantity')->limit(6)->get(),
            'recentOrders' => SupplierOrder::with(['supplier', 'items'])->latest()->limit(5)->get(),
            'movements' => StockMovement::with(['stock.product', 'creator'])->latest('id')->limit(6)->get(),
        ]);
    }
}
