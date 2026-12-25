<?php

namespace Tests\Feature;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\User;
use App\Services\CashRegisterTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSaleFixtures;
use Tests\TestCase;

class CashMovementsTest extends TestCase
{
    use CreatesSaleFixtures, RefreshDatabase;

    private CashRegister $shift;

    private User $admin;

    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSaleFixtures();
        $this->shift = CashRegister::sole();
        $this->shift->update(['opening_amount' => '100.10']);
        $this->password = Str::random(24);
        $this->admin = User::factory()->create(['role' => 'admin', 'active' => true, 'password' => $this->password]);
        $this->actingAs($this->admin);
    }

    private function payload(array $changes = []): array
    {
        return $changes + [
            'request_key' => (string) Str::uuid(),
            'admin_password' => $this->password,
            'cash_register_id' => $this->shift->id,
            'type' => 'traspaso',
            'method' => 'efectivo',
            'amount' => '12.35',
            'concept' => 'Cambio interno',
            'reason' => 'Conciliar el turno',
        ];
    }

    private function checkBalances(string $cash, int $card): void
    {
        $stats = CashRegisterTotals::for($this->shift->fresh());
        $this->assertSame($cash, $stats['expected_cash']);
        $this->assertSame($card, $stats['card_balance_cents']);
    }

    public function test_movement_dialog_is_only_available_in_the_open_turn_actions(): void
    {
        $page = $this->get(route('cash_registers.index'))->assertOk()
            ->assertSee('id="open-movement-modal"', false)
            ->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('id="modal-movement"', false)
            ->assertSee('id="movement-form"', false)
            ->assertSee('Registrar gasto')
            ->assertSee('Hacer corte de caja')
            ->assertDontSee('Registrar ingreso, egreso o traspaso');

        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@id="modal-movement"]//form[@id="movement-form"]')->length);
        $this->assertStringContainsString('open: false', $document->getElementById('modal-movement')->getAttribute('x-data'));
        $this->assertSame(2, $xpath->query('//*[@id="movement-form"]//input[@type="radio" and @name="method"]')->length);

        $manager = User::factory()->create(['role' => 'gerente', 'active' => true]);
        $this->actingAs($manager)->get(route('cash_registers.index'))->assertOk()
            ->assertSee('id="open-movement-modal"', false);

        $this->actingAs($this->admin)->postJson(route('cash_registers.close'), [
            'cash_register_id' => $this->shift->id, 'actual_amount' => '100.10',
        ])->assertOk();
        $this->get(route('cash_registers.index'))->assertOk()
            ->assertDontSee('id="open-movement-modal"', false)->assertDontSee('id="movement-form"', false);
        $this->get(route('cash_registers.show', $this->shift))->assertOk()
            ->assertDontSee('id="movement-form"', false)->assertDontSee('id="modal-movement"', false);
    }

    public function test_movement_dialog_reopens_after_validation_without_retaining_the_password(): void
    {
        $index = route('cash_registers.index');
        $url = route('cash_registers.movements.store');
        $wrongPassword = Str::random(24);
        $payload = $this->payload(['admin_password' => $wrongPassword]);

        $this->from($index)->post($url, $payload)->assertRedirect($index)
            ->assertSessionHasErrors('admin_password')
            ->assertSessionHasInput('request_key', $payload['request_key']);
        $this->assertNull(session()->getOldInput('admin_password'));
        $this->assertDatabaseCount('cash_movements', 0);

        $page = $this->get($index)->assertOk()->assertSee('La contraseña de confirmación es incorrecta.')
            ->assertDontSee($wrongPassword);
        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertStringContainsString('open: true', $document->getElementById('modal-movement')->getAttribute('x-data'));
        $this->assertSame($payload['request_key'], $xpath->query('//*[@id="movement-form"]//input[@name="request_key"]')->item(0)->getAttribute('value'));
        $this->assertSame('12.35', $xpath->query('//*[@id="movement-form"]//input[@name="amount"]')->item(0)->getAttribute('value'));
        $this->assertSame(1, $xpath->query('//*[@id="movement-form"]//input[@name="method" and @value="efectivo" and @checked]')->length);
        $this->assertSame('', $xpath->query('//*[@id="movement-form"]//input[@name="admin_password"]')->item(0)->getAttribute('value'));

        $payload['admin_password'] = $this->password;
        $this->from($index)->post($url, $payload)->assertRedirect($index);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->checkBalances('87.75', 1235);

        $this->from($index)->post($url, $payload)->assertRedirect($index)->assertSessionHasErrors('request_key');
        $page = $this->get($index)->assertOk();
        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertStringContainsString('open: false', $document->getElementById('modal-movement')->getAttribute('x-data'));
        $this->assertNotSame($payload['request_key'], $xpath->query('//*[@id="movement-form"]//input[@name="request_key"]')->item(0)->getAttribute('value'));
        $this->assertDatabaseCount('cash_movements', 1);
    }

    public function test_movement_history_matches_turn_sections_and_only_active_originals_can_be_reversed(): void
    {
        $index = route('cash_registers.index');
        $this->get($index)->assertOk()
            ->assertSeeInOrder(['Acciones del turno', 'Gastos registrados', 'Ventas registradas', 'Movimientos del turno'])
            ->assertSee('No hay movimientos registrados en este turno.');

        $this->postJson(route('cash_registers.movements.store'), $this->payload())->assertOk();
        $entry = CashMovement::sole();
        $this->get($index)->assertOk()->assertSee('Traspaso de efectivo a tarjeta')
            ->assertSee('Cambio interno')->assertSee('−$12.35')->assertSee('+$12.35')
            ->assertSee('aria-controls="reverse-movement-'.$entry->id.'"', false)
            ->assertSee('id="reverse-movement-form-'.$entry->id.'"', false);

        $manager = User::factory()->create(['role' => 'gerente', 'active' => true]);
        $this->actingAs($manager)->get($index)->assertOk()
            ->assertDontSee('Corregir con un reverso')->assertDontSee('id="reverse-movement-form-', false);
        $this->actingAs($this->admin)->postJson(route('cash_registers.movements.reverse', $entry), $this->payload())->assertOk();
        $this->get($index)->assertOk()->assertSee('Revertido')->assertSee('Reverso registrado')
            ->assertDontSee('id="reverse-movement-form-', false);

        $this->postJson(route('cash_registers.close'), [
            'cash_register_id' => $this->shift->id, 'actual_amount' => '100.10',
        ])->assertOk();
        $this->get(route('cash_registers.show', $this->shift))->assertOk()
            ->assertSee('Movimientos del turno')->assertSee('Revertido')
            ->assertDontSee('id="reverse-movement-form-', false);
    }

    public function test_reverse_dialog_reopens_only_for_the_failed_entry_and_keeps_no_password(): void
    {
        $index = route('cash_registers.index');
        $this->postJson(route('cash_registers.movements.store'), $this->payload())->assertOk();
        $entry = CashMovement::sole();
        $this->postJson(route('cash_registers.movements.store'), $this->payload(['type' => 'ingreso']))->assertOk();
        $other = CashMovement::latest('id')->firstOrFail();
        $url = route('cash_registers.movements.reverse', $entry);
        $wrongPassword = Str::random(24);
        $payload = $this->payload([
            'correction' => $entry->id, 'reason' => 'Corregir el traspaso', 'admin_password' => $wrongPassword,
        ]);
        $this->from($index)->post($url, $payload)->assertRedirect($index)
            ->assertSessionHasErrors('admin_password')->assertSessionHasInput('request_key', $payload['request_key']);
        $this->assertNull(session()->getOldInput('admin_password'));
        $this->assertDatabaseCount('cash_movements', 2);

        $page = $this->get($index)->assertOk()->assertDontSee($wrongPassword);
        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($document);
        $this->assertStringContainsString('open: true', $document->getElementById('reverse-movement-'.$entry->id)->getAttribute('x-data'));
        $this->assertStringContainsString('open: false', $document->getElementById('reverse-movement-'.$other->id)->getAttribute('x-data'));
        $form = '//*[@id="reverse-movement-form-'.$entry->id.'"]';
        $this->assertSame($payload['request_key'], $xpath->query($form.'//input[@name="request_key"]')->item(0)->getAttribute('value'));
        $this->assertSame('Corregir el traspaso', $xpath->query($form.'//textarea[@name="reason"]')->item(0)->textContent);
        $this->assertSame('', $xpath->query($form.'//input[@name="admin_password"]')->item(0)->getAttribute('value'));

        $payload['admin_password'] = $this->password;
        $this->from($index)->post($url, $payload)->assertRedirect($index);
        $this->assertDatabaseCount('cash_movements', 3);
        $this->checkBalances('112.45', 0);
        $this->get($index)->assertOk()->assertDontSee('id="reverse-movement-form-'.$entry->id.'"', false)
            ->assertSee('id="reverse-movement-form-'.$other->id.'"', false);
    }

    public static function operations(): array
    {
        return [
            ['ingreso', 'efectivo', '112.45', 3000],
            ['ingreso', 'tarjeta', '100.10', 4235],
            ['egreso', 'efectivo', '87.75', 3000],
            ['egreso', 'tarjeta', '100.10', 1765],
            ['traspaso', 'efectivo', '87.75', 4235],
            ['traspaso', 'tarjeta', '112.45', 1765],
        ];
    }

    #[DataProvider('operations')]
    public function test_each_operation_has_one_entry_and_one_audited_inverse(string $type, string $method, string $cash, int $card): void
    {
        $url = route('cash_registers.movements.store');
        $this->postJson($url, $this->payload(['type' => 'ingreso', 'method' => 'tarjeta', 'amount' => '30']))->assertOk();
        $request = $this->payload(compact('type', 'method') + ['user_id' => $this->employee->id, 'amount_cents' => 1]);
        $this->postJson($url, $request)->assertOk();
        $this->postJson($url, $request)->assertUnprocessable();
        $entry = CashMovement::latest('id')->firstOrFail();
        $this->assertSame(1235, $entry->amount_cents);
        $this->assertSame($this->admin->id, $entry->user_id);
        $this->assertNotNull($entry->created_at);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->checkBalances($cash, $card);

        $reverse = route('cash_registers.movements.reverse', $entry);
        $this->postJson($reverse, $this->payload(['amount' => '8000', 'reason' => 'Reverso autorizado']))->assertOk();
        $this->postJson($reverse, $this->payload())->assertUnprocessable();
        $correction = CashMovement::where('reversal_of_id', $entry->id)->sole();
        $this->postJson(route('cash_registers.movements.reverse', $correction), $this->payload())->assertUnprocessable();
        $this->assertSame('Reverso autorizado', $correction->reason);
        $this->assertSame($entry->amount_cents, $correction->amount_cents);
        $this->checkBalances('100.10', 3000);
        $this->assertDatabaseCount('cash_movements', 3);
        $this->assertDatabaseCount('expenses', 0);
        $this->assertNoSale();
    }

    public function test_permissions_and_confirmation_are_required(): void
    {
        $url = route('cash_registers.movements.store');
        $this->postJson($url, $this->payload(['admin_password' => Str::random(20)]))->assertUnprocessable();
        $this->actingAs($this->employee)->postJson($url, $this->payload())->assertForbidden();
        $manager = User::factory()->create(['active' => true, 'role' => 'gerente', 'password' => $this->password]);
        $this->actingAs($manager)->postJson($url, $this->payload())->assertOk();
        $entry = CashMovement::sole();
        $this->assertSame($manager->id, $entry->user_id);
        $this->postJson(route('cash_registers.movements.reverse', $entry), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('cash_movements', 1);
    }

    public function test_invalid_amounts_stale_turns_and_insufficient_funds_leave_no_trace(): void
    {
        foreach ([['amount' => '0'], ['amount' => '-1'], ['amount' => '0.001'], ['amount' => '1e1'],
            ['amount' => '100.11'], ['method' => 'tarjeta'], ['type' => 'gasto'], ['method' => 'puntos'],
            ['reason' => '  '], ['concept' => ''], ['request_key' => 'abc'], ['cash_register_id' => $this->shift->id + 1],
            ['amount' => '99999999.99', 'type' => 'ingreso']] as $changes) {
            $this->postJson(route('cash_registers.movements.store'), $this->payload($changes))->assertUnprocessable();
        }
        $this->assertDatabaseCount('cash_movements', 0);
        $this->checkBalances('100.10', 0);
    }

    public function test_an_insufficient_reverse_preserves_both_balances_and_the_two_existing_entries(): void
    {
        $url = route('cash_registers.movements.store');
        $this->postJson($url, $this->payload())->assertOk();
        $entry = CashMovement::sole();
        $this->postJson($url, $this->payload(['type' => 'egreso', 'method' => 'tarjeta', 'amount' => '0.01']))->assertOk();
        $this->postJson(route('cash_registers.movements.reverse', $entry), $this->payload())->assertUnprocessable();
        $this->checkBalances('87.75', 1234);
        $this->assertDatabaseCount('cash_movements', 2);
        $this->assertSame(1235, $entry->fresh()->amount_cents);
    }

    public function test_card_cancellation_affects_the_internal_card_control_only_once(): void
    {
        $product = $this->manualProduct(4, '7.35');
        $id = $this->postJson(route('pos.store'), [
            'items' => [$this->line($product)], 'payment_method' => 'tarjeta',
        ])->assertOk()->json('order_id');
        $this->postJson(route('cash_registers.movements.store'), $this->payload())->assertOk();
        $this->checkBalances('87.75', 1970);
        $this->postJson(route('cash_registers.cancel_order', $id), [
            'admin_password' => $this->password, 'version' => 0, 'action_type' => 'merma',
            'cancellation_reason' => 'Devolución de terminal',
        ])->assertOk();
        $this->checkBalances('87.75', 1235);
        $this->assertDatabaseCount('cash_movements', 1);
        $this->assertDatabaseCount('order_refund_resolutions', 1);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_failed_update_rolls_back_the_entire_transfer(): void
    {
        $this->failWrite('fail_shift_total', 'UPDATE', 'cash_registers', 'simulated');
        $this->postJson(route('cash_registers.movements.store'), $this->payload())->assertServerError();
        $this->assertDatabaseCount('cash_movements', 0);
        $this->checkBalances('100.10', 0);
    }

    public function test_discounts_expenses_cancellations_and_transfers_reconcile_once_at_close(): void
    {
        $product = $this->manualProduct(5, '31.00');
        $payment = ['items' => [$this->line($product)], 'discount_fixed' => '1.00'];
        $orderId = $this->postJson(route('pos.store'), $payment + ['payment_method' => 'efectivo', 'cash_received' => '30.00'])->assertOk()->json('order_id');
        $this->postJson(route('pos.store'), $payment + ['payment_method' => 'tarjeta'])->assertOk();
        $this->postJson(route('cash_registers.expense'), ['cash_register_id' => $this->shift->id, 'description' => 'Insumos', 'category' => 'Otros', 'amount' => '1.50'])->assertOk();
        $url = route('cash_registers.movements.store');
        $this->postJson($url, $this->payload())->assertOk();
        $this->checkBalances('116.25', 4235);
        $this->postJson(route('cash_registers.cancel_order', $orderId), [
            'admin_password' => $this->password, 'action_type' => 'devolver', 'cancellation_reason' => 'Cancelación de prueba',
            'version' => 0, 'payout_register_id' => $this->shift->id,
        ])->assertOk();
        $this->checkBalances('86.25', 4235);
        $this->get(route('cash_registers.index', ['tickets' => 'cancelado']))->assertOk()
            ->assertViewHas('visibleOrders', fn ($orders) => $orders->sole()->id === $orderId);
        $this->assertSame(4, $product->fresh()->stock);
        $this->postJson(route('cash_registers.close'), ['cash_register_id' => $this->shift->id, 'actual_amount' => '86.25'])->assertOk();
        $snapshot = $this->shift->fresh()->closing_snapshot;
        $this->assertSame('86.25', $snapshot['expected_amount']);
        $this->assertSame('0.00', $snapshot['difference_amount']);
        $this->postJson(route('cash_registers.open'), ['opening_amount' => 50])->assertOk();
        $this->postJson($url, $this->payload())->assertUnprocessable();
        $this->postJson(route('cash_registers.movements.reverse', CashMovement::sole()), $this->payload(['cash_register_id' => CashRegister::onlyOpen()->id]))->assertUnprocessable();
        $this->assertSame($snapshot, $this->shift->fresh()->closing_snapshot);
        $this->get(route('cash_registers.show', $this->shift))->assertOk()->assertSee('Cambio interno')->assertDontSee('Corregir con un reverso');
    }

    public function test_cash_report_html_pdf_and_workbook_share_the_same_signed_values(): void
    {
        $this->postJson(route('cash_registers.movements.store'), $this->payload())->assertOk();
        $report = $this->get(route('reports.cash'))->assertOk()->assertSee('Cambio interno')->assertSee('Tarjeta interna')
            ->assertViewHas('movementCash', '-12.35')->assertViewHas('cardBalance', '12.35')
            ->assertViewHas('salesCashTotal', 0.0)->assertViewHas('expensesTotal', 0.0)->assertViewHas('expectedTotal', 87.75);
        $this->assertStringContainsString('Movimientos de efectivo $-12.35', view('reports.movement-rows', $report->original->getData() + ['pdfMovements' => true])->render());
        $this->get(route('reports.cash.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $file = $this->get(route('reports.cash.excel'))->assertOk()->baseResponse->getFile();
        $binder = Cell::getValueBinder();
        try {
            Cell::setValueBinder(new DefaultValueBinder);
            $book = (new Xlsx)->load($file->getPathname());
            $detail = $book->getSheetByName('Movimientos de turno');
            $this->assertSame('Cambio interno', $detail->getCell('E2')->getValue());
            $this->assertSame(-12.35, $detail->getCell('I2')->getValue());
            $this->assertSame(12.35, $detail->getCell('J2')->getValue());
            $this->assertSame(87.75, $book->getSheetByName('Cortes')->getCell('L2')->getValue());
            $this->assertSame(12.35, $book->getSheetByName('Cortes')->getCell('W2')->getValue());
        } finally {
            Cell::setValueBinder($binder);
            if (isset($book)) {
                $book->disconnectWorksheets();
            }
        }
    }
}
