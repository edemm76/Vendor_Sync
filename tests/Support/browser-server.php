<?php

// Test-only router for the PHP built-in web server used by the browser tests
// (tests/Feature/PortalConfirmationBrowserTest.php). Start it from the project root with:
//   php -S 127.0.0.1:<port> -t public tests/Support/browser-server.php
// `php artisan serve` is not used because it drops environment variables such as
// DB_DATABASE, which would let the application fall back to the development database.
// Every request is refused unless the process was started for vendorsync_testing.
if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'vendorsync_testing'
    || getenv('VENDORSYNC_BROWSER_TEST') !== '1') {
    http_response_code(503);
    echo 'The browser test server only runs against vendorsync_testing.';

    return true;
}

$public = dirname(__DIR__, 2).'/public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
if ($uri !== '/' && is_file($public.$uri)) {
    return false; // static asset (CSS, JS, images)
}

// Server-side request log: lets the test count the requests the application actually received.
file_put_contents('php://stdout', 'REQUEST '.$_SERVER['REQUEST_METHOD'].' '.$_SERVER['REQUEST_URI'].PHP_EOL);

require $public.'/index.php';
