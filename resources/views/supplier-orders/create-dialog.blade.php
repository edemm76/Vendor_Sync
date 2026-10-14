<dialog class="order-dialog" id="create-order-dialog" aria-labelledby="create-order-title" @if(old('_create_popup')) data-reopen @endif>
<form method="POST" action="{{ route('supplier-orders.store') }}" id="simple-create-order">
@csrf
<input type="hidden" name="_create_popup" value="1">
<input type="hidden" name="order_date" value="{{ now()->timezone('Asia/Kuala_Lumpur')->format('Y-m-d') }}">
<div class="dialog-heading"><h2 id="create-order-title">New order</h2><button type="button" class="icon-button" data-close-dialog aria-label="Close">×</button></div>
<p class="muted">Choose what you need. Prices come from the product list. The supplier then accepts or declines the order.</p>
@if(old('_create_popup')) @include('partials.messages') @endif
<div class="field"><label for="create-supplier">Supplier</label><select id="create-supplier" name="supplier_id" required><option value="">Select supplier</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier_id')==$supplier->id)>{{ $supplier->name }}</option>@endforeach</select></div>
<div class="field"><label for="create-product">Product</label><select id="create-product" name="items[0][product_id]" required><option value="">Select product</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(old('items.0.product_id')==$product->id) data-unit="{{ $product->unit }}" data-price="{{ $product->unit_price }}" data-terms="{{ json_encode($product->suppliers->mapWithKeys(fn($s)=>[$s->id=>['minimum'=>$s->pivot->minimum_order_quantity]])) }}">{{ $product->name }} ({{ $product->sku }})</option>@endforeach</select><small id="create-product-help">Select a supplier to see its products.</small></div>
<div class="order-edit-grid"><div class="field"><label for="create-quantity">Quantity <span id="create-unit" class="muted"></span></label><input id="create-quantity" name="items[0][quantity]" type="number" min="1" max="1000000" value="{{ old('items.0.quantity',10) }}" required></div><div class="field"><label>Price per unit</label><output id="create-price" class="order-total">—</output></div><div class="field"><label>Total</label><output id="create-total" class="order-total" aria-live="polite">RM 0.00</output></div></div>
<div class="field"><label for="create-notes">Note to supplier (optional)</label><textarea id="create-notes" name="notes" rows="2" maxlength="5000">{{ old('notes') }}</textarea></div>
<div class="dialog-actions"><button type="button" class="button" data-close-dialog>Cancel</button><button class="button primary">Send order</button></div>
</form></dialog>
