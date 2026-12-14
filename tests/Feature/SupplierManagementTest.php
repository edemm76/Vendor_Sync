<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SupplierManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_sm01_supplier_registration_requires_valid_profile_fields(): void
    {
        $this->signInManager();

        $this->post(route('suppliers.store'), [])
            ->assertSessionHasErrors(['name', 'email', 'password', 'status']);
        $this->post(route('suppliers.store'), $this->registration([
            'email' => 'invalid',
            'phone' => str_repeat('1', 41),
            'status' => 'archived',
        ]))->assertSessionHasErrors(['email', 'phone', 'status']);

        $this->assertDatabaseCount('suppliers', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_sm02_registration_creates_one_login_and_enforces_the_password_boundary(): void
    {
        $this->signInManager();
        $this->post(route('suppliers.store'), $this->registration([
            'password' => 'abcdefg', 'password_confirmation' => 'abcdefg',
        ]))->assertSessionHasErrors('password');
        $this->post(route('suppliers.store'), $this->registration([
            'password' => 'abcdefgh', 'password_confirmation' => 'different',
        ]))->assertSessionHasErrors('password');

        $response = $this->post(route('suppliers.store'), $this->registration([
            'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
        ]))->assertSessionHasNoErrors();

        $supplier = Supplier::sole();
        $account = $supplier->account()->sole();
        $response->assertRedirect(route('suppliers.show', $supplier));
        $this->assertSame('supplier', $account->role);
        $this->assertSame('orders@example.test', $account->email);
        $this->assertSame('Order Contact', $account->name);
        $this->assertNotSame('abcdefgh', $account->password);
        $this->assertTrue(Hash::check('abcdefgh', $account->password));
    }

    public function test_sm03_login_emails_are_unique_on_create_and_update(): void
    {
        $manager = $this->signInManager();
        $supplier = $this->supplier();
        $account = $supplier->account;
        $this->post(route('suppliers.store'), $this->registration(['email' => $manager->email]))
            ->assertSessionHasErrors('email');
        $this->put(route('suppliers.update', $supplier), $this->registration([
            'email' => $manager->email, 'phone' => '0999999999',
        ]))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('suppliers', 1);
        $this->assertSame($account->email, $account->fresh()->email);
        $this->assertNull($supplier->fresh()->phone);
    }

    public function test_sm04_mysql_allows_only_one_linked_account_but_multiple_unlinked_users(): void
    {
        $supplier = $this->supplier();
        User::factory()->create(['role' => 'manager', 'supplier_id' => null]);
        User::factory()->create(['role' => 'staff', 'supplier_id' => null]);
        $this->assertSame(2, User::whereNull('supplier_id')->count());

        try {
            User::factory()->create(['role' => 'supplier', 'supplier_id' => $supplier->id]);
            $this->fail('MySQL accepted a second linked account.');
        } catch (UniqueConstraintViolationException $exception) {
            $this->assertStringContainsString('users_supplier_id_unique', $exception->errorInfo[2]);
        }

        $this->assertSame(1, User::where('supplier_id', $supplier->id)->count());
    }

    public function test_sm05_search_matches_supplier_names_contact_and_login_emails_and_zero(): void
    {
        $this->signInManager();
        $supplier = $this->supplier(['name' => 'North Roastery 0', 'email' => 'contact@north.test']);
        $supplier->account->update(['email' => 'dispatch@north.test']);
        $this->supplier(['name' => 'South Roastery', 'email' => 'contact@south.test']);

        foreach (['North Roastery', 'contact@north.test', 'dispatch@north.test', '0'] as $term) {
            $this->get(route('suppliers.index', ['q' => $term]))
                ->assertOk()
                ->assertViewHas('suppliers', fn ($suppliers) => $suppliers->pluck('id')->all() === [$supplier->id])
                ->assertSee('dispatch@north.test');
        }
    }

    public function test_sm06_w1_search_inspect_linked_information_and_update_the_phone(): void
    {
        $this->signInManager();
        foreach (range(1, 15) as $number) {
            Supplier::create(['name' => sprintf('Coffee %02d', $number), 'status' => 'active']);
        }
        $supplier = $this->supplier(['name' => 'Coffee Z', 'phone' => '0011111111']);
        $account = $supplier->account;
        $product = $this->linkedProduct($supplier);
        $order = $this->order($supplier, product: $product);
        foreach (range(1, 20) as $number) {
            $this->order($supplier);
        }
        $other = $this->supplier(['name' => 'Unrelated supplier', 'phone' => '0077777777']);
        $list = ['q' => 'Coffee', 'page' => 2];
        $listNavigation = ['q' => 'Coffee', 'suppliers_page' => 2];
        $profile = route('suppliers.show', ['supplier' => $supplier] + $listNavigation);
        $history = $listNavigation + ['page' => 3];
        $edit = route('suppliers.edit', ['supplier' => $supplier] + $history);
        $update = route('suppliers.update', ['supplier' => $supplier] + $history);

        $this->get(route('suppliers.index', $list))
            ->assertOk()->assertViewHas('suppliers', fn ($suppliers) => $suppliers->currentPage() === 2)
            ->assertSee($profile)->assertDontSee($other->name);
        $this->get($profile)->assertOk()
            ->assertSee(route('suppliers.index', $list))
            ->assertSee(route('suppliers.show', ['supplier' => $supplier] + $listNavigation + ['page' => 2]))
            ->assertViewHas('orders', fn ($orders) => $orders->currentPage() === 1)
            ->assertSee($product->name)->assertSee('Order history')->assertDontSee($order->order_number);
        $this->get(route('suppliers.show', ['supplier' => $supplier] + $history))
            ->assertOk()->assertViewHas('orders', fn ($orders) => $orders->currentPage() === 3)
            ->assertSee(route('suppliers.index', $list))
            ->assertSee($order->order_number)->assertSee($edit);
        $this->get($edit)->assertOk()
            ->assertSee(route('suppliers.index', $list))->assertSee($update)->assertSee('0011111111');
        $this->put($update, [
            'name' => $supplier->name,
            'email' => $account->email,
            'phone' => '0012345678',
            'status' => 'active',
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('suppliers.show', ['supplier' => $supplier] + $history));

        $this->assertSame('0012345678', $supplier->fresh()->phone);
        $this->assertSame('0077777777', $other->fresh()->phone);
        $this->assertSame($account->password, $account->fresh()->password);
        $this->assertSame($account->id, $supplier->fresh()->account->id);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $supplier->id, 'product_id' => $product->id]);
        $this->assertSame($supplier->id, $order->fresh()->supplier_id);
    }

    public function test_sm07_managers_manage_suppliers_while_staff_have_read_only_access(): void
    {
        $this->signInManager();
        $supplier = $this->supplier();
        $this->get(route('suppliers.create'))->assertOk();
        $this->get(route('suppliers.edit', $supplier))->assertOk();

        $this->actingAs(User::factory()->create(['role' => 'staff']));
        $this->get(route('suppliers.index'))->assertOk()->assertDontSee('+ Add supplier');
        $this->get(route('suppliers.show', $supplier))->assertOk()->assertDontSee('Edit supplier');
        $this->get(route('suppliers.create'))->assertForbidden();
        $this->get(route('suppliers.edit', $supplier))->assertForbidden();
        $this->post(route('suppliers.store'), $this->registration())->assertForbidden();
        $this->put(route('suppliers.update', $supplier), [])->assertForbidden();
        $this->patch(route('suppliers.update', $supplier), [])->assertForbidden();
        $this->delete(route('suppliers.destroy', $supplier))->assertForbidden();
        $this->get(route('portal.orders.index'))->assertForbidden();
        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_sm08_status_changes_preserve_links_and_only_eligible_suppliers_show_order_shortcuts(): void
    {
        $this->signInManager();
        $supplier = $this->supplier();
        $product = $this->linkedProduct($supplier);
        $order = $this->order($supplier, product: $product);
        $account = $supplier->account;
        $accountless = Supplier::create(['name' => 'Supplier without login', 'status' => 'active']);
        $wrongRole = $this->supplier(['name' => 'Supplier with invalid login role']);
        $wrongRole->account->update(['role' => 'staff']);
        $newOrder = route('supplier-orders.create', ['supplier_id' => $supplier->id]);
        $profile = route('suppliers.show', $supplier);

        $this->get(route('suppliers.index'))->assertSee($newOrder);
        $this->get($profile)->assertSee($newOrder);
        $this->put(route('suppliers.update', $supplier), [
            'name' => $supplier->name, 'email' => $account->email, 'status' => 'inactive',
        ])->assertSessionHasNoErrors();
        $this->assertSame('inactive', $supplier->fresh()->status);
        $this->assertSame($account->id, $supplier->fresh()->account->id);
        $this->get($profile)->assertSee($product->name)->assertSee($order->order_number)->assertDontSee($newOrder);
        $this->get(route('suppliers.index'))->assertDontSee($newOrder);

        $assignment = [
            'supplier_id' => $supplier->id,
            'order_date' => today()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ];
        $this->post(route('supplier-orders.store'), $assignment)->assertSessionHasErrors('supplier_id');
        $this->assertDatabaseCount('supplier_orders', 1);

        $otherSupplier = $this->supplier();
        $otherOrder = $this->order($otherSupplier);
        $this->put(route('supplier-orders.update', $otherOrder), $assignment)
            ->assertSessionHasErrors('supplier_id');
        $this->assertSame($otherSupplier->id, $otherOrder->fresh()->supplier_id);

        foreach ([$accountless, $wrongRole] as $ineligible) {
            $shortcut = route('supplier-orders.create', ['supplier_id' => $ineligible->id]);
            $this->get(route('suppliers.index'))->assertDontSee($shortcut);
            $this->get(route('suppliers.show', $ineligible))->assertDontSee($shortcut);
        }

        $this->put(route('suppliers.update', $supplier), [
            'name' => $supplier->name, 'email' => $account->email, 'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->assertSame('active', $supplier->fresh()->status);
        $this->get($profile)->assertSee($newOrder);
    }

    public function test_sm09_deleting_an_unused_supplier_removes_its_login(): void
    {
        $this->signInManager();
        $supplier = $this->supplier();
        $account = $supplier->account;
        $this->get(route('suppliers.show', $supplier))->assertSee(
            'Delete this supplier? Suppliers linked to existing products or orders cannot be deleted. You can mark them as inactive instead.'
        );
        $this->delete(route('suppliers.destroy', $supplier))->assertRedirect(route('suppliers.index'));
        $this->assertModelMissing($supplier);
        $this->assertModelMissing($account);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_sm10_product_links_and_order_history_independently_prevent_supplier_deletion(): void
    {
        $this->signInManager();
        $productSupplier = $this->supplier();
        $product = $this->linkedProduct($productSupplier);
        $orderSupplier = $this->supplier();
        $order = $this->order($orderSupplier, ['status' => 'cancelled']);

        $this->delete(route('suppliers.destroy', $productSupplier))->assertSessionHasErrors([
            'supplier' => 'This supplier is linked to products and cannot be deleted. You can mark it as inactive instead.',
        ]);
        $this->delete(route('suppliers.destroy', $orderSupplier))->assertSessionHasErrors([
            'supplier' => 'This supplier has order history and cannot be deleted. You can mark it as inactive instead.',
        ]);
        $this->assertDatabaseHas('product_supplier', ['supplier_id' => $productSupplier->id, 'product_id' => $product->id]);
        $this->assertModelExists($order);
        foreach ([$productSupplier, $orderSupplier] as $supplier) {
            $this->assertModelExists($supplier);
            $this->assertModelExists($supplier->account);
        }
    }

    public function test_sm11_inactive_suppliers_can_sign_in_and_answer_existing_orders(): void
    {
        $supplier = $this->supplier(['status' => 'inactive']);
        $account = $supplier->account;
        $accept = $this->order($supplier);
        $decline = $this->order($supplier);
        $this->get(route('portal.orders.index'))->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $account->email, 'password' => 'supplier-password'])
            ->assertRedirect(route('portal.orders.index'));
        $this->assertAuthenticatedAs($account);
        $this->get(route('suppliers.index'))->assertRedirect(route('portal.orders.index'));
        $this->put(route('suppliers.update', $supplier), [])->assertForbidden();
        $this->get(route('portal.orders.index'))->assertOk()->assertSee($accept->order_number)->assertSee($decline->order_number);
        $this->post(route('portal.orders.accept', $accept))->assertSessionHasNoErrors();
        $this->post(route('portal.orders.decline', $decline), ['reason' => 'Cannot supply these items'])->assertSessionHasNoErrors();
        $this->assertSame('ordered', $accept->fresh()->status);
        $this->assertSame('cancelled', $decline->fresh()->status);
        $this->assertSame('inactive', $supplier->fresh()->status);
    }

    public function test_sm12_suppliers_cannot_view_or_respond_to_another_suppliers_orders(): void
    {
        $supplier = $this->supplier();
        $mine = $this->order($supplier);
        $other = $this->order($this->supplier());
        $this->actingAs($supplier->account);

        $this->get(route('portal.orders.index'))->assertOk()->assertSee($mine->order_number)->assertDontSee($other->order_number);
        $this->get(route('portal.orders.show', $other))->assertNotFound();
        $this->post(route('portal.orders.accept', $other))->assertNotFound();
        $this->post(route('portal.orders.decline', $other), ['reason' => 'Not my order'])->assertNotFound();
        $this->assertSame('requested', $other->fresh()->status);
        $this->assertNull($other->fresh()->responded_at);
    }

    public function test_sm13_w2_review_and_accept_an_order_with_context_and_no_duplicate_effect(): void
    {
        $supplier = $this->supplier();
        $order = $this->order($supplier, ['notes' => 'Please deliver to the café'], $this->linkedProduct($supplier));
        foreach (range(1, 16) as $number) {
            $this->order($supplier);
        }
        $this->actingAs($supplier->account);
        $list = ['status' => 'requested', 'page' => 2];
        $detail = route('portal.orders.show', ['order' => $order] + $list);
        $accept = route('portal.orders.accept', ['order' => $order] + $list);
        $this->get(route('portal.orders.index', $list))->assertOk()->assertSee($detail);
        $this->get($detail)->assertOk()
            ->assertSee($order->items()->firstOrFail()->product->name)
            ->assertSee('RM 15.00')->assertSee($accept)->assertSee(route('portal.orders.index', $list));
        $this->post($accept, ['supplier_note' => 'Delivery confirmed'])->assertRedirect($detail);
        $accepted = $order->fresh();
        $this->assertSame('ordered', $accepted->status);
        $this->assertSame('Delivery confirmed', $accepted->supplier_note);
        $this->assertNotNull($accepted->responded_at);
        $this->get($detail)->assertSee('You accepted this order')->assertDontSee('Accept order');

        $this->travel(1)->hours();
        $this->post($accept, ['supplier_note' => 'Replacement note'])
            ->assertRedirect($detail)->assertSessionHasErrors('order');
        $this->post(route('portal.orders.decline', $order), ['reason' => 'Changed decision'])->assertSessionHasErrors('order');
        $this->assertSame($accepted->getAttributes(), $order->fresh()->getAttributes());
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_sm14_w3_review_and_decline_with_a_valid_reason_and_preserve_the_first_response(): void
    {
        $supplier = $this->supplier();
        $order = $this->order($supplier, product: $this->linkedProduct($supplier));
        $account = $supplier->account;
        $this->actingAs($account);
        $context = ['status' => 'requested'];
        $detail = route('portal.orders.show', ['order' => $order] + $context);
        $decline = route('portal.orders.decline', ['order' => $order] + $context);
        $this->get(route('portal.orders.index', $context))->assertSee($detail);
        $this->get($detail)->assertSee($decline)->assertSee('Decline order');
        foreach ([[], ['reason' => '   '], ['reason' => 'No'], ['reason' => str_repeat('a', 1001)]] as $invalid) {
            $this->post($decline, $invalid)->assertSessionHasErrors('reason');
        }
        $this->assertSame('requested', $order->fresh()->status);
        $reason = 'Out of stock until the next shipment';
        $this->post($decline, ['reason' => $reason])->assertRedirect($detail);
        $this->get($detail)->assertSee($reason)->assertDontSee('Decline order');
        $declined = $order->fresh();
        $this->assertSame('cancelled', $declined->status);
        $this->assertSame($reason, $declined->cancel_reason);
        $this->assertSame($account->id, $declined->cancelled_by);
        $this->assertNotNull($declined->responded_at);

        $this->travel(1)->hours();
        $this->post($decline, ['reason' => 'Different reason'])
            ->assertRedirect($detail)->assertSessionHasErrors('order');
        $this->post(route('portal.orders.accept', $order))->assertSessionHasErrors('order');
        $this->assertSame($declined->getAttributes(), $order->fresh()->getAttributes());
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_sm15_acceptance_uses_the_malaysia_date_and_keeps_an_omitted_delivery_date(): void
    {
        $supplier = $this->supplier();
        $this->actingAs($supplier->account);
        $order = $this->order($supplier, ['expected_delivery_date' => '2026-12-10']);
        $this->travelTo(now('UTC')->setDate(2026, 12, 10)->setTime(15, 59, 59));
        $show = route('portal.orders.show', $order);
        $this->get($show)->assertViewHas('minimumDeliveryDate', '2026-12-10')
            ->assertViewHas('deliveryDate', '2026-12-10');

        $this->travel(1)->seconds();
        $this->get($show)->assertSee('10 Dec 2026')->assertSee('min="2026-12-11"', false)
            ->assertViewHas('minimumDeliveryDate', '2026-12-11')
            ->assertViewHas('deliveryDate', fn ($date) => $date === null);
        $this->post(route('portal.orders.accept', $order), ['expected_delivery_date' => '2026-12-10'])
            ->assertSessionHasErrors('expected_delivery_date');
        $this->assertSame('requested', $order->fresh()->status);
        $this->post(route('portal.orders.accept', $order))->assertSessionHasNoErrors();
        $this->assertSame('2026-12-10', $order->fresh()->expected_delivery_date->toDateString());
        $replacement = $this->order($supplier);
        $this->post(route('portal.orders.accept', $replacement), ['expected_delivery_date' => '2026-12-11'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-11', $replacement->fresh()->expected_delivery_date->toDateString());
    }

    public function test_sm16_a_database_email_collision_rolls_back_registration(): void
    {
        $manager = $this->signInManager();
        Event::listen('eloquent.creating: '.User::class, function (User $account) use ($manager) {
            $account->email = $manager->email;
        });

        $this->post(route('suppliers.store'), $this->registration())
            ->assertSessionHasErrors(['email' => 'The email has already been taken.']);
        $this->assertDatabaseCount('suppliers', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_sm17_a_failed_login_write_rolls_back_an_existing_supplier_update(): void
    {
        $manager = $this->signInManager();
        $supplier = $this->supplier(['phone' => '0011111111']);
        $account = $supplier->account;
        $originalEmail = $account->email;
        Event::listen('eloquent.updating: '.User::class, function (User $account) use ($manager) {
            $account->email = $manager->email;
        });

        $this->put(route('suppliers.update', $supplier), [
            'name' => $supplier->name, 'email' => 'new@example.test', 'phone' => '0099999999', 'status' => 'inactive',
        ])->assertSessionHasErrors('email');
        $this->assertSame('0011111111', $supplier->fresh()->phone);
        $this->assertSame('active', $supplier->fresh()->status);
        $this->assertSame($originalEmail, $account->fresh()->email);
    }

    public function test_sm18_a_failed_supplier_delete_rolls_back_login_deletion(): void
    {
        $this->signInManager();
        $supplier = $this->supplier();
        $account = $supplier->account;
        $this->withoutExceptionHandling();
        Event::listen('eloquent.deleting: '.Supplier::class, function () {
            throw new RuntimeException('Simulated supplier delete failure');
        });

        try {
            $this->delete(route('suppliers.destroy', $supplier));
            $this->fail('The injected supplier delete failure was not raised.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated supplier delete failure', $exception->getMessage());
        }
        $this->assertModelExists($supplier);
        $this->assertModelExists($account);
    }

    #[DataProvider('portalDecisions')]
    public function test_sm19_order_responses_recheck_ownership_after_a_stale_route_binding(string $decision, array $payload): void
    {
        $supplier = $this->supplier();
        $newSupplier = $this->supplier();
        $order = $this->order($supplier);
        $this->actingAs($supplier->account);
        // Return the bound snapshot even though the persisted assignment has changed.
        $this->app['router']->bind('order', function (string $id) use ($newSupplier) {
            $boundOrder = SupplierOrder::findOrFail($id);
            SupplierOrder::whereKey($id)->update(['supplier_id' => $newSupplier->id]);

            return $boundOrder;
        });

        $this->post(route('portal.orders.'.$decision, $order), $payload)->assertNotFound();
        $order->refresh();
        $this->assertSame($newSupplier->id, $order->supplier_id);
        $this->assertSame('requested', $order->status);
        $this->assertNull($order->responded_at);
    }

    public static function portalDecisions(): array
    {
        return [
            'acceptance' => ['accept', []],
            'decline' => ['decline', ['reason' => 'Cannot deliver']],
        ];
    }

    public function test_sm20_navigation_validates_context_and_discards_unrelated_query_parameters(): void
    {
        $this->signInManager();
        $supplier = $this->supplier();
        $this->getJson(route('suppliers.index', ['q' => ['coffee'], 'page' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['q', 'page']);
        $this->getJson(route('suppliers.edit', ['supplier' => $supplier, 'suppliers_page' => -1, 'page' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors(['suppliers_page', 'page']);
        $this->get(route('suppliers.show', ['supplier' => $supplier, 'q' => '0', 'ignored' => 'marker']))
            ->assertOk()->assertSee(route('suppliers.index', ['q' => '0']))->assertDontSee('ignored=marker');

        $this->actingAs($supplier->account);
        $order = $this->order($supplier);
        $this->getJson(route('portal.orders.show', ['order' => $order, 'status' => 'unknown', 'page' => -1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'page']);
    }

    public function test_sm21_a_manager_can_create_a_login_for_an_existing_supplier(): void
    {
        $this->signInManager();
        $supplier = Supplier::create(['name' => 'Existing supplier', 'status' => 'active']);
        $data = ['name' => $supplier->name, 'email' => 'legacy@example.test', 'status' => 'active'];
        $this->get(route('suppliers.show', $supplier))->assertSee('Create login');
        $this->put(route('suppliers.update', $supplier), $data)->assertSessionHasErrors('password');
        $this->put(route('suppliers.update', $supplier), $data + [
            'password' => 'supplier-password', 'password_confirmation' => 'supplier-password',
        ])->assertSessionHasNoErrors()->assertRedirect(route('suppliers.show', $supplier));

        $account = $supplier->account()->sole();
        $this->assertSame('supplier', $account->role);
        $this->assertSame($data['email'], $account->email);
        $this->assertTrue(Hash::check('supplier-password', $account->password));
        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_sm22_existing_supplier_profile_page_links_open_order_history(): void
    {
        $this->signInManager();
        $supplier = $this->supplier();
        $olderOrder = $this->order($supplier);
        foreach (range(1, 9) as $number) {
            $this->order($supplier);
        }
        $newestOrder = $this->order($supplier);
        $profile = route('suppliers.show', $supplier);

        $this->get($profile)->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->currentPage() === 1)
            ->assertSee($newestOrder->order_number)->assertDontSee($olderOrder->order_number)
            ->assertSee($profile.'?page=2');

        $this->get($profile.'?page=2')->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->currentPage() === 2)
            ->assertSee($olderOrder->order_number)->assertDontSee($newestOrder->order_number)
            ->assertSee(route('suppliers.index'));
    }

    public function test_sm23_supplier_registration_and_edits_store_the_same_canonical_login_email(): void
    {
        $this->signInManager();
        $this->post(route('suppliers.store'), $this->registration([
            'email' => '  Mixed.Case@Example.TEST  ',
        ]))->assertSessionHasNoErrors();

        $supplier = Supplier::sole();
        $account = $supplier->account()->sole();
        $this->assertSame('mixed.case@example.test', $supplier->email);
        $this->assertSame($supplier->email, $account->email);

        $this->post(route('suppliers.store'), $this->registration([
            'email' => '  MIXED.CASE@example.test  ',
        ]))->assertSessionHasErrors('email');
        $this->assertDatabaseCount('suppliers', 1);

        $this->put(route('suppliers.update', $supplier), [
            'name' => $supplier->name,
            'status' => $supplier->status,
            'email' => '  New.Orders@Example.TEST  ',
        ])->assertSessionHasNoErrors();

        $this->assertSame('new.orders@example.test', $supplier->fresh()->email);
        $this->assertSame('new.orders@example.test', $account->fresh()->email);
        $this->assertSame($account->id, $supplier->account()->sole()->id);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_sm24_decline_confirmation_and_validation_keep_the_order_context(): void
    {
        $supplier = $this->supplier();
        $order = $this->order($supplier);
        $this->actingAs($supplier->account);
        $context = ['status' => 'requested', 'page' => 2];
        $list = route('portal.orders.index', $context);
        $detail = route('portal.orders.show', ['order' => $order] + $context);
        $decline = route('portal.orders.decline', ['order' => $order] + $context);

        $this->get($detail)->assertOk()
            ->assertSee('data-confirm="Accept this order for RM ', false)
            ->assertSee('data-confirm="Decline this order? The cafe will see your reason."', false);

        $this->from($list)->post($decline, ['reason' => 'No'])
            ->assertRedirect($detail)->assertSessionHasErrors('reason')->assertSessionHasInput('reason', 'No');
        $this->assertSame('requested', $order->fresh()->status);
        $this->get($detail)->assertOk()->assertSee($list)
            ->assertSee(__('validation.min.string', ['attribute' => 'reason', 'min' => 3]))
            ->assertSee('>No</textarea>', false);

        $reason = 'No inventory available';
        $this->post($decline, ['reason' => $reason])->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($reason, $order->fresh()->cancel_reason);
    }

    public function test_sm25_acceptance_validation_restores_form_values_and_rejects_invalid_shapes(): void
    {
        $supplier = $this->supplier();
        $order = $this->order($supplier);
        $this->actingAs($supplier->account);
        $context = ['status' => 'requested', 'page' => 2];
        $detail = route('portal.orders.show', ['order' => $order] + $context);
        $accept = route('portal.orders.accept', ['order' => $order] + $context);
        $date = now('Asia/Kuala_Lumpur')->subDay()->toDateString();
        $note = 'Available next week';

        $this->from(route('portal.orders.index', $context))->post($accept, [
            'expected_delivery_date' => $date,
            'supplier_note' => $note,
        ])->assertRedirect($detail)->assertSessionHasErrors('expected_delivery_date')
            ->assertSessionHasInput('expected_delivery_date', $date)->assertSessionHasInput('supplier_note', $note);
        $this->get($detail)->assertOk()->assertSee('value="'.$date.'"', false)->assertSee($note);

        $malformed = ['expected_delivery_date' => [$date], 'supplier_note' => [$note], 'reason' => [$note]];
        $this->postJson($accept, $malformed)->assertUnprocessable()
            ->assertJsonValidationErrors(['expected_delivery_date', 'supplier_note']);
        $this->post($accept, $malformed)->assertRedirect($detail)
            ->assertSessionHasErrors(['expected_delivery_date', 'supplier_note']);
        $this->get($detail)->assertOk()->assertSee('Please check the following:');
        $this->assertSame('requested', $order->fresh()->status);
    }

    private function signInManager(): User
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $this->actingAs($manager);

        return $manager;
    }

    private function registration(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Test Roastery',
            'contact_person' => 'Order Contact',
            'email' => 'orders@example.test',
            'password' => 'supplier-password',
            'password_confirmation' => 'supplier-password',
            'status' => 'active',
        ], $overrides);
    }

    private function supplier(array $overrides = []): Supplier
    {
        $supplier = Supplier::create(array_replace([
            'name' => 'Test supplier',
            'email' => Str::uuid().'@example.test',
            'status' => 'active',
        ], $overrides));
        User::factory()->create([
            'role' => 'supplier', 'supplier_id' => $supplier->id,
            'email' => $supplier->email, 'password' => 'supplier-password',
        ]);

        return $supplier;
    }

    private function linkedProduct(Supplier $supplier): Product
    {
        $product = Product::create([
            'name' => 'House Blend', 'sku' => 'BLEND-'.Str::random(8),
            'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '7.50', 'status' => 'active',
        ]);
        $supplier->products()->attach($product, ['minimum_order_quantity' => 2, 'lead_time_days' => 3]);

        return $product;
    }

    private function order(Supplier $supplier, array $overrides = [], ?Product $product = null): SupplierOrder
    {
        $order = $supplier->orders()->create(array_replace([
            'order_number' => 'PO-'.Str::random(12),
            'order_date' => '2026-12-01',
            'status' => 'requested',
        ], $overrides));
        if ($product !== null) {
            $order->items()->create(['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => '7.50']);
        }

        return $order;
    }
}
