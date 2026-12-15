<?php

namespace Tests\Feature;

use App\Models\{Product, Stock, StockMovement, Supplier, SupplierOrder, SupplierOrderItem, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// DEF-002 (Table 5.7): "Negative order quantity investigation" - status "Not confirmed; invalid
// quantity was rejected". These regression tests keep that result: a zero, negative, fractional,
// non-numeric or oversized quantity is rejected when an order is created or edited, a negative
// delivery quantity is rejected, and no order, order line, stock level or movement is changed.
class Def002OrderQuantityTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private Supplier $supplier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->supplier = Supplier::create(['name' => 'DEF-002 Supplier', 'email' => 'def002@example.test', 'status' => 'active']);
        User::factory()->create(['role' => 'supplier', 'supplier_id' => $this->supplier->id, 'email' => $this->supplier->email]);
        $this->product = Product::create(['name' => 'DEF-002 Arabica', 'sku' => 'DEF002', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '7.50', 'status' => 'active']);
        $this->product->suppliers()->attach($this->supplier, ['unit_cost' => '7.50', 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);
        $this->actingAs($this->manager);
    }

    private function payload(mixed $quantity): array
    {
        return ['supplier_id' => $this->supplier->id, 'order_date' => now('Asia/Kuala_Lumpur')->format('Y-m-d'),
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]]];
    }

    private function snapshot(): array
    {
        return [SupplierOrder::count(), SupplierOrderItem::orderBy('id')->get()->map->only(['id', 'quantity', 'received_quantity'])->all(),
            StockMovement::count(), Stock::orderBy('id')->pluck('quantity', 'id')->all()];
    }

    public static function invalidQuantities(): array
    {
        return ['negative' => [-5], 'zero' => [0], 'fractional' => [2.5], 'non-numeric' => ['ten'], 'above maximum' => [1000001], 'missing' => [null]];
    }

    #[DataProvider('invalidQuantities')]
    public function test_def002_invalid_quantity_is_rejected_when_creating_an_order(mixed $quantity): void
    {
        $before = $this->snapshot();
        $this->post(route('supplier-orders.store'), $this->payload($quantity))->assertSessionHasErrors('items.0.quantity');
        $this->assertSame($before, $this->snapshot(), 'A rejected order must not create an order or order lines.');
    }

    #[DataProvider('invalidQuantities')]
    public function test_def002_invalid_quantity_is_rejected_when_editing_an_order(mixed $quantity): void
    {
        $this->post(route('supplier-orders.store'), $this->payload(4))->assertSessionHasNoErrors();
        $order = SupplierOrder::with('items')->sole();
        $before = $this->snapshot();

        $this->put(route('supplier-orders.update', $order), $this->payload($quantity))->assertSessionHasErrors('items.0.quantity');
        $this->assertSame($before, $this->snapshot(), 'A rejected edit must keep the original order lines.');
        $this->assertSame(4, $order->fresh()->items->sole()->quantity);
    }

    public function test_def002_the_smallest_valid_quantity_is_still_accepted(): void
    {
        $this->post(route('supplier-orders.store'), $this->payload(1))->assertSessionHasNoErrors();
        $this->assertSame(1, SupplierOrderItem::sole()->quantity);
    }

    public function test_def002_a_negative_delivery_quantity_is_rejected_and_stock_is_unchanged(): void
    {
        $this->product->stock()->create(['quantity' => 20, 'reorder_level' => 5, 'target_stock' => 40]);
        $this->post(route('supplier-orders.store'), $this->payload(10))->assertSessionHasNoErrors();
        $order = SupplierOrder::with('items')->sole();
        $order->update(['status' => 'ordered', 'responded_at' => now()]); // supplier accepted
        $item = $order->items->sole();
        $before = $this->snapshot();

        $this->post(route('supplier-orders.receive', $order), ['receipts' => [$item->id => ['quantity' => -3, 'expected_received' => 0]]])
            ->assertSessionHasErrors("receipts.{$item->id}.quantity");
        $this->assertSame($before, $this->snapshot(), 'A negative delivery must not change stock, movements or received quantities.');
        $this->assertSame('ordered', $order->fresh()->status);
    }
}
