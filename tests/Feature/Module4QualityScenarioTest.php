<?php
namespace Tests\Feature;

use App\Models\{User, Product, Supplier, Stock, SupplierOrder, StockMovement};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Module 4 (Stock & Supplier Orders): acceptance tests for the quality attribute
// scenarios QAS-01 and QAS-02 defined in the Quality Design report.
class Module4QualityScenarioTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private Supplier $supplier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role'=>'manager']);
        $this->supplier = Supplier::create(['name'=>'QA Milk Supplier','status'=>'active']);
        User::factory()->create(['role'=>'supplier','supplier_id'=>$this->supplier->id]);
        $this->product = Product::create(['name'=>'Oat Milk Barista','sku'=>'QA-OAT-001','category'=>'Milk & Dairy','unit'=>'litre','unit_price'=>'8.50','status'=>'active']);
        $this->product->suppliers()->attach($this->supplier,['unit_cost'=>0,'minimum_order_quantity'=>1,'lead_time_days'=>2]);
        $this->product->stock()->create(['quantity'=>20,'reorder_level'=>25,'target_stock'=>60]);
        $this->actingAs($this->manager);
    }

    private function order(int $quantity): SupplierOrder
    {
        $this->post(route('supplier-orders.store'),['supplier_id'=>$this->supplier->id,'order_date'=>'2026-12-13',
            'items'=>[['product_id'=>$this->product->id,'quantity'=>$quantity]]])->assertSessionHasNoErrors();
        return SupplierOrder::with('items')->latest('id')->firstOrFail();
    }

    private function asSupplier(callable $fn): void
    {
        $this->actingAs($this->supplier->account); $fn(); $this->actingAs($this->manager);
    }

    private function receipt(SupplierOrder $order, int $quantity, int $expectedReceived)
    {
        return $this->post(route('supplier-orders.receive',$order),['receipts'=>[$order->items->first()->id=>['quantity'=>$quantity,'expected_received'=>$expectedReceived]]]);
    }

    private function receiptMovements(): int
    {
        return StockMovement::where('type','order_received')->count();
    }

    /** QAS-02 Functional Correctness: 20 + 12 = 32, duplicate adds 0, 32 + 18 = 50, exactly two receipt movements. */
    public function test_qas02_partial_duplicate_and_remaining_delivery_give_exact_stock(): void
    {
        $order = $this->order(30);
        $this->assertSame('255.00', number_format($order->total, 2, '.', ''));            // 30 x RM 8.50
        $this->asSupplier(fn () => $this->post(route('portal.orders.accept',$order))->assertSessionHasNoErrors());
        $order = $order->fresh('items');
        $this->assertSame('ordered', $order->status);
        $this->get(route('supplier-orders.show',$order))->assertOk()->assertSee('Record a delivery')->assertSee('Arrived now');

        // Step 1: first delivery of 12 units.
        $this->receipt($order, 12, 0)->assertSessionHasNoErrors();
        $item = $order->items->first()->fresh();
        $this->assertSame(32, Stock::first()->quantity);
        $this->assertSame(18, $item->quantity - $item->received_quantity);                // outstanding
        $this->assertSame('partially_received', $order->fresh()->status);
        $this->assertSame(1, $this->receiptMovements());

        // Step 2: the same delivery submitted again is rejected and changes nothing.
        $this->receipt($order, 12, 0)->assertSessionHasErrors('receipts');
        $this->assertSame(32, Stock::first()->quantity);
        $this->assertSame(1, $this->receiptMovements());

        // Invalid quantities are rejected without changing stock.
        $this->receipt($order, 0, 12)->assertSessionHasErrors('receipts');                // zero
        $this->receipt($order, -1, 12)->assertSessionHasErrors('receipts.*.quantity');     // negative
        $this->receipt($order, 19, 12)->assertSessionHasErrors('receipts');               // more than outstanding
        $this->assertSame(32, Stock::first()->quantity);
        $this->assertSame(1, $this->receiptMovements());

        // Step 3: remaining 18 units complete the order.
        $this->receipt($order, 18, 12)->assertSessionHasNoErrors();
        $item = $item->fresh();
        $this->assertSame(50, Stock::first()->quantity);
        $this->assertSame(0, $item->quantity - $item->received_quantity);
        $this->assertSame('received', $order->fresh()->status);
        $this->assertNotNull($order->fresh()->received_at);
        $this->assertSame(2, $this->receiptMovements());
        $this->assertSame([[20,32,12],[32,50,18]], StockMovement::where('type','order_received')->orderBy('id')->get()
            ->map(fn ($m) => [$m->quantity_before, $m->quantity_after, $m->quantity_change])->all());

        $this->get(route('supplier-orders.show',$order))->assertOk()->assertDontSee('Record a delivery');
        // A completed order accepts no further receipts.
        $this->receipt($order, 1, 30)->assertSessionHasErrors('order');
        $this->assertSame(50, Stock::first()->quantity);
    }

    /** QAS-01 Functional Completeness: every workflow branch of an order is available and behaves as specified. */
    public function test_qas01_every_order_workflow_branch_is_available(): void
    {
        // Create + view + monitor.
        $draft = $this->order(10);
        $this->get(route('supplier-orders.index'))->assertOk()->assertSee($draft->order_number)->assertSee('Awaiting supplier');
        $this->get(route('supplier-orders.show',$draft))->assertOk()->assertSee('Edit order')->assertSee('Cancel order')->assertSee('Delete order');

        // Edit a waiting order.
        $this->put(route('supplier-orders.update',$draft),['supplier_id'=>$this->supplier->id,'order_date'=>'2026-12-13',
            'items'=>[['product_id'=>$this->product->id,'quantity'=>15]]])->assertSessionHasNoErrors();
        $this->assertSame(15, $draft->fresh('items')->items->first()->quantity);

        // Delete a waiting order.
        $this->delete(route('supplier-orders.destroy',$draft))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('supplier_orders',['id'=>$draft->id]);

        // Staff cancel with a reason.
        $cancelled = $this->order(5);
        $this->post(route('supplier-orders.cancel',$cancelled),['reason'=>'Bought elsewhere'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $cancelled->fresh()->status);

        // Supplier declines with a reason: kept as history, cannot be cancelled or deleted (DEF-01).
        $declined = $this->order(8);
        $this->asSupplier(fn () => $this->post(route('portal.orders.decline',$declined),['reason'=>'Out of stock'])->assertSessionHasNoErrors());
        $this->get(route('supplier-orders.show',$declined))->assertOk()->assertSee('Out of stock')->assertDontSee('Delete order')->assertDontSee('Cancel order');
        $this->delete(route('supplier-orders.destroy',$declined))->assertSessionHasErrors('order');
        $this->assertDatabaseHas('supplier_orders',['id'=>$declined->id,'status'=>'cancelled']);

        // Supplier accepts; the accepted order can no longer be edited or deleted, and full delivery updates stock.
        $accepted = $this->order(30);
        $this->asSupplier(fn () => $this->post(route('portal.orders.accept',$accepted),['supplier_note'=>'Delivering Monday'])->assertSessionHasNoErrors());
        $this->put(route('supplier-orders.update',$accepted),['supplier_id'=>$this->supplier->id,'order_date'=>'2026-12-13',
            'items'=>[['product_id'=>$this->product->id,'quantity'=>1]]])->assertSessionHasErrors('order');
        $this->delete(route('supplier-orders.destroy',$accepted))->assertSessionHasErrors('order');
        $this->post(route('supplier-orders.deliver',$accepted))->assertSessionHasNoErrors();
        $this->assertSame('received', $accepted->fresh()->status);
        $this->assertSame(50, Stock::first()->quantity);
        $this->get(route('stocks.show',Stock::first()))->assertOk()->assertSee('Delivered '.$accepted->order_number);
    }
}
