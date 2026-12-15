<?php

namespace Tests\Feature;

use App\Models\{Product, Supplier, SupplierOrder, SupplierOrderItem, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

// DEF-006: supplier eligibility must be decided inside the order transaction with the
// supplier row locked, so a concurrent deactivation can never be bypassed.
// Rule: inactive suppliers cannot receive new orders, but can still answer existing ones.
// The concurrency tests run real web requests in separate PHP processes, each with its own
// MariaDB/InnoDB connection, and prove overlap through information_schema lock waits.
class Def006SupplierEligibilityTest extends TestCase
{
    use DatabaseMigrations; // committed fixtures are visible to the worker processes

    private User $manager;
    private Supplier $supplierA;
    private Supplier $supplierB;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'manager']);
        $this->supplierA = $this->supplier('Supplier A');
        $this->supplierB = $this->supplier('Supplier B');
        $this->product = Product::create(['name' => 'DEF-006 Oat Milk', 'sku' => 'DEF006', 'category' => 'Milk & Dairy', 'unit' => 'litre', 'unit_price' => '8.50', 'status' => 'active']);
        foreach ([$this->supplierA, $this->supplierB] as $supplier) {
            $this->product->suppliers()->attach($supplier, ['unit_cost' => 0, 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);
        }
    }

    private function supplier(string $name, string $status = 'active'): Supplier
    {
        $supplier = Supplier::create(['name' => $name, 'email' => strtolower(str_replace(' ', '', $name)).'@def006.test', 'status' => $status]);
        User::factory()->create(['role' => 'supplier', 'supplier_id' => $supplier->id, 'email' => $supplier->email]);
        return $supplier;
    }

    private function orderPayload(Supplier $supplier, int $quantity = 10): array
    {
        return ['supplier_id' => $supplier->id, 'order_date' => now('Asia/Kuala_Lumpur')->format('Y-m-d'),
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]]];
    }

    private function supplierPayload(Supplier $supplier, string $status): array
    {
        return ['name' => $supplier->name, 'email' => $supplier->account->email, 'status' => $status];
    }

    private function existingOrder(Supplier $supplier, int $quantity = 10): SupplierOrder
    {
        $this->actingAs($this->manager)->post(route('supplier-orders.store'), $this->orderPayload($supplier, $quantity))->assertSessionHasNoErrors();
        return SupplierOrder::with('items')->latest('id')->firstOrFail();
    }

    private function snapshot(): array
    {
        return [SupplierOrder::count(), SupplierOrderItem::count()];
    }

    private function startWorker(string $mode, User $user, array $payload): Process
    {
        $c = config('database.connections.mysql');
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'vendorsync_testing', 'DB_URL' => '',
            'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        $worker = new Process([PHP_BINARY, base_path('tests/Support/def006-worker.php'), $mode, (string) $user->id, json_encode($payload)], base_path(), $env);
        $worker->setTimeout(30);
        $worker->start();
        return $worker;
    }

    /** Wait until InnoDB reports the worker's own connection waiting for the supplier row lock held by this test. */
    private function assertWorkerWaitsForLock(Process $worker): int
    {
        $deadline = microtime(true) + 12;
        $id = null; $blocked = 0;
        do {
            if (!$id && preg_match('/CONNECTION:(\d+)/', $worker->getOutput(), $m)) $id = (int) $m[1];
            if ($id) {
                // InnoDB reports the worker's transaction in LOCK WAIT on the supplier row (SELECT ... FOR UPDATE).
                $blocked = (int) DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = ? AND trx_state = 'LOCK WAIT' AND trx_query LIKE '%`suppliers`%for update%'", [$id])->total;
            }
            if ($blocked > 0) break;
            usleep(250000); // InnoDB's information_schema cache refreshes only if unread for >= 0.1 s
        } while (microtime(true) < $deadline && $worker->isRunning());
        $this->assertNotNull($id, 'Worker did not report its database connection. '.$worker->getErrorOutput());
        $this->assertNotSame((int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id, $id, 'Worker must use a separate database connection.');
        $this->assertGreaterThan(0, $blocked, 'Worker must be waiting for the supplier row lock held by the test. Output: '.$worker->getOutput().$worker->getErrorOutput());
        return $id;
    }

    private function finish(Process $worker): string
    {
        $worker->wait();
        $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
        return $worker->getOutput();
    }

    // ---------- Sequential business-rule tests ----------

    public function test_def006_01_create_order_for_active_supplier_is_accepted(): void
    {
        $order = $this->existingOrder($this->supplierA);
        $this->assertSame($this->supplierA->id, $order->supplier_id);
        $this->assertSame('requested', $order->status);
        $this->assertCount(1, $order->items);
    }

    public function test_def006_02_create_order_for_inactive_supplier_is_rejected(): void
    {
        $this->supplierA->update(['status' => 'inactive']);
        $before = $this->snapshot();
        $this->actingAs($this->manager)->post(route('supplier-orders.store'), $this->orderPayload($this->supplierA))->assertSessionHasErrors('supplier_id');
        $this->assertSame($before, $this->snapshot(), 'A rejected order must leave no order or order lines.');
    }

    public function test_def006_03_reassign_order_to_inactive_supplier_is_rejected_and_original_kept(): void
    {
        $order = $this->existingOrder($this->supplierA, 10);
        $this->supplierB->update(['status' => 'inactive']);
        $itemIds = $order->items->pluck('id')->all();
        $this->actingAs($this->manager)->put(route('supplier-orders.update', $order), $this->orderPayload($this->supplierB, 25))->assertSessionHasErrors('supplier_id');
        $order = $order->fresh('items');
        $this->assertSame($this->supplierA->id, $order->supplier_id);
        $this->assertSame($itemIds, $order->items->pluck('id')->all());
        $this->assertSame(10, $order->items->first()->quantity);
    }

    // ---------- Real concurrency: deactivation wins the lock first ----------

    public function test_def006_04_supplier_deactivated_before_order_creation_gets_lock_rejects_creation(): void
    {
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            // Another operation deactivates the supplier and still holds its row lock (not yet committed).
            Supplier::whereKey($this->supplierA->id)->lockForUpdate()->firstOrFail()->update(['status' => 'inactive']);
            // The order request's early validation still sees the committed "active" row,
            // so it reaches the transaction and must wait for the supplier lock.
            $worker = $this->startWorker('create', $this->manager, $this->orderPayload($this->supplierA));
            $this->assertWorkerWaitsForLock($worker);
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
        }
        $output = $this->finish($worker);
        $this->assertStringContainsString('REJECTED', $output);
        $this->assertStringContainsString('ERRORS:supplier_id', $output);
        $this->assertSame($before, $this->snapshot(), 'No order or order lines may be created for the inactive supplier.');
        $this->assertSame('inactive', $this->supplierA->fresh()->status);
    }

    public function test_def006_05_supplier_deactivated_before_reassignment_gets_lock_rejects_and_preserves_order(): void
    {
        $order = $this->existingOrder($this->supplierA, 10);
        $itemIds = $order->items->pluck('id')->all();
        $before = $this->snapshot();
        DB::beginTransaction();
        try {
            Supplier::whereKey($this->supplierB->id)->lockForUpdate()->firstOrFail()->update(['status' => 'inactive']);
            $worker = $this->startWorker('reassign', $this->manager, ['_order_id' => $order->id] + $this->orderPayload($this->supplierB, 25));
            $this->assertWorkerWaitsForLock($worker);
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
        }
        $output = $this->finish($worker);
        $this->assertStringContainsString('REJECTED', $output);
        $this->assertSame($before, $this->snapshot());
        $order = $order->fresh('items');
        $this->assertSame($this->supplierA->id, $order->supplier_id, 'The original assignment must be preserved.');
        $this->assertSame($itemIds, $order->items->pluck('id')->all(), 'Order lines must not be partially replaced.');
        $this->assertSame(10, $order->items->first()->quantity);
    }

    // ---------- Real concurrency: the order operation holds the supplier lock first ----------

    public function test_def006_06_deactivation_waits_while_order_creation_holds_supplier_lock(): void
    {
        DB::beginTransaction();
        try {
            // The order is created inside an open transaction, so its supplier lock stays held.
            $this->actingAs($this->manager)->post(route('supplier-orders.store'), $this->orderPayload($this->supplierA))->assertSessionHasNoErrors();
            $worker = $this->startWorker('deactivate', $this->manager, ['_supplier_id' => $this->supplierA->id] + $this->supplierPayload($this->supplierA, 'inactive'));
            $this->assertWorkerWaitsForLock($worker);
            $this->assertSame('active', DB::table('suppliers')->where('id', $this->supplierA->id)->value('status'), 'Deactivation must not happen while the order holds the lock.');
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
        }
        $this->assertStringContainsString('SUCCESS', $this->finish($worker));
        // Serialized: the order was decided while the supplier was active; deactivation applied afterwards.
        $this->assertSame(1, SupplierOrder::where('supplier_id', $this->supplierA->id)->count());
        $this->assertSame('inactive', $this->supplierA->fresh()->status);
        // From now on the supplier cannot receive new orders.
        $this->actingAs($this->manager)->post(route('supplier-orders.store'), $this->orderPayload($this->supplierA))->assertSessionHasErrors('supplier_id');
        $this->assertSame(1, SupplierOrder::count());
    }

    public function test_def006_07_deactivation_waits_while_reassignment_holds_supplier_lock(): void
    {
        $order = $this->existingOrder($this->supplierA, 10);
        DB::beginTransaction();
        try {
            $this->actingAs($this->manager)->put(route('supplier-orders.update', $order), $this->orderPayload($this->supplierB, 25))->assertSessionHasNoErrors();
            $worker = $this->startWorker('deactivate', $this->manager, ['_supplier_id' => $this->supplierB->id] + $this->supplierPayload($this->supplierB, 'inactive'));
            $this->assertWorkerWaitsForLock($worker);
            $this->assertSame('active', DB::table('suppliers')->where('id', $this->supplierB->id)->value('status'));
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
        }
        $this->assertStringContainsString('SUCCESS', $this->finish($worker));
        $order = $order->fresh('items');
        $this->assertSame($this->supplierB->id, $order->supplier_id, 'Reassignment committed while the supplier was still active.');
        $this->assertSame(25, $order->items->first()->quantity);
        $this->assertSame('inactive', $this->supplierB->fresh()->status);
        $this->assertSame(1, SupplierOrderItem::count(), 'Reassignment must leave exactly the new order lines.');
    }

    // ---------- Inactive suppliers keep answering their existing orders ----------

    public function test_def006_08_inactive_supplier_can_accept_existing_assigned_order(): void
    {
        $order = $this->existingOrder($this->supplierA);
        $this->supplierA->update(['status' => 'inactive']);
        $this->actingAs($this->supplierA->account)->post(route('portal.orders.accept', $order), ['supplier_note' => 'Still delivering'])->assertSessionHasNoErrors();
        $this->assertSame('ordered', $order->fresh()->status);
    }

    public function test_def006_09_inactive_supplier_can_decline_existing_assigned_order(): void
    {
        $order = $this->existingOrder($this->supplierA);
        $this->supplierA->update(['status' => 'inactive']);
        $this->actingAs($this->supplierA->account)->post(route('portal.orders.decline', $order), ['reason' => 'We have stopped supplying'])->assertSessionHasNoErrors();
        $order = $order->fresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('We have stopped supplying', $order->cancel_reason);
    }
}
