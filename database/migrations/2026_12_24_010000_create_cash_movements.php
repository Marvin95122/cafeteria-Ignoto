<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key')->unique();
            $table->enum('type', ['ingreso', 'egreso', 'traspaso']);
            $table->enum('method', ['efectivo', 'tarjeta']);
            $table->bigInteger('amount_cents');
            $table->string('concept', 120);
            $table->string('reason');
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('cash_movements')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['cash_register_id', 'id']);
            $table->index('user_id');
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement("CREATE TRIGGER cash_movement_amount BEFORE INSERT ON cash_movements
                WHEN typeof(NEW.amount_cents) <> 'integer' OR NEW.amount_cents NOT BETWEEN 1 AND 9999999999
                BEGIN SELECT RAISE(ABORT, 'Importe inválido'); END");
        } else {
            DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movement_amount CHECK (amount_cents BETWEEN 1 AND 9999999999)');
        }
    }

    public function down(): void
    {
        if (DB::table('cash_movements')->exists()) {
            throw new RuntimeException('El turno contiene movimientos auditados. Conserva la tabla y su historial.');
        }

        Schema::drop('cash_movements');
    }
};
