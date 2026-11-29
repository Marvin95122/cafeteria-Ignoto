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
            Schema::table('order_state_changes', function (Blueprint $table) {
                $table->boolean('refunds_separated')->default(false);
                $table->unique(['id', 'order_id'], 'order_state_changes_id_order_unique');
            });

            Schema::create('order_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained()->restrictOnDelete();
                $table->unsignedBigInteger('order_state_change_id');
                $table->foreign(['order_state_change_id', 'order_id'], 'order_refunds_cancellation_order_fk')
                    ->references(['id', 'order_id'])->on('order_state_changes')->restrictOnDelete();
                $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
                $table->uuid('request_key');
                $table->unsignedBigInteger('requested_cents');
                $table->enum('method', ['efectivo', 'tarjeta']);
                $table->string('reason', 255);
                $table->timestamp('created_at');
                $table->unique(['order_id', 'request_key']);
            });

            Schema::create('order_refund_resolutions', function (Blueprint $table) {
                $table->foreignId('order_refund_id')->primary()->constrained()->restrictOnDelete();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->enum('kind', ['confirmado', 'cancelado']);
                $table->unsignedBigInteger('confirmed_cents')->nullable();
                $table->string('reference', 128)->nullable()->unique();
                $table->foreignId('cash_register_id')->nullable()->constrained()->restrictOnDelete();
                $table->foreignId('expense_id')->nullable()->unique()->constrained()->restrictOnDelete();
                $table->string('reason', 255)->nullable();
                $table->timestamp('created_at');
                $table->index(['cash_register_id', 'kind']);
                $table->index(['kind', 'created_at']);
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            if (DB::table('order_refunds')->exists() || DB::table('order_state_changes')->where('refunds_separated', true)->exists()) {
                throw new RuntimeException('La reversión eliminaría historial financiero. Usa una copia de pruebas sin actividad de Etapa 3.2.');
            }

            Schema::drop('order_refund_resolutions');
            Schema::drop('order_refunds');
            Schema::table('order_state_changes', function (Blueprint $table) {
                $table->dropUnique('order_state_changes_id_order_unique');
                $table->dropColumn('refunds_separated');
            });
        });
    }
};
