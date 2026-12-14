<?php

namespace Tests\Feature;

use App\Models\{Product, Stock, StockMovement, Supplier, SupplierOrder, SupplierOrderItem, User};
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Quality validation tests for Module 1: Product Management.
 *  - FC-01 to FC-50: Functional Correctness (target 50/50 correct, 0 data differences)
 *  - R-01 to R-20:   Reliability / Faultlessness (target 20/20 blocked, 0 duplicate SKUs, 0 half-saved)
 * Each case writes one line (ID, description, expected, actual, result) to
 * storage/app/quality-results.jsonl so the results table in the report comes from the real run.
 */
class ProductQualityTest extends TestCase
{
    use RefreshDatabase;

    private const RESULTS = 'app/quality-results.jsonl';
    private const WORDS = ['Latte', 'Mocha', 'Espresso', 'Cappuccino', 'Americano', 'Cold Brew', 'Matcha', 'Chai', 'Croissant', 'Muffin'];

    private function record(string $id, string $description, string $expected, string $actual): void
    {
        $line = json_encode(compact('id', 'description', 'expected', 'actual') + ['result' => $expected === $actual ? 'Pass' : 'Fail']);
        file_put_contents(storage_path(self::RESULTS), $line.PHP_EOL, FILE_APPEND);
        $this->assertSame($expected, $actual, "$id $description");
    }

    private function login(): User
    {
        $user = User::factory()->create(['role' => 'manager']);
        $this->actingAs($user);
        return $user;
    }

    /** @return Supplier[] */
    private function suppliers(int $count = 3): array
    {
        return collect(range(1, $count))->map(fn ($i) => Supplier::create(['name' => "Supplier $i", 'status' => 'active']))->all();
    }

    private function storedValues(Product $product): string
    {
        $row = DB::table('products')->where('id', $product->id)->first();
        $links = DB::table('product_supplier')->where('product_id', $product->id)->orderBy('supplier_id')->pluck('supplier_id')->implode(',');
        return "{$row->name} | {$row->sku} | {$row->category} | {$row->unit} | ".number_format((float) $row->unit_price, 2, '.', '')." | {$row->status} | suppliers:$links";
    }

