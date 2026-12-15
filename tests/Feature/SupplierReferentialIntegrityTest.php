<?php

namespace Tests\Feature;

use App\Models\{Product, Supplier, SupplierOrder, SupplierOrderItem, User};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Tactic 6 (FS-02A, CR-TC08-12): referential integrity and safe deletion - "foreign-key checks".
// The application refuses to delete linked suppliers (SupplierManagementTest sm09/sm10). These tests
// prove the database itself also refuses, even if the application check were bypassed with raw SQL,
// so product links and order history can never be orphaned.
class SupplierReferentialIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->supplier = Supplier::create(['name' => 'FK Supplier', 'email' => 'fk@t6.test', 'status' => 'active']);
        User::factory()->create(['role' => 'supplier', 'supplier_id' => $this->supplier->id, 'email' => $this->supplier->email]);
        $this->product = Product::create(['name' => 'FK Beans', 'sku' => 'T6-FK', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '7.50', 'status' => 'active']);
    }

    private function assertForeignKeyRefuses(callable $delete, string $label): void
    {
        try {
            $delete();
            $this->fail("$label: the database allowed the delete.");
        } catch (QueryException $exception) {
            $this->assertSame('23000', $exception->getCode(), "$label: expected an integrity-constraint violation.");
            $this->assertSame(1451, $exception->errorInfo[1], "$label: expected MySQL/MariaDB error 1451 (row is referenced by a foreign key).");
        }
    }

    public function test_t6_the_database_refuses_to_delete_a_supplier_linked_to_products(): void
    {
        $this->supplier->products()->attach($this->product, ['unit_cost' => '7.50', 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);

        $this->assertForeignKeyRefuses(fn () => DB::table('suppliers')->where('id', $this->supplier->id)->delete(), 'supplier with product link');
        $this->assertModelExists($this->supplier);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $this->supplier->id, 'product_id' => $this->product->id]);
    }

    public function test_t6_the_database_refuses_to_delete_a_supplier_or_order_with_order_history(): void
    {
        $order = $this->supplier->orders()->create(['order_number' => 'PO-T6-FK', 'order_date' => '2026-12-01', 'status' => 'cancelled']);
        $item = $order->items()->create(['product_id' => $this->product->id, 'quantity' => 3, 'unit_cost' => '7.50']);

        $this->assertForeignKeyRefuses(fn () => DB::table('suppliers')->where('id', $this->supplier->id)->delete(), 'supplier with orders');
        $this->assertForeignKeyRefuses(fn () => DB::table('supplier_orders')->where('id', $order->id)->delete(), 'order with order lines');
        $this->assertModelExists($this->supplier);
        $this->assertModelExists($order);
        $this->assertModelExists($item);
        $this->assertSame(1, SupplierOrder::count());
        $this->assertSame(1, SupplierOrderItem::count());
    }
}
