<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\VipPointLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class VipLedgerSequenceTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private Customer $account;
    private User $admin;
    private Product $product;
    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->password = bin2hex(random_bytes(24));
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $this->password]);
        $this->actingAs($this->admin);
        $this->product = $this->manualProduct(6, '8.00');
        $this->account = VipPointLedger::openCustomer('Cliente de secuencia', '0000000071', $this->admin->id, 20, 'Apertura de prueba');
        $this->adjust(25)->assertRedirectToRoute('vip.index');
        $this->adjust(20)->assertRedirectToRoute('vip.index');
    }

    public static function corruption(): array
    {
        $cases = ['previo', 'posterior', 'puntos', 'orden', 'borrado', 'borrados compensados',
            'saldo actual', 'nulo nuevo', 'falso legado', 'duplicado', 'reescritura coherente', 'fracción', 'negativo', 'desborde'];

        return array_combine($cases, array_map(fn ($case) => [$case], $cases));
    }

    #[DataProvider('corruption')]
    public function test_refuses_corrupt_chains_even_when_the_balance_still_matches(string $case): void
    {
        [$opening, $first, $last] = DB::table('vip_point_movements')->orderBy('id')->get()->all();
        $entries = DB::table('vip_point_movements');
        $middle = (clone $entries)->where('id', $first->id);
        $tail = (clone $entries)->where('id', $last->id);
        // Reproducir datos heredados inválidos dentro de la transacción de la prueba.
        if (DB::getDriverName() === 'pgsql' && in_array($case, ['fracción', 'desborde'], true)) {
            DB::statement('ALTER TABLE vip_point_movements ALTER COLUMN points TYPE NUMERIC, ALTER COLUMN balance_after TYPE NUMERIC');
        }
        switch ($case) {
            case 'previo': $middle->update(['balance_before' => 19]); break;
            case 'posterior': $middle->update(['balance_after' => 24]); break;
            case 'puntos': $middle->update(['points' => 4]); break;
            case 'orden': $middle->update(['id' => $last->id + 10]); break;
            case 'borrado': $tail->delete(); break;
            case 'borrados compensados': (clone $entries)->whereIn('id', [$first->id, $last->id])->delete(); break;
            case 'saldo actual': DB::table('customers')->where('id', $this->account->id)->update(['points' => 21]); break;
            case 'nulo nuevo': $tail->update(['balance_before' => null, 'balance_after' => null]); break;
            case 'falso legado': $tail->update(['legacy' => true, 'balance_before' => null, 'balance_after' => null]); break;
            case 'duplicado': $entries->insert(array_diff_key((array) $opening, ['id' => 0])); break;
            case 'reescritura coherente':
                $middle->update(['points' => 6, 'balance_after' => 26]);
                $tail->update(['points' => -6, 'balance_before' => 26]);
                break;
            case 'fracción': $middle->update(['points' => 5.5]); break;
            case 'negativo': $middle->update(['balance_after' => -5]); break;
            case 'desborde': $middle->update(['balance_after' => Customer::MAX_POINTS + 1]); break;
        }
        $before = $this->state();
        $this->adjust(23)->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame($before, $this->state());
    }

    public function test_detects_a_new_incomplete_record_without_assigning_it_to_legacy_history(): void
    {
        $order = $this->sell('tarjeta')->assertOk()->json('order_id');
        DB::table('vip_point_movements')->insert([
            'user_id' => $this->admin->id, 'customer_id' => $this->account->id, 'order_id' => $order,
            'type' => 'ajuste_incompleto', 'points' => 1, 'reason' => 'Registro incompleto de prueba', 'created_at' => now()->subYear(),
        ]);
        $this->get(route('vip.customer.history', $this->account))->assertOk()->assertSee('Movimiento incompleto. Requiere revisión.');
        $before = $this->state();
        $this->adjust(25)->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame($before, $this->state());
    }

    public function test_corrupt_chain_rolls_back_a_sale_a_cancellation_and_a_reactivation(): void
    {
        $order = Order::findOrFail($this->sell('puntos')->assertOk()->json('order_id'));
        $register = CashRegister::sole();
        $cancel = ['version' => 0, 'admin_password' => $this->password, 'action_type' => 'devolver', 'cancellation_reason' => 'Cancelación de prueba'];
        $first = $this->account->pointMovements()->orderBy('id')->firstOrFail();
        DB::table('vip_point_movements')->where('id', $first->id)->update(['reason' => 'Razón cambiada']);
        $before = $this->state();
        foreach (['tarjeta', 'puntos'] as $method) {
            $this->sell($method)->assertUnprocessable()->assertJsonValidationErrors('vip');
            $this->assertSame($before, $this->state());
        }
        $this->postJson(route('cash_registers.cut.cancel_order', [$register, $order]), $cancel)->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame($before, $this->state());

        DB::table('vip_point_movements')->where('id', $first->id)->update(['reason' => $first->reason]);
        $this->postJson(route('cash_registers.cut.cancel_order', [$register, $order]), $cancel)->assertOk();
        DB::table('vip_point_movements')->where('id', $first->id)->update(['reason' => 'Razón cambiada de nuevo']);
        $before = $this->state();
        $this->patchJson(route('cash_registers.cut.restore_order', [$register, $order]), [
            'version' => 1, 'admin_password' => $this->password, 'restore_reason' => 'Reactivación de prueba',
        ])->assertUnprocessable()->assertJsonValidationErrors('vip');
        $this->assertSame($before, $this->state());
    }

    private function adjust(int $points): TestResponse
    {
        $customer = $this->account->fresh();

        return $this->putJson(route('vip.customer.update', $customer), [
            'name' => $customer->name, 'phone' => $customer->phone, 'active' => '1',
            'points_before' => $customer->points, 'points_version' => $customer->points_version,
            'points' => $points, 'points_reason' => 'Ajuste de prueba',
        ]);
    }

    private function sell(string $method): TestResponse
    {
        return $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->product)], 'payment_method' => $method, 'customer_id' => $this->account->id,
        ]);
    }

    private function state(): string
    {
        $tables = ['customers', 'orders', 'products', 'order_items', 'order_state_changes', 'cash_registers',
            'cash_register_adjustments', 'vip_point_movements', 'inventory_movements'];
        $records = array_map(fn ($table) => DB::table($table)->orderBy('id')->get(), $tables);
        $records[] = DB::table('order_inventory_manifests')->orderBy('order_id')->get();

        return json_encode($records, JSON_THROW_ON_ERROR);
    }
}
