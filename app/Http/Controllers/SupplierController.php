<?php
namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:100']);
        $suppliers = Supplier::withCount('products')->with('account')->when($data['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name','like',"%$term%")->orWhere('email','like',"%$term%")))->orderBy('name')->paginate(15)->withQueryString();
        return view('suppliers.index', compact('suppliers'));
    }
    // The supplier's email is also its login. A new supplier needs a password; an
    // existing one keeps its password unless the manager types a new one.
    protected function validated(Request $request, ?Supplier $supplier = null): array
    {
        $account = $supplier?->account;
        return $request->validate(['name'=>'required|string|max:255','contact_person'=>'nullable|string|max:255',
            'email'=>['required','email','max:255',Rule::unique('users','email')->ignore($account?->id)],
            'password'=>[$account ? 'nullable' : 'required','confirmed',Password::min(8)],
            'phone'=>'nullable|string|max:40','address'=>'nullable|string|max:2000',
            'notes'=>'nullable|string|max:5000','status'=>'required|in:active,inactive']);
    }
    private function saveLogin(Supplier $supplier, array $data): void
    {
        $login = ['name'=>($data['contact_person'] ?? null) ?: $data['name'], 'email'=>$data['email']] + (empty($data['password']) ? [] : ['password'=>$data['password']]);
        $supplier->account ? $supplier->account->update($login) : $supplier->account()->create($login + ['role'=>'supplier']);
    }
    public function create() { return view('suppliers.form', ['supplier' => new Supplier(['status'=>'active'])]); }
    public function store(Request $request)
    {
        $data = $this->validated($request);
        $supplier = DB::transaction(function () use ($data) {
            $supplier = Supplier::create(collect($data)->except(['password','password_confirmation'])->all());
            $this->saveLogin($supplier, $data);
            return $supplier;
        });
        return redirect()->route('suppliers.show', $supplier)->with('success','Supplier created. Give '.$supplier->name.' their login: '.$supplier->email.' and the password you set.');
    }
    public function show(Supplier $supplier)
    {
        $supplier->load(['products','account']);
        $orders = $supplier->orders()->with('items')->latest()->paginate(10);
        return view('suppliers.show', compact('supplier','orders'));
    }
    public function edit(Supplier $supplier)
    {
        // The login email is the one that counts; show it even if the old contact email differs.
        if ($supplier->account) $supplier->email = $supplier->account->email;
        return view('suppliers.form', compact('supplier'));
    }
    public function update(Request $request, Supplier $supplier)
    {
        $data = $this->validated($request, $supplier);
        DB::transaction(function () use ($supplier, $data) {
            $supplier->update(collect($data)->except(['password','password_confirmation'])->all());
            $this->saveLogin($supplier, $data);
        });
        return redirect()->route('suppliers.show',$supplier)->with('success', empty($data['password']) ? 'Supplier updated.' : 'Supplier updated with a new login password.');
    }
    public function destroy(Supplier $supplier)
    {
        DB::transaction(function () use ($supplier) {
            $supplier = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if ($supplier->orders()->exists()) throw ValidationException::withMessages(['supplier'=>'This supplier has order history. Set it to inactive instead.']);
            if ($supplier->products()->exists()) throw ValidationException::withMessages(['supplier'=>'This supplier supplies products. Reassign those products before deleting it.']);
            $supplier->account()->delete();
            $supplier->delete();
        });
        return redirect()->route('suppliers.index')->with('success','Supplier and its login deleted.');
    }
}
