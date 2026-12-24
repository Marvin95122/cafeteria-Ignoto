<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ingredients', function (Blueprint $table) {
            $table->decimal('minimum_stock', 16, 8)->default(500);
        });

        // Los registros existentes conservan sus cantidades; solo reciben un
        // umbral inicial según su unidad, editable posteriormente.
        DB::table('ingredients')->where('unit', 'pza')->update(['minimum_stock' => 5]);
        DB::table('ingredients')->whereIn('unit', ['kg', 'l'])->update(['minimum_stock' => '0.5']);

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('minimum_stock')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('minimum_stock');
        });

        Schema::table('ingredients', function (Blueprint $table) {
            $table->dropColumn('minimum_stock');
        });
    }
};
