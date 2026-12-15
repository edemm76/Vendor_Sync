<?php

namespace Tests\Feature;

use App\Models\{Product, StockMovement, Supplier, SupplierOrder, SupplierOrderItem, User};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{DB, Hash};
use Symfony\Component\Process\{ExecutableFinder, Process};
use Tests\TestCase;

// Tactic 11 (FS-03B, FA-TC04/FA-TC05): explicit action confirmation, verified in a real browser.
// A headless Chrome/Edge (driven by playwright-core, tests/Browser/portal-confirmation.mjs) signs in
// as a supplier through the PHP built-in server and clicks the real Accept/Decline buttons.
// Evidence is taken from three independent places:
//   1. the browser: dialog shown, Cancel/Escape closes it and the page sends no request;
//   2. the server's own request log: which requests the application actually received;
//   3. the database: cancelled actions change nothing, confirmed actions are stored once.
// The server is only started after a preflight proves it connects to vendorsync_testing.
class PortalConfirmationBrowserTest extends TestCase
{
    use DatabaseMigrations; // the browser's server process must see committed fixtures

    private const PASSWORD = 'browser-test-password';

    public function test_t11_cancel_sends_nothing_and_confirm_submits_exactly_once_in_a_real_browser(): void
    {
        [$node, $browser] = $this->tooling();

        $supplier = Supplier::create(['name' => 'Browser Supplier', 'email' => 'browser@t11.test', 'status' => 'active']);
        $account = User::factory()->create(['role' => 'supplier', 'supplier_id' => $supplier->id,
            'email' => $supplier->email, 'password' => Hash::make(self::PASSWORD)]);
        $product = Product::create(['name' => 'T11 House Blend', 'sku' => 'T11-BLEND', 'category' => 'Coffee Beans & Tea', 'unit' => 'kg', 'unit_price' => '7.50', 'status' => 'active']);
        $supplier->products()->attach($product, ['unit_cost' => '7.50', 'minimum_order_quantity' => 1, 'lead_time_days' => 2]);
        $orders = [];
        foreach (['accept-cancel', 'decline-cancel', 'accept-confirm', 'decline-confirm'] as $name) {
            $order = $supplier->orders()->create(['order_number' => 'PO-T11-'.strtoupper($name), 'order_date' => '2026-12-01', 'status' => 'requested']);
            $order->items()->create(['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => '7.50']);
            $orders[$name] = $order->fresh();
        }
        $before = array_map(fn (SupplierOrder $order) => $order->getAttributes(), $orders);
        $counts = [SupplierOrder::count(), SupplierOrderItem::count(), StockMovement::count()];

        $env = $this->serverEnvironment();
        $this->assertServerUsesTestingDatabase($env);
        $port = $this->freePort();
        $baseUrl = "http://127.0.0.1:$port";
        $server = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', public_path(), base_path('tests/Support/browser-server.php')], base_path(), $env);
        $server->setTimeout(180);
        $server->start();

        try {
            $this->waitForServer($baseUrl, $server);
            $scenario = fn (string $name, string $decision, string $text, array $cancelWith, bool $confirm) => [
                'name' => $name, 'decision' => $decision, 'text' => $text, 'cancelWith' => $cancelWith, 'confirm' => $confirm,
                'url' => "$baseUrl/portal/orders/{$orders[$name]->id}?status=requested",
                'actionPath' => "/portal/orders/{$orders[$name]->id}/$decision",
            ];
            $config = ['baseUrl' => $baseUrl, 'browserPath' => $browser, 'email' => $account->email, 'password' => self::PASSWORD, 'scenarios' => [
                $scenario('accept-cancel', 'accept', 'Note typed before cancelling', ['button'], false),              // Scenario A
                $scenario('decline-cancel', 'decline', 'Reason typed before cancelling', ['button', 'escape'], false), // Scenario B
                $scenario('accept-confirm', 'accept', 'Delivering on Thursday', ['button'], true),                   // cancel, then confirm
                $scenario('decline-confirm', 'decline', 'Out of stock until January', [], true),
            ]];
            $driver = new Process([$node, base_path('tests/Browser/portal-confirmation.mjs'), json_encode($config)], base_path());
            $driver->setTimeout(120);
            $driver->run();
            $this->assertSame(0, $driver->getExitCode(), 'Browser driver failed: '.$driver->getErrorOutput().$driver->getOutput());
            $report = json_decode($driver->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            $server->stop(3);
        }
        $received = $this->receivedRequests($server->getOutput());

        $this->assertSame('/portal/orders', $report['login'], 'The supplier must sign in through the login form.');
        $this->assertTrue(DB::table('sessions')->where('user_id', $account->id)->exists(),
            'The browser session must be stored in vendorsync_testing, proving the server used the test database.');

        $messages = ['accept' => 'Accept this order for RM 15.00?', 'decline' => 'Decline this order? The cafe will see your reason.'];
        foreach ($config['scenarios'] as $s) {
            $result = $report['scenarios'][$s['name']];
            // Check what was observed before any driver error, so a failure names the real cause.
            foreach ($result['attempts'] as $attempt) {
                $this->assertSame([], $attempt['requests'], "{$s['name']} / cancel with {$attempt['how']}: cancelling must send no HTTP request.");
            }
            $this->assertArrayNotHasKey('error', $result, "{$s['name']}: browser step failed: ".($result['error'] ?? ''));
            $this->assertCount(count($s['cancelWith']), $result['attempts']);

            // Cancel (button or Escape): the dialog appeared, closed, and nothing was sent.
            foreach ($result['attempts'] as $attempt) {
                $label = "{$s['name']} / cancel with {$attempt['how']}";
                $this->assertTrue($attempt['open'] && $attempt['modal'], "$label: the confirmation dialog must open as a modal.");
                $this->assertSame($messages[$s['decision']], $attempt['message'], "$label: dialog message");
                $this->assertFalse($attempt['openAfter'], "$label: the dialog must close.");
                $this->assertSame([], $attempt['requests'], "$label: cancelling must send no HTTP request.");
                $this->assertSame($result['startUrl'], $attempt['url'], "$label: the supplier must stay on the order page.");
                $this->assertSame($s['text'], $attempt['fieldValue'], "$label: typed input must be kept.");
                $this->assertTrue($attempt['actionStillAvailable'], "$label: the action must remain available.");
            }

            $actionRequests = array_values(array_filter($received, fn ($r) => str_starts_with($r['path'], $s['actionPath'])));
            if (!$s['confirm']) {
                $this->assertArrayNotHasKey('confirmed', $result);
                $this->assertSame([], $actionRequests, "{$s['name']}: the server must receive no response request.");
                $this->assertSame($before[$s['name']], $orders[$s['name']]->fresh()->getAttributes(), "{$s['name']}: the order must be unchanged.");
                continue;
            }

            // Confirm: exactly one submission of the intended action, seen by browser and server.
            $confirmed = $result['confirmed'];
            $this->assertSame($messages[$s['decision']], $confirmed['message']);
            $this->assertSame(1, $confirmed['posts'], "{$s['name']}: the browser must send the action exactly once.");
            $this->assertSame([['method' => 'POST', 'path' => $s['actionPath'].'?status=requested']], $actionRequests,
                "{$s['name']}: the server must receive exactly one POST for the intended action.");
            $this->assertSame($s['url'], $confirmed['url'], "{$s['name']}: the supplier must return to the order page with its context.");
            $order = $orders[$s['name']]->fresh();
            $this->assertNotNull($order->responded_at);
            if ($s['decision'] === 'accept') {
                $this->assertStringContainsString('Order accepted.', $confirmed['body']);
                $this->assertStringContainsString('You accepted this order', $confirmed['body']);
                $this->assertSame('ordered', $order->status);
                $this->assertSame($s['text'], $order->supplier_note);
                $this->assertNull($order->cancel_reason);
            } else {
                $this->assertStringContainsString('Order declined.', $confirmed['body']);
                $this->assertSame('cancelled', $order->status);
                $this->assertSame($s['text'], $order->cancel_reason);
                $this->assertSame($account->id, $order->cancelled_by);
            }
        }

        // No other request ever reached a response action, and no rows were added or removed.
        $this->assertCount(2, array_filter($received, fn ($r) => $r['method'] === 'POST' && preg_match('#^/portal/orders/\d+/(accept|decline)#', $r['path'])));
        $this->assertSame($counts, [SupplierOrder::count(), SupplierOrderItem::count(), StockMovement::count()]);
    }

    /** @return array{0: string, 1: string} node binary and browser executable */
    private function tooling(): array
    {
        $node = (new ExecutableFinder)->find('node');
        $candidates = array_filter([getenv('VENDORSYNC_BROWSER_PATH') ?: null,
            'C:\Program Files\Google\Chrome\Application\chrome.exe',
            'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
            '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser',
            '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome']);
        $browser = collect($candidates)->first(fn ($path) => is_file($path));
        if (!$node || !is_dir(base_path('node_modules/playwright-core')) || !$browser) {
            $this->markTestSkipped('Browser test needs Node.js, `npm install` (playwright-core) and Chrome/Edge (or VENDORSYNC_BROWSER_PATH).');
        }

        return [$node, $browser];
    }

    private function serverEnvironment(): array
    {
        $c = config('database.connections.mysql');

        return ['APP_ENV' => 'testing', 'VENDORSYNC_BROWSER_TEST' => '1',
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'vendorsync_testing', 'DB_URL' => '',
            'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'],
            'SESSION_DRIVER' => 'database', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array'];
    }

    private function assertServerUsesTestingDatabase(array $env): void
    {
        $preflight = new Process([PHP_BINARY, base_path('tests/Support/browser-preflight.php')], base_path(), $env);
        $preflight->mustRun();
        $output = $preflight->getOutput();
        $this->assertStringContainsString('ENV:testing', $output);
        $this->assertStringContainsString('DATABASE:vendorsync_testing'.PHP_EOL, $output, 'Refusing to start the browser server: '.$output);
        $this->assertStringContainsString('SESSION:database', $output);
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private function waitForServer(string $baseUrl, Process $server): void
    {
        $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 2]]);
        $deadline = microtime(true) + 15;
        do {
            $body = @file_get_contents("$baseUrl/login", false, $context);
            if ($body !== false && str_contains($body, 'Sign in')) {
                return;
            }
            usleep(200000);
        } while (microtime(true) < $deadline && $server->isRunning());
        $this->fail('The browser test server did not start: '.$server->getErrorOutput().$server->getOutput());
    }

    /** @return list<array{method: string, path: string}> requests logged by tests/Support/browser-server.php */
    private function receivedRequests(string $log): array
    {
        preg_match_all('/^REQUEST (\S+) (\S+)\r?$/m', $log, $matches, PREG_SET_ORDER);

        return array_map(fn ($m) => ['method' => $m[1], 'path' => $m[2]], $matches);
    }
}
