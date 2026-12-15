<?php

namespace Tests\Feature;

use App\Models\{Product, StockMovement, Supplier, SupplierOrder, SupplierOrderItem, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

// Tactic 8 (FS-02B, CR-TC12): pessimistic locking with a state-transition guard.
// Two supplier responses to the same pending order are sent as real web requests from two
// separate PHP processes, each with its own MariaDB/InnoDB connection.
//
// Determinism: the test first takes the order's row lock itself (the "gate"). Both requests
// therefore pass validation, open their transactions and block on SELECT ... FOR UPDATE for
// the same row. InnoDB's information_schema proves both are waiting at the same time before
// the gate is released, so the requests genuinely compete for the lock instead of running
// one after the other. Which request wins is decided by InnoDB; the assertions hold for
// either winner: exactly one response takes effect and the other is rejected by the guard.
class SupplierOrderResponseConcurrencyTest extends TestCase
{
    use DatabaseMigrations; // committed fixtures are visible to the worker processes

    private User $account;
    private SupplierOrder $order;
    private SupplierOrder $control;

    protected function setUp(): void
    {
        parent::setUp();
        $supplier = Supplier::create(['name' => 'Concurrent Supplier', 'email' => 'concurrent@t8.test', 'status' => 'active']);
        $this->account = User::factory()->create(['role' => 'supplier', 'supplier_id' => $supplier->id, 'email' => $supplier->email]);
        $product = Product::create(['name' => 'T8 Oat Milk', 'sku' => 'T8-OAT', 'category' => 'Milk & Dairy', 'unit' => 'litre', 'unit_price' => '8.50', 'status' => 'active']);
        $supplier->products()->attach($product, ['unit_cost' => '6.00', 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);
        $this->order = $this->pendingOrder($supplier, $product, 'PO-T8-TARGET');
        $this->control = $this->pendingOrder($supplier, $product, 'PO-T8-CONTROL'); // must never change
    }

    private function pendingOrder(Supplier $supplier, Product $product, string $number): SupplierOrder
    {
        $order = $supplier->orders()->create(['order_number' => $number, 'order_date' => '2026-12-01', 'status' => 'requested']);
        $order->items()->create(['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => '6.00']);

        return $order->fresh();
    }

    public static function competingResponses(): array
    {
        return [
            'accept races decline' => ['accept', 'decline'],
            'decline races accept' => ['decline', 'accept'],
            'duplicate accept submissions' => ['accept', 'accept'],
            'duplicate decline submissions' => ['decline', 'decline'],
        ];
    }

    #[DataProvider('competingResponses')]
    public function test_t8_competing_responses_to_one_order_produce_exactly_one_effect(string $first, string $second): void
    {
        $itemsBefore = SupplierOrderItem::orderBy('id')->get()->map->getAttributes()->all();
        $controlBefore = $this->control->fresh()->getAttributes();
        $counts = $this->counts();

        // Gate: hold the order row lock so both requests must queue on it.
        DB::beginTransaction();
        DB::selectOne('SELECT id FROM supplier_orders WHERE id = ? FOR UPDATE', [$this->order->id]);
        $workers = [
            $this->startWorker($first, $this->payload($first, 'First')),
            $this->startWorker($second, $this->payload($second, 'Second')),
        ];
        try {
            $connections = array_map(fn (Process $worker) => $this->assertWaitsForOrderLock($worker), $workers);
            $this->assertCount(2, array_unique($connections), 'Each request must use its own database connection.');
            $this->assertSame(2, $this->waitingOnOrderLock($connections), 'Both requests must be blocked on the order row at the same time.');
        } finally {
            DB::rollBack(); // release the gate; the test itself changed nothing
        }

        $results = array_map(fn (Process $worker) => $this->finish($worker), $workers);
        $succeeded = array_keys(array_filter($results, fn (array $r) => $r['outcome'] === 'SUCCESS'));
        $rejected = array_keys(array_filter($results, fn (array $r) => $r['outcome'] === 'REJECTED'));

        // 1-2. Exactly one response succeeds; the other is rejected by the state guard, not by validation.
        $this->assertCount(1, $succeeded, 'Exactly one competing response may succeed: '.json_encode($results));
        $this->assertCount(1, $rejected, 'The other competing response must be rejected: '.json_encode($results));
        $winner = [$first, $second][$succeeded[0]];
        $loser = $results[$rejected[0]];
        $this->assertSame('order', $loser['errors'], 'The loser must be stopped by the order-state guard.');
        $this->assertSame([$first, $second][$rejected[0]] === 'accept'
            ? 'This order has already been answered or cancelled.'
            : 'Only new orders can be declined.', $loser['message']);
        $this->assertSame(302, $loser['status']);

        // 3. The order ends in exactly one valid final state, written only by the winner.
        $order = $this->order->fresh();
        $winnerLabel = $succeeded[0] === 0 ? 'First' : 'Second';
        $this->assertNotNull($order->responded_at);
        if ($winner === 'accept') {
            $this->assertSame('ordered', $order->status);
            $this->assertSame($winnerLabel.' worker accepts', $order->supplier_note);
            $this->assertSame('2099-01-15', $order->expected_delivery_date->toDateString());
            $this->assertNull($order->cancel_reason);
            $this->assertNull($order->cancelled_by);
        } else {
            $this->assertSame('cancelled', $order->status);
            $this->assertSame($winnerLabel.' worker declines', $order->cancel_reason);
            $this->assertSame($this->account->id, $order->cancelled_by);
            $this->assertNull($order->supplier_note, 'A decline must not store an acceptance note.');
        }

        // 4-6. No duplicate stock movements, no duplicate effects, nothing else touched.
        $this->assertSame($counts, $this->counts(), 'No rows may be added or removed by competing responses.');
        $this->assertSame(0, StockMovement::count(), 'Responding to an order must never move stock.');
        $this->assertSame($itemsBefore, SupplierOrderItem::orderBy('id')->get()->map->getAttributes()->all(), 'Order lines must be unchanged.');
        $this->assertSame($controlBefore, $this->control->fresh()->getAttributes(), 'Other orders must be unchanged.');

        // A later response is still rejected and leaves the stored winner intact.
        $stored = $order->getAttributes();
        $this->actingAs($this->account)->post(route('portal.orders.accept', $order))->assertSessionHasErrors('order');
        $this->post(route('portal.orders.decline', $order), ['reason' => 'Too late'])->assertSessionHasErrors('order');
        $this->assertSame($stored, $order->fresh()->getAttributes());
    }

    public static function decisions(): array
    {
        return ['accept' => ['accept'], 'decline' => ['decline']];
    }

    // Tactic 7 (FS-02B, CR-TC08/09, DEF-004): stale ownership after reassignment, on separate connections.
    // The supplier's request passes the ownership pre-check (the order is still theirs) and then waits
    // for the order row lock. While it waits, another connection reassigns the order to a different
    // supplier and commits. The waiting request must re-check ownership on the locked record and refuse.
    #[DataProvider('decisions')]
    public function test_t7_a_waiting_response_is_refused_after_a_concurrent_reassignment(string $decision): void
    {
        $other = Supplier::create(['name' => 'New Owner', 'email' => 'new-owner@t7.test', 'status' => 'active']);
        $otherAccount = User::factory()->create(['role' => 'supplier', 'supplier_id' => $other->id, 'email' => $other->email]);
        $itemsBefore = SupplierOrderItem::orderBy('id')->get()->map->getAttributes()->all();
        $controlBefore = $this->control->fresh()->getAttributes();
        $counts = $this->counts();

        DB::beginTransaction();
        DB::selectOne('SELECT id FROM supplier_orders WHERE id = ? FOR UPDATE', [$this->order->id]);
        $worker = $this->startWorker($decision, $this->payload($decision, 'Stale'));
        try {
            // Reaching the lock wait proves the request already passed the ownership pre-check as the original supplier.
            $this->assertWaitsForOrderLock($worker);
            DB::table('supplier_orders')->where('id', $this->order->id)->update(['supplier_id' => $other->id, 'updated_at' => now()]);
            DB::commit(); // the reassignment is committed while the response is still waiting
        } catch (\Throwable $error) {
            DB::rollBack();
            throw $error;
        }

        $result = $this->finish($worker);
        $this->assertSame('REJECTED', $result['outcome']);
        $this->assertSame(404, $result['status'], 'The previous owner must be refused once the locked record shows the new owner.');
        $order = $this->order->fresh();
        $this->assertSame($other->id, $order->supplier_id);
        $this->assertSame('requested', $order->status);
        $this->assertNull($order->responded_at);
        $this->assertNull($order->supplier_note);
        $this->assertNull($order->cancel_reason);
        $this->assertNull($order->cancelled_by);
        $this->assertSame($counts, $this->counts());
        $this->assertSame($itemsBefore, SupplierOrderItem::orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame($controlBefore, $this->control->fresh()->getAttributes());

        // The new owner can still answer the order normally.
        $this->actingAs($otherAccount)->post(route('portal.orders.accept', $order), ['supplier_note' => 'New owner accepts'])->assertSessionHasNoErrors();
        $this->assertSame('ordered', $order->fresh()->status);
    }

    private function counts(): array
    {
        return [SupplierOrder::count(), SupplierOrderItem::count(), StockMovement::count(), User::count(), Supplier::count()];
    }

    /** Distinct note/reason per worker makes it possible to tell which response was stored. */
    private function payload(string $decision, string $label): array
    {
        return $decision === 'accept'
            ? ['supplier_note' => $label.' worker accepts', 'expected_delivery_date' => '2099-01-15']
            : ['reason' => $label.' worker declines'];
    }

    private function startWorker(string $decision, array $payload): Process
    {
        $c = config('database.connections.mysql');
        $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'vendorsync_testing', 'DB_URL' => '',
            'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'];
        $worker = new Process([PHP_BINARY, base_path('tests/Support/portal-response-worker.php'), $decision,
            (string) $this->account->id, (string) $this->order->id, json_encode($payload)], base_path(), $env);
        $worker->setTimeout(30);
        $worker->start();

        return $worker;
    }

    /** Wait until InnoDB reports the worker's own connection waiting for the order row lock. */
    private function assertWaitsForOrderLock(Process $worker): int
    {
        $deadline = microtime(true) + 12;
        $id = null;
        $blocked = 0;
        do {
            if (!$id && preg_match('/CONNECTION:(\d+)/', $worker->getOutput(), $m)) {
                $id = (int) $m[1];
            }
            if ($id) {
                $blocked = $this->waitingOnOrderLock([$id]);
            }
            if ($blocked > 0) {
                break;
            }
            usleep(250000); // InnoDB's information_schema cache refreshes only if unread for >= 0.1 s
        } while (microtime(true) < $deadline && $worker->isRunning());
        $this->assertNotNull($id, 'Worker did not report its database connection. '.$worker->getErrorOutput());
        $this->assertNotSame((int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id, $id, 'Worker must use a separate database connection.');
        $this->assertSame(1, $blocked, 'Worker must be waiting for the order row lock. Output: '.$worker->getOutput().$worker->getErrorOutput());

        return $id;
    }

    private function waitingOnOrderLock(array $connectionIds): int
    {
        $marks = implode(',', array_fill(0, count($connectionIds), '?'));

        return (int) DB::selectOne("SELECT COUNT(*) AS total FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id IN ($marks)
            AND trx_state = 'LOCK WAIT' AND trx_query LIKE '%`supplier_orders`%for update%'", $connectionIds)->total;
    }

    private function finish(Process $worker): array
    {
        $worker->wait();
        $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
        $out = $worker->getOutput();
        preg_match('/STATUS:(\d+)/', $out, $status);
        preg_match('/ERRORS:(.*)/', $out, $errors);
        preg_match('/MESSAGE:(.*)/', $out, $message);

        return [
            'status' => (int) ($status[1] ?? 0),
            'errors' => trim($errors[1] ?? ''),
            'message' => trim($message[1] ?? ''),
            'outcome' => str_contains($out, 'SUCCESS') ? 'SUCCESS' : (str_contains($out, 'REJECTED') ? 'REJECTED' : 'UNKNOWN'),
        ];
    }
}