    // ---------------------------------------------------------------- Functional Correctness: create
    public static function createCases(): array
    {
        // [id, description, name, SKU, category, unit, price, status, number of suppliers]
        return [
            'FC-01' => ['FC-01', 'Add product with price RM 12.50 and 2 suppliers', 'Arabica Beans 1kg', 'CF-001', 'Coffee Beans & Tea', 'kg', '12.50', 'active', 2],
            'FC-02' => ['FC-02', 'Add product with whole-number price', 'Paper Cup 8oz (50 pcs)', 'CF-002', 'Cups, Lids & Packaging', 'pack', '100', 'active', 1],
            'FC-03' => ['FC-03', 'Add product with price RM 0.00', 'Free Sample Sachet', 'CF-003', 'Other', 'piece', '0', 'active', 1],
            'FC-04' => ['FC-04', 'Add product with smallest price RM 0.01', 'Sugar Stick', 'CF-004', 'Food Ingredients', 'piece', '0.01', 'active', 1],
            'FC-05' => ['FC-05', 'Add product with one-decimal price (RM 12.5)', 'Oat Milk', 'CF-005', 'Milk & Dairy', 'litre', '12.5', 'active', 2],
            'FC-06' => ['FC-06', 'Add product with maximum price', 'Espresso Machine', 'CF-006', 'Equipment & Spare Parts', 'piece', '9999999999.99', 'active', 1],
            'FC-07' => ['FC-07', 'Add product with price RM 7.05 (no rounding)', 'Vanilla Syrup', 'CF-007', 'Syrups, Sauces & Powders', 'bottle', '7.05', 'active', 3],
            'FC-08' => ['FC-08', 'Add product with status inactive', 'Old Mug Design', 'CF-008', 'Cups, Lids & Packaging', 'box', '15.90', 'inactive', 1],
            'FC-09' => ['FC-09', 'Add product with apostrophe in name', "Kopi O 'Kaw'", 'CF-009', 'Coffee Beans & Tea', 'bag', '3.50', 'active', 1],
            'FC-10' => ['FC-10', 'Add product with accented letters in name', 'Crème Brûlée Syrup', 'CF-010', 'Syrups, Sauces & Powders', 'bottle', '28.00', 'active', 2],
            'FC-11' => ['FC-11', 'Add product with symbols in name', 'Teh Tarik – Large (16oz) & Ice', 'CF-011', 'Coffee Beans & Tea', 'pack', '6.20', 'active', 1],
            'FC-12' => ['FC-12', 'Add product with 255-character name', str_repeat('A', 255), 'CF-012', 'Other', 'piece', '1.00', 'active', 1],
            'FC-13' => ['FC-13', 'Add product with 100-character SKU', 'Long SKU Item', str_repeat('S', 100), 'Other', 'piece', '2.00', 'active', 1],
            'FC-14' => ['FC-14', 'Add product in category Bakery & Desserts', 'Butter Croissant', 'CF-014', 'Bakery & Desserts', 'box', '45.90', 'active', 1],
            'FC-15' => ['FC-15', 'Add product in category Cleaning & Hygiene', 'Hand Soap Refill', 'CF-015', 'Cleaning & Hygiene', 'ml', '19.99', 'active', 1],
            'FC-16' => ['FC-16', 'Add product with unit gram (g)', 'Cocoa Powder', 'CF-016', 'Syrups, Sauces & Powders', 'g', '2.35', 'active', 2],
            'FC-17' => ['FC-17', 'Add product with unit carton', 'Fresh Milk 1L (12 pack)', 'CF-017', 'Milk & Dairy', 'carton', '59.00', 'active', 1],
            'FC-18' => ['FC-18', 'Add product with large price RM 123456.78', 'Commercial Grinder', 'CF-018', 'Equipment & Spare Parts', 'piece', '123456.78', 'active', 1],
            'FC-19' => ['FC-19', 'Add product linked to 3 suppliers', 'Fresh Milk 2L', 'CF-019', 'Milk & Dairy', 'litre', '11.40', 'active', 3],
            'FC-20' => ['FC-20', 'Add product with SKU containing dash and numbers', 'Matcha Powder', 'MT-2026-01', 'Syrups, Sauces & Powders', 'kg', '89.90', 'active', 2],
        ];
    }

    #[DataProvider('createCases')]
    public function test_functional_correctness_create(string $id, string $description, string $name, string $sku, string $category, string $unit, string $price, string $status, int $supplierCount): void
    {
        $this->login();
        $suppliers = array_slice($this->suppliers(3), 0, $supplierCount);
        $ids = array_map(fn ($s) => $s->id, $suppliers);

        $this->post(route('products.store'), ['supplier_ids' => $ids, 'name' => $name, 'sku' => $sku, 'category' => $category, 'unit' => $unit, 'unit_price' => $price, 'status' => $status])
            ->assertSessionHasNoErrors();

        $expected = "$name | $sku | $category | $unit | ".number_format((float) $price, 2, '.', '')." | $status | suppliers:".implode(',', $ids);
        $this->record($id, $description, $this->short($expected), $this->short($this->storedValues(Product::where('sku', $sku)->firstOrFail())));
    }

    // ---------------------------------------------------------------- Functional Correctness: edit
    public static function editCases(): array
    {
        return [
            'FC-21' => ['FC-21', 'Edit price from 12.50 to 13.90', ['unit_price' => '13.90'], null],
            'FC-22' => ['FC-22', 'Edit unit from kg to bag', ['unit' => 'bag'], null],
            'FC-23' => ['FC-23', 'Edit category to Equipment & Spare Parts', ['category' => 'Equipment & Spare Parts'], null],
            'FC-24' => ['FC-24', 'Edit status to inactive', ['status' => 'inactive'], null],
            'FC-25' => ['FC-25', 'Edit SKU to a new unique value', ['sku' => 'CF-001-B'], null],
            'FC-26' => ['FC-26', 'Replace 2 suppliers with 1 different supplier', [], [3]],
            'FC-27' => ['FC-27', 'Add a third supplier', [], [1, 2, 3]],
            'FC-28' => ['FC-28', 'Edit price to RM 0.10 (no rounding)', ['unit_price' => '0.10'], null],
            'FC-29' => ['FC-29', 'Edit several fields at once', ['name' => 'House Blend', 'category' => 'Other', 'unit' => 'g', 'unit_price' => '25.00'], [2]],
            'FC-30' => ['FC-30', 'Save without changes keeps all values', [], null],
        ];
    }

