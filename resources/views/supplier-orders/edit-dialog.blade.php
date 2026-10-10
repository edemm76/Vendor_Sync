<dialog class="order-dialog" id="edit-order-{{ $order->id }}" aria-labelledby="edit-title-{{ $order->id }}">
<form method="POST" action="{{ route('supplier-orders.quick-update',$order) }}" class="quick-order-form">@csrf @method('PATCH')
<div class="dialog-heading"><h2 id="edit-title-{{ $order->id }}">Edit order</h2><button class="icon-button" type="button" data-close-dialog aria-label="Close">×</button></div>
<p class="muted">Update status and details for <span class="sku">{{ $order->order_number }}</span>.</p>
<div class="field"><label for="order-status-{{ $order->id }}">Status</label><select id="order-status-{{ $order->id }}" name="status" required><option value="pending">Pending</option><option value="delivered">Delivered</option>@if($order->items->sum('received_quantity')===0)<option value="cancelled">Cancelled</option>@endif</select></div>
@foreach($order->items as $item)
<div class="quick-order-item"><p class="order-context">Supplier: <strong>{{ $order->supplier->name }}</strong> · Product: <strong>{{ $item->product->name }}</strong></p>
<div class="order-edit-grid"><div class="field"><label for="qty-{{ $item->id }}">Quantity</label><input id="qty-{{ $item->id }}" name="items[{{ $item->id }}][quantity]" type="number" min="{{ max(1,$item->received_quantity) }}" max="1000000" value="{{ $item->quantity }}" data-line-quantity required @readonly($item->received_quantity>0)></div>
<div class="field"><label for="cost-{{ $item->id }}">Unit price (RM)</label><input id="cost-{{ $item->id }}" name="items[{{ $item->id }}][unit_cost]" type="number" min="0" max="9999999999.99" step="0.01" value="{{ $item->unit_cost }}" data-line-cost required @readonly($item->received_quantity>0)></div>
<div class="field"><label>Total (RM)</label><output class="order-total" data-line-total>RM {{ number_format($item->quantity*$item->unit_cost,2) }}</output></div></div></div>
@endforeach
<p class="muted">Delivered adds the remaining ordered units to stock. Delivered and cancelled orders are final.</p>
<div class="dialog-actions"><button type="button" class="button" data-close-dialog>Cancel</button><button class="button primary">Save</button></div></form></dialog>
