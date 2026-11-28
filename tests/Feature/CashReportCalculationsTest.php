<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Expense;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashReportCalculationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cash_report_separates_closed_cash_from_open_cash_pending_count(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 16:00:00'));

        try {
            $admin = User::factory()->create(['role' => 'admin', 'active' => true]);

            $closed = CashRegister::create([
                'user_id' => $admin->id,
                'opening_amount' => '500.00',
                'expected_amount' => '536.50',
                'actual_amount' => '536.50',
                'difference_amount' => '0.00',
                'status' => 'cerrada',
                'opened_at' => '2026-11-28 04:00:00',
                'closed_at' => '2026-11-28 04:10:00',
                'closed_by' => $admin->id,
            ]);

            $open = CashRegister::create([
                'user_id' => $admin->id,
                'opening_amount' => '750.00',
                'status' => 'abierta',
                'opened_at' => '2026-11-28 04:11:00',
            ]);

            $this->cancelledCashOrder($admin, $closed, '36.50', '2026-11-28 04:05:00');
            $this->cancelledCashOrder($admin, $open, '36.50', '2026-11-28 04:12:00');
            $this->cancelledCashOrder($admin, $open, '36.50', '2026-11-28 04:13:00');

            foreach ([1, 2, 3] as $number) {
                Expense::create([
                    'user_id' => $admin->id,
                    'cash_register_id' => $open->id,
                    'description' => "Devolución de prueba {$number}",
                    'category' => 'Reembolsos de ventas',
                    'amount' => '36.50',
                    'status' => 'activo',
                ]);
            }

            $filters = [
                'period' => 'personalizado',
                'from' => '2026-11-23',
                'to' => '2026-11-29',
                'group_by' => 'dia',
            ];

            $response = $this->actingAs($admin)->get(route('reports.cash', $filters));

            $response->assertOk()
                ->assertViewHas('totalCuts', 2)
                ->assertViewHas('closedCuts', 1)
                ->assertViewHas('openCuts', 1)
                ->assertViewHas('expectedTotal', 1250.0)
                ->assertViewHas('expectedClosedTotal', 536.5)
                ->assertViewHas('pendingExpectedTotal', 713.5)
                ->assertViewHas('actualTotal', 536.5)
                ->assertViewHas('differenceTotal', 0.0)
                ->assertViewHas('cashFlow', 0.0)
                ->assertViewHas('cashByPeriod', function ($buckets) {
                    $day = $buckets->first(fn ($row) => $row['cuts'] === 2);

                    return $day !== null
                        && $day['expected_total'] === 1250.0
                        && $day['expected_closed'] === 536.5
                        && $day['pending_open'] === 713.5
                        && $day['actual'] === 536.5
                        && $day['difference'] === 0.0
                        && $day['closed_cuts'] === 1
                        && $day['open_cuts'] === 1;
                })
                ->assertSee('Pendiente de conteo')
                ->assertSee('Cobros en efectivo - salidas de caja');

            $this->get(route('reports.cash.pdf', $filters))
                ->assertOk()
                ->assertDownload('Reporte_Caja_2026-11-23_2026-11-29.pdf');

            $this->get(route('reports.cash.excel', $filters))
                ->assertOk()
                ->assertDownload('Reporte_Caja_2026-11-23_2026-11-29.xlsx');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cash_report_does_not_show_zero_difference_when_there_are_no_closed_cuts(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 16:00:00'));

        try {
            $admin = User::factory()->create(['role' => 'admin', 'active' => true]);

            CashRegister::create([
                'user_id' => $admin->id,
                'opening_amount' => '125.00',
                'status' => 'abierta',
                'opened_at' => '2026-11-28 04:11:00',
            ]);

            $response = $this->actingAs($admin)->get(route('reports.cash', [
                'period' => 'personalizado',
                'from' => '2026-11-28',
                'to' => '2026-11-28',
            ]));

            $response->assertOk()
                ->assertViewHas('closedCuts', 0)
                ->assertViewHas('openCuts', 1)
                ->assertViewHas('expectedClosedTotal', 0.0)
                ->assertViewHas('pendingExpectedTotal', 125.0)
                ->assertViewHas('actualTotal', null)
                ->assertViewHas('differenceTotal', null);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function cancelledCashOrder(User $admin, CashRegister $register, string $amount, string $createdAt): Order
    {
        $order = Order::create([
            'user_id' => $admin->id,
            'cash_register_id' => $register->id,
            'total' => $amount,
            'payment_method' => 'efectivo',
            'status' => 'cancelado',
            'lifecycle_version' => 1,
            'created_at' => $createdAt,
        ]);

        $order->stateChanges()->create([
            'cash_register_id' => $register->id,
            'user_id' => $admin->id,
            'version' => 1,
            'operation' => 'cancelacion',
            'inventory_action' => 'devolver',
            'reason' => 'Devolución de prueba para el reporte',
            'refunds_separated' => true,
        ]);

        return $order;
    }
}
