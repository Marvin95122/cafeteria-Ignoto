<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_inventory_manifests', function (Blueprint $table) {
            $table->foreignId('order_id')->primary()->constrained()->restrictOnDelete();
            $table->json('snapshot');
        });
    }

    public function down(): void
    {
        if (DB::table('order_inventory_manifests')->exists()) {
            throw new RuntimeException('La reversión eliminaría manifiestos de ventas. Conserva el historial y revierte solo sobre una copia de pruebas.');
        }

        Schema::drop('order_inventory_manifests');
    }
};
