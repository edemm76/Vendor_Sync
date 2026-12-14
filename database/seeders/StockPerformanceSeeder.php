<?php

namespace Database\Seeders;

use App\Models\{Product, Stock, StockMovement, Supplier, SupplierOrder, User};
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StockPerformanceSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
            || DB::selectOne('SELECT DATABASE() AS db')->db !== 'vendorsync_testing') {
            throw new \RuntimeException('Performance seeding requires the isolated vendorsync_testing database and testing environment.');
        }
        if (Product::exists() || Stock::exists() || StockMovement::exists() || SupplierOrder::exists()
            || User::where('email', 'stock-benchmark@example.test')->exists()
            || Supplier::where('name', 'Stock benchmark supplier')->exists()) {
            throw new \RuntimeException('Performance fixtures already exist or business tables are not empty. No records were deleted.');
        }
        DB::transaction(function () {
            $user = User::create(['name' => 'Stock Benchmark', 'email' => 'stock-benchmark@example.test', 'password' => 'StockBenchmark-Only-2026!', 'role' => 'staff']);
            $supplier = Supplier::create(['name' => 'Stock benchmark supplier', 'status' => 'active']);
            $inventory = app(InventoryService::class);
            for ($i = 1; $i <= 1000; $i++) {
                $quantity = match (true) {
                    $i <= 100 => 0,
                    $i <= 300 => 5,
                    $i <= 400 => 10,
                    default => 15,
                };
                $product = Product::create(['name' => sprintf('Benchmark Product %04d', $i), 'sku' => sprintf('PERF-%04d', $i), 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '10.00', 'status' => 'active']);
                $product->suppliers()->attach($supplier, ['unit_cost' => 10, 'minimum_order_quantity' => 1, 'lead_time_days' => 1]);
                $stock = $product->stock()->create(['quantity' => 0, 'reorder_level' => 10, 'target_stock' => 30, 'location' => 'Benchmark shelf']);
                $inventory->record($stock, $quantity, 'opening', 'Performance fixture opening stock', $user->id);
            }
        });
        $this->command?->info('Created 1,000 products and stocks: 100 out, 200 below threshold, 100 at threshold, 600 above. status=low matches 300.');
    }
}
