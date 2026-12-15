<?php

namespace Tests\Feature;

use App\Models\{Product, StockMovement, Supplier, SupplierOrder, SupplierOrderItem, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// DEF-003 (Table 5.7): cancelled order history retention. Agreed team policy:
//   1. Accepted supplier orders cannot be deleted.
//   2. Declined supplier orders cannot be deleted.
//   3. Unanswered orders cancelled by staff can be deleted.
// Each rule is checked through the real routes for both cafe roles that can delete orders
// (manager and staff), including the Delete button, the refusal message, the stored rows,
// and the order history the supplier still sees in the portal.
class Def003OrderRetentionPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const ANSWERED = 'The supplier has already answered this order, so it is kept in the order history and cannot be deleted.';
    private const DELETE_BUTTON = 'Delete this order permanently?';

    private User $manager;
    private User $staff;
    private User $account;
    private Supplier $supplier;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->staff = User::factory()->create(['role' => 'staff']);
        $this->supplier = Supplier::create(['name' => 'DEF-003 Supplier', 'email' => 'def003@example.test', 'status' => 'active']);
        $this->account = User::factory()->create(['role' => 'supplier', 'supplier_id' => $this->supplier->id, 'email' => $this->supplier->email]);
        $this->product = Product::create(['name' => 'DEF-003 Arabica', 'sku' => 'DEF003', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '7.50', 'status' => 'active']);
        $this->product->suppliers()->attach($this->supplier, ['unit_cost' => '7.50', 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);
        $this->product->stock()->create(['quantity' => 5, 'reorder_level' => 2, 'target_stock' => 30]);
    }

    public static function cafeRoles(): array
    {
        return ['manager' => ['manager'], 'staff' => ['staff']];
    }

    public static function acceptedOrders(): array
    {
        $cases = [];
        foreach (['accepted', 'accepted then partially received', 'accepted then fully received', 'accepted then cancelled by staff'] as $state) {
            foreach (['manager', 'staff'] as $role) {
                $cases["$state / $role"] = [$state, $role];
            }
        }

        return $cases;
    }

    #[DataProvider('acceptedOrders')]
    public function test_def003_rule_1_accepted_orders_cannot_be_deleted(string $state, string $role): void
    {
        $order = $this->requestedOrder();
        $this->actingAs($this->account)->post(route('portal.orders.accept', $order), ['supplier_note' => 'Accepted for DEF-003'])->assertSessionHasNoErrors();
        $this->actingAs($this->manager);
        $item = $order->items()->sole();
        match ($state) {
            'accepted' => null,
            'accepted then partially received' => $this->receive($order, $item, 4, 0),
            'accepted then fully received' => $this->receive($order, $item, 10, 0),
            'accepted then cancelled by staff' => $this->actingAs($this->staff)
                ->post(route('supplier-orders.cancel', $order), ['reason' => 'Cafe no longer needs it'])->assertSessionHasNoErrors(),
        };
        $expectedStatus = ['accepted' => 'ordered', 'accepted then partially received' => 'partially_received',
            'accepted then fully received' => 'received', 'accepted then cancelled by staff' => 'cancelled'][$state];
        $this->assertSame($expectedStatus, $order->fresh()->status);

        $this->assertCannotBeDeleted($order, $this->user($role));
        $this->assertSame('Accepted for DEF-003', $order->fresh()->supplier_note);
    }

    #[DataProvider('cafeRoles')]
    public function test_def003_rule_2_declined_orders_cannot_be_deleted(string $role): void
    {
        $order = $this->requestedOrder();
        $this->actingAs($this->account)->post(route('portal.orders.decline', $order), ['reason' => 'Out of stock this month'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($this->account->id, $order->fresh()->cancelled_by);

        $this->assertCannotBeDeleted($order, $this->user($role));
        $this->actingAs($this->user($role))->get(route('supplier-orders.show', $order))->assertSee('Out of stock this month');
        $this->actingAs($this->account)->get(route('portal.orders.show', $order))->assertOk()->assertSee('Out of stock this month');
    }

    #[DataProvider('cafeRoles')]
    public function test_def003_rule_3_unanswered_orders_cancelled_by_staff_can_be_deleted(string $role): void
    {
        $order = $this->requestedOrder();
        $kept = $this->requestedOrder(); // another order of the same supplier must not be affected
        $keptBefore = $kept->fresh()->getAttributes();
        $movements = StockMovement::count();
        $actor = $this->user($role);

        $this->actingAs($actor)->post(route('supplier-orders.cancel', $order), ['reason' => 'Ordered by mistake'])->assertSessionHasNoErrors();
        $cancelled = $order->fresh();
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull($cancelled->responded_at, 'The supplier never answered this order.');
        $this->assertSame($actor->id, $cancelled->cancelled_by);
        $this->get(route('supplier-orders.show', $order))->assertOk()->assertSee(self::DELETE_BUTTON);

        $this->delete(route('supplier-orders.destroy', $order))->assertSessionHasNoErrors()
            ->assertRedirect(route('supplier-orders.index'));
        $this->assertModelMissing($order);
        $this->assertSame(0, SupplierOrderItem::where('supplier_order_id', $order->id)->count(), 'Order lines are deleted with the order.');
        $this->assertSame($keptBefore, $kept->fresh()->getAttributes());
        $this->assertSame($movements, StockMovement::count(), 'Deleting an unanswered order never touches stock history.');
        $this->actingAs($this->account)->get(route('portal.orders.index'))->assertDontSee($order->order_number)->assertSee($kept->order_number);
    }

    public static function supplierAnswers(): array
    {
        return ['supplier accepts' => ['accept', []], 'supplier declines' => ['decline', ['reason' => 'Cannot supply this week']]];
    }

    /** A delete form opened while the order was unanswered is refused once the supplier has answered. */
    #[DataProvider('supplierAnswers')]
    public function test_def003_a_stale_delete_is_refused_after_the_supplier_answers(string $decision, array $payload): void
    {
        $order = $this->requestedOrder();
        $this->actingAs($this->staff)->get(route('supplier-orders.show', $order))->assertSee(self::DELETE_BUTTON);

        $this->actingAs($this->account)->post(route("portal.orders.$decision", $order), $payload)->assertSessionHasNoErrors();
        $answered = $order->fresh()->getAttributes();

        $this->actingAs($this->staff)->delete(route('supplier-orders.destroy', $order))->assertSessionHasErrors(['order' => self::ANSWERED]);
        $this->assertSame($answered, $order->fresh()->getAttributes());
        $this->assertSame(1, $order->items()->count());
    }

    private function user(string $role): User
    {
        return $role === 'manager' ? $this->manager : $this->staff;
    }

    private function requestedOrder(): SupplierOrder
    {
        $this->actingAs($this->manager)->post(route('supplier-orders.store'), [
            'supplier_id' => $this->supplier->id, 'order_date' => now('Asia/Kuala_Lumpur')->format('Y-m-d'),
            'items' => [['product_id' => $this->product->id, 'quantity' => 10]],
        ])->assertSessionHasNoErrors();

        return SupplierOrder::latest('id')->firstOrFail();
    }

    private function receive(SupplierOrder $order, SupplierOrderItem $item, int $quantity, int $expectedReceived): void
    {
        $this->post(route('supplier-orders.receive', $order), ['receipts' => [$item->id => ['quantity' => $quantity, 'expected_received' => $expectedReceived]]])
            ->assertSessionHasNoErrors();
    }

    private function assertCannotBeDeleted(SupplierOrder $order, User $actor): void
    {
        $before = [$order->fresh()->getAttributes(), SupplierOrderItem::orderBy('id')->get()->map->getAttributes()->all(),
            StockMovement::count(), SupplierOrder::count()];

        $this->actingAs($actor)->get(route('supplier-orders.show', $order))->assertOk()->assertDontSee(self::DELETE_BUTTON);
        $this->delete(route('supplier-orders.destroy', $order))->assertSessionHasErrors(['order' => self::ANSWERED]);

        $this->assertSame($before, [$order->fresh()->getAttributes(), SupplierOrderItem::orderBy('id')->get()->map->getAttributes()->all(),
            StockMovement::count(), SupplierOrder::count()], 'A refused delete must leave the order, its lines and stock history unchanged.');
        $this->actingAs($this->account)->get(route('portal.orders.index'))->assertOk()->assertSee($order->order_number);
    }
}
