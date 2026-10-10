<?php
// Run: php tests/Support/mysql-smoke.php
// Uses existing tables, never migrates, and rolls back all temporary test records.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Models\{User, Product, Supplier, Stock, SupplierOrder, StockMovement};
use App\Services\InventoryService;
use App\Http\Controllers\SupplierOrderController;

if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'vendorsync') {
    fwrite(STDERR,"Expected local vendorsync MySQL database. No changes made.\n"); exit(1);
}
$before = [];
foreach (['users','products','suppliers','stocks','product_supplier','supplier_orders','supplier_order_items','stock_movements'] as $table) $before[$table] = DB::table($table)->count();
DB::beginTransaction();
try {
    $unique = bin2hex(random_bytes(8));
    $user = User::create(['name'=>'Transaction check','email'=>$unique.'@example.test','password'=>bin2hex(random_bytes(20))]);
    $supplier = Supplier::create(['name'=>'Transaction check '.$unique,'status'=>'active']);
    $product = Product::create(['name'=>'Transaction check','sku'=>'CHECK-'.$unique,'category'=>'Validation','selling_price'=>'12.50','status'=>'active']);
    $stock = $product->stock()->create(['quantity'=>0,'reorder_level'=>5,'target_stock'=>20]);
    $product->suppliers()->attach($supplier,['unit_cost'=>'5.00','minimum_order_quantity'=>1,'lead_time_days'=>1]);
    $inventory = app(InventoryService::class);
    $inventory->adjust($stock,3,0,'Transaction check',$user->id);
    $order = SupplierOrder::create(['order_number'=>'CHECK-'.$unique,'supplier_id'=>$supplier->id,'created_by'=>$user->id,'order_date'=>today(),'status'=>'ordered']);
    $item = $order->items()->create(['product_id'=>$product->id,'quantity'=>7,'received_quantity'=>0,'unit_cost'=>'5.00']);
    $controller = app(SupplierOrderController::class);
    $receive = function ($quantity,$expected) use ($item,$controller,$order,$inventory,$user) {
        $request = Request::create('/supplier-orders/'.$order->id.'/receive','POST',['receipts'=>[$item->id=>['quantity'=>$quantity,'expected_received'=>$expected]]]);
        $request->setUserResolver(fn ()=>$user);
        return $controller->receive($request,$order,$inventory);
    };
    $receive(2,0);
    if ($stock->fresh()->quantity !== 5 || $order->fresh()->status !== 'partially_received') throw new RuntimeException('Partial receiving failed');
    try { $receive(2,0); throw new RuntimeException('Duplicate receipt accepted'); }
    catch (Illuminate\Validation\ValidationException $expected) {}
    $receive(5,2);
    if ($stock->fresh()->quantity !== 10 || $order->fresh()->status !== 'received' || StockMovement::where('stock_id',$stock->id)->count() !== 3) throw new RuntimeException('Final receiving failed');
    echo "MySQL: stock adjustment, partial receipt, duplicate rejection, full receipt and audit trail passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR,get_class($error).': '.$error->getMessage()."\n");
    $failed = true;
} finally {
    while (DB::transactionLevel() > 0) DB::rollBack();
}
foreach ($before as $table=>$count) if (DB::table($table)->count() !== $count) { fwrite(STDERR,"Unexpected row count after rollback: $table\n"); exit(1); }
echo "All temporary records rolled back; existing table counts unchanged.\n";
exit(isset($failed) ? 1 : 0);
