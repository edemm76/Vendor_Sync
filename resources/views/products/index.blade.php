@extends('layouts.app')
@section('title', 'Products')
@section('subtitle', 'Your product catalogue, organised and up to date.')
@section('content')
<div class="catalog-toolbar">
    <span class="catalog-count"><span data-icon="box"></span>{{ $products->total() }} {{ $products->total() === 1 ? 'product' : 'products' }}</span>
    <form method="GET" class="catalog-toolbar-controls">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or SKU" aria-label="Search products by name or SKU">
        <select name="category" aria-label="Filter products by category" data-auto-submit>
            <option value="">All categories</option>
            @foreach($categories as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>@endforeach
        </select>
        <select name="status" aria-label="Filter products by status" data-auto-submit>
            <option value="">All statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active products</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive products</option>
        </select>
        <button class="button">Search</button>
        @if(auth()->user()->isManager())<a class="button primary" href="{{ route('products.create') }}"><span class="catalog-plus" aria-hidden="true">+</span> Add Product</a>@endif
    </form>
</div>
<section class="stock-panel catalog-panel">
    <div class="table-scroll">
        <table class="catalog-table">
            <thead><tr>
                <th scope="col">Product</th><th scope="col">Category</th>
                <th scope="col" class="number">Price</th><th scope="col" class="number">Stock</th>
                <th scope="col">Status</th><th scope="col">Supplier</th><th scope="col" class="actions">Actions</th>
            </tr></thead>
            <tbody>
            @forelse($products as $product)
                <tr>
                    <td class="catalog-product">
                        <a class="product-name" href="{{ route('products.show', $product) }}">{{ $product->name }}</a>
                        <small class="sku cell-small">{{ $product->sku }}@if($product->status === 'inactive') · Inactive @endif</small>
                    </td>
                    <td class="category">{{ $product->category }}</td>
                    <td class="number">RM {{ number_format($product->unit_price, 2) }}<small class="cell-small">per {{ $product->unit ?? 'unit' }}</small></td>
                    <td class="number">
                        @if($product->stock)
                            <strong>{{ $product->stock->quantity }}</strong><span class="reorder"> / {{ $product->stock->reorder_level }}</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>@if($product->stock)<span class="badge {{ $product->stock->status }}"><span data-icon="{{ ['in-stock'=>'check','low'=>'alert','out'=>'box-off'][$product->stock->status] }}"></span>{{ ['in-stock'=>'In Stock','low'=>'Low','out'=>'Out'][$product->stock->status] }}</span>@else<span class="muted">Not tracked</span>@endif</td>
                    <td class="catalog-suppliers">
                        @forelse($product->suppliers as $supplier)
                            <a href="{{ route('suppliers.show', $supplier) }}">{{ $supplier->name }}</a>
                        @empty
                            @if(auth()->user()->isManager())<a class="text-link" href="{{ route('products.edit', $product) }}">Assign supplier</a>@else<span class="muted">No supplier</span>@endif
                        @endforelse
                    </td>
                    <td class="actions"><details class="catalog-menu">
                        <summary aria-label="Actions for {{ $product->name }}">•••</summary>
                        <div class="catalog-menu-items">
                            <a href="{{ route('products.show', $product) }}">View product</a>
                            @if(auth()->user()->isManager())<a href="{{ route('products.edit', $product) }}">Edit product</a>@endif
                            @if($product->stock)<a href="{{ route('stocks.show', $product->stock) }}">Manage stock</a>@endif
                        </div>
                    </details></td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="empty"><h3>No products found</h3><p>Add your first product, or try another search.</p>@if(auth()->user()->isManager())<a class="button primary" href="{{ route('products.create') }}">Add product</a>@endif</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="table-footer"><span>Showing {{ $products->firstItem() ?? 0 }}–{{ $products->lastItem() ?? 0 }} of {{ $products->total() }} products</span><span>Stock / Reorder = available quantity / low-stock threshold</span></div>
    <div class="pagination-wrap">{{ $products->links('pagination::simple-default') }}</div>
</section>
@endsection
