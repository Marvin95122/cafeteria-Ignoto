<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_movements DROP CONSTRAINT inventory_movements_type_check');

            return;
        }

        // Eliminamos la restricción estricta convirtiendo la columna a texto libre
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('type')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE inventory_movements ADD CONSTRAINT inventory_movements_type_check CHECK (type IN ('entrada','merma'))");

            return;
        }

        Schema::table('inventory_movements', function (Blueprint $table) {
            // Si nos arrepentimos, regresa a ser estricto
            $table->enum('type', ['entrada', 'merma'])->change();
        });
    }
};