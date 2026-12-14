<?php

namespace Tests\Feature;

use App\Models\{Product, Stock, StockMovement, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class StockConcurrencyTest extends TestCase
{
    // Committed fixtures are visible to both independent PHP processes.
    // Tests\TestCase verifies the database before this trait refreshes it.
    use DatabaseMigrations;

    public function test_tc10_concurrent_stock_outs_both_succeed_without_lost_update(): void
    {
        $users = User::factory()->count(2)->create(['role' => 'staff']);
        $product = Product::create(['name' => 'TC10 coffee', 'sku' => 'TC10', 'category' => 'Other', 'unit' => 'piece', 'unit_price' => 1, 'status' => 'active']);
        $stock = $product->stock()->create(['quantity' => 100, 'reorder_level' => 10, 'target_stock' => 100]);
        $connection = config('database.connections.mysql');
        $environment = [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'vendorsync_testing', 'DB_URL' => '',
            'DB_HOST' => $connection['host'], 'DB_PORT' => (string) $connection['port'],
            'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
        ];
        $workers = [];
        DB::beginTransaction();
        try {
            Stock::whereKey($stock->id)->lockForUpdate()->firstOrFail();
            foreach ([20, 30] as $index => $amount) {
                $worker = new Process([PHP_BINARY, base_path('tests/Support/stock-withdraw-worker.php'), (string) $stock->id, (string) $amount, (string) $users[$index]->id], base_path(), $environment);
                $worker->setTimeout(20);
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            $blocked = 0;
            $ids = [];
            do {
                $ids = [];
                foreach ($workers as $worker) {
                    if (preg_match('/CONNECTION:(\d+)/', $worker->getOutput(), $match)) $ids[] = (int) $match[1];
                }
                if (count($ids) === 2) {
                    // Prove overlap: both connections are simultaneously waiting for our row lock.
                    $blocked = (int) DB::selectOne(
                        'SELECT COUNT(DISTINCT t.trx_mysql_thread_id) AS total FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id = w.requesting_trx_id WHERE t.trx_mysql_thread_id IN (?, ?)',
                        $ids
                    )->total;
                }
                if ($blocked === 2) break;
                usleep(50000);
            } while (microtime(true) < $deadline);
            $this->assertCount(2, array_unique($ids), 'Workers must use distinct database connections.');
            $this->assertSame(2, $blocked, 'Both withdrawals must overlap while waiting for the stock row lock.');
            DB::commit();
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
                $this->assertStringContainsString('SUCCESS', $worker->getOutput());
            }
        } finally {
            if (DB::transactionLevel() > 0) DB::rollBack();
            foreach ($workers as $worker) if ($worker->isRunning()) $worker->stop();
        }
        $this->assertSame(50, $stock->fresh()->quantity);
        $movements = StockMovement::where('stock_id', $stock->id)->orderBy('id')->get();
        $this->assertCount(2, $movements);
        $this->assertEqualsCanonicalizing([-20, -30], $movements->pluck('quantity_change')->all());
        $this->assertEqualsCanonicalizing($users->modelKeys(), $movements->pluck('created_by')->all());
        $before = 100;
        foreach ($movements as $movement) {
            $this->assertSame('stock_out', $movement->type);
            $this->assertSame($before, (int) $movement->quantity_before);
            $this->assertSame($before + (int) $movement->quantity_change, (int) $movement->quantity_after);
            $before = (int) $movement->quantity_after;
        }
        $this->assertSame(50, $before);
    }
}
