@extends('layouts.app')
@section('title','Orders from He & She Coffee')
@section('subtitle','Accept new orders, or decline them with a reason.')
@section('content')
@if($newCount && ($listContext['status'] ?? null)!=='requested')<a class="notice order-step" href="{{ route('portal.orders.index',['status'=>'requested']) }}"><x-status value="requested"/> {{ $newCount }} new {{ $newCount === 1 ? 'order needs' : 'orders need' }} your answer →</a>@endif
<div class="catalog-toolbar module-toolbar"><span class="catalog-count"><span data-icon="clipboard"></span>{{ $orders->total() }} orders</span><form method="GET" class="filter-form catalog-toolbar-controls"><select name="status" aria-label="Order status" data-auto-submit><option value="">All statuses</option>@foreach(['requested'=>'New order','ordered'=>'Accepted','received'=>'Delivered','cancelled'=>'Cancelled'] as $value=>$label)<option value="{{ $value }}" @selected(($listContext['status'] ?? null)===$value)>{{ $label }}</option>@endforeach</select></form></div>
<section class="stock-panel catalog-panel module-panel"><div class="table-scroll"><table class="catalog-table"><thead><tr><th>Order No</th><th>Items</th><th class="number">Total</th><th>Status</th><th>Date</th><th class="actions">Actions</th></tr></thead><tbody>
@forelse($orders as $order)
<tr><td class="sku"><a href="{{ route('portal.orders.show', ['order' => $order] + $listContext) }}">{{ $order->order_number }}</a></td><td class="catalog-suppliers">@foreach($order->items as $item)<span class="cell-small">{{ $item->quantity }} {{ $item->product->unit }} × {{ $item->product->name }}</span>@endforeach</td><td class="number"><strong>RM {{ number_format($order->total,2) }}</strong></td><td><x-status :value="$order->status"/></td><td class="muted">{{ $order->order_date->format('d M Y') }}</td><td class="actions"><a class="button {{ $order->status==='requested' ? 'primary' : '' }}" href="{{ route('portal.orders.show', ['order' => $order] + $listContext) }}">{{ $order->status==='requested' ? 'Accept or decline' : 'View' }}</a></td></tr>
@empty<tr><td colspan="6"><div class="empty"><h3>No orders yet</h3><p>New orders from the cafe will appear here.</p></div></td></tr>@endforelse
</tbody></table></div><div class="pagination-wrap">{{ $orders->links('pagination::simple-default') }}</div></section>
@endsection
