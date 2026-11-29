<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->string('product_name')->nullable();
            $table->unsignedInteger('manual_stock_units')->nullable();
        });

        Schema::create('order_item_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->index('order_item_id');
            // IDs históricos que sobreviven a los cambios del catálogo.
            $table->unsignedBigInteger('ingredient_id');
            $table->unsignedBigInteger('extra_id')->nullable();
            $table->string('ingredient_name');
            $table->string('unit');
            $table->decimal('quantity', 10, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_consumptions');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['product_name', 'manual_stock_units']);
        });
    }
};