    #[DataProvider('editCases')]
    public function test_functional_correctness_edit(string $id, string $description, array $changes, ?array $supplierNumbers): void
    {
        $this->login();
        $suppliers = $this->suppliers(3);
        $base = ['name' => 'Arabica Beans 1kg', 'sku' => 'CF-001', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '12.50', 'status' => 'active'];
        $product = Product::create($base);
        $product->suppliers()->sync([$suppliers[0]->id, $suppliers[1]->id]);

        $ids = $supplierNumbers === null ? [$suppliers[0]->id, $suppliers[1]->id] : array_map(fn ($n) => $suppliers[$n - 1]->id, $supplierNumbers);
        $new = array_merge($base, $changes);
        $this->put(route('products.update', $product), $new + ['supplier_ids' => $ids])->assertSessionHasNoErrors();

        sort($ids);
        $expected = "{$new['name']} | {$new['sku']} | {$new['category']} | {$new['unit']} | ".number_format((float) $new['unit_price'], 2, '.', '')." | {$new['status']} | suppliers:".implode(',', $ids);
        $this->record($id, $description, $expected, $this->storedValues($product));
    }

    // ---------------------------------------------------------------- Functional Correctness: search and filter (1,000 products)
    /** Insert 1,000 products with known values and return them for the expected-result calculation. */
    private function seedCatalogue(): array
    {
        $rows = [];
        $now = now();
        for ($i = 1; $i <= 1000; $i++) {
            $rows[] = [
                'name' => self::WORDS[$i % 10]." $i", 'sku' => sprintf('VS-%04d', $i),
                'category' => ProductService::CATEGORIES[$i % 9], 'unit' => \App\Models\Product::UNITS[$i % 10], 'unit_price' => number_format(1 + ($i % 50) * 0.5, 2, '.', ''),
                'status' => $i % 5 === 0 ? 'inactive' : 'active', 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) DB::table('products')->insert($chunk);
        return $rows;
    }

    public static function searchCases(): array
    {
        return [
            'FC-31' => ['FC-31', 'Search name "Latte"', ['q' => 'Latte']],
            'FC-32' => ['FC-32', 'Search exact SKU "VS-0007"', ['q' => 'VS-0007']],
            'FC-33' => ['FC-33', 'Search partial SKU "VS-01"', ['q' => 'VS-01']],
            'FC-34' => ['FC-34', 'Search lower-case "mocha"', ['q' => 'mocha']],
            'FC-35' => ['FC-35', 'Filter category Coffee Beans & Tea', ['category' => 'Coffee Beans & Tea']],
            'FC-36' => ['FC-36', 'Filter category Milk & Dairy', ['category' => 'Milk & Dairy']],
            'FC-37' => ['FC-37', 'Filter status inactive', ['status' => 'inactive']],
            'FC-38' => ['FC-38', 'Filter status active', ['status' => 'active']],
            'FC-39' => ['FC-39', 'Search "Latte" + category Syrups, Sauces & Powders', ['q' => 'Latte', 'category' => 'Syrups, Sauces & Powders']],
            'FC-40' => ['FC-40', 'Search "Latte" + status inactive', ['q' => 'Latte', 'status' => 'inactive']],
            'FC-41' => ['FC-41', 'Category Equipment & Spare Parts + status active', ['category' => 'Equipment & Spare Parts', 'status' => 'active']],
            'FC-42' => ['FC-42', 'Search + category + status together', ['q' => 'Chai', 'category' => 'Cups, Lids & Packaging', 'status' => 'active']],
            'FC-43' => ['FC-43', 'Search with no match "Zzz"', ['q' => 'Zzz']],
            'FC-44' => ['FC-44', 'No filters shows all products', []],
            'FC-45' => ['FC-45', 'Search last SKU "VS-1000"', ['q' => 'VS-1000']],
            'FC-46' => ['FC-46', 'Search "Espresso 5"', ['q' => 'Espresso 5']],
            'FC-47' => ['FC-47', 'Category Other + status active', ['category' => 'Other', 'status' => 'active']],
            'FC-48' => ['FC-48', 'Search two-word name "cold brew"', ['q' => 'cold brew']],
            'FC-49' => ['FC-49', 'Search "VS-09" + category Bakery & Desserts', ['q' => 'VS-09', 'category' => 'Bakery & Desserts']],
            'FC-50' => ['FC-50', 'Search "Muffin" + status active', ['q' => 'Muffin', 'status' => 'active']],
        ];
    }

    #[DataProvider('searchCases')]
    public function test_functional_correctness_search(string $id, string $description, array $filters): void
    {
        $this->login();
        $rows = $this->seedCatalogue();

        // Expected result: worked out directly from the known data, without using the system.
        $expected = array_values(array_filter($rows, function ($r) use ($filters) {
            $q = strtolower($filters['q'] ?? '');
            return ($q === '' || str_contains(strtolower($r['name']), $q) || str_contains(strtolower($r['sku']), $q))
                && (!isset($filters['category']) || $r['category'] === $filters['category'])
                && (!isset($filters['status']) || $r['status'] === $filters['status']);
        }));
        $expectedSkus = array_column($expected, 'sku');
        sort($expectedSkus);

        // Actual result: from ProductService (the shared search logic) and from the Products page.
        $actualSkus = app(ProductService::class)->query($filters)->pluck('sku')->sort()->values()->all();
        $count = count($expectedSkus);
        $this->get(route('products.index', $filters))->assertOk()->assertSee($count.' '.($count === 1 ? 'product' : 'products'));

        $same = $actualSkus === $expectedSkus ? 'same products' : 'different products';
        $this->record($id, $description, "$count products, same products", count($actualSkus)." products, $same");
    }

    // ---------------------------------------------------------------- Reliability: 20 invalid attempts
    private function makeProduct(string $sku, array $suppliers): Product
    {
        $product = Product::create(['name' => "Product $sku", 'sku' => $sku, 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '10.00', 'status' => 'active']);
        $product->suppliers()->sync(array_map(fn ($s) => $s->id, $suppliers));
        return $product;
    }

    private function integrity(): string
    {
        $duplicates = DB::table('products')->select('sku')->groupBy('sku')->havingRaw('count(*) > 1')->count();
        $halfSaved = DB::table('products')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('product_supplier')->whereColumn('product_supplier.product_id', 'products.id'))->count();
        return "duplicate SKUs: $duplicates, half-saved: $halfSaved";
    }

