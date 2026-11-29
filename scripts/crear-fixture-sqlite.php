<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__);

require $root.'/vendor/autoload.php';

$directory = $root.'/storage/app/testing/ignoto-'.bin2hex(random_bytes(8));

if (! mkdir($directory, 0700, true)) {
    throw new RuntimeException('No se pudo crear un directorio de pruebas nuevo.');
}

$fixture = $directory.'/ignoto-pruebas.sqlite';
$backup = $directory.'/ignoto-pruebas-respaldo.sqlite';
$handle = fopen($fixture, 'x');

if ($handle === false) {
    throw new RuntimeException('No se pudo crear el archivo SQLite de pruebas.');
}

fclose($handle);

$env = [
    'APP_ENV' => 'testing',
    'APP_URL' => 'http://localhost',
    'APP_CONFIG_CACHE' => $directory.'/config.php',
];

foreach ($env as $name => $value) {
    $_ENV[$name] = $_SERVER[$name] = $value;
}

$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($directory);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$app['config']->set([
    'app.debug' => false,
    'database.default' => 'ignoto_fixture',
    'database.connections.ignoto_fixture' => [
        'driver' => 'sqlite',
        'database' => $fixture,
        'prefix' => '',
        'foreign_key_constraints' => true,
    ],
    'mail.default' => 'array',
    'session.driver' => 'array',
    'cache.default' => 'array',
    'queue.default' => 'sync',
]);

$status = $kernel->call('migrate', ['--database' => 'ignoto_fixture', '--force' => true, '--no-ansi' => true]);

if ($status !== 0) {
    throw new RuntimeException($kernel->output());
}

$connection = $app['db']->connection('ignoto_fixture');
$created = ['created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00'];

$connection->transaction(function () use ($connection, $created) {
    $category = $connection->table('categories')->insertGetId(['name' => 'Bebidas de prueba', 'active' => true] + $created);
    $ingredient = $connection->table('ingredients')->insertGetId([
        'name' => 'Café de prueba',
        'unit' => 'g',
        'current_quantity' => 240,
        'active' => true,
    ] + $created);
    $product = $connection->table('products')->insertGetId([
        'name' => 'Espresso de prueba',
        'category_id' => $category,
        'price' => 35,
        'stock' => 12,
        'use_dynamic_stock' => true,
        'active' => true,
    ] + $created);
    $connection->table('ingredient_product')->insert([
        'ingredient_id' => $ingredient,
        'product_id' => $product,
        'quantity' => 20,
    ] + $created);
});

$connection->getPdo()->prepare('VACUUM INTO ?')->execute([$backup]);

function inspectFixture(string $file): array
{
    $pdo = new PDO('sqlite:'.$file);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA query_only = ON');

    $tables = $pdo->query("SELECT name FROM sqlite_schema WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
        ->fetchAll(PDO::FETCH_COLUMN);

    return [
        'file' => basename($file),
        'sha256' => hash_file('sha256', $file),
        'quick_check' => $pdo->query('PRAGMA quick_check')->fetchAll(PDO::FETCH_COLUMN),
        'foreign_keys' => (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn(),
        'foreign_key_check' => $pdo->query('PRAGMA foreign_key_check')->fetchAll(PDO::FETCH_ASSOC),
        'migrations' => (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn(),
        'tables' => $tables,
    ];
}

$expectedTables = [
    'cache', 'cache_locks', 'cash_register_adjustments', 'cash_registers', 'categories',
    'customers', 'employees', 'expenses', 'extra_ingredient', 'extra_product', 'extras',
    'failed_jobs', 'ingredient_product', 'ingredients', 'inventory_movements', 'job_batches',
    'jobs', 'migrations', 'order_inventory_manifests', 'order_item_consumptions', 'order_items', 'order_state_changes', 'orders', 'password_reset_tokens', 'products',
    'order_refund_resolutions', 'order_refunds', 'sessions', 'settings', 'users', 'vip_point_movements',
];
$migrationCount = count(glob($root.'/database/migrations/*.php'));
$evidence = array_map(inspectFixture(...), [$fixture, $backup]);

foreach ($evidence as $result) {
    if ($result['quick_check'] !== ['ok'] || $result['foreign_key_check'] !== []
        || $result['foreign_keys'] !== 1 || $result['migrations'] !== $migrationCount
        || array_diff($expectedTables, $result['tables']) !== []) {
        throw new RuntimeException('No se pudo verificar la integridad de '.$result['file'].'.');
    }
}

file_put_contents($directory.'/integridad.json', json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL);
echo 'Fixture y respaldo verificados en '.$directory.PHP_EOL;
