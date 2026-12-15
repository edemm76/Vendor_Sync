<?php
namespace App\Http\Controllers;

use App\Models\SupplierOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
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
    private function lockOwnedOrder(Request $request, SupplierOrder $order): SupplierOrder
    {
        return SupplierOrder::whereKey($order->id)
            ->where('supplier_id', $this->supplierId($request))
            ->lockForUpdate()->firstOrFail();
    }
    private function listContext(Request $request): array
    {
        return Validator::make($request->query(), [
            'status' => 'nullable|in:requested,ordered,received,cancelled',
            'page' => 'nullable|integer|min:1',
        ])->validated();
    }
    private function minimumDeliveryDate(): string
    {
        return now('Asia/Kuala_Lumpur')->toDateString();
    }
    private function validatedDecision(Request $request, array $rules, string $orderUrl): array
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            $response = null;
            if (!$request->expectsJson()) {
                // The order form can restore text and intentionally cleared fields.
                $input = array_filter($request->only(array_keys($rules)), fn ($value) => is_string($value) || $value === null);
                $response = redirect($orderUrl)->withErrors($validator)->withInput($input);
            }

            throw new ValidationException($validator, $response);
        }

        return $validator->validated();
    }
    public function index(Request $request)
    {
        $listContext = $this->listContext($request);
        $base = SupplierOrder::where('supplier_id',$this->supplierId($request));
        $orders = (clone $base)->with('items.product')
            ->when($listContext['status'] ?? null, fn ($q,$status)=>$q->whereIn('status', $status === 'ordered' ? ['ordered','partially_received'] : [$status]))
            ->latest('id')->paginate(15)->appends($listContext);
        return view('portal.orders.index', [
            'orders' => $orders,
            'newCount' => (clone $base)->where('status','requested')->count(),
            'listContext' => $listContext,
        ]);
    }
    public function show(Request $request, SupplierOrder $order)
    {
        $this->ownOrder($request,$order)->load(['items.product','creator','canceller']);
        $listContext = $this->listContext($request);
        $minimumDeliveryDate = $this->minimumDeliveryDate();
        $deliveryDate = $order->expected_delivery_date?->format('Y-m-d');
        if ($deliveryDate !== null && $deliveryDate < $minimumDeliveryDate) {
            $deliveryDate = null;
        }

        return view('portal.orders.show', compact('order', 'listContext', 'minimumDeliveryDate', 'deliveryDate'));
    }
    public function accept(Request $request, SupplierOrder $order)
    {
        $this->ownOrder($request,$order);
        $orderUrl = route('portal.orders.show', ['order' => $order] + $this->listContext($request));
        $data = $this->validatedDecision($request, [
            'expected_delivery_date' => 'nullable|date_format:Y-m-d|after_or_equal:'.$this->minimumDeliveryDate(),
            'supplier_note'=>'nullable|string|max:2000',
        ], $orderUrl);
        DB::transaction(function () use ($request, $order, $data, $orderUrl) {
            $locked = $this->lockOwnedOrder($request, $order);
            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages(['order' => 'This order has already been answered or cancelled.'])
                    ->redirectTo($orderUrl);
            }
            $locked->update(['status'=>'ordered','responded_at'=>now(),'supplier_note'=>$data['supplier_note'] ?? null,
                'expected_delivery_date'=>$data['expected_delivery_date'] ?? $locked->expected_delivery_date]);
        });
        return redirect($orderUrl)->with('success','Order accepted. Please deliver the items to the cafe.');
    }
    public function decline(Request $request, SupplierOrder $order)
    {
        $this->ownOrder($request,$order);
        $orderUrl = route('portal.orders.show', ['order' => $order] + $this->listContext($request));
        $data = $this->validatedDecision($request, ['reason' => 'required|string|min:3|max:1000'], $orderUrl);
        DB::transaction(function () use ($request, $order, $data, $orderUrl) {
            $locked = $this->lockOwnedOrder($request, $order);
            if ($locked->status !== 'requested') {
                throw ValidationException::withMessages(['order' => 'Only new orders can be declined.'])
                    ->redirectTo($orderUrl);
            }
            $locked->update(['status'=>'cancelled','cancel_reason'=>$data['reason'],'cancelled_by'=>$request->user()->id,'responded_at'=>now()]);
        });
        return redirect($orderUrl)->with('success','Order declined. The cafe can see your reason.');
    }
}
