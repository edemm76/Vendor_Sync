<?php
namespace App\Http\Controllers;

use App\Models\{Product, Supplier};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:active,inactive']);
        $products = Product::with(['stock', 'suppliers'])->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%")))
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->latest('id')->paginate(15)->withQueryString();
        return view('products.index', compact('products'));
    }
    private function form(Product $product)
    {
        $product->load('suppliers');
        $suppliers = Supplier::where('status', 'active')->orWhereIn('id', $product->suppliers->pluck('id'))->orderBy('name')->get();
        return view('products.form', compact('product', 'suppliers'));
    }
    public function create() { return $this->form(new Product(['status' => 'active'])); }
    protected function validated(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'supplier_ids' => 'required|array|min:1',
            'supplier_ids.*' => ['required','integer','distinct',Rule::exists('suppliers','id')->where(fn ($query) => $query->where('status','active')->orWhereIn('id', $product?->suppliers()->pluck('suppliers.id')->all() ?? []))],
            'name' => 'required|string|max:255', 'sku' => ['required','string','max:100',Rule::unique('products')->ignore($product?->id)],
            'category' => 'required|string|max:100', 'description' => 'nullable|string|max:5000',
            'selling_price' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2', 'status' => 'required|in:active,inactive',
        ]);
    }
    public function store(Request $request)
    {
        $data = $this->validated($request);
        $product = DB::transaction(function () use ($data) {
            $supplierIds = $data['supplier_ids']; unset($data['supplier_ids']);
            $product = Product::create($data);
            $product->suppliers()->sync($supplierIds);
            return $product;
        });
        return redirect()->route('products.show', $product)->with('success', 'Product created with its suppliers. Add its stock record in Stock Management.');
    }
    public function show(Product $product)
    {
        $product->load(['stock', 'suppliers']);
        return view('products.show', ['product' => $product, 'suppliers' => Supplier::where('status', 'active')->orderBy('name')->get()]);
    }
    public function edit(Product $product) { return $this->form($product); }
    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);
        DB::transaction(function () use ($product, $data) {
            $supplierIds = $data['supplier_ids']; unset($data['supplier_ids']);
            $product->update($data);
            $product->suppliers()->sync($supplierIds);
        });
        return redirect()->route('products.show', $product)->with('success', 'Product updated.');
    }
    public function destroy(Product $product)
    {
        DB::transaction(function () use ($product) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $stock = $product->stock()->lockForUpdate()->first();
            if ($product->orderItems()->exists() || ($stock && ($stock->quantity > 0 || $stock->movements()->exists()))) {
                throw ValidationException::withMessages(['product' => 'This product has stock or history. Set its status to inactive instead of deleting it.']);
            }
            $product->suppliers()->detach();
            $stock?->delete();
            $product->delete();
        });
        return redirect()->route('products.index')->with('success', 'Product deleted.');
    }
    public function linkSupplier(Request $request, Product $product)
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers','id')->where('status','active')],
            'unit_cost' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'minimum_order_quantity' => 'required|integer|min:1|max:1000000',
            'lead_time_days' => 'required|integer|min:0|max:3650', 'supplier_sku' => 'nullable|string|max:100',
        ]);
        $supplierId = $data['supplier_id']; unset($data['supplier_id']);
        $product->suppliers()->syncWithoutDetaching([$supplierId => $data]);
        return back()->with('success', 'Supplier terms saved.');
    }
    public function unlinkSupplier(Product $product, Supplier $supplier)
    {
        DB::transaction(function () use ($product, $supplier) {
            $product = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            if ($product->suppliers()->where('suppliers.id', $supplier->id)->exists() && $product->suppliers()->count() <= 1) {
                throw ValidationException::withMessages(['supplier' => 'Every product needs a supplier. Add another supplier before removing this one.']);
            }
            $product->suppliers()->detach($supplier->id);
        });
        return back()->with('success', 'Supplier link removed. Existing orders are unchanged.');
    }
}
