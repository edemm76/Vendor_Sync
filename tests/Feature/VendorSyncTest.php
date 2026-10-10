<?php
namespace Tests\Feature;

use App\Models\{User, Product, Supplier, Stock, SupplierOrder, StockMovement};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VendorSyncTest extends TestCase
{
    use RefreshDatabase;

    private function team(): User
    {
        $user = User::factory()->create(); $this->actingAs($user); return $user;
    }
    private function product(string $sku = 'TEST-001'): Product
    {
        $product = Product::create(['name'=>'Test product '.$sku,'sku'=>$sku,'category'=>'Stationery','selling_price'=>12.50,'status'=>'active']);
        $product->stock()->create(['quantity'=>0,'reorder_level'=>5,'target_stock'=>20]);
        return $product;
    }
    private function draft(): SupplierOrder
    {
        $product = $this->product();
        $supplier = Supplier::create(['name'=>'Test supplier','status'=>'active']);
        $product->suppliers()->attach($supplier,['unit_cost'=>5,'minimum_order_quantity'=>2,'lead_time_days'=>3]);
        $this->post(route('supplier-orders.store'),['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','expected_delivery_date'=>'2026-10-14','items'=>[['product_id'=>$product->id,'quantity'=>10,'unit_cost'=>'5.00']]])->assertSessionHasNoErrors();
        return SupplierOrder::with('items')->firstOrFail();
    }
    public function test_authentication_protects_all_modules(): void
    {
        foreach (['dashboard','products.index','stocks.index','suppliers.index','supplier-orders.index'] as $route) $this->get(route($route))->assertRedirect(route('login'));
        $this->post(route('products.store'),[])->assertRedirect(route('login'));
        $this->get('/login')->assertOk(); $this->get('/register')->assertOk();
    }
    public function test_registration_hashes_password_and_logout_ends_session(): void
    {
        $this->post('/register',['name'=>'Store Owner','email'=>'owner@example.test','password'=>'strong-password','password_confirmation'=>'strong-password'])->assertRedirect(route('dashboard'));
        $user=User::firstOrFail(); $this->assertTrue(Hash::check('strong-password',$user->password)); $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect(route('login')); $this->assertGuest();
        $this->post('/login',['email'=>$user->email,'password'=>'wrong'])->assertSessionHasErrors('email');
        $this->post('/login',['email'=>$user->email,'password'=>'strong-password'])->assertRedirect(route('dashboard')); $this->assertAuthenticated();
    }
    public function test_empty_database_screens_render_without_demo_data(): void
    {
        $this->team();
        foreach (['dashboard','products.index','products.create','stocks.index','stocks.low-stock','stocks.create','suppliers.index','suppliers.create','supplier-orders.index','supplier-orders.create'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Demo Prototype')->assertDontSee('Ceramic Coffee Mug');
        }
    }
    public function test_product_crud_and_duplicate_sku_validation(): void
    {
        $this->team(); $supplier=Supplier::create(['name'=>'Notebook supplier','status'=>'active']); $data=['supplier_ids'=>[$supplier->id],'name'=>'Notebook','sku'=>'NB-1','category'=>'Stationery','selling_price'=>'12.50','status'=>'active'];
        $this->post(route('products.store'),$data)->assertSessionHasNoErrors(); $product=Product::firstOrFail();
        $this->assertNull($product->stock);
        $this->post(route('products.store'),$data)->assertSessionHasErrors('sku');
        $this->get(route('products.show',$product))->assertOk(); $this->get(route('products.edit',$product))->assertOk();
        $this->put(route('products.update',$product),array_replace($data,['name'=>'New notebook']))->assertSessionHasNoErrors();
        $this->assertSame('New notebook',$product->fresh()->name);
        $this->delete(route('products.destroy',$product))->assertSessionHasNoErrors(); $this->assertDatabaseCount('products',0); $this->assertDatabaseCount('stocks',0);
    }
    public function test_supplier_crud_and_product_link_terms(): void
    {
        $this->team(); $product=$this->product();
        $this->post(route('suppliers.store'),['name'=>'Supplier One','email'=>'sales@example.test','status'=>'active'])->assertSessionHasNoErrors();
        $supplier=Supplier::firstOrFail();
        $this->post(route('products.suppliers.store',$product),['supplier_id'=>$supplier->id,'unit_cost'=>'5.00','minimum_order_quantity'=>3,'lead_time_days'=>4])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_supplier',['product_id'=>$product->id,'supplier_id'=>$supplier->id,'minimum_order_quantity'=>3]);
        $this->get(route('suppliers.show',$supplier))->assertOk(); $this->get(route('suppliers.edit',$supplier))->assertOk();
        $this->put(route('suppliers.update',$supplier),['name'=>'Supplier Two','status'=>'active'])->assertSessionHasNoErrors();
        $this->delete(route('suppliers.destroy',$supplier))->assertSessionHasErrors('supplier');
        $this->delete(route('products.destroy',$product))->assertSessionHasNoErrors();
        $this->delete(route('suppliers.destroy',$supplier))->assertSessionHasNoErrors(); $this->assertDatabaseCount('product_supplier',0);
    }
    public function test_stock_adjustment_audits_changes_and_rejects_stale_or_negative_values(): void
    {
        $user=$this->team(); $stock=$this->product()->stock;
        $this->post(route('stocks.adjust',$stock),['quantity'=>12,'expected_quantity'=>0,'reason'=>'Opening physical count'])->assertSessionHasNoErrors();
        $this->assertSame(12,$stock->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements',['stock_id'=>$stock->id,'quantity_before'=>0,'quantity_after'=>12,'quantity_change'=>12,'created_by'=>$user->id]);
        $this->post(route('stocks.adjust',$stock),['quantity'=>9,'expected_quantity'=>0,'reason'=>'Stale count'])->assertSessionHasErrors('quantity');
        $this->post(route('stocks.adjust',$stock),['quantity'=>-1,'expected_quantity'=>12,'reason'=>'Invalid'])->assertSessionHasErrors('quantity');
        $this->assertSame(12,$stock->fresh()->quantity); $this->assertDatabaseCount('stock_movements',1);
        $this->delete(route('products.destroy',$stock->product))->assertSessionHasErrors('product');
        $this->get(route('stocks.show',$stock))->assertOk(); $this->get(route('stocks.edit',$stock))->assertOk();
    }
    public function test_stock_filters_search_and_settings(): void
    {
        $this->team(); $product=$this->product('LOW-1'); $product->stock->update(['quantity'=>3]);
        $other=$this->product('HIGH-1'); $other->stock->update(['quantity'=>10]);
        $this->get(route('stocks.index',['status'=>'low']))->assertOk()->assertSee('LOW-1')->assertDontSee('HIGH-1');
        $this->get(route('stocks.index',['q'=>'HIGH-1']))->assertOk()->assertSee('HIGH-1')->assertDontSee('LOW-1');
        $this->put(route('stocks.update',$product->stock),['reorder_level'=>20,'target_stock'=>10])->assertSessionHasErrors('target_stock');
        $this->put(route('stocks.update',$product->stock),['reorder_level'=>6,'target_stock'=>25,'location'=>'Shelf A','quantity'=>3,'expected_quantity'=>3])->assertSessionHasNoErrors();
        $this->assertSame('Shelf A',$product->stock->fresh()->location);
    }
    public function test_empty_stock_record_can_be_deleted_and_recreated(): void
    {
        $this->team(); $product=$this->product(); $stock=$product->stock;
        $this->delete(route('stocks.destroy',$stock))->assertSessionHasNoErrors();
        $this->post(route('stocks.store'),['product_id'=>$product->id,'reorder_level'=>2,'target_stock'=>10,'quantity'=>0])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('stocks',1);
    }
    public function test_order_partial_receipt_completion_and_duplicate_protection(): void
    {
        $this->team(); $order=$this->draft(); $item=$order->items->first();
        $this->get(route('supplier-orders.show',$order))->assertOk(); $this->get(route('supplier-orders.edit',$order))->assertOk();
        $this->post(route('supplier-orders.submit',$order))->assertSessionHasNoErrors();
        $payload=['receipts'=>[$item->id=>['quantity'=>4,'expected_received'=>0]]];
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasNoErrors();
        $this->assertSame('partially_received',$order->fresh()->status); $this->assertSame(4,Stock::first()->quantity);
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasErrors('receipts');
        $this->assertSame(4,Stock::first()->quantity);
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$item->id=>['quantity'=>7,'expected_received'=>4]]])->assertSessionHasErrors('receipts');
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$item->id=>['quantity'=>6,'expected_received'=>4]]])->assertSessionHasNoErrors();
        $this->assertSame('received',$order->fresh()->status); $this->assertNotNull($order->fresh()->received_at); $this->assertSame(10,Stock::first()->quantity); $this->assertDatabaseCount('stock_movements',2);
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasErrors('order');
        $this->post(route('supplier-orders.cancel',$order))->assertSessionHasErrors('order');
        $this->delete(route('suppliers.destroy',$order->supplier))->assertSessionHasErrors('supplier');
        $this->get(route('dashboard'))->assertOk(); $this->get(route('stocks.show',Stock::first()))->assertOk();
    }
    public function test_order_validation_rejects_unlinked_products_minimums_and_hidden_received_values(): void
    {
        $this->team(); $product=$this->product(); $supplier=Supplier::create(['name'=>'Supplier','status'=>'active']);
        $data=['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$product->id,'quantity'=>1,'unit_cost'=>'5.00']]];
        $this->post(route('supplier-orders.store'),$data)->assertSessionHasErrors('items.0.product_id');
        $product->suppliers()->attach($supplier,['unit_cost'=>5,'minimum_order_quantity'=>5,'lead_time_days'=>0]);
        $this->post(route('supplier-orders.store'),$data)->assertSessionHasErrors('items.0.quantity');
        $data['items'][0]['quantity']=5; $data['items'][0]['received_quantity']=5;
        $this->post(route('supplier-orders.store'),$data)->assertSessionHasErrors('items.0');
        $this->assertDatabaseCount('supplier_orders',0);
    }
    public function test_draft_update_cancel_delete_and_receiving_before_submission_is_rejected(): void
    {
        $this->team(); $order=$this->draft(); $item=$order->items->first();
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$item->id=>['quantity'=>1,'expected_received'=>0]]])->assertSessionHasErrors('order');
        $this->put(route('supplier-orders.update',$order),['supplier_id'=>$order->supplier_id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$item->product_id,'quantity'=>20,'unit_cost'=>'4.00']]])->assertSessionHasNoErrors();
        $this->assertSame(20,$order->fresh()->items->first()->quantity);
        $this->post(route('supplier-orders.cancel',$order))->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$order->fresh()->status);
        $this->delete(route('supplier-orders.destroy',$order))->assertSessionHasNoErrors(); $this->assertDatabaseCount('supplier_orders',0);
    }
    public function test_failed_multi_item_receipt_rolls_back_all_stock_changes(): void
    {
        $this->team(); $order=$this->draft(); $second=$this->product('SECOND');
        $second->suppliers()->attach($order->supplier_id,['unit_cost'=>5,'minimum_order_quantity'=>1,'lead_time_days'=>0]);
        $other=$order->items()->create(['product_id'=>$second->id,'quantity'=>2,'received_quantity'=>0,'unit_cost'=>5]);
        $first=$order->items->first(); $this->post(route('supplier-orders.submit',$order))->assertSessionHasNoErrors();
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$first->id=>['quantity'=>3,'expected_received'=>0],$other->id=>['quantity'=>3,'expected_received'=>0]]])->assertSessionHasErrors('receipts');
        $this->assertSame(0,(int)Stock::sum('quantity')); $this->assertDatabaseCount('stock_movements',0); $this->assertSame('ordered',$order->fresh()->status);
    }

    public function test_product_requires_suppliers_and_cannot_lose_its_last_link(): void
    {
        $this->team();
        $data=['name'=>'Linked product','sku'=>'LINK-1','category'=>'Home','selling_price'=>'20.00','status'=>'active'];
        $this->post(route('products.store'),$data)->assertSessionHasErrors('supplier_ids');
        $this->assertDatabaseCount('products',0);
        $supplier=Supplier::create(['name'=>'Supply partner','status'=>'active']);
        $this->post(route('products.store'),$data+['supplier_ids'=>[$supplier->id]])->assertSessionHasNoErrors();
        $product=Product::firstOrFail();
        $this->assertTrue($product->suppliers->contains($supplier));
        $this->get(route('products.index'))->assertOk()->assertSee('Supply partner');
        $this->delete(route('products.suppliers.destroy',[$product,$supplier]))->assertSessionHasErrors('supplier');
        $this->assertDatabaseCount('product_supplier',1);
        $other=Supplier::create(['name'=>'Second partner','status'=>'active']);
        $this->put(route('products.update',$product),$data+['supplier_ids'=>[$other->id]])->assertSessionHasNoErrors();
        $this->assertSame([$other->id],$product->fresh()->suppliers->pluck('id')->all());
        $this->put(route('products.update',$product),$data)->assertSessionHasErrors('supplier_ids');
        $this->assertSame([$other->id],$product->fresh()->suppliers->pluck('id')->all());
    }
    public function test_low_stock_can_open_order_with_linked_supplier_and_product(): void
    {
        $this->team(); $product=$this->product();
        $supplier=Supplier::create(['name'=>'Restock supplier','status'=>'active']);
        $product->suppliers()->attach($supplier,['unit_cost'=>'6.50','minimum_order_quantity'=>3,'lead_time_days'=>2]);
        $this->get(route('stocks.low-stock'))->assertOk()->assertSee('Restock');
        $this->get(route('supplier-orders.create',['product_id'=>$product->id]))->assertOk()
            ->assertViewHas('order',fn($order)=>$order->supplier_id===$supplier->id)
            ->assertViewHas('initialItems',fn($items)=>$items[0]['product_id']===$product->id && $items[0]['quantity']===20);
        $supplier->update(['status'=>'inactive']);
        $this->get(route('supplier-orders.create',['product_id'=>$product->id]))->assertRedirect(route('products.show',$product));
    }

    public function test_stock_create_read_update_workflow_preserves_audit_and_rejects_duplicates(): void
    {
        $user=$this->team();
        $product=Product::create(['name'=>'Stock module product','sku'=>'STOCK-CRUD','category'=>'Home','selling_price'=>10,'status'=>'active']);
        $data=['product_id'=>$product->id,'quantity'=>12,'reorder_level'=>5,'target_stock'=>25,'location'=>'Shelf B'];
        $this->get(route('stocks.create'))->assertOk()->assertSee('Stock module product');
        $this->post(route('stocks.store'),$data)->assertSessionHasNoErrors();
        $stock=Stock::where('product_id',$product->id)->firstOrFail();
        $this->assertSame(12,$stock->quantity);
        $this->assertDatabaseHas('stock_movements',['stock_id'=>$stock->id,'type'=>'opening','quantity_before'=>0,'quantity_after'=>12,'created_by'=>$user->id]);
        $this->post(route('stocks.store'),$data)->assertSessionHasErrors('product_id');
        $this->get(route('stocks.show',$stock))->assertOk()->assertSee('Shelf B');
        $this->get(route('stocks.edit',$stock))->assertOk()->assertSee('Stock quantity');
        $update=['quantity'=>4,'expected_quantity'=>12,'reorder_level'=>6,'target_stock'=>30,'location'=>'Shelf C'];
        $this->put(route('stocks.update',$stock),$update)->assertSessionHasErrors('reason');
        $this->put(route('stocks.update',$stock),$update+['reason'=>'Eight units sold'])->assertSessionHasNoErrors();
        $this->assertSame(4,$stock->fresh()->quantity);
        $this->assertSame('low',$stock->fresh()->status);
        $this->assertSame('Shelf C',$stock->fresh()->location);
        $this->assertDatabaseHas('stock_movements',['stock_id'=>$stock->id,'quantity_change'=>-8,'reason'=>'Eight units sold']);
        $this->put(route('stocks.update',$stock),array_replace($update,['quantity'=>2,'location'=>'Wrong shelf','reason'=>'Stale update']))->assertSessionHasErrors('quantity');
        $this->assertSame('Shelf C',$stock->fresh()->location);
        $this->delete(route('stocks.destroy',$stock))->assertSessionHasNoErrors();
    }

    public function test_stock_with_quantity_and_order_history_can_be_deleted_without_deleting_product_or_order(): void
    {
        $this->team(); $order=$this->draft(); $item=$order->items->first();
        $this->post(route('supplier-orders.submit',$order))->assertSessionHasNoErrors();
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$item->id=>['quantity'=>10,'expected_received'=>0]]])->assertSessionHasNoErrors();
        $stock=Stock::firstOrFail();
        $this->assertSame(10,$stock->quantity);
        $this->delete(route('stocks.destroy',$stock))->assertRedirect(route('stocks.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('stocks',['id'=>$stock->id]);
        $this->assertDatabaseMissing('stock_movements',['stock_id'=>$stock->id]);
        $this->assertDatabaseHas('products',['id'=>$item->product_id]);
        $this->assertDatabaseHas('supplier_orders',['id'=>$order->id,'status'=>'received']);
        $this->assertDatabaseHas('supplier_order_items',['id'=>$item->id,'received_quantity'=>10]);
    }

    public function test_quick_delivery_updates_stock_once_and_status_filters_work(): void
    {
        $this->team(); $order=$this->draft(); $item=$order->items->first();
        $this->get(route('supplier-orders.index'))->assertOk()->assertSee('Edit / update status');
        $payload=['status'=>'delivered','items'=>[$item->id=>['quantity'=>12,'unit_cost'=>'6.00']]];
        $this->patch(route('supplier-orders.quick-update',$order),$payload)->assertSessionHasNoErrors();
        $this->assertSame('received',$order->fresh()->status); $this->assertSame(12,Stock::first()->quantity);
        $this->patch(route('supplier-orders.quick-update',$order),$payload)->assertSessionHasErrors('order');
        $this->assertSame(12,Stock::first()->quantity); $this->assertDatabaseCount('stock_movements',1);
        $this->get(route('supplier-orders.index',['status'=>'delivered']))->assertOk()->assertSee($order->order_number);
        $this->get(route('supplier-orders.index',['status'=>'pending']))->assertOk()->assertDontSee($order->order_number);
    }
    public function test_quick_delivery_failure_rolls_back_item_edits_and_cancellation_leaves_stock_unchanged(): void
    {
        $this->team(); $order=$this->draft(); $item=$order->items->first(); Stock::query()->delete();
        $payload=['status'=>'delivered','items'=>[$item->id=>['quantity'=>12,'unit_cost'=>'6.00']]];
        $this->patch(route('supplier-orders.quick-update',$order),$payload)->assertSessionHasErrors('stock');
        $this->assertSame(10,$item->fresh()->quantity); $this->assertSame('draft',$order->fresh()->status);
        $payload['status']='cancelled';
        $this->patch(route('supplier-orders.quick-update',$order),$payload)->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$order->fresh()->status); $this->assertDatabaseCount('stock_movements',0);
    }
}
