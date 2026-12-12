<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Una FK en línea evita reconstruir orders y perder sus restricciones en SQLite.
            DB::statement('ALTER TABLE orders ADD COLUMN discount_authorized_by BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE orders ADD COLUMN discount_percent INTEGER NOT NULL DEFAULT 0 CHECK (discount_percent BETWEEN 0 AND 100)');
            Schema::table('orders', function (Blueprint $table) {
                $table->decimal('discount_amount', 10, 2)->default(0);
                $table->uuid('checkout_key')->nullable()->unique();
            });
            Schema::table('order_items', function (Blueprint $table) {
                $table->decimal('discount_share', 10, 2)->default(0);
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            if (DB::table('orders')->where('discount_percent', '>', 0)->orWhere('discount_amount', '>', 0)->exists()) {
                throw new RuntimeException('Hay descuentos registrados. Conserva el historial de autorizaciones e importes.');
            }

            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('discount_share'));
            Schema::table('orders', function (Blueprint $table) {
                $table->dropUnique(['checkout_key']);
                $table->dropColumn(['checkout_key', 'discount_amount', 'discount_percent', 'discount_authorized_by']);
            });
        });
    }
};