    public static function duplicateCreateCases(): array
    {
        return [
            'R-01' => ['R-01', 'Add product with existing SKU CF-001', 'CF-001'],
            'R-02' => ['R-02', 'Add product with existing SKU CF-002', 'CF-002'],
            'R-03' => ['R-03', 'Add product with existing SKU CF-003', 'CF-003'],
            'R-04' => ['R-04', 'Add product with existing SKU MT-2026-01', 'MT-2026-01'],
            'R-05' => ['R-05', 'Add product with existing SKU VS-0001', 'VS-0001'],
        ];
    }

    #[DataProvider('duplicateCreateCases')]
    public function test_reliability_duplicate_sku_on_create(string $id, string $description, string $sku): void
    {
        $this->login();
        $suppliers = $this->suppliers(1);
        foreach (['CF-001', 'CF-002', 'CF-003', 'MT-2026-01', 'VS-0001'] as $existing) $this->makeProduct($existing, $suppliers);

        $response = $this->post(route('products.store'), ['supplier_ids' => [$suppliers[0]->id], 'name' => 'Copy', 'sku' => $sku, 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '5.00', 'status' => 'active']);
        $blocked = session('errors')?->has('sku') && Product::where('sku', $sku)->count() === 1;
        $response->assertSessionHasErrors(['sku' => 'The SKU has already been taken.']);

        $this->record($id, $description, 'Blocked; duplicate SKUs: 0, half-saved: 0', ($blocked ? 'Blocked' : 'Saved').'; '.$this->integrity());
    }

