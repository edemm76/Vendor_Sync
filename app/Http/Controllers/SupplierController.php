<?php
namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->navigationContext($request);
        $search = Arr::only($query, ['q']);
        $term = $search['q'] ?? '';
        $suppliers = Supplier::withCount('products')->with('account')
            ->when($term !== '', function ($query) use ($term) {
                $pattern = "%$term%";
                $query->where(fn ($supplier) => $supplier->where('name', 'like', $pattern)
                    ->orWhere('email', 'like', $pattern)
                    ->orWhereHas('account', fn ($account) => $account->where('email', 'like', $pattern)));
            })
            ->orderBy('name')->orderBy('id')->paginate(15)->appends($search);

        $listContext = $search;
        if (isset($query['page'])) {
            $listContext['suppliers_page'] = $query['page'];
        }
        return view('suppliers.index', compact('suppliers', 'listContext'));
    }

    private function navigationContext(Request $request): array
    {
        return Validator::make($request->query(), [
            'q' => 'nullable|string|max:100',
            'suppliers_page' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1',
        ])->validated();
    }

    private function listContext(array $navigationContext): array
    {
        $listContext = Arr::only($navigationContext, ['q']);
        if (isset($navigationContext['suppliers_page'])) {
            $listContext['page'] = $navigationContext['suppliers_page'];
        }

        return $listContext;
    }
    // The supplier's email is also its login. A new supplier needs a password; an
    // existing one keeps its password unless the manager types a new one.
    protected function validated(Request $request, ?Supplier $supplier = null): array
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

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
        try {
            $supplier->account ? $supplier->account->update($login) : $supplier->account()->create($login + ['role'=>'supplier']);
        } catch (UniqueConstraintViolationException $exception) {
            // MySQL reports the violated index name. The SQL import names the email index "email".
            $detail = $exception->errorInfo[2] ?? '';
            if (preg_match("/for key ['`](?:users\.)?(email|users_email_unique|users_supplier_id_unique)['`]/i", $detail, $match)) {
                $message = strtolower($match[1]) === 'users_supplier_id_unique'
                    ? 'This supplier already has a login. Reload the supplier before saving.'
                    : __('validation.unique', ['attribute' => 'email']);
                throw ValidationException::withMessages(['email' => $message]);
            }

            throw $exception;
        }
    }
    public function create(Request $request)
    {
        $navigationContext = Arr::only($this->navigationContext($request), ['q', 'suppliers_page']);
        $listContext = $this->listContext($navigationContext);
        $supplier = new Supplier(['status'=>'active']);

        return view('suppliers.form', compact('supplier', 'navigationContext', 'listContext'));
    }
    public function store(Request $request)
    {
        $navigationContext = Arr::only($this->navigationContext($request), ['q', 'suppliers_page']);
        $data = $this->validated($request);
        $supplier = DB::transaction(function () use ($data) {
            $supplier = Supplier::create(collect($data)->except(['password','password_confirmation'])->all());
            $this->saveLogin($supplier, $data);
            return $supplier;
        });
        return redirect()->route('suppliers.show', ['supplier' => $supplier] + $navigationContext)->with('success','Supplier created. Give '.$supplier->name.' their login: '.$supplier->email.' and the password you set.');
    }
    public function show(Request $request, Supplier $supplier)
    {
        $navigationContext = $this->navigationContext($request);
        $listContext = $this->listContext($navigationContext);
        $supplier->load(['products','account']);
        $orders = $supplier->orders()->with('items')->latest()->latest('id')
            ->paginate(10)->appends(Arr::only($navigationContext, ['q', 'suppliers_page']));

        return view('suppliers.show', compact('supplier', 'orders', 'navigationContext', 'listContext'));
    }
    public function edit(Request $request, Supplier $supplier)
    {
        $navigationContext = $this->navigationContext($request);
        $listContext = $this->listContext($navigationContext);
        // The login email is the one that counts; show it even if the old contact email differs.
        if ($supplier->account) $supplier->email = $supplier->account->email;
        return view('suppliers.form', compact('supplier', 'navigationContext', 'listContext'));
    }
    public function update(Request $request, Supplier $supplier)
    {
        $navigationContext = $this->navigationContext($request);
        $passwordChanged = DB::transaction(function () use ($request, $supplier) {
            $locked = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            $data = $this->validated($request, $locked);
            $locked->update(Arr::except($data, ['password', 'password_confirmation']));
            $this->saveLogin($locked, $data);

            return !empty($data['password']);
        });
        return redirect()->route('suppliers.show', ['supplier' => $supplier] + $navigationContext)
            ->with('success', $passwordChanged ? 'Supplier updated with a new login password.' : 'Supplier updated.');
    }
    public function destroy(Request $request, Supplier $supplier)
    {
        $listContext = $this->listContext($this->navigationContext($request));
        DB::transaction(function () use ($supplier) {
            $supplier = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if ($supplier->orders()->exists()) throw ValidationException::withMessages(['supplier'=>'This supplier has order history and cannot be deleted. You can mark it as inactive instead.']);
            if ($supplier->products()->exists()) throw ValidationException::withMessages(['supplier'=>'This supplier is linked to products and cannot be deleted. You can mark it as inactive instead.']);
            $supplier->account()->delete();
            $supplier->delete();
        });
        return redirect()->route('suppliers.index', $listContext)->with('success','Supplier and its login deleted.');
    }
}
