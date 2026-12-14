<?php
namespace App\Http\Controllers;

use App\Models\{SupplierOrder, Supplier, Product, Stock};
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Cafe side of ordering: staff order at the manager's product prices, the supplier
// accepts or declines (SupplierPortalController), then staff record the delivery.
class SupplierOrderController extends Controller
{
    public const OPEN_STATUSES = ['requested', 'ordered', 'partially_received'];

    public function index(Request $request)
    {
        $data = $request->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:requested,ordered,delivered,cancelled']);
        $orders = SupplierOrder::with(['supplier','items.product'])
            ->when($data['q'] ?? null, fn ($q,$term) => $q->where(fn ($q) => $q->where('order_number','like',"%$term%")->orWhereHas('supplier',fn ($s)=>$s->where('name','like',"%$term%"))))
            ->when($data['status'] ?? null,fn ($q,$status)=>$q->whereIn('status', match ($status) { 'ordered' => ['ordered','partially_received'], 'delivered' => ['received'], default => [$status] }))
            ->latest('id')->paginate(15)->withQueryString();
        return view('supplier-orders.index', ['orders'=>$orders, 'suppliers'=>$this->orderableSuppliers(), 'products'=>Product::where('status','active')->with('suppliers')->orderBy('name')->get()]);
    }
    // Only suppliers who can sign in can answer an order.
    private function orderableSuppliers()
    {
        return Supplier::where('status','active')->has('account')->orderBy('name')->get();
    }
    private function form(SupplierOrder $order, ?array $initialItems = null)
    {
        $order->load('items');
        return view('supplier-orders.form', ['order'=>$order, 'initialItems'=>$initialItems,
            'suppliers'=>$this->orderableSuppliers(),
            'products'=>Product::where('status','active')->with('suppliers')->orderBy('name')->get()]);
    }
    public function create(Request $request)
    {
        $data = $request->validate(['product_id'=>'nullable|integer|exists:products,id']);
        $order = new SupplierOrder(['order_date'=>now('Asia/Kuala_Lumpur')->toDateString(),'status'=>'requested']);
        if (empty($data['product_id'])) return $this->form($order);
        $product = Product::with('stock')->findOrFail($data['product_id']);
        $supplier = $product->suppliers()->where('suppliers.status','active')->has('account')->orderBy('suppliers.id')->first();
        if (!$supplier || $product->status !== 'active') return redirect()->route('products.show',$product)->with('error','Restocking requires an active product with an active supplier that has a login. Ask a manager to fix its supplier.');
        $order->supplier_id = $supplier->id;
        return $this->form($order, [['product_id'=>$product->id,
            'quantity'=>max($supplier->pivot->minimum_order_quantity, ($product->stock?->target_stock ?? 1) - ($product->stock?->quantity ?? 0))]]);
    }
    // Staff choose what and how much; each line takes the product's price set by the manager.
    private function data(Request $request): array
    {
        $data = $request->validate([
            'supplier_id'=>['required',Rule::exists('suppliers','id')->where('status','active')],
            'order_date'=>'required|date_format:Y-m-d', 'expected_delivery_date'=>'nullable|date_format:Y-m-d|after_or_equal:order_date',
            'notes'=>'nullable|string|max:5000','items'=>'required|array|min:1|max:100',
            'items.*'=>'required|array:product_id,quantity',
            'items.*.product_id'=>['required','integer','distinct',Rule::exists('products','id')->where('status','active')],
            'items.*.quantity'=>'required|integer|min:1|max:1000000',
        ], [
            // DEF-04 (QAS-06): say why the supplier was refused instead of "The selected supplier id is invalid."
            'supplier_id.exists'=>'This supplier is inactive and cannot receive new orders.',
            'items.*.product_id.exists'=>'This product is inactive and cannot be ordered.',
        ]);
        foreach ($data['items'] as $key=>$item) {
            $link = DB::table('product_supplier')->where('product_id',$item['product_id'])->where('supplier_id',$data['supplier_id'])->first();
            if (!$link) throw ValidationException::withMessages(["items.$key.product_id"=>'This product is not supplied by the selected supplier.']);
            if ($item['quantity'] < $link->minimum_order_quantity) throw ValidationException::withMessages(["items.$key.quantity"=>'Minimum order quantity is '.$link->minimum_order_quantity.'.']);
            $data['items'][$key]['unit_cost'] = Product::whereKey($item['product_id'])->value('unit_price');
        }
        if (!Supplier::whereKey($data['supplier_id'])->has('account')->exists()) throw ValidationException::withMessages(['supplier_id'=>'This supplier has no login yet, so it cannot answer orders. Ask a manager to add one.']);
        return $data;
    }
    // DEF-006: the validation above is only early feedback. The decision that counts is made here,
    // inside the order transaction, with the supplier row locked (SELECT ... FOR UPDATE). Supplier
    // updates (SupplierController::update) lock the same row, so a deactivation either finishes
    // before this check sees the supplier or waits until the order is committed.
    private function lockEligibleSupplier(int $supplierId): Supplier
    {
        $supplier = Supplier::whereKey($supplierId)->lockForUpdate()->first();
        if (!$supplier || $supplier->status !== 'active') throw ValidationException::withMessages(['supplier_id'=>'This supplier is inactive and cannot receive new orders.']);
        if (!$supplier->account()->exists()) throw ValidationException::withMessages(['supplier_id'=>'This supplier has no login yet, so it cannot answer orders. Ask a manager to add one.']);
        return $supplier;
    }
    public function store(Request $request)
    {
        $data = $this->data($request);
        $order = DB::transaction(function () use ($data,$request) {
            $this->lockEligibleSupplier((int) $data['supplier_id']);   // DEF-006: final check under the supplier lock
            $items = $data['items']; unset($data['items']);
            $order = SupplierOrder::create($data + ['created_by'=>$request->user()->id,'status'=>'requested','order_number'=>'PO-'.now('Asia/Kuala_Lumpur')->format('Ymd').'-'.Str::upper(Str::random(8))]);
            $order->items()->createMany($items);
            return $order;
        });
        return ($request->boolean('_create_popup') ? redirect()->route('supplier-orders.index') : redirect()->route('supplier-orders.show',$order))->with('success','Order sent to '.$order->supplier->name.'. You will see here when they accept or decline it.');
    }
    public function show(SupplierOrder $supplierOrder)
    {
        $supplierOrder->load(['supplier','items.product','creator','canceller']);
        return view('supplier-orders.show',['order'=>$supplierOrder]);
    }
    public function edit(SupplierOrder $supplierOrder)
    {
        if ($supplierOrder->status !== 'requested') return redirect()->route('supplier-orders.show',$supplierOrder)->with('error','Only orders still waiting for the supplier can be edited.');
        return $this->form($supplierOrder);
    }
    public function update(Request $request, SupplierOrder $supplierOrder)
    {
        $data = $this->data($request);
        DB::transaction(function () use ($data,$supplierOrder) {
            // DEF-006: lock order is always supplier first, then order, so this cannot deadlock with a supplier update.
            $this->lockEligibleSupplier((int) $data['supplier_id']);
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'requested') throw ValidationException::withMessages(['order'=>'The supplier has already answered. This order can no longer be edited.']);
            $items = $data['items']; unset($data['items']);
            $order->update($data);
            $order->items()->delete();
            $order->items()->createMany($items);
        });
        return redirect()->route('supplier-orders.show',$supplierOrder)->with('success','Order updated.');
    }
    // Staff cancel an order the supplier has not delivered yet; a reason is always required.
    public function cancel(Request $request, SupplierOrder $supplierOrder)
    {
        $data = $request->validate(['reason'=>'required|string|min:3|max:1000']);
        DB::transaction(function () use ($supplierOrder,$data,$request) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!$order->can_be_cancelled) throw ValidationException::withMessages(['order'=>'This order can no longer be cancelled.']);
            $order->update(['status'=>'cancelled','cancel_reason'=>$data['reason'],'cancelled_by'=>$request->user()->id]);
        });
        return back()->with('success','Order cancelled. The supplier can see your reason.');
    }
    public function deliver(Request $request, SupplierOrder $supplierOrder, InventoryService $inventory)
    {
        DB::transaction(function () use ($supplierOrder,$inventory,$request) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!$order->awaiting_delivery) throw ValidationException::withMessages(['order'=>'Only accepted orders can be marked as delivered.']);
            foreach ($order->items()->with('product')->orderBy('product_id')->lockForUpdate()->get() as $item) {
                $remaining = $item->quantity - $item->received_quantity;
                if ($remaining <= 0) continue;
                $stock = Stock::where('product_id',$item->product_id)->lockForUpdate()->first();
                if (!$stock) throw ValidationException::withMessages(['stock'=>'Add a stock record for '.$item->product->name.' in Stock before marking this order delivered.']);
                $inventory->receiveLocked($stock,$remaining,'Delivered '.$order->order_number,$request->user()->id,$item->id);
                $item->update(['received_quantity'=>$item->quantity]);
            }
            $order->update(['status'=>'received','received_at'=>now()]);
        },3);
        return back()->with('success','Order delivered. Stock updated.');
    }
    // Partial deliveries: record only the units that arrived.
    public function receive(Request $request, SupplierOrder $supplierOrder, InventoryService $inventory)
    {
        $data = $request->validate(['receipts'=>'required|array|min:1|max:100',
            'receipts.*.quantity'=>'required|integer|min:0|max:1000000',
            'receipts.*.expected_received'=>'required|integer|min:0|max:1000000']);
        DB::transaction(function () use ($data,$supplierOrder,$inventory,$request) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!$order->awaiting_delivery) throw ValidationException::withMessages(['order'=>'This order cannot receive stock in its current status.']);
            $items = $order->items()->orderBy('product_id')->lockForUpdate()->get()->keyBy('id');
            foreach (array_keys($data['receipts']) as $id) if (!$items->has($id)) throw ValidationException::withMessages(['receipts'=>'An item does not belong to this order.']);
            $total = 0;
            foreach ($items as $item) {
                $entry = $data['receipts'][$item->id] ?? null;
                if (!$entry) continue;
                $quantity = (int)$entry['quantity'];
                if ($item->received_quantity !== (int)$entry['expected_received']) throw ValidationException::withMessages(['receipts'=>'This order was updated. Reload the page before receiving more stock.']);
                if ($quantity > $item->quantity - $item->received_quantity) throw ValidationException::withMessages(['receipts'=>'Received quantity cannot exceed the remaining quantity.']);
                if ($quantity === 0) continue;
                $stock = Stock::where('product_id',$item->product_id)->lockForUpdate()->first();
                if (!$stock) throw ValidationException::withMessages(['receipts'=>'Create a stock record for '.$item->product->name.' before receiving it.']);
                $inventory->receiveLocked($stock,$quantity,'Received '.$order->order_number,$request->user()->id,$item->id);
                $item->update(['received_quantity'=>$item->received_quantity + $quantity]);
                $total += $quantity;
            }
            if ($total === 0) throw ValidationException::withMessages(['receipts'=>'Enter a quantity greater than zero for at least one item.']);
            $complete = $items->every(fn ($item)=>$item->received_quantity === $item->quantity);
            $order->update(['status'=>$complete ? 'received' : 'partially_received','received_at'=>$complete ? now() : null]);
        },3);
        return redirect()->route('supplier-orders.show',$supplierOrder)->with('success','Delivery recorded. Stock quantities and movement history are updated.');
    }
    public function destroy(SupplierOrder $supplierOrder)
    {
        DB::transaction(function () use ($supplierOrder) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!$order->can_be_deleted) throw ValidationException::withMessages(['order'=>$order->responded_at ? 'The supplier has already answered this order, so it is kept in the order history and cannot be deleted.' : 'Only unanswered or cancelled orders can be deleted.']);
            $order->items()->delete(); $order->delete();
        });
        return redirect()->route('supplier-orders.index')->with('success','Order deleted.');
    }
}