    public static function duplicateUpdateCases(): array
    {
        return [
            'R-06' => ['R-06', 'Edit product B to use SKU of product A', 'CF-001'],
            'R-07' => ['R-07', 'Edit product B to use SKU of product C', 'CF-003'],
            'R-08' => ['R-08', 'Edit product B to use SKU of product D', 'CF-004'],
        ];
    }

    #[DataProvider('duplicateUpdateCases')]
    public function test_reliability_duplicate_sku_on_update(string $id, string $description, string $takenSku): void
    {
        $this->login();
        $suppliers = $this->suppliers(1);
        foreach (['CF-001', 'CF-003', 'CF-004'] as $existing) $this->makeProduct($existing, $suppliers);
        $b = $this->makeProduct('CF-002', $suppliers);

        $this->put(route('products.update', $b), ['supplier_ids' => [$suppliers[0]->id], 'name' => $b->name, 'sku' => $takenSku, 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '10.00', 'status' => 'active'])
            ->assertSessionHasErrors('sku');
        $blocked = $b->fresh()->sku === 'CF-002';

        $this->record($id, $description, 'Blocked; duplicate SKUs: 0, half-saved: 0', ($blocked ? 'Blocked' : 'Saved').'; '.$this->integrity());
    }

    public static function deleteCases(): array
    {
        return [
            'R-09' => ['R-09', 'Delete product that has stock movement history', 'movement'],
            'R-10' => ['R-10', 'Delete product with 2 stock movements', 'movement2'],
            'R-11' => ['R-11', 'Delete product with history but 0 quantity now', 'movement-zero'],
            'R-12' => ['R-12', 'Delete product with 5 units in stock', 'quantity'],
            'R-13' => ['R-13', 'Delete product with 1 unit in stock', 'quantity1'],
            'R-14' => ['R-14', 'Delete product with 500 units in stock', 'quantity500'],
            'R-15' => ['R-15', 'Delete product used in a requested supplier order', 'order-draft'],
            'R-16' => ['R-16', 'Delete product used in a received supplier order', 'order-received'],
        ];
    }

    #[DataProvider('deleteCases')]
    public function test_reliability_delete_guard(string $id, string $description, string $history): void
    {
        $user = $this->login();
        $suppliers = $this->suppliers(1);
        $product = $this->makeProduct('CF-100', $suppliers);
        $quantity = ['quantity' => 5, 'quantity1' => 1, 'quantity500' => 500][$history] ?? 0;
        $stock = Stock::create(['product_id' => $product->id, 'quantity' => $quantity, 'reorder_level' => 5, 'target_stock' => 20]);

        if (str_starts_with($history, 'movement')) {
            $times = $history === 'movement2' ? 2 : 1;
            for ($i = 0; $i < $times; $i++) {
                StockMovement::create(['stock_id' => $stock->id, 'created_by' => $user->id, 'type' => 'adjustment', 'quantity_change' => 10, 'quantity_before' => 0, 'quantity_after' => 10, 'reason' => 'Opening stock']);
            }
            if ($history !== 'movement-zero') $stock->update(['quantity' => 10]);
        }
        if (str_starts_with($history, 'order')) {
            $order = SupplierOrder::create(['order_number' => 'PO-'.$id, 'supplier_id' => $suppliers[0]->id, 'created_by' => $user->id, 'order_date' => '2026-12-01', 'status' => $history === 'order-draft' ? 'requested' : 'received']);
            SupplierOrderItem::create(['supplier_order_id' => $order->id, 'product_id' => $product->id, 'quantity' => 10, 'received_quantity' => $history === 'order-draft' ? 0 : 10, 'unit_cost' => '4.00']);
        }

        $this->from(route('products.show', $product))->delete(route('products.destroy', $product))
            ->assertSessionHasErrors(['product' => 'This product has stock or history. Set its status to inactive instead of deleting it.']);
        $blocked = Product::whereKey($product->id)->exists() && $product->suppliers()->count() === 1;

        $this->record($id, $description, 'Blocked; duplicate SKUs: 0, half-saved: 0', ($blocked ? 'Blocked' : 'Deleted').'; '.$this->integrity());
    }

