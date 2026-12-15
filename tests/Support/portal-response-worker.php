<?php

// Test-only worker for the Tactic 8 concurrency tests (competing supplier responses).
// No HTTP route exposes this script. It sends one real supplier-portal request
// (accept or decline) through the application's HTTP kernel, as the given supplier
// login, on its own database connection.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (!$app->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
    || DB::selectOne('SELECT DATABASE() AS db')->db !== 'vendorsync_testing') {
    fwrite(STDERR, "Portal response worker requires vendorsync_testing.\n");
    exit(1);
}

try {
    [$script, $decision, $userId, $orderId, $payload] = $argv;
    if (!in_array($decision, ['accept', 'decline'], true)) {
        throw new InvalidArgumentException("Unknown decision [$decision].");
    }
    DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
    echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
    flush();

    $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    $app['auth']->guard()->setUser(User::findOrFail((int) $userId));
    $response = $kernel->handle(Request::create('/portal/orders/'.(int) $orderId.'/'.$decision, 'POST', $data));
    $errors = $app['session.store']->get('errors');
    $bag = $errors ? $errors->getBag('default') : null;
    $keys = $bag ? implode(',', $bag->keys()) : '';
    echo 'STATUS:'.$response->getStatusCode().PHP_EOL;
    echo 'ERRORS:'.$keys.PHP_EOL;
    echo 'MESSAGE:'.($bag ? $bag->first() : '').PHP_EOL;
    echo ($keys === '' && $response->getStatusCode() === 302 ? 'SUCCESS' : 'REJECTED').PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
}
