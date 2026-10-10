<?php
namespace App\Http\Controllers;

use App\Models\{SupplierOrder, Supplier, Product, Stock};
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplierOrderController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:pending,delivered,cancelled,draft,ordered,partially_received,received']);
        $orders = SupplierOrder::with(['supplier','items.product'])
            ->when($data['q'] ?? null, fn ($q,$term) => $q->where(fn ($q) => $q->where('order_number','like',"%$term%")->orWhereHas('supplier',fn ($s)=>$s->where('name','like',"%$term%"))))
            ->when($data['status'] ?? null,fn ($q,$status)=>$q->whereIn('status', $status === 'pending' ? ['draft','ordered','partially_received'] : ($status === 'delivered' ? ['received'] : [$status])))->latest('id')->paginate(15)->withQueryString();
        return view('supplier-orders.index', ['orders'=>$orders, 'suppliers'=>Supplier::where('status','active')->orderBy('name')->get(), 'products'=>Product::where('status','active')->with('suppliers')->orderBy('name')->get()]);
    }
    private function form(SupplierOrder $order, ?array $initialItems = null)
    {
        $order->load('items');
        return view('supplier-orders.form', ['order'=>$order, 'initialItems'=>$initialItems,
            'suppliers'=>Supplier::where('status','active')->orderBy('name')->get(),
            'products'=>Product::where('status','active')->with('suppliers')->orderBy('name')->get()]);
    }
    public function create(Request $request)
    {
        $data = $request->validate(['product_id'=>'nullable|integer|exists:products,id']);
        $order = new SupplierOrder(['order_date'=>today(),'status'=>'draft']);
        if (empty($data['product_id'])) return $this->form($order);
        $product = Product::with('stock')->findOrFail($data['product_id']);
        $supplier = $product->suppliers()->where('suppliers.status','active')->orderBy('suppliers.id')->first();
        if (!$supplier || $product->status !== 'active') return redirect()->route('products.show',$product)->with('error','Restocking requires an active product with an active supplier. Edit this product and its supplier links first.');
        $order->supplier_id = $supplier->id;
        return $this->form($order, [['product_id'=>$product->id,
            'quantity'=>max($supplier->pivot->minimum_order_quantity, ($product->stock?->target_stock ?? 1) - ($product->stock?->quantity ?? 0)),
            'unit_cost'=>$supplier->pivot->unit_cost]]);
    }
    private function data(Request $request): array
    {
        $data = $request->validate([
            'supplier_id'=>['required',Rule::exists('suppliers','id')->where('status','active')],
            'order_date'=>'required|date_format:Y-m-d', 'expected_delivery_date'=>'nullable|date_format:Y-m-d|after_or_equal:order_date',
            'notes'=>'nullable|string|max:5000','items'=>'required|array|min:1|max:100',
            'items.*'=>'required|array:product_id,quantity,unit_cost',
            'items.*.product_id'=>['required','integer','distinct',Rule::exists('products','id')->where('status','active')],
            'items.*.quantity'=>'required|integer|min:1|max:1000000',
            'items.*.unit_cost'=>'required|numeric|min:0|max:9999999999.99|decimal:0,2',
        ]);
        foreach ($data['items'] as $key=>$item) {
            $link = DB::table('product_supplier')->where('product_id',$item['product_id'])->where('supplier_id',$data['supplier_id'])->first();
            if (!$link) throw ValidationException::withMessages(["items.$key.product_id"=>'Link this product to the selected supplier before ordering it.']);
            if ($item['quantity'] < $link->minimum_order_quantity) throw ValidationException::withMessages(["items.$key.quantity"=>'Minimum order quantity is '.$link->minimum_order_quantity.'.']);
        }
        return $data;
    }
    public function store(Request $request)
    {
        $data = $this->data($request);
        $order = DB::transaction(function () use ($data,$request) {
            $items = $data['items']; unset($data['items']);
            $order = SupplierOrder::create($data + ['created_by'=>$request->user()->id,'status'=>'draft','order_number'=>'PO-'.now()->format('Ymd').'-'.Str::upper(Str::random(8))]);
            $order->items()->createMany($items);
            return $order;
        });
        return ($request->boolean('_create_popup') ? redirect()->route('supplier-orders.index') : redirect()->route('supplier-orders.show',$order))->with('success','Pending order created. Update its status to Delivered when the goods arrive.');
    }
    public function show(SupplierOrder $supplierOrder)
    {
        $supplierOrder->load(['supplier','items.product','creator']);
        return view('supplier-orders.show',['order'=>$supplierOrder]);
    }
    public function edit(SupplierOrder $supplierOrder)
    {
        if ($supplierOrder->status !== 'draft') return redirect()->route('supplier-orders.show',$supplierOrder)->with('error','Only draft orders can be edited.');
        return $this->form($supplierOrder);
    }
    public function update(Request $request, SupplierOrder $supplierOrder)
    {
        $data = $this->data($request);
        DB::transaction(function () use ($data,$supplierOrder) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'draft') throw ValidationException::withMessages(['order'=>'Only draft orders can be edited.']);
            $items = $data['items']; unset($data['items']);
            $order->update($data);
            $order->items()->delete();
            $order->items()->createMany($items);
        });
        return redirect()->route('supplier-orders.show',$supplierOrder)->with('success','Draft order updated.');
    }
    public function submit(SupplierOrder $supplierOrder)
    {
        DB::transaction(function () use ($supplierOrder) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'draft') throw ValidationException::withMessages(['order'=>'Only draft orders can be marked as ordered.']);
            if ($order->supplier->status !== 'active' || $order->items()->count() === 0) throw ValidationException::withMessages(['order'=>'Use an active supplier and at least one order item.']);
            foreach ($order->items()->with('product')->get() as $item) {
                $terms = DB::table('product_supplier')->where('product_id',$item->product_id)->where('supplier_id',$order->supplier_id)->first();
                if (!$terms || $item->product->status !== 'active' || $item->quantity < $terms->minimum_order_quantity) {
                    throw ValidationException::withMessages(['order'=>'Supplier terms changed. Edit this draft and check its products and quantities.']);
                }
            }
            $order->update(['status'=>'ordered']);
        });
        return back()->with('success','Order marked as ordered. Record received quantities when the delivery arrives.');
    }
    public function receive(Request $request, SupplierOrder $supplierOrder, InventoryService $inventory)
    {
        $data = $request->validate(['receipts'=>'required|array|min:1|max:100',
            'receipts.*.quantity'=>'required|integer|min:0|max:1000000',
            'receipts.*.expected_received'=>'required|integer|min:0|max:1000000']);
        DB::transaction(function () use ($data,$supplierOrder,$inventory,$request) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!in_array($order->status,['ordered','partially_received'],true)) throw ValidationException::withMessages(['order'=>'This order cannot receive stock in its current status.']);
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
                $inventory->record($stock,$stock->quantity + $quantity,'order_received','Received '.$order->order_number,$request->user()->id,$item->id);
                $item->update(['received_quantity'=>$item->received_quantity + $quantity]);
                $total += $quantity;
            }
            if ($total === 0) throw ValidationException::withMessages(['receipts'=>'Enter a quantity greater than zero for at least one item.']);
            $complete = $items->every(fn ($item)=>$item->received_quantity === $item->quantity);
            $order->update(['status'=>$complete ? 'received' : 'partially_received','received_at'=>$complete ? now() : null]);
        },3);
        return redirect()->route('supplier-orders.show',$supplierOrder)->with('success','Delivery recorded. Stock quantities and movement history are updated.');
    }
    public function cancel(SupplierOrder $supplierOrder)
    {
        DB::transaction(function () use ($supplierOrder) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!in_array($order->status,['draft','ordered'],true) || $order->items()->where('received_quantity','>',0)->exists()) throw ValidationException::withMessages(['order'=>'An order with received stock cannot be cancelled.']);
            $order->update(['status'=>'cancelled']);
        });
        return back()->with('success','Order cancelled.');
    }
    public function destroy(SupplierOrder $supplierOrder)
    {
        DB::transaction(function () use ($supplierOrder) {
            $order = SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (!in_array($order->status,['draft','cancelled'],true) || $order->items()->where('received_quantity','>',0)->exists()) throw ValidationException::withMessages(['order'=>'Only unreceived draft or cancelled orders can be deleted.']);
            $order->items()->delete(); $order->delete();
        });
        return redirect()->route('supplier-orders.index')->with('success','Order deleted.');
    }

    public function quickUpdate(Request $request, SupplierOrder $supplierOrder, InventoryService $inventory)
    {
        $data=$request->validate(['status'=>'required|in:pending,delivered,cancelled','items'=>'required|array|min:1|max:100',
            'items.*'=>'required|array:quantity,unit_cost','items.*.quantity'=>'required|integer|min:1|max:1000000',
            'items.*.unit_cost'=>'required|numeric|min:0|max:9999999999.99|decimal:0,2']);
        DB::transaction(function () use ($data,$supplierOrder,$inventory,$request) {
            $order=SupplierOrder::whereKey($supplierOrder->id)->lockForUpdate()->firstOrFail();
            if (in_array($order->status,['received','cancelled'],true)) throw ValidationException::withMessages(['order'=>'Completed or cancelled orders cannot be changed.']);
            $items=$order->items()->orderBy('product_id')->lockForUpdate()->get();
            if ($items->count() !== count($data['items']) || $items->contains(fn($item)=>!isset($data['items'][$item->id]))) throw ValidationException::withMessages(['items'=>'Order items changed. Reload and try again.']);
            if ($data['status']==='cancelled' && $items->sum('received_quantity')>0) throw ValidationException::withMessages(['status'=>'This order already has received stock and cannot be cancelled.']);
            foreach ($items as $item) {
                $values=$data['items'][$item->id];
                if ($item->received_quantity>0 && ((int)$values['quantity']!==$item->quantity || (string)number_format((float)$values['unit_cost'],2,'.','')!==(string)$item->unit_cost)) throw ValidationException::withMessages(['items'=>'Items already partly received must keep their original quantities and prices.']);
                $terms=DB::table('product_supplier')->where('product_id',$item->product_id)->where('supplier_id',$order->supplier_id)->first();
                if ((int)$values['quantity']!==$item->quantity && $terms && (int)$values['quantity']<$terms->minimum_order_quantity) throw ValidationException::withMessages(['items'=>'Quantity is below the supplier minimum of '.$terms->minimum_order_quantity.'.']);
                $item->update($values);
                if ($data['status']==='delivered') {
                    $remaining=$item->quantity-$item->received_quantity;
                    if ($remaining>0) {
                        $stock=Stock::where('product_id',$item->product_id)->lockForUpdate()->first();
                        if (!$stock) throw ValidationException::withMessages(['stock'=>'Add a stock record for '.$item->product->name.' in Stock Management before marking this order delivered.']);
                        $inventory->record($stock,$stock->quantity+$remaining,'order_received','Delivered '.$order->order_number,$request->user()->id,$item->id);
                        $item->update(['received_quantity'=>$item->quantity]);
                    }
                }
            }
            $order->update(['status'=>match($data['status']) {'delivered'=>'received','cancelled'=>'cancelled',default=>$order->status},'received_at'=>$data['status']==='delivered' ? now() : null]);
        },3);
        return redirect()->route('supplier-orders.index')->with('success',$data['status']==='delivered' ? 'Order delivered. Stock updated successfully.' : 'Order updated.');
    }
}
