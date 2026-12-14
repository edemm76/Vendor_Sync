<?php

// Test-only worker. No HTTP route exposes this script.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Stock;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;

if (!$app->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
    || DB::selectOne('SELECT DATABASE() AS db')->db !== 'vendorsync_testing') {
    fwrite(STDERR, "Concurrency worker requires vendorsync_testing.\n");
    exit(1);
}

try {
    DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
    $stock = Stock::findOrFail((int) $argv[1]);
    echo 'CONNECTION:'.DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
    flush();
    app(InventoryService::class)->stockOut($stock, (int) $argv[2], 'TC10 concurrent withdrawal', (int) $argv[3]);
    echo "SUCCESS\n";
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage().PHP_EOL);
    exit(1);
}
