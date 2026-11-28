<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class VipPointAuditTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'gerente', 'active' => true]);
        $this->actingAs($this->manager);
    }

    public function test_customer_with_zero_points_has_a_documented_zero_opening(): void
    {
        $this->createCustomer(0)->assertRedirectToRoute('vip.index');
        $customer = Customer::sole();
        $this->assertSame(0, $customer->points);
        $this->assertSame(0, $customer->points_opening_balance);
        $this->assertNotNull($customer->points_opening_at);
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public function test_initial_points_have_a_reason_actor_and_audited_balances(): void
    {
        $this->createCustomer(12, 'Bienvenida de prueba')->assertRedirectToRoute('vip.index');
        $customer = Customer::sole();
        $movement = $customer->pointMovements()->sole();

        $this->assertNull($movement->order_id);
        $this->assertSame('saldo_inicial', $movement->type);
        $this->assertSame([$this->manager->id, 12, 0, 12], [$movement->user_id, $movement->points, $movement->balance_before, $movement->balance_after]);
        $this->assertSame('Bienvenida de prueba', $movement->reason);
        $this->assertNotNull($movement->created_at);
        $this->assertSame($customer->points_opening_balance + $movement->points, $customer->points);

        $this->createCustomer(12, 'Bienvenida de prueba')->assertUnprocessable();
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('vip_point_movements', 1);
    }

    public function test_manual_increase_and_decrease_are_audited_and_replays_cannot_repeat_after_reversal(): void
    {
        $customer = $this->customer(5);
        $original = $this->data($customer, 12);
        $this->putJson(route('vip.customer.update', $customer), $original)->assertRedirectToRoute('vip.index');
        $this->putJson(route('vip.customer.update', $customer), $original)->assertUnprocessable()->assertJsonValidationErrors('points');
        $this->putJson(route('vip.customer.update', $customer), $this->data($customer->fresh(), 5, 'Corrección ficticia'))->assertRedirectToRoute('vip.index');
        $this->putJson(route('vip.customer.update', $customer), $original)->assertUnprocessable()->assertJsonValidationErrors('points');

        $this->assertDatabaseCount('vip_point_movements', 2);
        $entries = $customer->pointMovements()->orderBy('id')->get();
        $this->assertSame([7, -7], $entries->pluck('points')->all());
        $this->assertSame([5, 12], $entries->pluck('balance_before')->all());
        $this->assertSame([12, 5], $entries->pluck('balance_after')->all());
        $this->assertSame(['ajuste_manual', 'ajuste_manual'], $entries->pluck('type')->all());
        $this->assertSame([$this->manager->id, $this->manager->id], $entries->pluck('user_id')->all());
        $this->assertSame($customer->points_opening_balance + $entries->sum('points'), $customer->fresh()->points);
        $this->assertSame(2, $customer->fresh()->points_version);
    }

    #[DataProvider('invalidPointValues')]
    public function test_invalid_amount_or_missing_reason_is_rejected_at_creation_and_adjustment(int $points, ?string $reason, string $field): void
    {
        $this->createCustomer($points, $reason)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('customers', 0);
        $customer = $this->customer(5);
        $this->putJson(route('vip.customer.update', $customer), $this->data($customer, $points, $reason))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame(5, $customer->fresh()->points);
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public static function invalidPointValues(): array
    {
        return [
            'negative' => [-1, 'Entrada ficticia', 'points'],
            'overflow' => [Customer::MAX_POINTS + 1, 'Entrada ficticia', 'points'],
            'missing reason' => [8, null, 'points_reason'],
            'empty reason' => [8, '   ', 'points_reason'],
        ];
    }

    public function test_employee_cannot_modify_points_and_suspended_manager_cannot_submit(): void
    {
        $customer = $this->customer(5);
        $employee = User::factory()->create(['role' => 'empleado', 'active' => true]);
        $this->actingAs($employee)->putJson(route('vip.customer.update', $customer), $this->data($customer, 20))->assertForbidden();
        $this->manager->update(['active' => false]);
        $this->actingAs($this->manager)->putJson(route('vip.customer.update', $customer), $this->data($customer, 20))->assertForbidden();

        $this->assertSame(5, $customer->fresh()->points);
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public function test_a_failure_writing_the_ledger_reverts_balance_version_and_customer_creation(): void
    {
        Exceptions::fake();
        $customer = $this->customer(5);
        DB::unprepared("CREATE TEMP TRIGGER reject_vip_test BEFORE INSERT ON vip_point_movements BEGIN SELECT RAISE(ABORT, 'test_vip_ledger'); END");

        $this->putJson(route('vip.customer.update', $customer), $this->data($customer, 9))->assertServerError()->assertDontSee('test_vip_ledger');
        $this->createCustomer(12, 'Movimiento ficticio')->assertServerError();
        $this->assertSame(5, $customer->fresh()->points);
        $this->assertSame(0, $customer->fresh()->points_version);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public function test_an_out_of_ledger_change_blocks_further_point_operations(): void
    {
        $customer = $this->customer(5);
        DB::table('customers')->where('id', $customer->id)->update(['points' => 6]);

        $this->putJson(route('vip.customer.update', $customer), $this->data($customer->fresh(), 9))
            ->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame(6, $customer->fresh()->points);
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public function test_manual_movements_cannot_be_erased_by_deleting_a_customer_without_sales(): void
    {
        $this->createCustomer(12, 'Bienvenida ficticia')->assertRedirectToRoute('vip.index');
        $customer = Customer::sole();
        $this->putJson(route('vip.customer.update', $customer), $this->data($customer, 0))->assertRedirect();
        $this->delete(route('vip.customer.force-delete', $customer))->assertRedirectToRoute('vip.index')->assertSessionHas('error');
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('vip_point_movements', 2);
    }

    private function createCustomer(int $points, ?string $reason = null): TestResponse
    {
        return $this->postJson(route('vip.customer.store'), [
            'name' => 'Cliente sintético', 'phone' => '0000000001', 'points' => $points, 'points_reason' => $reason,
        ]);
    }

    private function data(Customer $customer, int $target, ?string $reason = 'Ajuste ficticio'): array
    {
        return [
            'name' => $customer->name, 'phone' => $customer->phone, 'points' => $target,
            'points_before' => $customer->points, 'points_version' => $customer->points_version,
            'points_reason' => $reason, 'active' => '1',
        ];
    }
}
