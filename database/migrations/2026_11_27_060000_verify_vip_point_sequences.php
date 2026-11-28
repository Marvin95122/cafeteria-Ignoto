<?php

use App\Support\VipLedgerIntegrity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            Schema::table('customers', fn (Blueprint $table) => $table->string('points_ledger_head', 64)->nullable());
            Schema::table('vip_point_movements', fn (Blueprint $table) => $table->boolean('legacy')->default(false));

            DB::table('customers')->chunkById(100, function ($customers) {
                foreach ($customers as $customer) {
                    if ($customer->points_opening_at === null) {
                        continue;
                    }

                    // Sin fecha anterior a la apertura, una fila sin saldos
                    // requiere revisión. Se preserva con sus valores originales.
                    DB::table('vip_point_movements')->where('customer_id', $customer->id)
                        ->whereNull('balance_before')->whereNull('balance_after')
                        ->where('created_at', '<', $customer->points_opening_at)->update(['legacy' => true]);

                    $head = VipLedgerIntegrity::read((array) $customer);
                    if ($head !== null) {
                        DB::table('customers')->where('id', $customer->id)->update([
                            'points_ledger_head' => VipLedgerIntegrity::seal($head, (int) $customer->points_version),
                        ]);
                    }
                }
            });
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            Schema::table('vip_point_movements', fn (Blueprint $table) => $table->dropColumn('legacy'));
            Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('points_ledger_head'));
        });
    }
};
