<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SALE_INDEX = 'vip_point_movements_sale_type_unique';

    public function up(): void
    {
        DB::transaction(function () {
            if (DB::table('customers')->whereNotBetween('points', [0, 2_147_483_647])
                ->orWhereRaw('points <> CAST(points AS INTEGER)')->exists()) {
                throw new RuntimeException('Hay saldos VIP fraccionarios o fuera de rango. Revisa los datos antes de abrir la auditoría.');
            }

            Schema::table('customers', function (Blueprint $table) {
                $table->unsignedInteger('points_opening_balance')->default(0);
                $table->timestamp('points_opening_at')->nullable();
                $table->unsignedBigInteger('points_version')->default(0);
            });
            DB::table('customers')->update([
                'points_opening_balance' => DB::raw('points'),
                'points_opening_at' => now(),
            ]);

            // SQLite recompone la tabla en change(). Restaurar el predicado
            // explícitamente conserva la unicidad de las ventas y sus reversiones.
            Schema::table('vip_point_movements', fn (Blueprint $table) => $table->dropUnique(self::SALE_INDEX));
            Schema::table('vip_point_movements', function (Blueprint $table) {
                $table->foreignId('order_id')->nullable()->change();
                $table->unsignedInteger('balance_before')->nullable();
                $table->unsignedInteger('balance_after')->nullable();
            });
            $this->restoreSaleIndex();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            if (DB::table('vip_point_movements')->whereNull('order_id')->orWhereNotNull('balance_after')->exists()) {
                throw new RuntimeException('La reversión eliminaría auditoría VIP. Conserva los movimientos y revierte solo sobre una copia de pruebas.');
            }

            if (Schema::hasTable('order_inventory_manifests') && DB::table('order_inventory_manifests')->exists()) {
                throw new RuntimeException('La reversión eliminaría manifiestos de ventas. Conserva el historial y revierte solo sobre una copia de pruebas.');
            }

            Schema::table('vip_point_movements', fn (Blueprint $table) => $table->dropUnique(self::SALE_INDEX));
            Schema::table('vip_point_movements', fn (Blueprint $table) => $table->foreignId('order_id')->change());
            Schema::table('vip_point_movements', fn (Blueprint $table) => $table->dropColumn(['balance_before', 'balance_after']));
            $this->restoreSaleIndex();
            Schema::table('customers', fn (Blueprint $table) => $table->dropColumn([
                'points_opening_balance', 'points_opening_at', 'points_version',
            ]));
        });
    }

    private function restoreSaleIndex(): void
    {
        DB::statement('CREATE UNIQUE INDEX '.self::SALE_INDEX.
            ' ON vip_point_movements(order_id, type) WHERE order_state_change_id IS NULL');
    }
};
