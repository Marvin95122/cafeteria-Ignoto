<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\VipPointMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class VipEarningTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->password = bin2hex(random_bytes(24));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'password' => $this->password]));
    }

    public function test_both_registration_forms_validate_and_save_the_preference(): void
    {
        $input = ['name' => 'Prueba VIP', 'phone' => '0000000001', 'points' => 0];
        $this->get(route('vip.index'))->assertOk()->assertSee('Generar puntos por compras');
        $this->postJson(route('vip.customer.store'), $input + ['earn_points' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors('earn_points');
        $this->post(route('vip.customer.store'), $input + ['earn_points' => '0'])->assertRedirectToRoute('vip.index');
        $this->assertFalse(Customer::sole()->earn_points);
        $input['phone'] = '0000000002';
        $this->postJson(route('pos.customer.store'), $input + ['earn_points' => false])
            ->assertOk()->assertJsonPath('customer.earn_points', false);
        $this->assertDatabaseCount('vip_point_movements', 0);
        $this->actingAs($this->employee)->putJson(route('vip.customer.update', Customer::first()), ['earn_points' => 1])
            ->assertForbidden();
    }

    public function test_preference_only_affects_future_earnings_and_preserves_reversals_and_redemptions(): void
    {
        $vip = $this->customer();
        $this->assertTrue($vip->earn_points);
        $sale = ['items' => [$this->line($this->manualProduct(price: '20.00'))], 'customer_id' => $vip->id];
        $this->postJson(route('pos.store'), $sale + ['payment_method' => 'tarjeta'])
            ->assertOk()->assertJsonPath('points_earned', 2);
        $original = Order::sole();
        $movement = VipPointMovement::sole()->getRawOriginal();
        $this->setPreference($vip->refresh(), false);
        $this->postJson(route('pos.store'), $sale + ['payment_method' => 'efectivo', 'cash_received' => '20', 'earn_points' => true])
            ->assertOk()->assertJsonPath('points_earned', 0);
        $this->assertSame(32, $vip->fresh()->points);
        $this->assertSame($movement, VipPointMovement::sole()->getRawOriginal());

        $this->postJson(route('cash_registers.cut.cancel_order', [CashRegister::sole(), $original]), [
            'version' => 0, 'action_type' => 'devolver', 'admin_password' => $this->password,
            'cancellation_reason' => 'Reversión del abono anterior',
        ])->assertOk();
        $this->assertSame(30, $vip->fresh()->points);
        $this->postJson(route('pos.store'), $sale + ['payment_method' => 'puntos'])
            ->assertOk()->assertJsonPath('points_used', 20);
        $this->assertSame(10, $vip->fresh()->points);
        $this->setPreference($vip->refresh(), true);
        $this->postJson(route('pos.store'), $sale + ['payment_method' => 'tarjeta'])
            ->assertOk()->assertJsonPath('points_earned', 2);
        $this->assertSame(12, $vip->fresh()->points);
        $this->assertDatabaseCount('vip_point_movements', 4);
    }

    private function setPreference(Customer $customer, bool $enabled): void
    {
        $before = $customer->points_ledger_head;
        $this->put(route('vip.customer.update', $customer), [
            'name' => $customer->name, 'phone' => $customer->phone, 'active' => 1,
            'points_before' => $customer->points, 'points' => $customer->points,
            'points_version' => $customer->points_version, 'earn_points' => (int) $enabled,
        ])->assertRedirectToRoute('vip.index');
        $this->assertSame($enabled, $customer->fresh()->earn_points);
        $this->assertSame($before, $customer->fresh()->points_ledger_head);
    }
}
