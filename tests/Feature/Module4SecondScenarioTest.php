<?php
namespace Tests\Feature;

use App\Models\{User, Product, Supplier, SupplierOrder};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Module 4: second quality attribute scenario for each sub-factor (lecturer feedback, 30 Nov 2026).
//   QAS-04 Functional Completeness  - supplier side of the order workflow.
//   QAS-05 Functional Correctness   - supplier eligibility under concurrent changes (Def006SupplierEligibilityTest).
//   QAS-06 Functional Appropriateness - every rejected input gets a specific message and the user's input is kept.
class Module4SecondScenarioTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private Supplier $supplierA;
    private Supplier $supplierB;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->supplierA = $this->supplier('Fresh Dairy Supply');
        $this->supplierB = $this->supplier('Bean Roasters');
        $this->product = Product::create(['name' => 'Oat Milk Barista', 'sku' => 'QA-OAT-001', 'category' => 'Milk & Dairy', 'unit' => 'litre', 'unit_price' => '8.50', 'status' => 'active']);
        $this->product->suppliers()->attach($this->supplierA, ['unit_cost' => 0, 'minimum_order_quantity' => 5, 'lead_time_days' => 2]);
        $this->product->stock()->create(['quantity' => 20, 'reorder_level' => 25, 'target_stock' => 60]);
        $other = Product::create(['name' => 'House Blend Beans', 'sku' => 'QA-BEAN-002', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '45.00', 'status' => 'active']);
        $other->suppliers()->attach($this->supplierB, ['unit_cost' => 0, 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);
    }

    private function supplier(string $name): Supplier
    {
        $supplier = Supplier::create(['name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@qas.test', 'status' => 'active']);
        User::factory()->create(['role' => 'supplier', 'supplier_id' => $supplier->id, 'email' => $supplier->email]);
        return $supplier;
    }

    private function order(Supplier $supplier, int $productId, int $quantity): SupplierOrder
    {
        $this->actingAs($this->manager)->post(route('supplier-orders.store'), ['supplier_id' => $supplier->id, 'order_date' => now('Asia/Kuala_Lumpur')->format('Y-m-d'),
            'items' => [['product_id' => $productId, 'quantity' => $quantity]]])->assertSessionHasNoErrors();
        return SupplierOrder::with('items')->latest('id')->firstOrFail();
    }

    /** QAS-04: a supplier can see, filter, open, accept and decline its own orders, and nothing else. */
    public function test_qas04_supplier_side_workflow_is_complete_and_limited_to_own_orders(): void
    {
        $toAccept = $this->order($this->supplierA, $this->product->id, 30);
        $toDecline = $this->order($this->supplierA, $this->product->id, 10);
        $other = $this->order($this->supplierB, Product::where('sku', 'QA-BEAN-002')->value('id'), 3);
        $supplier = $this->supplierA->account;

        // F1 list own orders only
        $this->actingAs($supplier)->get(route('portal.orders.index'))->assertOk()
            ->assertSee($toAccept->order_number)->assertSee($toDecline->order_number)->assertDontSee($other->order_number);
        // F2 filter by status
        $this->get(route('portal.orders.index', ['status' => 'requested']))->assertOk()->assertSee($toAccept->order_number);
        // F3 open own order with items and prices; another supplier's order is not found
        $this->get(route('portal.orders.show', $toAccept))->assertOk()->assertSee('Oat Milk Barista')->assertSee('255.00');
        $this->get(route('portal.orders.show', $other))->assertNotFound();
        // F4 accept with note and delivery date; the cafe sees both
        $date = now('Asia/Kuala_Lumpur')->addDays(3)->format('Y-m-d');
        $this->post(route('portal.orders.accept', $toAccept), ['supplier_note' => 'Delivering Thursday', 'expected_delivery_date' => $date])->assertSessionHasNoErrors();
        $this->assertSame('ordered', $toAccept->fresh()->status);
        // F5 decline with a required reason; the cafe sees it
        $this->post(route('portal.orders.decline', $toDecline), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('portal.orders.decline', $toDecline), ['reason' => 'Out of stock until January'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $toDecline->fresh()->status);
        // F6 cannot answer twice or reach staff pages
        $this->post(route('portal.orders.accept', $toDecline))->assertSessionHasErrors('order');
        $this->get(route('supplier-orders.index'))->assertRedirect()->assertDontSee($other->order_number);

        $this->actingAs($this->manager)->get(route('supplier-orders.show', $toAccept))->assertSee('Delivering Thursday');
        $this->get(route('supplier-orders.show', $toDecline))->assertSee('Out of stock until January');
    }

    /** QAS-06: each rejected input names the problem in plain words and the user's input is kept. */
    public function test_qas06_rejected_inputs_get_specific_messages_and_keep_user_input(): void
    {
        $base = ['supplier_id' => $this->supplierA->id, 'order_date' => now('Asia/Kuala_Lumpur')->format('Y-m-d'), 'notes' => 'Weekend stock'];
        $this->actingAs($this->manager);
        $checks = 0;

        // E1 below the supplier's minimum order quantity
        $this->from(route('supplier-orders.create'))->post(route('supplier-orders.store'), $base + ['items' => [['product_id' => $this->product->id, 'quantity' => 2]]])
            ->assertRedirect(route('supplier-orders.create'))
            ->assertSessionHasErrors(['items.0.quantity' => 'Minimum order quantity is 5.'])
            ->assertSessionHasInput('notes', 'Weekend stock')->assertSessionHasInput('items.0.quantity', 2);
        $checks++;
        // E2 product that the chosen supplier does not supply
        $this->post(route('supplier-orders.store'), $base + ['items' => [['product_id' => Product::where('sku', 'QA-BEAN-002')->value('id'), 'quantity' => 5]]])
            ->assertSessionHasErrors(['items.0.product_id' => 'This product is not supplied by the selected supplier.'])->assertSessionHasInput('notes', 'Weekend stock');
        $checks++;
        // E3 inactive supplier
        $this->supplierB->update(['status' => 'inactive']);
        $this->post(route('supplier-orders.store'), ['supplier_id' => $this->supplierB->id] + $base + ['items' => [['product_id' => $this->product->id, 'quantity' => 5]]])
            ->assertSessionHasErrors(['supplier_id' => 'This supplier is inactive and cannot receive new orders.']);
        $checks++;
        $this->assertSame(0, SupplierOrder::count(), 'Rejected orders must not be saved.');

        // Delivery errors on an accepted order of 30
        $order = $this->order($this->supplierA, $this->product->id, 30);
        $this->actingAs($this->supplierA->account)->post(route('portal.orders.accept', $order))->assertSessionHasNoErrors();
        $this->actingAs($this->manager);
        $item = $order->items->first();
        $receipt = fn (int $qty, int $expected) => $this->from(route('supplier-orders.show', $order))
            ->post(route('supplier-orders.receive', $order), ['receipts' => [$item->id => ['quantity' => $qty, 'expected_received' => $expected]]]);
        // E4 more than outstanding
        $receipt(31, 0)->assertRedirect(route('supplier-orders.show', $order))->assertSessionHasErrors(['receipts' => 'Received quantity cannot exceed the remaining quantity.']);
        $checks++;
        // E5 nothing entered
        $receipt(0, 0)->assertSessionHasErrors(['receipts' => 'Enter a quantity greater than zero for at least one item.']);
        $checks++;
        // E6 stale or repeated form
        $receipt(12, 0)->assertSessionHasNoErrors();
        $receipt(12, 0)->assertSessionHasErrors(['receipts' => 'This order was updated. Reload the page before receiving more stock.']);
        $checks++;

        $this->assertSame(6, $checks);
        $this->assertSame(32, $this->product->stock->fresh()->quantity, 'Only the one valid delivery changed stock.');
    }
}
