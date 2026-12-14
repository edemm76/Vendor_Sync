<?php
namespace Tests\Feature;

use App\Models\{User, Product, Supplier, Stock, SupplierOrder, StockMovement};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VendorSyncTest extends TestCase
{
    use RefreshDatabase;

    private function team(string $role = 'manager'): User
    {
        $user = User::factory()->create(['role'=>$role]); $this->actingAs($user); return $user;
    }
    private function supplierLogin(Supplier $supplier): User
    {
        return $supplier->account ?? User::factory()->create(['role'=>'supplier','supplier_id'=>$supplier->id]);
    }
    // Suppliers always come with a login, the way the manager creates them.
    private function supplier(string $name = 'Test supplier'): Supplier
    {
        $supplier = Supplier::create(['name'=>$name,'status'=>'active']);
        $this->supplierLogin($supplier);
        return $supplier;
    }
    private function product(string $sku = 'TEST-001'): Product
    {
        $product = Product::create(['name'=>'Test product '.$sku,'sku'=>$sku,'category'=>'Milk & Dairy','unit'=>'litre','unit_price'=>'7.80','status'=>'active']);
        $product->stock()->create(['quantity'=>0,'reorder_level'=>5,'target_stock'=>20]);
        return $product;
    }
    // Staff order quantities; the line price comes from the product.
    private function request(): SupplierOrder
    {
        $product = $this->product();
        $supplier = $this->supplier();
        $product->suppliers()->attach($supplier,['unit_cost'=>0,'minimum_order_quantity'=>2,'lead_time_days'=>3]);
        $this->post(route('supplier-orders.store'),['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','expected_delivery_date'=>'2026-10-14','items'=>[['product_id'=>$product->id,'quantity'=>10]]])->assertSessionHasNoErrors();
        return SupplierOrder::with('items')->firstOrFail();
    }
    // The supplier signs in to the portal and accepts; the cafe user is then restored.
    private function accept(SupplierOrder $order): SupplierOrder
    {
        $cafeUser = auth()->user();
        $this->actingAs($this->supplierLogin($order->supplier));
        $this->post(route('portal.orders.accept',$order))->assertSessionHasNoErrors();
        $this->actingAs($cafeUser);
        return $order->fresh('items');
    }
    private function accepted(): SupplierOrder
    {
        return $this->accept($this->request());
    }
    public function test_authentication_protects_all_modules(): void
    {
        foreach (['dashboard','products.index','stocks.index','suppliers.index','supplier-orders.index','portal.orders.index'] as $route) $this->get(route($route))->assertRedirect(route('login'));
        $this->post(route('products.store'),[])->assertRedirect(route('login'));
        $this->get('/login')->assertOk(); $this->get('/register')->assertOk();
    }
    public function test_registration_hashes_password_and_logout_ends_session(): void
    {
        $this->post('/register',['name'=>'Cafe Owner','email'=>'owner@example.test','password'=>'strong-password','password_confirmation'=>'strong-password'])->assertRedirect(route('dashboard'));
        $user=User::firstOrFail(); $this->assertTrue(Hash::check('strong-password',$user->password)); $this->assertAuthenticatedAs($user);
        $this->assertSame('manager',$user->role);
        $this->post('/logout')->assertRedirect(route('login')); $this->assertGuest();
        $this->post('/login',['email'=>$user->email,'password'=>'wrong'])->assertSessionHasErrors('email');
        $this->post('/login',['email'=>$user->email,'password'=>'strong-password'])->assertRedirect(route('dashboard')); $this->assertAuthenticated();
        $this->post('/logout');
        $this->post('/register',['name'=>'Barista','email'=>'barista@example.test','password'=>'strong-password','password_confirmation'=>'strong-password','role'=>'manager']);
        $this->assertSame('staff',User::where('email','barista@example.test')->value('role'));
    }
    public function test_empty_database_screens_render_without_demo_data(): void
    {
        $this->team();
        foreach (['dashboard','products.index','products.create','stocks.index','stocks.low-stock','stocks.create','suppliers.index','suppliers.create','supplier-orders.index','supplier-orders.create'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Demo Prototype')->assertDontSee('Ceramic Coffee Mug');
        }
    }
    public function test_product_form_offers_cafe_categories_and_units(): void
    {
        $this->team();
        $this->get(route('products.create'))->assertOk()->assertSee('Coffee Beans &amp; Tea',false)->assertSee('litre')->assertSee('Price per unit')->assertDontSee('Electronics')->assertDontSee('Selling price');
    }
    public function test_product_crud_and_duplicate_sku_validation(): void
    {
        $this->team(); $supplier=Supplier::create(['name'=>'Dairy supplier','status'=>'active']); $data=['supplier_ids'=>[$supplier->id],'name'=>'Fresh milk','sku'=>'MILK-1','category'=>'Milk & Dairy','unit'=>'litre','unit_price'=>'7.80','status'=>'active'];
        $this->post(route('products.store'),$data)->assertSessionHasNoErrors(); $product=Product::firstOrFail();
        $this->assertNull($product->stock); $this->assertSame('litre',$product->unit); $this->assertSame('7.80',$product->unit_price);
        $this->post(route('products.store'),array_replace($data,['sku'=>'MILK-3','unit_price'=>'']))->assertSessionHasErrors('unit_price');
        $this->post(route('products.store'),$data)->assertSessionHasErrors('sku');
        $this->post(route('products.store'),array_replace($data,['sku'=>'MILK-2','unit'=>'gallon']))->assertSessionHasErrors('unit');
        $this->get(route('products.show',$product))->assertOk(); $this->get(route('products.edit',$product))->assertOk();
        $this->put(route('products.update',$product),array_replace($data,['name'=>'Oat milk']))->assertSessionHasNoErrors();
        $this->assertSame('Oat milk',$product->fresh()->name);
        $this->delete(route('products.destroy',$product))->assertSessionHasNoErrors(); $this->assertDatabaseCount('products',0); $this->assertDatabaseCount('stocks',0);
    }
    public function test_staff_can_work_with_stock_and_orders_but_not_manage_catalogue(): void
    {
        $this->team('staff'); $product=$this->product(); $supplier=Supplier::create(['name'=>'Bean roaster','status'=>'active']);
        foreach (['dashboard','products.index','stocks.index','suppliers.index','supplier-orders.index','supplier-orders.create'] as $route) $this->get(route($route))->assertOk();
        $this->get(route('products.show',$product))->assertOk()->assertDontSee('Edit product')->assertDontSee('Save supplier terms');
        $this->get(route('products.create'))->assertForbidden();
        $this->post(route('products.store'),['name'=>'X'])->assertForbidden();
        $this->put(route('products.update',$product),[])->assertForbidden();
        $this->post(route('products.suppliers.store',$product),['supplier_id'=>$supplier->id,'minimum_order_quantity'=>1,'lead_time_days'=>0])->assertForbidden();
        $this->post(route('suppliers.store'),['name'=>'X','status'=>'active'])->assertForbidden();
        $this->put(route('suppliers.update',$supplier),[])->assertForbidden();
        $this->get(route('suppliers.create'))->assertForbidden();
        $this->delete(route('stocks.destroy',$product->stock))->assertForbidden();
        $this->post(route('stocks.adjust',$product->stock),['quantity'=>4,'expected_quantity'=>0,'reason'=>'Morning count'])->assertSessionHasNoErrors();
        $this->assertSame(4,$product->stock->fresh()->quantity);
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
        $this->team(); $order=$this->request(); $item=$order->items->first();
        $this->get(route('supplier-orders.show',$order))->assertOk(); $this->get(route('supplier-orders.edit',$order))->assertOk();
        $payload=['receipts'=>[$item->id=>['quantity'=>4,'expected_received'=>0]]];
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasErrors('order');
        $order=$this->accept($order);
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasNoErrors();
        $this->assertSame('partially_received',$order->fresh()->status); $this->assertSame(4,Stock::first()->quantity);
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasErrors('receipts');
        $this->assertSame(4,Stock::first()->quantity);
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$item->id=>['quantity'=>7,'expected_received'=>4]]])->assertSessionHasErrors('receipts');
        $this->post(route('supplier-orders.cancel',$order),['reason'=>'Too late'])->assertSessionHasErrors('order');
        $this->post(route('supplier-orders.deliver',$order))->assertSessionHasNoErrors();
        $this->assertSame('received',$order->fresh()->status); $this->assertNotNull($order->fresh()->received_at); $this->assertSame(10,Stock::first()->quantity); $this->assertDatabaseCount('stock_movements',2);
        $this->post(route('supplier-orders.receive',$order),$payload)->assertSessionHasErrors('order');
        $this->delete(route('suppliers.destroy',$order->supplier))->assertSessionHasErrors('supplier');
        $this->get(route('dashboard'))->assertOk(); $this->get(route('stocks.show',Stock::first()))->assertOk();
    }
    public function test_order_validation_rejects_unlinked_products_and_minimums(): void
    {
        $this->team(); $product=$this->product(); $supplier=$this->supplier('Supplier');
        $data=['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$product->id,'quantity'=>1]]];
        $this->post(route('supplier-orders.store'),$data)->assertSessionHasErrors('items.0.product_id');
        $product->suppliers()->attach($supplier,['unit_cost'=>5,'minimum_order_quantity'=>5,'lead_time_days'=>0]);
        $this->post(route('supplier-orders.store'),$data)->assertSessionHasErrors('items.0.quantity');
        $data['items'][0]['quantity']=5; $data['items'][0]['received_quantity']=5;
        $this->post(route('supplier-orders.store'),$data)->assertSessionHasErrors('items.0');
        $this->assertDatabaseCount('supplier_orders',0);
    }
    public function test_request_update_cancel_and_delete(): void
    {
        $this->team(); $order=$this->request(); $item=$order->items->first();
        $this->put(route('supplier-orders.update',$order),['supplier_id'=>$order->supplier_id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$item->product_id,'quantity'=>20]]])->assertSessionHasNoErrors();
        $this->assertSame(20,$order->fresh()->items->first()->quantity);
        $this->post(route('supplier-orders.cancel',$order),['reason'=>'No longer needed'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$order->fresh()->status);
        $this->get(route('supplier-orders.show',$order))->assertOk()->assertSee('No longer needed');
        $this->delete(route('supplier-orders.destroy',$order))->assertSessionHasNoErrors(); $this->assertDatabaseCount('supplier_orders',0);
    }
    public function test_accepted_orders_cannot_be_deleted(): void
    {
        $this->team(); $order=$this->accepted();
        $this->delete(route('supplier-orders.destroy',$order))->assertSessionHasErrors('order');
        $this->assertDatabaseCount('supplier_orders',1);
    }
    public function test_failed_multi_item_receipt_rolls_back_all_stock_changes(): void
    {
        $this->team(); $order=$this->request(); $second=$this->product('SECOND');
        $second->suppliers()->attach($order->supplier_id,['unit_cost'=>5,'minimum_order_quantity'=>1,'lead_time_days'=>0]);
        $other=$order->items()->create(['product_id'=>$second->id,'quantity'=>2,'received_quantity'=>0,'unit_cost'=>'7.80']);
        $first=$order->items->first();
        $order=$this->accept($order);
        $this->post(route('supplier-orders.receive',$order),['receipts'=>[$first->id=>['quantity'=>3,'expected_received'=>0],$other->id=>['quantity'=>3,'expected_received'=>0]]])->assertSessionHasErrors('receipts');
        $this->assertSame(0,(int)Stock::sum('quantity')); $this->assertDatabaseCount('stock_movements',0); $this->assertSame('ordered',$order->fresh()->status);
    }
    public function test_product_requires_suppliers_and_cannot_lose_its_last_link(): void
    {
        $this->team();
        $data=['name'=>'Linked product','sku'=>'LINK-1','category'=>'Cups, Lids & Packaging','unit'=>'box','unit_price'=>'25.00','status'=>'active'];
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
        $this->team('staff'); $product=$this->product();
        $supplier=$this->supplier('Restock supplier');
        $product->suppliers()->attach($supplier,['unit_cost'=>'6.50','minimum_order_quantity'=>3,'lead_time_days'=>2]);
        $this->get(route('stocks.low-stock'))->assertOk()->assertSee('Restock');
        $this->get(route('supplier-orders.create',['product_id'=>$product->id]))->assertOk()
            ->assertViewHas('order',fn($order)=>$order->supplier_id===$supplier->id)
            ->assertViewHas('initialItems',fn($items)=>$items[0]['product_id']===$product->id && $items[0]['quantity']===20 && !isset($items[0]['unit_cost']));
        $supplier->update(['status'=>'inactive']);
        $this->get(route('supplier-orders.create',['product_id'=>$product->id]))->assertRedirect(route('products.show',$product));
    }
    public function test_stock_create_read_update_workflow_preserves_audit_and_rejects_duplicates(): void
    {
        $user=$this->team();
        $product=Product::create(['name'=>'Stock module product','sku'=>'STOCK-CRUD','category'=>'Coffee Beans & Tea','unit'=>'kg','unit_price'=>'60.00','status'=>'active']);
        $data=['product_id'=>$product->id,'quantity'=>12,'reorder_level'=>5,'target_stock'=>25,'location'=>'Shelf B'];
        $this->get(route('stocks.create'))->assertOk()->assertSee('Stock module product');
        $this->post(route('stocks.store'),$data)->assertSessionHasNoErrors();
        $stock=Stock::where('product_id',$product->id)->firstOrFail();
        $this->assertSame(12,$stock->quantity);
        $this->assertDatabaseHas('stock_movements',['stock_id'=>$stock->id,'type'=>'opening','quantity_before'=>0,'quantity_after'=>12,'created_by'=>$user->id]);
        $this->post(route('stocks.store'),$data)->assertSessionHasErrors('product_id');
        $this->get(route('stocks.show',$stock))->assertOk()->assertSee('Shelf B')->assertSee('kg');
        $this->get(route('stocks.edit',$stock))->assertOk()->assertSee('Stock quantity');
        $update=['quantity'=>4,'expected_quantity'=>12,'reorder_level'=>6,'target_stock'=>30,'location'=>'Shelf C'];
        $this->put(route('stocks.update',$stock),$update)->assertSessionHasErrors('reason');
        $this->put(route('stocks.update',$stock),$update+['reason'=>'Eight kg used for drinks'])->assertSessionHasNoErrors();
        $this->assertSame(4,$stock->fresh()->quantity);
        $this->assertSame('low',$stock->fresh()->status);
        $this->assertSame('Shelf C',$stock->fresh()->location);
        $this->assertDatabaseHas('stock_movements',['stock_id'=>$stock->id,'quantity_change'=>-8,'reason'=>'Eight kg used for drinks']);
        $this->put(route('stocks.update',$stock),array_replace($update,['quantity'=>2,'location'=>'Wrong shelf','reason'=>'Stale update']))->assertSessionHasErrors('quantity');
        $this->assertSame('Shelf C',$stock->fresh()->location);
        $this->delete(route('stocks.destroy',$stock))->assertSessionHasNoErrors();
    }
    public function test_stock_with_quantity_and_order_history_can_be_deleted_without_deleting_product_or_order(): void
    {
        $this->team(); $order=$this->accepted(); $item=$order->items->first();
        $this->post(route('supplier-orders.deliver',$order))->assertSessionHasNoErrors();
        $stock=Stock::firstOrFail();
        $this->assertSame(10,$stock->quantity);
        $this->delete(route('stocks.destroy',$stock))->assertRedirect(route('stocks.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('stocks',['id'=>$stock->id]);
        $this->assertDatabaseMissing('stock_movements',['stock_id'=>$stock->id]);
        $this->assertDatabaseHas('products',['id'=>$item->product_id]);
        $this->assertDatabaseHas('supplier_orders',['id'=>$order->id,'status'=>'received']);
        $this->assertDatabaseHas('supplier_order_items',['id'=>$item->id,'received_quantity'=>10]);
    }
    public function test_delivery_without_stock_record_rolls_back(): void
    {
        $this->team(); $order=$this->accepted(); Stock::query()->delete();
        $this->post(route('supplier-orders.deliver',$order))->assertSessionHasErrors('stock');
        $this->assertSame('ordered',$order->fresh()->status); $this->assertSame(0,$order->fresh('items')->items->first()->received_quantity);
        $this->assertDatabaseCount('stock_movements',0);
    }
    public function test_supplier_crud_creates_and_maintains_its_login(): void
    {
        $this->team(); $product=$this->product();
        $data=['name'=>'Bean roaster','contact_person'=>'Ali','email'=>'sales@roaster.test','status'=>'active'];
        $this->post(route('suppliers.store'),$data)->assertSessionHasErrors('password');
        $this->post(route('suppliers.store'),$data+['password'=>'roaster-pass','password_confirmation'=>'other-pass'])->assertSessionHasErrors('password');
        $this->assertDatabaseCount('suppliers',0);
        $this->post(route('suppliers.store'),array_replace($data,['email'=>'']) + ['password'=>'roaster-pass','password_confirmation'=>'roaster-pass'])->assertSessionHasErrors('email');
        $this->post(route('suppliers.store'),$data+['password'=>'roaster-pass','password_confirmation'=>'roaster-pass'])->assertSessionHasNoErrors();
        $supplier=Supplier::firstOrFail(); $login=$supplier->account;
        $this->assertSame('supplier',$login->role); $this->assertSame('sales@roaster.test',$login->email); $this->assertSame('Ali',$login->name);
        $this->assertTrue(Hash::check('roaster-pass',$login->password));
        $this->post(route('suppliers.store'),array_replace($data,['name'=>'Copy']) + ['password'=>'roaster-pass','password_confirmation'=>'roaster-pass'])->assertSessionHasErrors('email');
        $this->get(route('suppliers.show',$supplier))->assertOk()->assertSee('sales@roaster.test'); $this->get(route('suppliers.edit',$supplier))->assertOk();
        // Editing without a password keeps it; changing the email moves the login.
        $this->put(route('suppliers.update',$supplier),array_replace($data,['email'=>'orders@roaster.test']))->assertSessionHasNoErrors();
        $this->assertSame('orders@roaster.test',$login->fresh()->email); $this->assertTrue(Hash::check('roaster-pass',$login->fresh()->password));
        $this->put(route('suppliers.update',$supplier),array_replace($data,['email'=>'orders@roaster.test','password'=>'new-roaster','password_confirmation'=>'new-roaster']))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-roaster',$login->fresh()->password)); $this->assertDatabaseCount('users',2);
        $this->post(route('products.suppliers.store',$product),['supplier_id'=>$supplier->id,'minimum_order_quantity'=>3,'lead_time_days'=>4])->assertSessionHasNoErrors();
        $this->delete(route('suppliers.destroy',$supplier))->assertSessionHasErrors('supplier');
        $this->delete(route('products.destroy',$product))->assertSessionHasNoErrors();
        $this->delete(route('suppliers.destroy',$supplier))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('suppliers',0); $this->assertDatabaseMissing('users',['email'=>'orders@roaster.test']);
    }
    public function test_existing_supplier_without_login_cannot_receive_orders_until_one_is_created(): void
    {
        $this->team(); $product=$this->product(); $supplier=Supplier::create(['name'=>'Old supplier','email'=>'old@supplier.test','status'=>'active']);
        $product->suppliers()->attach($supplier,['unit_cost'=>0,'minimum_order_quantity'=>1,'lead_time_days'=>0]);
        $this->get(route('suppliers.index'))->assertSee('Needs login');
        $this->get(route('supplier-orders.create'))->assertOk()->assertDontSee('Old supplier');
        $this->post(route('supplier-orders.store'),['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$product->id,'quantity'=>3]]])->assertSessionHasErrors('supplier_id');
        $this->put(route('suppliers.update',$supplier),['name'=>'Old supplier','email'=>'old@supplier.test','status'=>'active'])->assertSessionHasErrors('password');
        $this->put(route('suppliers.update',$supplier),['name'=>'Old supplier','email'=>'old@supplier.test','status'=>'active','password'=>'supplier-pass','password_confirmation'=>'supplier-pass'])->assertSessionHasNoErrors();
        $this->assertNotNull($supplier->fresh()->account);
        $this->post(route('supplier-orders.store'),['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$product->id,'quantity'=>3]]])->assertSessionHasNoErrors();
    }
    public function test_supplier_login_only_reaches_the_portal(): void
    {
        $this->team();
        $this->post(route('suppliers.store'),['name'=>'Bean roaster','email'=>'sales@roaster.test','status'=>'active','password'=>'roaster-pass','password_confirmation'=>'roaster-pass'])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login',['email'=>'sales@roaster.test','password'=>'roaster-pass']);
        $this->get(route('dashboard'))->assertRedirect(route('portal.orders.index'));
        $this->get('/')->assertRedirect(route('portal.orders.index'));
        $this->get(route('portal.orders.index'))->assertOk()->assertSee('My orders')->assertDontSee('Dashboard');
        foreach (['products.index','stocks.index','suppliers.index','supplier-orders.index'] as $route) $this->get(route($route))->assertRedirect(route('portal.orders.index'));
        $this->post(route('supplier-orders.store'),[])->assertForbidden();
    }
    public function test_order_prices_come_from_the_product_and_staff_cannot_change_them(): void
    {
        $this->team('staff'); $product=$this->product(); $supplier=$this->supplier();
        $product->suppliers()->attach($supplier,['unit_cost'=>0,'minimum_order_quantity'=>1,'lead_time_days'=>0]);
        $this->post(route('supplier-orders.store'),['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$product->id,'quantity'=>3,'unit_cost'=>'0.01']]])->assertSessionHasErrors('items.0');
        $this->assertDatabaseCount('supplier_orders',0);
        $this->post(route('supplier-orders.store'),['supplier_id'=>$supplier->id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$product->id,'quantity'=>3]]])->assertSessionHasNoErrors();
        $order=SupplierOrder::with('items')->firstOrFail();
        $this->assertSame('requested',$order->status); $this->assertSame('7.80',$order->items->first()->unit_cost); $this->assertEquals(23.4,$order->total);
        // A later price change by the manager does not touch orders already sent.
        $product->update(['unit_price'=>'9.00']);
        $this->assertEquals(23.4,$order->fresh('items')->total);
        $this->get(route('supplier-orders.show',$order))->assertOk()->assertSee('RM 23.40')->assertSee('Awaiting supplier');
        $this->post(route('supplier-orders.deliver',$order))->assertSessionHasErrors('order');
    }
    public function test_supplier_accepts_then_delivery_updates_stock_once(): void
    {
        $this->team('staff'); $order=$this->request();
        $this->actingAs($this->supplierLogin($order->supplier));
        $this->get(route('portal.orders.show',$order))->assertOk()->assertSee('RM 78.00')->assertSee('Accept order')->assertSee('Decline order');
        $this->post(route('portal.orders.accept',$order),['supplier_note'=>'Delivering Thursday','expected_delivery_date'=>now()->addDay()->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->post(route('portal.orders.accept',$order))->assertSessionHasErrors('order');
        $this->post(route('portal.orders.decline',$order),['reason'=>'Changed my mind'])->assertSessionHasErrors('order');
        $this->actingAs(User::where('role','staff')->firstOrFail());
        $order=$order->fresh('items'); $this->assertSame('ordered',$order->status); $this->assertNotNull($order->responded_at);
        $this->get(route('supplier-orders.show',$order))->assertOk()->assertSee('Delivering Thursday')->assertSee('Mark as delivered');
        $this->put(route('supplier-orders.update',$order),['supplier_id'=>$order->supplier_id,'order_date'=>'2026-10-11','items'=>[['product_id'=>$order->items->first()->product_id,'quantity'=>50]]])->assertSessionHasErrors('order');
        $this->post(route('supplier-orders.deliver',$order))->assertSessionHasNoErrors();
        $this->assertSame('received',$order->fresh()->status); $this->assertSame(10,Stock::first()->quantity);
        $this->post(route('supplier-orders.deliver',$order))->assertSessionHasErrors('order');
        $this->assertSame(10,Stock::first()->quantity); $this->assertDatabaseCount('stock_movements',1);
        $this->get(route('supplier-orders.index',['status'=>'delivered']))->assertOk()->assertSee($order->order_number);
        $this->get(route('supplier-orders.index',['status'=>'requested']))->assertOk()->assertDontSee($order->order_number);
    }
    public function test_supplier_declines_with_reason_and_only_sees_its_own_orders(): void
    {
        $this->team('staff'); $order=$this->request();
        $otherSupplier = $this->supplier('Other supplier');
        $this->actingAs($otherSupplier->account()->sole());
        $this->get(route('portal.orders.index'))->assertOk()->assertDontSee($order->order_number);
        $this->get(route('portal.orders.show',$order))->assertNotFound();
        $this->post(route('portal.orders.accept',$order))->assertNotFound();
        $this->post(route('portal.orders.decline',$order),['reason'=>'Not ours'])->assertNotFound();
        $this->assertSame('requested',$order->fresh()->status);
        $this->actingAs($this->supplierLogin($order->supplier));
        $this->get(route('portal.orders.index'))->assertOk()->assertSee($order->order_number)->assertSee('Accept or decline');
        $this->post(route('portal.orders.decline',$order),['reason'=>''])->assertSessionHasErrors('reason');
        $this->post(route('portal.orders.decline',$order),['reason'=>'Out of stock until November'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled',$order->fresh()->status); $this->assertSame('Out of stock until November',$order->fresh()->cancel_reason);
        $this->post(route('portal.orders.accept',$order))->assertSessionHasErrors('order');
        $this->actingAs(User::where('role','staff')->firstOrFail());
        $this->get(route('supplier-orders.show',$order))->assertOk()->assertSee('Out of stock until November')->assertSee('(supplier)')->assertDontSee('Delete order')->assertDontSee('Cancel order');
        // A declined order is kept as history: staff can neither cancel nor delete it.
        $this->post(route('supplier-orders.cancel',$order),['reason'=>'Trying to cancel'])->assertSessionHasErrors('order');
        $this->delete(route('supplier-orders.destroy',$order))->assertSessionHasErrors('order');
        $this->assertDatabaseHas('supplier_orders',['id'=>$order->id,'status'=>'cancelled','cancel_reason'=>'Out of stock until November']);
    }
    public function test_staff_cancel_requires_a_reason_that_the_supplier_sees(): void
    {
        $staff=$this->team('staff'); $order=$this->accepted();
        $this->post(route('supplier-orders.cancel',$order),['reason'=>''])->assertSessionHasErrors('reason');
        $this->assertSame('ordered',$order->fresh()->status);
        $this->post(route('supplier-orders.cancel',$order),['reason'=>'Bought elsewhere this week'])->assertSessionHasNoErrors();
        $order=$order->fresh(); $this->assertSame('cancelled',$order->status); $this->assertSame($staff->id,$order->cancelled_by);
        $this->assertDatabaseCount('stock_movements',0);
        $this->actingAs($this->supplierLogin($order->supplier));
        $this->get(route('portal.orders.show',$order))->assertOk()->assertSee('Bought elsewhere this week');
    }
}
