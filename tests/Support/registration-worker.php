<?php

// Test-only worker for RegistrationConcurrencyTest. No HTTP route exposes this script.
// It sends one real POST /register through the application's HTTP kernel on its own
// database connection, using the registration settings from its environment.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (!$app->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
    || DB::selectOne('SELECT DATABASE() AS db')->db !== 'vendorsync_testing') {
    fwrite(STDERR, "Registration worker requires vendorsync_testing.\n");
    exit(1);
}

try {
    [$script, $email] = $argv;
    echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
    flush();

    $response = $kernel->handle(Request::create('/register', 'POST', [
        'name' => 'Worker '.$email, 'email' => $email,
        'password' => 'strong-password', 'password_confirmation' => 'strong-password',
    ]));
    $errors = $app['session.store']->get('errors');
    $keys = $errors ? implode(',', $errors->getBag('default')->keys()) : '';
    echo 'STATUS:'.$response->getStatusCode().PHP_EOL;
    echo 'ERRORS:'.$keys.PHP_EOL;
    echo ($keys === '' && $response->getStatusCode() === 302 ? 'SUCCESS' : 'REJECTED').PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
}
