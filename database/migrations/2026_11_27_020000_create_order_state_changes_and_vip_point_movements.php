<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ADD COLUMN lifecycle_version INTEGER NOT NULL DEFAULT 0 CHECK (lifecycle_version >= 0)');
        DB::statement('ALTER TABLE expenses ADD COLUMN lifecycle_version INTEGER NOT NULL DEFAULT 0 CHECK (lifecycle_version >= 0)');

        Schema::create('order_state_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_register_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('operation');
            $table->string('inventory_action');
            $table->text('reason');
            $table->json('manual_movements')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'version']);
        });

        Schema::create('vip_point_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_state_change_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type');
            $table->integer('points');
            $table->text('reason');
            $table->timestamps();
            $table->unique(['order_state_change_id', 'type']);
            $table->index(['customer_id', 'created_at']);
        });

        DB::statement('CREATE UNIQUE INDEX vip_point_movements_sale_type_unique ON vip_point_movements(order_id, type) WHERE order_state_change_id IS NULL');
        DB::statement('ALTER TABLE inventory_movements ADD COLUMN order_state_change_id INTEGER REFERENCES order_state_changes(id) ON DELETE RESTRICT');
        DB::statement('CREATE INDEX inventory_movements_order_state_change_index ON inventory_movements(order_state_change_id)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX inventory_movements_order_state_change_index');
        DB::statement('ALTER TABLE inventory_movements DROP COLUMN order_state_change_id');
        Schema::dropIfExists('vip_point_movements');
        Schema::dropIfExists('order_state_changes');
        DB::statement('ALTER TABLE orders DROP COLUMN lifecycle_version');
        DB::statement('ALTER TABLE expenses DROP COLUMN lifecycle_version');
    }
};
