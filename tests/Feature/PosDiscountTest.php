<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Order;
use App\Models\User;
use App\Services\CashRegisterTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class PosDiscountTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private User $admin;

    private string $password;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->register = CashRegister::sole();
        $this->password = bin2hex(random_bytes(24));
        $this->admin = User::factory()->create(['role' => 'admin', 'password' => $this->password]);
        $this->actingAs($this->admin);
    }

    public function test_admin_discounts_the_whole_order_including_extras_once_and_returns_net_cash(): void
    {
        $water = $this->manualProduct();
        $lemon = $this->ingredient('Limón', 20);
        $extra = $this->extra($water, [$lemon->id => 5], '1.90');
        $vip = $this->customer();
        $this->get(route('pos.index'))->assertOk()->assertSee('Descuento a la orden');

        $body = [
            'items' => [$this->line($water, 2, [['id' => $extra->id, 'price' => 0]]), $this->line($water)],
            'payment_method' => 'efectivo', 'customer_id' => $vip->id, 'discount_percent' => 30,
            'discount_amount' => 1, 'total' => 1, 'discount_authorized_by' => $this->employee->id,
        ];
        $this->postJson(route('pos.store'), $body + ['cash_received' => '19.76'])
            ->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        $this->assertNoSale();
        $this->postJson(route('pos.store'), $body + ['cash_received' => '20.00'])
            ->assertOk()->assertJson([
                'subtotal' => '28.25', 'discount_amount' => '8.48', 'discount_percent' => 30,
                'total' => '19.77', 'cash_change' => '0.23', 'points_earned' => 1,
            ]);

        $order = Order::sole();
        $this->assertSame($this->admin->id, $order->discount_authorized_by);
        $this->assertSame('8.48', $order->discount_amount);
        $this->assertSame(31, $vip->fresh()->points);
        $this->assertDecimalSame(10, $lemon->fresh()->current_quantity);
        $this->assertDatabaseHas('order_items', ['quantity' => 2, 'unit_price' => 8.15, 'subtotal' => 20.10]);
        $this->assertSame('19.77', CashRegisterTotals::for($this->register)['expected_cash']);
        $this->get(route('pos.ticket', [$order, 'reprint' => 1, 'discount_percent' => 100]))
            ->assertOk()->assertSee('Descuento 30%')->assertSee('$28.25')->assertSee('$8.48')->assertSee('$19.77');

        $this->cancel($order)->assertOk();
        $this->cancel($order)->assertUnprocessable();
        $this->assertSame(6, $water->fresh()->stock);
        $this->assertDecimalSame(20, $lemon->fresh()->current_quantity);
        $this->assertSame(30, $vip->fresh()->points);
        $this->assertDatabaseHas('order_refund_resolutions', ['confirmed_cents' => 1977]);
        $this->assertDatabaseHas('expenses', ['amount' => '19.77']);
        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame('0.00', CashRegisterTotals::for($this->register)['expected_cash']);
        $this->restore($order)->assertUnprocessable();
    }

    public function test_manager_can_discount_a_card_payment_and_only_the_net_amount_is_refunded(): void
    {
        $manager = User::factory()->create(['role' => 'gerente']);
        $this->actingAs($manager)->get(route('pos.index'))->assertOk()->assertSee('Descuento a la orden');
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'tarjeta',
            'discount_percent' => 10, 'cash_received' => 100,
        ])->assertOk()->assertJson(['total' => '7.33', 'discount_amount' => '0.82', 'cash_change' => null]);
        $order = Order::sole();
        $this->assertSame($manager->id, $order->discount_authorized_by);
        $this->actingAs($this->admin)->get(route('cash_registers.show', $this->register))
            ->assertOk()->assertSee('Descuento 10%')->assertSee('Autorizó '.$manager->name);
        $this->assertSame('7.33', CashRegisterTotals::for($this->register)['sales_card']);
        $this->cancel($order)->assertOk();
        $this->assertDatabaseHas('order_refund_resolutions', ['confirmed_cents' => 733, 'expense_id' => null]);
        $this->assertSame('0.00', CashRegisterTotals::for($this->register)['expected_cash']);
    }

    public function test_employee_has_neither_a_keypad_nor_permission_to_submit_a_discount(): void
    {
        $this->actingAs($this->employee)->get(route('pos.index'))->assertOk()
            ->assertDontSee('id="open-discount"', false)->assertDontSee('Descuento a la orden');
        $product = $this->manualProduct();
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($product)], 'payment_method' => 'tarjeta',
            'discount_percent' => 100, 'discount_authorized_by' => $this->admin->id,
        ])->assertForbidden();
        $this->assertNoSale();
        $this->assertSame(6, $product->fresh()->stock);
    }

    public function test_authorization_is_checked_again_when_the_role_changed_after_opening_pos(): void
    {
        $this->get(route('pos.index'))->assertOk()->assertSee('Descuento a la orden');
        User::whereKey($this->admin)->update(['role' => 'empleado']);
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'tarjeta', 'discount_percent' => 1,
        ])->assertForbidden();
        $this->assertNoSale();
    }

    public static function invalidPercentages(): array
    {
        return [[-1], [101], [2.5], [true], ['15%'], [null], [[10, 20]]];
    }

    #[DataProvider('invalidPercentages')]
    public function test_invalid_percentages_never_reach_inventory(mixed $percent): void
    {
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'tarjeta', 'discount_percent' => $percent,
        ])->assertUnprocessable()->assertJsonValidationErrors('discount_percent');
        $this->assertNoSale();
    }

    public function test_no_discount_needs_no_authorizer_and_ignores_client_amounts(): void
    {
        $this->actingAs($this->employee);
        $product = $this->manualProduct();
        foreach ([[], ['discount_percent' => 0]] as $input) {
            $this->postJson(route('pos.store'), $input + [
                'items' => [$this->line($product)], 'payment_method' => 'tarjeta',
                'discount_amount' => 8.15, 'discount_authorized_by' => $this->admin->id,
            ])->assertOk()->assertJson(['subtotal' => '8.15', 'total' => '8.15', 'discount_amount' => '0.00']);
        }
        $this->assertSame(2, Order::whereNull('discount_authorized_by')->count());
    }

    public function test_points_are_redeemed_restored_and_charged_again_on_the_net_total(): void
    {
        $customer = $this->customer(5);
        $product = $this->manualProduct();
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($product)], 'payment_method' => 'puntos',
            'customer_id' => $customer->id, 'discount_percent' => 50,
        ])->assertOk()->assertJson(['total' => '4.07', 'points_used' => 5, 'points_earned' => 0]);
        $order = Order::sole();
        $this->assertSame(0, $customer->fresh()->points);
        $this->cancel($order)->assertOk();
        $this->assertSame(5, $customer->fresh()->points);
        $this->restore($order)->assertOk();
        $this->assertSame(0, $customer->fresh()->points);
        $this->assertSame('4.07', CashRegisterTotals::for($this->register)['sales_points']);
        $this->assertDatabaseCount('vip_point_movements', 3);
        $this->assertDatabaseCount('order_refunds', 0);
    }

    public static function methods(): array
    {
        return [['efectivo'], ['tarjeta'], ['puntos']];
    }

    #[DataProvider('methods')]
    public function test_full_discount_consumes_stock_without_moving_money_or_points(string $method): void
    {
        $product = $this->manualProduct();
        $customer = $this->customer(0);
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($product)], 'payment_method' => $method,
            'discount_percent' => 100, 'customer_id' => $customer->id,
        ])->assertOk()->assertJson([
            'discount_amount' => '8.15', 'total' => '0.00', 'points_used' => 0, 'points_earned' => 0,
            'cash_received' => $method === 'efectivo' ? '0.00' : null,
            'cash_change' => $method === 'efectivo' ? '0.00' : null,
        ]);
        $order = Order::sole();
        $this->assertSame(5, $product->fresh()->stock);
        $this->cancel($order)->assertOk();
        $this->assertSame(6, $product->fresh()->stock);
        $this->restore($order)->assertOk();
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertDatabaseCount('vip_point_movements', 0);
        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertSame('0.00', CashRegisterTotals::for($this->register)['expected_cash']);
    }

    public function test_zero_total_rejects_positive_cash_receipts(): void
    {
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'efectivo',
            'discount_percent' => 100, 'cash_received' => '8.15',
        ])->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        $this->assertNoSale();
    }

    public function test_retry_or_attempt_to_change_a_finalized_order_cannot_repeat_the_discount(): void
    {
        $product = $this->manualProduct();
        $body = [
            'items' => [$this->line($product)], 'payment_method' => 'tarjeta',
            'discount_percent' => 20, 'checkout_key' => (string) Str::uuid(),
        ];
        $this->postJson(route('pos.store'), $body)->assertOk();
        $this->postJson(route('pos.store'), $body)->assertConflict();
        $order = Order::sole();
        $this->postJson(route('pos.store'), ['order_id' => $order->id] + $body)->assertUnprocessable();
        $this->assertSame(5, $product->fresh()->stock);
        $this->assertSame('1.63', $order->discount_amount);
        $this->expectException(\LogicException::class);
        $order->update(['discount_percent' => 40]);
    }

    public function test_rounding_across_lines_reconciles_in_reports_pdf_excel_and_cash_close(): void
    {
        $first = $this->manualProduct(price: '1.05');
        $second = $this->manualProduct(price: '1.05', name: 'Té');
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($first), $this->line($second)], 'payment_method' => 'efectivo',
            'discount_percent' => 10, 'cash_received' => '2',
        ])->assertOk()->assertJson(['total' => '1.89', 'discount_amount' => '0.21', 'cash_change' => '0.11']);
        $this->assertDatabaseHas('order_items', ['product_id' => $first->id, 'subtotal' => 1.05, 'discount_share' => 0.11]);
        $this->assertDatabaseHas('order_items', ['product_id' => $second->id, 'subtotal' => 1.05, 'discount_share' => 0.10]);

        $page = $this->get(route('reports.sales'))->assertOk()->assertSee('Descuento 10%')
            ->assertViewHas('realIncome', 1.89);
        $this->assertEqualsWithDelta(1.89, $page->viewData('topProducts')->sum('total_revenue'), 0.0001);
        $products = $this->get(route('reports.products'))->assertOk();
        $this->assertEquals(1.89, $products->viewData('metrics')['amount']['value']);

        $this->get(route('reports.sales.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $xlsx = $this->get(route('reports.sales.excel'))->assertOk()->assertDownload();
        $book = (new Xlsx)->load($xlsx->baseResponse->getFile()->getPathname());
        $tickets = $book->getSheetByName('Tickets');
        $this->assertEquals(1.89, $tickets->getCell('G2')->getValue());
        $this->assertEquals(2.10, $tickets->getCell('K2')->getValue());
        $this->assertEquals(0.10, $tickets->getCell('L2')->getValue());
        $this->assertEquals(0.21, $tickets->getCell('M2')->getValue());
        $book->disconnectWorksheets();

        $this->postJson(route('cash_registers.close'), [
            'cash_register_id' => $this->register->id, 'actual_amount' => '1.89',
        ])->assertOk();
        $this->assertDatabaseHas('cash_registers', ['expected_amount' => '1.89', 'difference_amount' => 0]);
    }

    public static function invalidFixedAmounts(): array
    {
        return [[-1], ['-0.01'], ['8.16'], ['1.001'], ['2e0'], [true], [null], [['1.00']]];
    }

    #[DataProvider('invalidFixedAmounts')]
    public function test_fixed_discount_must_be_valid_for_the_server_subtotal(mixed $amount): void
    {
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'tarjeta',
            'discount_fixed' => $amount, 'subtotal' => 999, 'total' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('discount_fixed');
        $this->assertNoSale();
    }

    public function test_discounts_cannot_be_combined_or_submitted_by_employees(): void
    {
        $sale = [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'tarjeta',
            'discount_fixed' => '2.35', 'discount_authorized_by' => $this->admin->id,
        ];
        $this->postJson(route('pos.store'), $sale + ['discount_percent' => 10])
            ->assertUnprocessable()->assertJsonValidationErrors('discount_fixed');
        $this->actingAs($this->employee)->postJson(route('pos.store'), $sale)->assertForbidden();
        $this->assertNoSale();
    }

    public function test_fixed_discount_reconciles_lines_points_cash_reprint_reports_and_cancellation(): void
    {
        $milk = $this->ingredient('Leche', 100, 'ml');
        $coffee = $this->recipeProduct('Latte', [$milk->id => 50], '125');
        $other = $this->manualProduct(price: '125');
        $vip = $this->customer();
        $sale = [
            'items' => [$this->line($coffee), $this->line($other)], 'payment_method' => 'efectivo',
            'discount_fixed' => '35.01', 'customer_id' => $vip->id, 'checkout_key' => (string) Str::uuid(),
            'total' => '0', 'discount_amount' => '250', 'discount_authorized_by' => $this->employee->id,
        ];
        $this->postJson(route('pos.store'), $sale + ['cash_received' => '214.98'])
            ->assertUnprocessable()->assertJsonValidationErrors('cash_received');
        $this->postJson(route('pos.store'), $sale + ['cash_received' => '220'])
            ->assertOk()->assertJson(['subtotal' => '250.00', 'total' => '214.99', 'discount_amount' => '35.01',
                'cash_change' => '5.01', 'points_earned' => 21, 'discount_percent' => 0]);
        $this->postJson(route('pos.store'), $sale + ['cash_received' => '220'])->assertConflict();
        $order = Order::sole();
        $this->assertSame($this->admin->id, $order->discount_authorized_by);
        $this->assertSame('35.01', $order->discount_amount);
        $this->assertDatabaseHas('order_items', ['product_id' => $coffee->id, 'subtotal' => 125, 'discount_share' => '17.51']);
        $this->assertDatabaseHas('order_items', ['product_id' => $other->id, 'subtotal' => 125, 'discount_share' => '17.50']);
        $this->assertSame(51, $vip->fresh()->points);
        $this->assertDecimalSame(50, $milk->fresh()->current_quantity);
        $this->assertSame('214.99', CashRegisterTotals::for($this->register)['expected_cash']);
        $this->get(route('pos.ticket', [$order, 'reprint' => 1]))->assertOk()
            ->assertSee('Descuento fijo')->assertSee('$250.00')->assertSee('$35.01')->assertSee('$214.99')
            ->assertSee(asset(config('ignoto.logo')));
        $page = $this->get(route('reports.sales'))->assertOk()->assertSee('Descuento fijo')->assertViewHas('realIncome', 214.99);
        $this->assertEqualsWithDelta(214.99, $page->viewData('topProducts')->sum('total_revenue'), 0.0001);
        $this->get(route('reports.sales.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $xlsx = $this->get(route('reports.sales.excel'))->assertOk()->assertDownload();
        $book = (new Xlsx)->load($xlsx->baseResponse->getFile()->getPathname());
        $tickets = $book->getSheetByName('Tickets');
        $this->assertEquals(214.99, $tickets->getCell('G2')->getValue());
        $this->assertEquals(250, $tickets->getCell('K2')->getValue());
        $this->assertEquals(35.01, $tickets->getCell('M2')->getValue());
        $this->assertSame('Descuento fijo', $tickets->getCell('N2')->getValue());
        $book->disconnectWorksheets();

        $this->cancel($order)->assertOk();
        $this->assertSame(30, $vip->fresh()->points);
        $this->assertDecimalSame(100, $milk->fresh()->current_quantity);
        $this->assertDatabaseHas('order_refund_resolutions', ['confirmed_cents' => 21499]);
        $this->assertSame('0.00', CashRegisterTotals::for($this->register)['expected_cash']);
    }

    public function test_manager_can_discount_card_sales_down_to_zero_without_creating_refunds(): void
    {
        $manager = User::factory()->create(['role' => 'gerente']);
        $this->actingAs($manager)->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'tarjeta',
            'discount_fixed' => '8.15', 'customer_id' => $this->customer()->id,
        ])->assertOk()->assertJson(['total' => '0.00', 'cash_change' => null, 'points_earned' => 0]);
        $this->assertSame($manager->id, Order::sole()->discount_authorized_by);
        $this->actingAs($this->admin);
        $this->cancel(Order::sole())->assertOk();
        $this->assertDatabaseCount('order_refunds', 0);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('vip_point_movements', 0);
    }

    public function test_fixed_discount_applies_before_redemption_and_survives_reactivation(): void
    {
        $vip = $this->customer();
        $this->postJson(route('pos.store'), [
            'items' => [$this->line($this->manualProduct())], 'payment_method' => 'puntos',
            'discount_fixed' => '1.14', 'customer_id' => $vip->id,
        ])->assertOk()->assertJson(['total' => '7.01', 'points_used' => 8]);
        $this->assertSame(22, $vip->fresh()->points);
        $this->cancel(Order::sole())->assertOk();
        $this->assertSame(30, $vip->fresh()->points);
        $this->restore(Order::sole())->assertOk();
        $this->assertSame(22, $vip->fresh()->points);
        $this->assertSame('1.14', Order::sole()->discount_amount);
    }

    private function cancel(Order $order): TestResponse
    {
        return $this->postJson(route('cash_registers.cut.cancel_order', [$this->register, $order]), [
            'version' => 0, 'action_type' => 'devolver', 'admin_password' => $this->password,
            'payout_register_id' => $this->register->id, 'cancellation_reason' => 'Devolución con descuento',
        ]);
    }

    private function restore(Order $order): TestResponse
    {
        return $this->patchJson(route('cash_registers.cut.restore_order', [$this->register, $order]), [
            'version' => 1, 'restore_reason' => 'Reactivación de prueba', 'admin_password' => $this->password,
        ]);
    }
}
