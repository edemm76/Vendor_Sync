<?php

namespace App\Http\Controllers;

use App\Models\{Stock, Product};
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:in-stock,low,out']);
        $query = Stock::with('product')->when($data['q'] ?? null, fn($q, $term) => $q->whereHas('product', fn($q) => $q->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%")));
        if ($request->routeIs('stocks.low-stock')) $query->whereColumn('quantity', '<=', 'reorder_level');
        elseif (($data['status'] ?? '') === 'out') $query->where('quantity', 0);
        elseif (($data['status'] ?? '') === 'low') $query->where('quantity', '>', 0)->whereColumn('quantity', '<=', 'reorder_level');
        elseif (($data['status'] ?? '') === 'in-stock') $query->whereColumn('quantity', '>', 'reorder_level');
        return view('stocks.index', [
            'stocks' => $query->orderBy('product_id')->paginate(15)->withQueryString(),
            'inCount' => Stock::whereColumn('quantity', '>', 'reorder_level')->count(),
            'lowCount' => Stock::where('quantity', '>', 0)->whereColumn('quantity', '<=', 'reorder_level')->count(),
            'outCount' => Stock::where('quantity', 0)->count(),
        ]);
    }
    public function create()
    {
        return view('stocks.form', ['stock' => new Stock(['reorder_level' => 10, 'target_stock' => 30]), 'products' => Product::doesntHave('stock')->orderBy('name')->get()]);
    }
    private function settings(Request $request): array
    {
        return $request->validate(['reorder_level' => 'required|integer|min:0|max:1000000', 'target_stock' => 'required|integer|min:1|max:1000000|gte:reorder_level', 'location' => 'nullable|string|max:255']);
    }
    public function store(Request $request, InventoryService $inventory)
    {
        $settings = $this->settings($request);
        $data = $request->validate(['product_id' => ['required', 'exists:products,id', Rule::unique('stocks', 'product_id')], 'quantity' => 'required|integer|min:0|max:1000000']);
        $stock = DB::transaction(function () use ($data, $settings, $inventory, $request) {
            Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            if (Stock::where('product_id', $data['product_id'])->exists()) throw ValidationException::withMessages(['product_id' => 'This product already has a stock record.']);
            $stock = Stock::create($settings + ['product_id' => $data['product_id'], 'quantity' => 0]);
            $inventory->record($stock, (int)$data['quantity'], 'opening', 'Initial stock recorded', $request->user()->id);
            return $stock;
        });
        return redirect()->route('stocks.show', $stock)->with('success', 'Stock record created.');
    }
    public function show(Stock $stock)
    {
        $stock->load('product');
        $movements = $stock->movements()->with(['creator', 'orderItem.order'])->latest('id')->paginate(15);
        return view('stocks.show', compact('stock', 'movements'));
    }
    public function edit(Stock $stock)
    {
        $stock->load('product');
        return view('stocks.form', compact('stock'));
    }
    public function update(Request $request, Stock $stock, InventoryService $inventory)
    {
        $settings = $this->settings($request);
        $data = $request->validate(['quantity' => 'required|integer|min:0|max:1000000', 'expected_quantity' => 'required|integer|min:0|max:1000000', 'reason' => 'nullable|string|max:255']);
        if ((int)$data['quantity'] !== (int)$data['expected_quantity'] && empty(trim($data['reason'] ?? ''))) throw ValidationException::withMessages(['reason' => 'Enter a reason when changing the quantity.']);
        $inventory->adjust($stock, (int)$data['quantity'], (int)$data['expected_quantity'], $data['reason'] ?? 'Stock settings updated', $request->user()->id, $settings);
        return redirect()->route('stocks.show', $stock)->with('success', 'Stock record updated.');
    }
    public function adjust(Request $request, Stock $stock, InventoryService $inventory)
    {
        $data = $request->validate(['quantity' => 'required|integer|min:0|max:1000000', 'expected_quantity' => 'required|integer|min:0|max:1000000', 'reason' => 'required|string|max:255']);
        $inventory->adjust($stock, (int)$data['quantity'], (int)$data['expected_quantity'], $data['reason'], $request->user()->id);
        return redirect()->route('stocks.show', $stock)->with('success', 'Stock adjustment saved.');
    }
    private function transactionData(Request $request): array
    {
        return $request->validate([
            'quantity' => 'required|integer|min:1|max:1000000',
            'reason' => 'required|string|max:255',
        ]);
    }

    public function stockIn(Request $request, Stock $stock, InventoryService $inventory)
    {
        $data = $this->transactionData($request);
        $inventory->stockIn($stock, (int)$data['quantity'], $data['reason'], $request->user()->id);
        return redirect()->route('stocks.show', $stock)->with('success', 'Stock-in recorded.');
    }

    public function stockOut(Request $request, Stock $stock, InventoryService $inventory)
    {
        $data = $this->transactionData($request);
        $inventory->stockOut($stock, (int)$data['quantity'], $data['reason'], $request->user()->id);
        return redirect()->route('stocks.show', $stock)->with('success', 'Stock-out recorded.');
    }

    public function destroy(Stock $stock)
    {
        DB::transaction(function () use ($stock) {
            $stock = Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            $stock->movements()->delete();
            $stock->delete();
        });
        return redirect()->route('stocks.index')->with('success', 'Stock record deleted.');
    }
}
