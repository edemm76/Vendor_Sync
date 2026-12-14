<?php

// Read-only metadata and content fingerprints. Credentials are never emitted.
require __DIR__.'/../../vendor/autoload.php';
$env = Dotenv\Dotenv::parse(file_get_contents(__DIR__.'/../../.env'));
$pdo = new PDO('mysql:host='.($env['DB_HOST'] ?? '127.0.0.1').';port='.($env['DB_PORT'] ?? 3306), $env['DB_USERNAME'], $env['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$result = ['captured_at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur')))->format(DateTimeInterface::ATOM), 'server' => $pdo->query('SELECT VERSION()')->fetchColumn(), 'php_cli' => PHP_VERSION];
foreach (['vendorsync', 'vendorsync_testing'] as $database) {
    foreach (['users', 'products', 'suppliers', 'stocks', 'stock_movements', 'supplier_orders', 'supplier_order_items', 'product_supplier'] as $table) {
        $rows = $pdo->query('SELECT * FROM '.$database.'.'.$table.' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $result[$database][$table] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows))];
    }
}
$result['distribution'] = $pdo->query('SELECT quantity, reorder_level, COUNT(*) AS records FROM vendorsync_testing.stocks GROUP BY quantity, reorder_level ORDER BY quantity')->fetchAll(PDO::FETCH_ASSOC);
$result['low_matches'] = (int) $pdo->query('SELECT COUNT(*) FROM vendorsync_testing.stocks WHERE quantity > 0 AND quantity <= reorder_level')->fetchColumn();
if ($result['vendorsync_testing']['products']['count'] !== 1000 || $result['vendorsync_testing']['stocks']['count'] !== 1000 || $result['low_matches'] !== 300) {
    throw new RuntimeException('Benchmark dataset does not match the required fixture. No changes made.');
}
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
