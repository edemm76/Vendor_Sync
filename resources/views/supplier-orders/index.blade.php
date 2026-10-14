@extends('layouts.app')
@section('title','Orders')
@section('subtitle','Order from suppliers, follow their answers and record deliveries.')
@section('content')
<div class="catalog-toolbar module-toolbar"><span class="catalog-count"><span data-icon="clipboard"></span>{{ $orders->total() }} orders</span><form method="GET" class="filter-form catalog-toolbar-controls"><input type="search" name="q" value="{{ request('q') }}" placeholder="Order number or supplier" aria-label="Search orders"><select name="status" aria-label="Order status" data-auto-submit><option value="">All statuses</option>@foreach(['requested'=>'Awaiting supplier','ordered'=>'Accepted · awaiting delivery','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></form><button type="button" class="button primary" data-order-dialog="create-order-dialog">+ New order</button></div>
<section class="stock-panel catalog-panel module-panel"><div class="table-scroll"><table class="catalog-table"><thead><tr><th>Order No</th><th>Supplier</th><th>Items</th><th class="number">Total</th><th>Status</th><th>Date</th><th class="actions">Actions</th></tr></thead><tbody>
@forelse($orders as $order)
<tr><td class="sku"><a href="{{ route('supplier-orders.show',$order) }}">{{ $order->order_number }}</a></td><td class="product-name">{{ $order->supplier->name }}</td><td class="catalog-suppliers">@foreach($order->items as $item)<span class="cell-small">{{ $item->quantity }} {{ $item->product->unit }} × {{ $item->product->name }}</span>@endforeach</td><td class="number"><strong>RM {{ number_format($order->total,2) }}</strong></td><td><x-status :value="$order->status"/></td><td class="muted">{{ $order->order_date->format('d M Y') }}</td><td class="actions"><a class="button {{ $order->awaiting_delivery ? 'primary' : '' }}" href="{{ route('supplier-orders.show',$order) }}">{{ $order->awaiting_delivery ? 'Record delivery' : 'View' }}</a></td></tr>
@empty<tr><td colspan="7"><div class="empty"><h3>No orders yet</h3><p>Create an order for one of your suppliers.</p></div></td></tr>@endforelse
</tbody></table></div><div class="pagination-wrap">{{ $orders->links('pagination::simple-default') }}</div></section>
@include('supplier-orders.create-dialog')
@endsection