    public static function failureCases(): array
    {
        return [
            'R-17' => ['R-17', 'Database fails after product row is saved (create, 2 suppliers)', 'create', 2],
            'R-18' => ['R-18', 'Database fails after product row is saved (create, 3 suppliers)', 'create', 3],
            'R-19' => ['R-19', 'Database fails while updating product and suppliers', 'update', 1],
            'R-20' => ['R-20', 'Database fails while changing price and suppliers', 'update', 2],
        ];
    }

    #[DataProvider('failureCases')]
    public function test_reliability_database_failure_rolls_back(string $id, string $description, string $action, int $supplierCount): void
    {
        $this->login();
        $suppliers = $this->suppliers(3);
        Log::spy();

        if ($action === 'create') {
            // Simulate a database fault after the product row is written but before the supplier links are saved.
            Product::created(fn () => throw new RuntimeException('Simulated database failure'));
            $this->post(route('products.store'), ['supplier_ids' => array_map(fn ($s) => $s->id, array_slice($suppliers, 0, $supplierCount)), 'name' => 'Half Save Test', 'sku' => 'HS-'.$id, 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '9.90', 'status' => 'active'])
                ->assertSessionHas('error', 'The product could not be saved. Please try again.');
            $blocked = Product::where('sku', 'HS-'.$id)->doesntExist() && DB::table('product_supplier')->count() === 0;
        } else {
            $product = $this->makeProduct('CF-200', [$suppliers[0]]);
            $before = $this->storedValues($product);
            Product::updated(fn () => throw new RuntimeException('Simulated database failure'));
            $this->put(route('products.update', $product), ['supplier_ids' => array_map(fn ($s) => $s->id, array_slice($suppliers, 1, $supplierCount)), 'name' => 'Changed Name', 'sku' => 'CF-200', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '99.00', 'status' => 'active'])
                ->assertSessionHas('error', 'The product could not be saved. Please try again.');
            $blocked = $this->storedValues($product) === $before;
        }
        Log::shouldHaveReceived('error')->once();

        $this->record($id, $description, 'Rolled back; duplicate SKUs: 0, half-saved: 0', ($blocked ? 'Rolled back' : 'Half-saved').'; '.$this->integrity());
    }

    // ---------------------------------------------------------------- Functional Correctness, Scenario 2: supplier terms
    public static function supplierTermCases(): array
    {
        // [id, description, which supplier (new|existing|third), minimum order quantity, lead time, supplier SKU, times saved]
        return [
            'FC2-01' => ['FC2-01', 'Link a new supplier with MOQ 10, lead time 3 days and supplier SKU', 'new', 10, 3, 'BO-ARB-1', 1],
            'FC2-02' => ['FC2-02', 'Link supplier with minimum order quantity 1', 'new', 1, 2, null, 1],
            'FC2-03' => ['FC2-03', 'Link supplier with minimum order quantity 1,000,000', 'new', 1000000, 2, null, 1],
            'FC2-04' => ['FC2-04', 'Link supplier with lead time 0 days', 'new', 5, 0, null, 1],
            'FC2-05' => ['FC2-05', 'Link supplier with lead time 3,650 days', 'new', 5, 3650, null, 1],
            'FC2-06' => ['FC2-06', 'Link supplier with no supplier SKU', 'new', 5, 2, '', 1],
            'FC2-07' => ['FC2-07', 'Link supplier with 100-character supplier SKU', 'new', 5, 2, str_repeat('K', 100), 1],
            'FC2-08' => ['FC2-08', 'Link supplier with SKU containing dashes and numbers', 'new', 6, 4, 'SL-2026-0001', 1],
            'FC2-09' => ['FC2-09', 'Link supplier with MOQ 250 and lead time 14 days', 'new', 250, 14, null, 1],
            'FC2-10' => ['FC2-10', 'Update MOQ of an already linked supplier (5 to 12)', 'existing', 12, 2, null, 1],
            'FC2-11' => ['FC2-11', 'Update lead time of an already linked supplier (2 to 7 days)', 'existing', 5, 7, null, 1],
            'FC2-12' => ['FC2-12', 'Add a supplier SKU to an already linked supplier', 'existing', 5, 2, 'BO-NEW-7', 1],
            'FC2-13' => ['FC2-13', 'Save the same supplier terms twice', 'existing', 12, 4, 'AGAIN', 2],
            'FC2-14' => ['FC2-14', 'Link a third supplier to a product with two', 'third', 20, 7, null, 1],
            'FC2-15' => ['FC2-15', 'Link supplier with lead time 1 day', 'new', 3, 1, null, 1],
        ];
    }

