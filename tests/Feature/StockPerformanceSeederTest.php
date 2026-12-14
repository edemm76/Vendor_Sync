<?php

namespace Tests\Feature;

use App\Models\{Stock, User};
use Database\Seeders\StockPerformanceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockPerformanceSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_performance_seeder_creates_exact_distribution_and_refuses_duplicates(): void
    {
        $this->seed(StockPerformanceSeeder::class);
        $this->assertDatabaseCount('products', 1000);
        $this->assertDatabaseCount('stocks', 1000);
        $this->assertDatabaseCount('product_supplier', 1000);
        $this->assertDatabaseCount('stock_movements', 900);
        foreach ([0 => 100, 5 => 200, 10 => 100, 15 => 600] as $quantity => $count) {
            $this->assertSame($count, Stock::where('quantity', $quantity)->count());
        }
        $this->assertSame(300, Stock::where('quantity', '>', 0)->whereColumn('quantity', '<=', 'reorder_level')->count());
        $this->assertSame(400, Stock::whereColumn('quantity', '<=', 'reorder_level')->count());
        $this->actingAs(User::where('email', 'stock-benchmark@example.test')->firstOrFail());
        $this->get(route('stocks.index'))->assertOk()->assertSee('1000 matching products')
            ->assertViewHas('stocks', fn ($stocks) => $stocks->total() === 1000 && $stocks->count() === 15);
        $this->get(route('stocks.index', ['status' => 'low']))->assertOk()->assertSee('300 matching products')
            ->assertViewHas('stocks', fn ($stocks) => $stocks->total() === 300 && $stocks->count() === 15
                && $stocks->every(fn ($stock) => $stock->quantity > 0 && $stock->quantity <= $stock->reorder_level));
        try {
            $this->seed(StockPerformanceSeeder::class);
            $this->fail('A second run must refuse existing fixtures.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('No records were deleted', $error->getMessage());
        }
        $this->assertDatabaseCount('products', 1000);
        $this->assertDatabaseCount('stocks', 1000);
    }
}
