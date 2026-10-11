@extends('layouts.app')
@section('title',$product->name)
@section('subtitle',$product->sku.' · '.$product->category)
@section('content')<div class="page-actions"><a class="back-link" href="{{ route('products.index') }}">← Products</a>
    <div class="button-group"><a class="button" href="{{ route('products.edit',$product) }}">Edit product</a>
        <form method="POST" action="{{ route('products.destroy',$product) }}" data-confirm="Delete this product? Products with history must be set inactive instead.">@csrf @method('DELETE')<button class="button danger-button">Delete</button></form>
    </div>
</div>
<div class="dashboard-grid">
    <section class="stock-panel form-panel">
        <h2>Product details</h2>
        <dl class="details">
            <div>
                <dt>SKU</dt>
                <dd>{{ $product->sku }}</dd>
            </div>
            <div>
                <dt>Category</dt>
                <dd>{{ $product->category }}</dd>
            </div>
            <div>
                <dt>Selling price</dt>
                <dd>RM {{ number_format($product->selling_price,2) }}</dd>
            </div>
            <div>
                <dt>Status</dt>
                <dd><x-status :value="$product->status" /></dd>
            </div>
        </dl>
        <p class="preserve-lines">{{ $product->description ?: 'No description added.' }}</p>
    </section>
    <section class="stock-panel form-panel">
        <h2>Stock overview</h2>@if($product->stock)<div class="big-number">{{ $product->stock->quantity }} <small>units</small></div>
        <p>Reorder level: {{ $product->stock->reorder_level }} · Target: {{ $product->stock->target_stock }}</p><a class="button primary" href="{{ route('stocks.show',$product->stock) }}">Manage stock</a>@else<p>No stock record yet.</p><a class="button primary" href="{{ route('stocks.create') }}">Create stock record</a>@endif
    </section>
</div>
<section class="stock-panel section-gap">
    <div class="panel-heading">
        <h2>Linked suppliers</h2>
    </div>
    <div class="table-scroll">
        <table>
            <thead>
                <tr>
                    <th>Supplier</th>
                    <th>Unit cost (RM)</th>
                    <th>Minimum order</th>
                    <th>Lead time</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>@forelse($product->suppliers as $supplier)<tr>
                    <td><a class="text-link" href="{{ route('suppliers.show',$supplier) }}">{{ $supplier->name }}</a></td>
                    <td>{{ number_format($supplier->pivot->unit_cost,2) }}</td>
                    <td>{{ $supplier->pivot->minimum_order_quantity }}</td>
                    <td>{{ $supplier->pivot->lead_time_days }} days</td>
                    <td>
                        <form method="POST" action="{{ route('products.suppliers.destroy',[$product,$supplier]) }}" data-confirm="Remove this supplier link?">@csrf @method('DELETE')<button class="button">Unlink</button></form>
                    </td>
                </tr>@empty<tr>
                    <td colspan="5">
                        <div class="empty">Link a supplier below to order this product.</div>
                    </td>
                </tr>@endforelse</tbody>
        </table>
    </div>
    <form class="form-panel" method="POST" action="{{ route('products.suppliers.store',$product) }}">@csrf<h3>Add or update supplier terms</h3>
        <div class="form-grid">
            <div class="field"><label for="supplier_id">Supplier</label><select id="supplier_id" name="supplier_id" required>
                    <option value="">Select a supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id')==$supplier->id)>{{ $supplier->name }}</option>@endforeach
                </select></div><x-field name="unit_cost" label="Unit cost (RM)" type="number" min="0" max="9999999999.99" step="0.01" required /><x-field name="minimum_order_quantity" label="Minimum order quantity" type="number" value="1" min="1" max="1000000" required /><x-field name="lead_time_days" label="Lead time (days)" type="number" value="0" min="0" max="3650" required /><x-field name="supplier_sku" label="Supplier SKU (optional)" maxlength="100" />
        </div>
        <div class="form-actions"><a class="text-link" href="{{ route('suppliers.create') }}">+ Add a new supplier</a><button class="button primary">Save supplier terms</button></div>
    </form>
</section>@endsection