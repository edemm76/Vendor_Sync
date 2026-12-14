param(
    [switch]$Seed,
    [switch]$NoServe,
    [string]$Php = 'C:\xampp\php\php.exe'
)

$ErrorActionPreference = 'Stop'
$projectPath = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
Push-Location $projectPath
try {
    if (Test-Path 'bootstrap/cache/config.php') {
        throw 'Cached configuration exists. Use a separate uncached test checkout; this script will not clear shared application configuration.'
    }
    $env:APP_ENV = 'testing'
    $env:APP_URL = 'http://127.0.0.1:8011'
    $env:APP_DEBUG = 'false'
    $env:DB_CONNECTION = 'mysql'
    $env:DB_DATABASE = 'vendorsync_testing'
    $env:DB_URL = ''
    $env:SESSION_DRIVER = 'file'
    $env:SESSION_COOKIE = 'vendorsync_benchmark_session'
    $env:CACHE_STORE = 'array'
    $env:QUEUE_CONNECTION = 'sync'
    $env:MAIL_MAILER = 'array'
    @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = $app['db']->connection();
$database = $connection->selectOne('SELECT DATABASE() AS db')->db;
if (!$app->environment('testing') || $connection->getDriverName() !== 'mysql' || $database !== 'vendorsync_testing') {
    fwrite(STDERR, "Refusing non-testing database.\n"); exit(1);
}
echo "Verified benchmark database: $database\n";
'@ | & $Php
    if ($LASTEXITCODE -ne 0) { throw 'Benchmark database verification failed.' }
    if ($Seed) {
        & $Php artisan db:seed --class=StockPerformanceSeeder --no-interaction
        if ($LASTEXITCODE -ne 0) { throw 'Performance seeding failed; server not started.' }
    }
    if (-not $NoServe) {
        Write-Host 'Benchmark only: http://127.0.0.1:8011 . Stop with Ctrl+C. Do not run PHPUnit during benchmarks.'
        & $Php artisan serve --host=127.0.0.1 --port=8011 --no-reload
    }
} finally {
    Pop-Location
}
