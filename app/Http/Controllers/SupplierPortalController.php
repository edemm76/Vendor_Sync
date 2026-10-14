<?php
namespace App\Http\Controllers;

use App\Models\SupplierOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// What a supplier sees after signing in: only its own orders, at the cafe's prices,
// which it accepts or declines with a reason.
class SupplierPortalController extends Controller
{
    private function supplierId(Request $request): int
    {
        return $request->user()->supplier_id ?? abort(403, 'This login is not linked to a supplier. Ask the cafe manager to fix it.');
    }
    private function ownOrder(Request $request, SupplierOrder $order): SupplierOrder
    {
        abort_unless((int) $order->supplier_id === (int) $this->supplierId($request), 404);
        return $order;
    }
    public function index(Request $request)
    {
        $data = $request->validate(['status'=>'nullable|in:requested,ordered,received,cancelled']);
        $base = SupplierOrder::where('supplier_id',$this->supplierId($request));
        $orders = (clone $base)->with('items.product')
            ->when($data['status'] ?? null, fn ($q,$status)=>$q->whereIn('status', $status === 'ordered' ? ['ordered','partially_received'] : [$status]))
            ->latest('id')->paginate(15)->withQueryString();
        return view('portal.orders.index', ['orders'=>$orders, 'newCount'=>(clone $base)->where('status','requested')->count()]);
    }
    public function show(Request $request, SupplierOrder $order)
    {
        $this->ownOrder($request,$order)->load(['items.product','creator','canceller']);
        return view('portal.orders.show', compact('order'));
    }
    public function accept(Request $request, SupplierOrder $order)
    {
        $this->ownOrder($request,$order);
        $data = $request->validate([
            'expected_delivery_date'=>'nullable|date_format:Y-m-d|after_or_equal:today',
            'supplier_note'=>'nullable|string|max:2000',
        ]);
        DB::transaction(function () use ($order,$data) {
            $locked = SupplierOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'requested') throw ValidationException::withMessages(['order'=>'This order has already been answered or cancelled.']);
            $locked->update(['status'=>'ordered','responded_at'=>now(),'supplier_note'=>$data['supplier_note'] ?? null,
                'expected_delivery_date'=>$data['expected_delivery_date'] ?? $locked->expected_delivery_date]);
        });
        return redirect()->route('portal.orders.show',$order)->with('success','Order accepted. Please deliver the items to the cafe.');
    }
    public function decline(Request $request, SupplierOrder $order)
    {
        $this->ownOrder($request,$order);
        $data = $request->validate(['reason'=>'required|string|min:3|max:1000']);
        DB::transaction(function () use ($order,$data,$request) {
            $locked = SupplierOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'requested') throw ValidationException::withMessages(['order'=>'Only new orders can be declined.']);
            $locked->update(['status'=>'cancelled','cancel_reason'=>$data['reason'],'cancelled_by'=>$request->user()->id,'responded_at'=>now()]);
        });
        return redirect()->route('portal.orders.show',$order)->with('success','Order declined. The cafe can see your reason.');
    }
}
