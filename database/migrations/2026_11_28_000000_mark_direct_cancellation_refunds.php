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
            Schema::table('order_refunds', fn (Blueprint $table) => $table->string('source', 24)->default('historico'));
            DB::statement("CREATE UNIQUE INDEX order_refunds_direct_order_unique ON order_refunds(order_id) WHERE source = 'cancelacion'");
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            if (DB::table('order_refunds')->where('source', 'cancelacion')->exists()) {
                throw new RuntimeException('Conserva la procedencia de los desembolsos registrados al cancelar tickets.');
            }

            Schema::table('order_refunds', function (Blueprint $table) {
                $table->dropUnique('order_refunds_direct_order_unique');
                $table->dropColumn('source');
            });
        });
    }
};
