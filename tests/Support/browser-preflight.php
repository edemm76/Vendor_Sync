<?php

// Test-only preflight for the browser tests. Boots the application with exactly the
// environment the browser test server will receive and prints the database it connects to.
// The browser test refuses to start the server unless this prints vendorsync_testing.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo 'ENV:'.$app->environment().PHP_EOL;
echo 'DATABASE:'.Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db.PHP_EOL;
echo 'SESSION:'.config('session.driver').PHP_EOL;
