<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ADD COLUMN cash_register_id BIGINT REFERENCES cash_registers(id) ON DELETE RESTRICT');
        DB::statement('CREATE INDEX orders_cash_register_id_index ON orders(cash_register_id)');
        DB::statement('ALTER TABLE cash_registers ADD COLUMN closing_snapshot TEXT');

        // Ambos extremos son inclusivos. Una fecha compatible con dos turnos
        // queda pendiente de revisión, incluida la coincidencia al mismo segundo.
        DB::update(<<<'SQL'
            UPDATE orders SET cash_register_id = (
                SELECT CASE WHEN COUNT(*) = 1 THEN MIN(cash_registers.id) END
                FROM cash_registers
                WHERE cash_registers.opened_at <= orders.created_at
                  AND (
                    (cash_registers.status = 'cerrada' AND orders.created_at <= cash_registers.closed_at)
                    OR (cash_registers.status = 'abierta' AND cash_registers.closed_at IS NULL AND orders.created_at <= ?)
                  )
            )
            SQL, [now()->utc()->toDateTimeString()]);

        DB::table('cash_registers')->where('status', 'cerrada')->chunkById(200, function ($registers) {
            foreach ($registers as $register) {
                DB::table('cash_registers')->where('id', $register->id)->update([
                    'closing_snapshot' => json_encode([
                        'source' => 'registro_previo',
                        'opening_amount' => $register->opening_amount,
                        'expected_amount' => $register->expected_amount,
                        'actual_amount' => $register->actual_amount,
                        'difference_amount' => $register->difference_amount,
                        'closed_at' => $register->closed_at,
                        'closed_by' => $register->closed_by,
                        'notes' => $register->notes,
                    ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                ]);
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE UNIQUE INDEX cash_registers_single_open ON cash_registers(status) WHERE status = 'abierta';
                CREATE OR REPLACE FUNCTION preserve_closing_snapshot() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'El cierre original se conserva';
                END;
                $$;
                CREATE TRIGGER cash_registers_preserve_snapshot
                BEFORE UPDATE OF closing_snapshot ON cash_registers FOR EACH ROW
                WHEN (OLD.closing_snapshot IS NOT NULL AND NEW.closing_snapshot IS DISTINCT FROM OLD.closing_snapshot)
                EXECUTE FUNCTION preserve_closing_snapshot();
                SQL);

            return;
        }

        // Impide aperturas nuevas duplicadas. Si una base antigua ya trae
        // varias abiertas, conserva cada una para su cierre administrativo.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER cash_registers_preserve_snapshot
            BEFORE UPDATE OF closing_snapshot ON cash_registers
            WHEN OLD.closing_snapshot IS NOT NULL AND NEW.closing_snapshot IS NOT OLD.closing_snapshot
            BEGIN SELECT RAISE(ABORT, 'El cierre original se conserva'); END;
            CREATE TRIGGER cash_registers_single_open_insert
            BEFORE INSERT ON cash_registers WHEN NEW.status = 'abierta'
                AND EXISTS (SELECT 1 FROM cash_registers WHERE status = 'abierta')
            BEGIN SELECT RAISE(ABORT, 'Ya existe una caja abierta'); END;
            CREATE TRIGGER cash_registers_single_open_update
            BEFORE UPDATE OF status ON cash_registers WHEN NEW.status = 'abierta' AND OLD.status <> 'abierta'
                AND EXISTS (SELECT 1 FROM cash_registers WHERE status = 'abierta' AND id <> NEW.id)
            BEGIN SELECT RAISE(ABORT, 'Ya existe una caja abierta'); END;
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER cash_registers_preserve_snapshot ON cash_registers');
            DB::statement('DROP FUNCTION preserve_closing_snapshot()');
            DB::statement('DROP INDEX cash_registers_single_open');
        } else {
            DB::statement('DROP TRIGGER cash_registers_preserve_snapshot');
            DB::statement('DROP TRIGGER cash_registers_single_open_update');
            DB::statement('DROP TRIGGER cash_registers_single_open_insert');
        }
        DB::statement('DROP INDEX orders_cash_register_id_index');
        DB::statement('ALTER TABLE orders DROP COLUMN cash_register_id');
        DB::statement('ALTER TABLE cash_registers DROP COLUMN closing_snapshot');
    }
};
