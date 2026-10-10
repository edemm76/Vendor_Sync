<?php
namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100']);
        $suppliers = Supplier::withCount('products')->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name','like',"%$term%")->orWhere('email','like',"%$term%")))->orderBy('name')->paginate(15)->withQueryString();
        return view('suppliers.index', compact('suppliers'));
    }
    protected function validated(Request $request): array
    {
        return $request->validate(['name'=>'required|string|max:255','contact_person'=>'nullable|string|max:255',
            'email'=>'nullable|email|max:255','phone'=>'nullable|string|max:40','address'=>'nullable|string|max:2000',
            'notes'=>'nullable|string|max:5000','status'=>'required|in:active,inactive']);
    }
    public function create() { return view('suppliers.form', ['supplier' => new Supplier(['status'=>'active'])]); }
    public function store(Request $request)
    {
        $supplier = Supplier::create($this->validated($request));
        return redirect()->route('suppliers.show', $supplier)->with('success','Supplier created.');
    }
    public function show(Supplier $supplier)
    {
        $supplier->load('products');
        $orders = $supplier->orders()->with('items')->latest()->paginate(10);
        return view('suppliers.show', compact('supplier','orders'));
    }
    public function edit(Supplier $supplier) { return view('suppliers.form', compact('supplier')); }
    public function update(Request $request, Supplier $supplier)
    {
        $supplier->update($this->validated($request));
        return redirect()->route('suppliers.show',$supplier)->with('success','Supplier updated.');
    }
    public function destroy(Supplier $supplier)
    {
        DB::transaction(function () use ($supplier) {
            $supplier = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if ($supplier->orders()->exists()) throw ValidationException::withMessages(['supplier'=>'This supplier has order history. Set it to inactive instead.']);
            if ($supplier->products()->exists()) throw ValidationException::withMessages(['supplier'=>'This supplier supplies products. Reassign those products before deleting it.']);
            $supplier->delete();
        });
        return redirect()->route('suppliers.index')->with('success','Supplier deleted.');
    }
}
