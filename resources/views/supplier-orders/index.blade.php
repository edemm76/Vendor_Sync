@extends('layouts.app')
@section('title','Supplier Orders')
@section('subtitle','Order from your suppliers and track incoming stock.')
@section('content')
<div class="catalog-toolbar module-toolbar"><span class="catalog-count"><span data-icon="clipboard"></span>{{ $orders->total() }} orders</span><form method="GET" class="filter-form catalog-toolbar-controls"><input type="search" name="q" value="{{ request('q') }}" placeholder="Order number or supplier" aria-label="Search orders"><select name="status" aria-label="Order status" data-auto-submit><option value="">All statuses</option>@foreach(['pending'=>'Pending','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></form><button type="button" class="button primary" data-order-dialog="create-order-dialog">+ Create Order</button></div>
<section class="stock-panel catalog-panel module-panel"><div class="table-scroll"><table class="catalog-table"><thead><tr><th>Order No</th><th>Supplier</th><th>Product</th><th class="number">Qty</th><th class="number">Unit Price</th><th class="number">Total</th><th>Status</th><th>Date</th><th class="actions">Actions</th></tr></thead><tbody>
@forelse($orders as $order)
@foreach($order->items as $item)
<tr><td class="sku"><a href="{{ route('supplier-orders.show',$order) }}">{{ $order->order_number }}</a></td><td class="product-name">{{ $order->supplier->name }}</td><td>{{ $item->product->name }}<small class="cell-small sku">{{ $item->product->sku }}</small></td><td class="number">{{ $item->quantity }}</td><td class="number">RM {{ number_format($item->unit_cost,2) }}</td><td class="number"><strong>RM {{ number_format($item->quantity*$item->unit_cost,2) }}</strong></td><td><x-status :value="$order->status"/></td><td class="muted">{{ $order->order_date->format('d M Y') }}</td><td class="actions"><details class="catalog-menu"><summary aria-label="Actions for {{ $order->order_number }}">•••</summary><div class="catalog-menu-items">@if(!in_array($order->status,['received','cancelled']))<button type="button" data-order-dialog="edit-order-{{ $order->id }}">Edit / update status</button>@endif<a href="{{ route('supplier-orders.show',$order) }}">View order</a>@if(in_array($order->status,['draft','cancelled']))<form method="POST" action="{{ route('supplier-orders.destroy',$order) }}" data-confirm="Delete this order permanently?">@csrf @method('DELETE')<button class="danger-button">Delete</button></form>@endif</div></details></td></tr>
@endforeach
@empty<tr><td colspan="9"><div class="empty"><h3>No orders yet</h3><p>Create an order for products linked to your supplier.</p></div></td></tr>@endforelse
</tbody></table></div><div class="pagination-wrap">{{ $orders->links('pagination::simple-default') }}</div></section>
@foreach($orders as $order)
@if(!in_array($order->status,['received','cancelled']))
@include('supplier-orders.edit-dialog')
@endif
@endforeach
@include('supplier-orders.create-dialog')
@endsection
