<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;

$directory = realpath($argv[1] ?? '');
$actor = (int) ($argv[2] ?? 0);
$rival = (int) ($argv[3] ?? 0);
$method = $argv[4] ?? 'POST';
$path = $argv[5] ?? '/pos';
$waitForWriter = ($argv[6] ?? '') === 'wait-for-writer';
$parent = realpath(sys_get_temp_dir());

if (
    PHP_SAPI !== 'cli'
    || $directory === false
    || dirname($directory) !== $parent
    || ! preg_match('/^ignoto-checkout-[0-9a-f]{16}$/D', basename($directory))
    || ! is_file($directory.'/fixture.sqlite')
    || is_link($directory.'/fixture.sqlite')
    || $actor < 1
) {
    throw new RuntimeException('Este proceso requiere el fixture desechable creado por PosConcurrencyTest.');
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

foreach (['APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => $directory.'/config.php'] as $key => $value) {
    $_SERVER[$key] = $_ENV[$key] = $value;
}

$app = require $root.'/bootstrap/app.php';
$app->useEnvironmentPath($directory);
$request = Request::create($path, $method, [], [], [], [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
], stream_get_contents(STDIN));

$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$app['config']->set([
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'app.debug' => false,
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => $directory.'/fixture.sqlite',
    'database.connections.sqlite.foreign_key_constraints' => true,
    'database.connections.sqlite.busy_timeout' => 100,
    'mail.default' => 'array',
    'session.driver' => 'array',
    'cache.default' => 'array',
    'queue.default' => 'sync',
]);

$trace = [];
$attempt = 0;
$mark = static function (string $phase) use (&$trace, &$attempt): void {
    $trace[] = ['phase' => $phase, 'attempt' => $attempt, 'ns' => hrtime(true)];
};

$waitFor = static function (string $file): void {
    $deadline = hrtime(true) + 4_000_000_000;
    while (! is_file($file)) {
        if (hrtime(true) >= $deadline) {
            throw new RuntimeException('La barrera de concurrencia no recibió '.basename($file));
        }

        usleep(5_000);
        clearstatcache(true, $file);
    }
};

$app['db']->connection()->beforeStartingTransaction(function () use ($directory, $actor, $rival, $waitForWriter, &$attempt, $waitFor, $mark) {
    ++$attempt;
    if ($attempt === 1 && $rival > 0) {
        touch($directory.'/ready-'.$actor);
        $waitFor($directory.'/start');
        if ($waitForWriter) {
            $waitFor($directory.'/holder');
        }
    }

    $mark('attempt');
    touch($directory.'/attempt-'.$actor.'-'.$attempt);
});

$app['events']->listen(TransactionBeginning::class, function () use ($directory, $rival, $waitFor, $mark, $actor) {
    $mark('began');
    $holder = $directory.'/holder';

    if ($rival > 0 && ! is_file($holder)) {
        file_put_contents($holder, (string) $actor);
        // Se mantiene el bloqueo de escritura hasta que la otra solicitud
        // haya agotado el primer intento y esté comenzando el segundo.
        $waitFor($directory.'/attempt-'.$rival.'-2');
    }
});
$app['events']->listen(TransactionCommitted::class, fn () => $mark('committed'));
$app['events']->listen(TransactionRolledBack::class, fn () => $mark('rolled_back'));

if (! $app['auth']->guard('web')->onceUsingId($actor)) {
    throw new RuntimeException('Usuario de la prueba no disponible.');
}

$response = $kernel->handle($request);
$kernel->terminate($request, $response);

echo json_encode([
    'actor' => $actor,
    'pid' => getmypid(),
    'status' => $response->getStatusCode(),
    'body' => $response->isRedirection() ? null
        : json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR),
    'trace' => $trace,
    'transaction_level' => $app['db']->connection()->transactionLevel(),
    'pdo_in_transaction' => $app['db']->connection()->getPdo()->inTransaction(),
], JSON_THROW_ON_ERROR).PHP_EOL;
