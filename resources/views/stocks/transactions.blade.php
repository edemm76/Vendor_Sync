<section class="stock-panel form-panel section-gap">
    <div class="panel-heading">
        <h2>Manage stock</h2>
        <a class="text-link" href="{{ route('stocks.edit', $stock) }}#stock-settings">Edit stock information</a>
    </div>
    <p class="muted">Stock-in adds units. Stock-out removes units. To replace the total after counting, <a class="text-link" href="{{ route('stocks.edit', $stock) }}#physical-count">adjust the physical count</a>.</p>
    <div class="form-grid">
        @foreach(['stock-in' => 'Stock-in', 'stock-out' => 'Stock-out'] as $operation => $label)
            <form method="POST" action="{{ route('stocks.'.$operation, $stock) }}">
                @csrf
                <h3>{{ $label }}</h3>
                <div class="field">
                    <label for="{{ $operation }}-quantity">Units to {{ $operation === 'stock-in' ? 'add' : 'remove' }}</label>
                    <input id="{{ $operation }}-quantity" name="quantity" type="number" min="1" max="1000000" step="1" required>
                </div>
                <div class="field">
                    <label for="{{ $operation }}-reason">Reason</label>
                    <input id="{{ $operation }}-reason" name="reason" type="text" maxlength="255" required>
                </div>
                <div class="form-actions"><button class="button primary">Record {{ strtolower($label) }}</button></div>
            </form>
        @endforeach
    </div>
</section>
