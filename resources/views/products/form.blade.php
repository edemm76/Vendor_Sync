@extends('layouts.app')
@section('title',$product->exists ? 'Edit product' : 'Add product')
@section('content')<a class="back-link" href="{{ route('products.index') }}">← Products</a>
<section class="stock-panel form-panel">
    <form method="POST" action="{{ $product->exists ? route('products.update',$product) : route('products.store') }}">@csrf @if($product->exists) @method('PUT') @endif<div class="field">
            <fieldset style="border:1px solid var(--line);border-radius:10px;padding:16px">
                <legend>Suppliers <span class="required">*</span></legend>
                <p class="muted">Select at least one supplier for this product.</p>@forelse($suppliers as $supplier)<label class="check-label"><input type="checkbox" name="supplier_ids[]" value="{{ $supplier->id }}" @checked(in_array($supplier->id, old('supplier_ids', $product->suppliers->pluck('id')->all())))>{{ $supplier->name }}{{ $supplier->status === 'inactive' ? ' (inactive)' : '' }}</label>@empty<p>Add a supplier first, then return here to create your product.</p>@endforelse<a class="text-link" href="{{ route('suppliers.create') }}">+ Add supplier</a>
            </fieldset>
        </div>
        <div class="form-grid"><x-field name="name" label="Product name" :value="$product->name" maxlength="255" required /><x-field name="sku" label="SKU" :value="$product->sku" maxlength="100" required />
            <div class="field"><label for="category">Category <span class="required">*</span></label>
                @php($categories = ['Electronics','Apparel','Home & Living','Beauty','Stationery','Grocery','Sports','Other'])
                <select id="category" name="category" required @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                    <option value="">Select a category</option>
                    @if($product->category && !in_array($product->category,$categories))<option value="{{ $product->category }}" @selected(old('category',$product->category)===$product->category)>{{ $product->category }}</option>@endif
                    @foreach($categories as $category)<option value="{{ $category }}" @selected(old('category',$product->category)===$category)>{{ $category }}</option>@endforeach
                </select>@error('category')<small id="category-error" class="field-error">{{ $message }}</small>@enderror
            </div><x-field name="selling_price" label="Selling price (RM)" type="number" :value="$product->selling_price ?? 0" min="0" max="9999999999.99" step="0.01" required />
            <div class="field"><label for="status">Status</label><select id="status" name="status">@foreach(['active','inactive'] as $status)<option value="{{ $status }}" @selected(old('status',$product->status)===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            <div class="field full"><label for="description">Description</label><textarea id="description" name="description" rows="4" maxlength="5000">{{ old('description',$product->description) }}</textarea></div>
        </div>
        <p class="muted">After saving the product, open Stock Management to create its stock record and initial quantity.</p>
        <div class="form-actions"><a class="button" href="{{ route('products.index') }}">Cancel</a><button class="button primary">{{ $product->exists ? 'Save changes' : 'Create product' }}</button></div>
    </form>
</section>@endsection