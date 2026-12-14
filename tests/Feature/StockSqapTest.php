<?php

namespace Tests\Feature;

use App\Models\{Product, Stock, StockMovement, User};
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockSqapTest extends TestCase
{
    use RefreshDatabase;

    private function stock(int $quantity = 50): Stock
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $product = Product::create(['name' => 'SQAP Coffee', 'sku' => 'SQAP-001', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => 10, 'status' => 'active']);
        return $product->stock()->create(['quantity' => $quantity, 'reorder_level' => 10, 'target_stock' => 100, 'location' => 'Shelf A']);
    }

    public function test_tc01_stock_listing_displays_product_and_current_quantity(): void
    {
        $stock = $this->stock();
        $this->get(route('stocks.index'))->assertOk()->assertSee('SQAP Coffee')->assertSee('SQAP-001')
            ->assertSee('<td class="number quantity">50</td>', false)
            ->assertViewHas('stocks', fn ($stocks) => $stocks->first()->id === $stock->id && $stocks->first()->quantity === 50);
    }

    public function test_tc02_stock_in_adds_twenty_to_fifty(): void
    {
        $stock = $this->stock();
        $this->post(route('stocks.stock-in', $stock), ['quantity' => 20, 'reason' => 'Delivery'])->assertRedirect(route('stocks.show', $stock))->assertSessionHasNoErrors();
        $this->assertSame(70, $stock->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', ['stock_id' => $stock->id, 'type' => 'stock_in', 'quantity_before' => 50, 'quantity_after' => 70, 'quantity_change' => 20, 'created_by' => auth()->id(), 'reason' => 'Delivery']);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_tc03_stock_out_removes_fifteen_from_fifty(): void
    {
        $stock = $this->stock();
        $this->post(route('stocks.stock-out', $stock), ['quantity' => 15, 'reason' => 'Used for drinks'])->assertSessionHasNoErrors();
        $this->assertSame(35, $stock->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', ['stock_id' => $stock->id, 'type' => 'stock_out', 'quantity_before' => 50, 'quantity_after' => 35, 'quantity_change' => -15]);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_tc04_insufficient_stock_is_rejected(): void
    {
        $stock = $this->stock();
        $this->post(route('stocks.stock-out', $stock), ['quantity' => 60, 'reason' => 'Too many'])->assertSessionHasErrors(['quantity' => 'Insufficient stock for this withdrawal.']);
        $this->assertSame(50, $stock->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_tc05_negative_transaction_amount_is_rejected_for_both_operations(): void
    {
        $this->assertInvalidAmount(-10);
    }

    public function test_tc06_zero_transaction_amount_is_rejected_for_both_operations(): void
    {
        $this->assertInvalidAmount(0);
    }

    private function assertInvalidAmount(mixed $quantity): void
    {
        $stock = $this->stock();
        foreach (['stock-in', 'stock-out'] as $operation) {
            $this->post(route('stocks.'.$operation, $stock), ['quantity' => $quantity, 'reason' => 'Invalid amount'])->assertSessionHasErrors('quantity');
            $this->assertSame(50, $stock->fresh()->quantity);
            $this->assertDatabaseCount('stock_movements', 0);
        }
    }

    public function test_tc07_below_reorder_level_is_low_stock(): void
    {
        $this->assertStatus(5, 'low', true);
    }

    public function test_tc08_equal_to_reorder_level_is_low_stock(): void
    {
        $this->assertStatus(10, 'low', true);
    }

    public function test_tc09_above_reorder_level_is_not_low_stock(): void
    {
        $this->assertStatus(15, 'in-stock', false);
    }

    private function assertStatus(int $quantity, string $status, bool $included): void
    {
        $stock = $this->stock($quantity);
        $this->assertSame($status, $stock->status);
        $response = $this->get(route('stocks.index', ['status' => 'low']))->assertOk();
        $response->assertViewHas('stocks', fn ($stocks) => $stocks->contains('id', $stock->id) === $included);
        if ($included) $response->assertSee('SQAP-001');
        else $response->assertDontSee('SQAP-001');
    }

    public function test_tc12_failure_after_balance_update_rolls_back_without_movement(): void
    {
        $stock = $this->stock();
        $originalDispatcher = StockMovement::getEventDispatcher();
        StockMovement::setEventDispatcher(clone $originalDispatcher);
        $reached = false;
        StockMovement::creating(function () use ($stock, &$reached) {
            $reached = true;
            $this->assertSame(70, Stock::findOrFail($stock->id)->quantity);
            $this->assertDatabaseCount('stock_movements', 0);
            throw new \RuntimeException('TC12 simulated movement failure');
        });
        try {
            $this->withoutExceptionHandling()->post(route('stocks.stock-in', $stock), ['quantity' => 20, 'reason' => 'TC12']);
            $this->fail('Expected the injected failure.');
        } catch (\RuntimeException $error) {
            $this->assertSame('TC12 simulated movement failure', $error->getMessage());
        } finally {
            StockMovement::setEventDispatcher($originalDispatcher);
        }
        $this->assertTrue($reached);
        $this->assertSame(50, $stock->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_out_can_leave_zero_balance(): void
    {
        $stock = $this->stock();
        $this->post(route('stocks.stock-out', $stock), ['quantity' => 50, 'reason' => 'Use remaining units'])->assertSessionHasNoErrors();
        $this->assertSame(0, $stock->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', ['quantity_before' => 50, 'quantity_after' => 0, 'quantity_change' => -50]);
        $this->get(route('stocks.index', ['status' => 'low']))->assertDontSee('SQAP-001');
    }

    public function test_fractional_transaction_amount_is_rejected(): void
    {
        $this->assertInvalidAmount('1.5');
    }

    public function test_stock_in_overflow_rolls_back(): void
    {
        $stock = $this->stock(999990);
        $this->post(route('stocks.stock-in', $stock), ['quantity' => 20, 'reason' => 'Too many'])->assertSessionHasErrors('quantity');
        $this->assertSame(999990, $stock->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_transaction_requires_reason_and_integer_amount(): void
    {
        $stock = $this->stock();
        foreach (['stock-in', 'stock-out'] as $operation) {
            $this->post(route('stocks.'.$operation, $stock), ['quantity' => 1])->assertSessionHasErrors('reason');
            foreach ([null, 'abc', 1000001] as $quantity) {
                $this->post(route('stocks.'.$operation, $stock), ['quantity' => $quantity, 'reason' => 'Invalid'])->assertSessionHasErrors('quantity');
            }
        }
        $this->assertSame(50, $stock->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_service_rejects_nonpositive_and_noninteger_amounts_without_writes(): void
    {
        $stock = $this->stock();
        foreach (['stockIn', 'stockOut'] as $method) {
            foreach ([0, -10, 1.5, '5'] as $quantity) {
                try {
                    app(InventoryService::class)->$method($stock, $quantity, 'Invalid', auth()->id());
                    $this->fail('Invalid amount accepted by service.');
                } catch (\Illuminate\Validation\ValidationException $error) {
                    $this->assertArrayHasKey('quantity', $error->errors());
                }
            }
        }
        $this->assertSame(50, $stock->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_transactions_are_authorised_for_staff_but_not_guests_or_suppliers(): void
    {
        $stock = $this->stock();
        auth()->logout();
        foreach (['stock-in', 'stock-out'] as $operation) {
            $this->post(route('stocks.'.$operation, $stock), ['quantity' => 1, 'reason' => 'Access'])->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create(['role' => 'supplier']));
        foreach (['stock-in', 'stock-out'] as $operation) {
            $this->post(route('stocks.'.$operation, $stock), ['quantity' => 1, 'reason' => 'Access'])->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'staff']));
        foreach (['stock-in', 'stock-out'] as $operation) {
            $this->post(route('stocks.'.$operation, $stock), ['quantity' => 1, 'reason' => 'Access'])->assertSessionHasNoErrors();
        }
        $this->assertSame(50, $stock->fresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_crud_create_read_update_delete_remains_accessible(): void
    {
        $stock = $this->stock();
        $product = $stock->product;
        $stock->delete();
        $this->get(route('stocks.index'))->assertSee(route('stocks.create'), false);
        $this->get(route('stocks.create'))->assertOk()->assertSee('SQAP Coffee');
        $this->post(route('stocks.store'), ['product_id' => $product->id, 'quantity' => 50, 'reorder_level' => 10, 'target_stock' => 100, 'location' => 'Shelf A'])->assertSessionHasNoErrors();
        $stock = Stock::where('product_id', $product->id)->firstOrFail();
        $this->assertSame(50, $stock->quantity);
        $this->assertDatabaseHas('stock_movements', ['stock_id' => $stock->id, 'type' => 'opening', 'quantity_after' => 50]);
        $this->get(route('stocks.index', ['q' => 'SQAP-001']))->assertOk()->assertSee('SQAP Coffee');
        $this->get(route('stocks.index', ['q' => 'not-found']))->assertDontSee('SQAP Coffee');
        $this->get(route('stocks.show', $stock))->assertOk()->assertSee('Shelf A')->assertSee('Initial stock recorded')
            ->assertSee('Edit stock information')->assertSee('adjust the physical count')->assertSee('Record stock-in')->assertSee('Record stock-out')
            ->assertSee('data-confirm=', false)->assertSee(route('stocks.destroy', $stock), false);
        $this->get(route('stocks.edit', $stock))->assertOk()->assertSee('Physical stock count')->assertSee('Stock settings');
        $this->put(route('stocks.update', $stock), ['quantity' => 40, 'expected_quantity' => 50, 'reason' => 'Physical count', 'reorder_level' => 12, 'target_stock' => 80, 'location' => 'Shelf B'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('stocks', ['id' => $stock->id, 'quantity' => 40, 'reorder_level' => 12, 'target_stock' => 80, 'location' => 'Shelf B']);
        $this->assertDatabaseHas('stock_movements', ['stock_id' => $stock->id, 'type' => 'adjustment', 'quantity_change' => -10]);
        $this->delete(route('stocks.destroy', $stock))->assertRedirect(route('stocks.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('stocks', ['id' => $stock->id]);
        $this->assertDatabaseMissing('stock_movements', ['stock_id' => $stock->id]);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_filtered_pagination_keeps_fifteen_rows_and_query_string(): void
    {
        $this->stock(5);
        for ($i = 2; $i <= 16; $i++) {
            $product = Product::create(['name' => 'SQAP '.$i, 'sku' => 'SQAP-'.$i, 'category' => 'Other', 'unit' => 'piece', 'unit_price' => 1, 'status' => 'active']);
            $product->stock()->create(['quantity' => 5, 'reorder_level' => 10, 'target_stock' => 30]);
        }
        $this->get(route('stocks.index', ['status' => 'low', 'q' => 'SQAP']))->assertOk()
            ->assertViewHas('stocks', fn ($stocks) => $stocks->count() === 15 && $stocks->total() === 16 && str_contains($stocks->nextPageUrl(), 'status=low') && str_contains($stocks->nextPageUrl(), 'q=SQAP'));
        $this->get(route('stocks.index', ['status' => 'low', 'q' => 'SQAP', 'page' => 2]))->assertOk()
            ->assertViewHas('stocks', fn ($stocks) => $stocks->count() === 1 && $stocks->total() === 16);
    }
}
