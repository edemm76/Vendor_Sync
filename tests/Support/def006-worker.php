<?php

// Test-only worker for DEF-006 concurrency tests. No HTTP route exposes this script.
// It runs one real web request (create order, reassign order or update supplier)
// through the application's HTTP kernel on its own database connection.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (!$app->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
    || DB::selectOne('SELECT DATABASE() AS db')->db !== 'vendorsync_testing') {
    fwrite(STDERR, "DEF-006 worker requires vendorsync_testing.\n");
    exit(1);
}

try {
    [$script, $mode, $userId, $payload] = $argv;
    DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
    echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
    flush();

    $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    [$method, $uri] = match ($mode) {
        'create' => ['POST', '/supplier-orders'],
        'reassign' => ['PUT', '/supplier-orders/'.$data['_order_id']],
        'deactivate' => ['PUT', '/suppliers/'.$data['_supplier_id']],
    };
    unset($data['_order_id'], $data['_supplier_id']);

    $app['auth']->guard()->setUser(User::findOrFail((int) $userId));
    $response = $kernel->handle(Request::create($uri, $method, $data));
    $errors = $app['session.store']->get('errors');
    $keys = $errors ? implode(',', $errors->getBag('default')->keys()) : '';
    echo 'STATUS:'.$response->getStatusCode().PHP_EOL;
    echo 'ERRORS:'.$keys.PHP_EOL;
    echo ($keys === '' ? 'SUCCESS' : 'REJECTED').PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
}