    #[DataProvider('supplierTermCases')]
    public function test_functional_correctness_supplier_terms(string $id, string $description, string $which, int $moq, int $lead, ?string $sku, int $times): void
    {
        $this->login();
        [$a, $b, $c] = $this->suppliers(3);
        $product = $this->makeProduct('CF-300', [$a]);
        $product->suppliers()->updateExistingPivot($a->id, ['minimum_order_quantity' => 5, 'lead_time_days' => 2]);
        if ($which === 'third') $product->suppliers()->attach($b->id, ['minimum_order_quantity' => 1, 'lead_time_days' => 1]);
        $target = ['new' => $b, 'existing' => $a, 'third' => $c][$which];
        $linksBefore = DB::table('product_supplier')->where('product_id', $product->id)->count();

        for ($i = 0; $i < $times; $i++) {
            $this->post(route('products.suppliers.store', $product), ['supplier_id' => $target->id, 'minimum_order_quantity' => $moq, 'lead_time_days' => $lead, 'supplier_sku' => $sku])
                ->assertSessionHasNoErrors()->assertSessionHas('success', 'Supplier terms saved.');
        }

        $row = DB::table('product_supplier')->where('product_id', $product->id)->where('supplier_id', $target->id)->get();
        $links = DB::table('product_supplier')->where('product_id', $product->id)->count();
        $expectedLinks = $linksBefore + ($which === 'existing' ? 0 : 1);
        $fmt = fn ($m, $l, $k, $rows, $n) => "MOQ $m | $l ".((int) $l === 1 ? 'day' : 'days').' | SKU '.(($k ?? '') === '' ? '-' : (strlen($k) === 100 ? 'K x 100' : $k))." | rows for supplier: $rows | links: $n";
        $actual = $row->count() === 1
            ? $fmt($row[0]->minimum_order_quantity, $row[0]->lead_time_days, $row[0]->supplier_sku, 1, $links)
            : "rows for supplier: {$row->count()} | links: $links";
        $this->record($id, $description, $fmt($moq, $lead, $sku, 1, $expectedLinks), $actual);
    }

