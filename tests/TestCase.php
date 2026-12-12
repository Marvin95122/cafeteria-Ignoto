<?php

namespace Tests;

use Brick\Math\BigDecimal;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'mail.default' => 'array',
        ]);

        // Las pruebas de migraciones históricas y concurrencia crean su propia SQLite.
        if (getenv('IGNOTO_TEST_PGSQL') === 'ignoto_test' && in_array(
            \Illuminate\Foundation\Testing\RefreshDatabase::class, class_uses_recursive($this), true
        )) {
            $app['config']->set([
                'database.default' => 'pgsql',
                'database.connections.pgsql.url' => null,
                'database.connections.pgsql.host' => '127.0.0.1',
                'database.connections.pgsql.database' => 'ignoto_test',
            ]);
        }

        return $app;
    }

    // PDO PostgreSQL devuelve NUMERIC como texto. Se comparan decimales exactos sin redondear.
    protected function assertDecimalSame(int|float $expected, mixed $actual): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->assertSame((string) $expected, (string) BigDecimal::of((string) $actual)->stripTrailingZeros());

            return;
        }

        $this->assertSame($expected, $actual);
    }

    protected function failWrite(string $name, string $event, string $table, string $message, string $condition = ''): void
    {
        $when = $condition === '' ? '' : "WHEN ($condition)";
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared("CREATE FUNCTION pg_temp.$name() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN RAISE EXCEPTION '$message'; END; $$;
                CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW $when EXECUTE FUNCTION pg_temp.$name()");

            return;
        }

        DB::unprepared("CREATE TEMP TRIGGER $name BEFORE $event ON $table $when BEGIN SELECT RAISE(ABORT, '$message'); END");
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