    // ---------------------------------------------------------------- Faultlessness, Scenario 2: supplier links
    private function linkIntegrity(): string
    {
        $noSupplier = DB::table('products')->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('product_supplier')->whereColumn('product_supplier.product_id', 'products.id'))->count();
        $orphans = DB::table('product_supplier')
            ->where(fn ($q) => $q->whereNotIn('product_id', DB::table('products')->select('id'))->orWhereNotIn('supplier_id', DB::table('suppliers')->select('id')))->count();
        return "products without supplier: $noSupplier, orphan links: $orphans";
    }

    public static function supplierLinkFaultCases(): array
    {
        return [
            'R2-01' => ['R2-01', 'Unlink the only supplier of a product', 'unlink-only'],
            'R2-02' => ['R2-02', 'Unlink the only supplier of an inactive product', 'unlink-only-inactive'],
            'R2-03' => ['R2-03', 'Unlink both suppliers one after another', 'unlink-both'],
            'R2-04' => ['R2-04', 'Link an inactive supplier', 'inactive-supplier'],
            'R2-05' => ['R2-05', 'Link a supplier that does not exist', 'missing-supplier'],
            'R2-06' => ['R2-06', 'Save supplier terms with negative lead time', 'negative-lead'],
            'R2-07' => ['R2-07', 'Save supplier terms with minimum order quantity 0', 'zero-moq'],
            'R2-08' => ['R2-08', 'Save supplier terms with minimum order quantity 1,000,001', 'huge-moq'],
            'R2-09' => ['R2-09', 'Delete a supplier record that is still linked (database level)', 'delete-supplier-row'],
            'R2-10' => ['R2-10', 'Delete a product record that is still linked (database level)', 'delete-product-row'],
        ];
    }

    #[DataProvider('supplierLinkFaultCases')]
    public function test_reliability_supplier_links(string $id, string $description, string $attempt): void
    {
        $this->login();
        [$a, $b] = $this->suppliers(2);
        $inactive = Supplier::create(['name' => 'Closed Supplier', 'status' => 'inactive']);
        $product = $this->makeProduct('CF-400', $attempt === 'unlink-both' ? [$a, $b] : [$a]);
        if ($attempt === 'unlink-only-inactive') $product->update(['status' => 'inactive']);
        $terms = ['minimum_order_quantity' => 1, 'lead_time_days' => 1];
        $linksBefore = DB::table('product_supplier')->count();
        $blocked = false;

        switch ($attempt) {
            case 'unlink-only':
            case 'unlink-only-inactive':
                $this->delete(route('products.suppliers.destroy', [$product, $a]))->assertSessionHasErrors('supplier');
                $blocked = $product->suppliers()->count() === 1;
                break;
            case 'unlink-both':
                $this->delete(route('products.suppliers.destroy', [$product, $a]))->assertSessionHasNoErrors();
                $this->delete(route('products.suppliers.destroy', [$product, $b]))->assertSessionHasErrors('supplier');
                $blocked = $product->suppliers()->pluck('suppliers.id')->all() === [$b->id];
                break;
            case 'inactive-supplier':
            case 'missing-supplier':
                $supplierId = $attempt === 'inactive-supplier' ? $inactive->id : 9999;
                $this->post(route('products.suppliers.store', $product), ['supplier_id' => $supplierId] + $terms)->assertSessionHasErrors('supplier_id');
                $blocked = DB::table('product_supplier')->count() === $linksBefore;
                break;
            case 'negative-lead':
            case 'zero-moq':
            case 'huge-moq':
                $bad = ['negative-lead' => ['lead_time_days' => -1], 'zero-moq' => ['minimum_order_quantity' => 0], 'huge-moq' => ['minimum_order_quantity' => 1000001]][$attempt];
                $this->post(route('products.suppliers.store', $product), ['supplier_id' => $b->id] + $bad + $terms)->assertSessionHasErrors(array_keys($bad));
                $blocked = DB::table('product_supplier')->count() === $linksBefore;
                break;
            case 'delete-supplier-row':
            case 'delete-product-row':
                try {
                    $attempt === 'delete-supplier-row' ? DB::table('suppliers')->where('id', $a->id)->delete() : DB::table('products')->where('id', $product->id)->delete();
                } catch (\Illuminate\Database\QueryException $e) {
                    $blocked = true; // the foreign key refused the delete
                }
                $blocked = $blocked && DB::table('product_supplier')->count() === $linksBefore;
                break;
        }

        $this->record($id, $description, 'Blocked; products without supplier: 0, orphan links: 0', ($blocked ? 'Blocked' : 'Allowed').'; '.$this->linkIntegrity());
    }

    // ---------------------------------------------------------------- Provide Feedback in the Add/Edit popup (defect fix check)
    public function test_popup_save_keeps_success_message(): void
    {
        $this->login();
        [$a] = $this->suppliers(1);
        $product = $this->makeProduct('CF-500', [$a]);
        $this->putJson(route('products.update', $product), ['supplier_ids' => [$a->id], 'name' => 'Caramel Syrup 750ml', 'sku' => 'CF-500', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '29.50', 'status' => 'active'])
            ->assertOk()->assertJson(['redirect' => route('products.show', $product)]);
        $this->get(route('products.show', $product))->assertSee('Product updated.')->assertSee('RM 29.50');
    }

    public function test_popup_failure_shows_message(): void
    {
        $this->login();
        [$a] = $this->suppliers(1);
        Product::created(fn () => throw new RuntimeException('Simulated database failure'));
        $this->postJson(route('products.store'), ['supplier_ids' => [$a->id], 'name' => 'Popup Fail', 'sku' => 'PF-1', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '1.00', 'status' => 'active'])
            ->assertStatus(422)->assertJsonPath('errors.product.0', 'The product could not be saved. Please try again.');
        $this->assertDatabaseMissing('products', ['sku' => 'PF-1']);
    }

    private function short(string $text): string
    {
        return preg_replace_callback('/(A{255}|S{100})/', fn ($m) => $m[0][0].' x '.strlen($m[0]), $text);
    }
}
