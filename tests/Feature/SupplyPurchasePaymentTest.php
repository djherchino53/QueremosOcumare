<?php

namespace Tests\Feature;

use App\Actions\RegisterSupplyOrder;
use App\Models\CashMovement;
use App\Models\Supply;
use App\Models\SupplyOrder;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SupplyPurchasePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $pharmacist;
    private Supply $supply;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-15 15:00', 'America/Caracas')->utc());
        $this->pharmacist = User::factory()->create(['role' => 'pharmacist']);
        $this->supply = Supply::create(['name' => 'Gasas estériles', 'type' => 'medical_supply']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Formulario de compra con proveedor, factura y una línea; falta el pago. */
    private function purchaseForm()
    {
        return Volt::actingAs($this->pharmacist)->test('supply-orders.index')
            ->call('openForm', 'in')
            ->set('reason', 'compra')
            ->set('counterpart', 'Droguería Central')
            ->set('reference', 'F-0042')
            ->set('lines.0.supply_id', $this->supply->id)
            ->set('lines.0.quantity', 10);
    }

    public function test_purchase_by_pago_movil_saves_payment_and_cash_expense(): void
    {
        $this->purchaseForm()
            ->assertSee('Pago de la compra')
            ->assertSee('N° de factura')
            ->set('total_amount', '150.50')
            ->set('payment_method', 'Pago Móvil')
            ->assertSee('N° de pago móvil')
            ->call('save')
            ->assertHasErrors(['payment_reference' => 'required'])
            ->assertSee('Indique el número de referencia del Pago Móvil.')
            ->set('payment_reference', '00123456')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Egreso registrado en Caja')
            ->assertSee('$150.50');

        $order = SupplyOrder::sole();
        $this->assertSame(['150.50', 'Pago Móvil', '00123456'], [$order->total_amount, $order->payment_method, $order->payment_reference]);

        $cash = CashMovement::sole();
        $this->assertSame($cash->id, $order->cash_movement_id);
        $this->assertSame(['out', 'supply_purchase', 'Pago Móvil (Ref: 00123456)', '2026-12-15'],
            [$cash->type, $cash->category, $cash->payment_method, $cash->date->toDateString()]);
        $this->assertEquals(150.50, $cash->amount);
        $this->assertSame('Compra de insumos ' . $order->folio() . ' · Proveedor: Droguería Central · Factura F-0042', $cash->description);
        $this->assertSame(10, $this->supply->fresh()->quantity);
    }

    public function test_cash_payment_needs_no_reference_and_switching_back_clears_it(): void
    {
        $this->purchaseForm()
            ->set('total_amount', '80')
            ->set('payment_method', 'Transferencia')
            ->set('payment_reference', '999')
            ->set('payment_method', 'Efectivo')
            ->assertSet('payment_reference', null)
            ->assertDontSee('N° de transferencia')
            ->call('save')
            ->assertHasNoErrors();

        $order = SupplyOrder::sole();
        $this->assertSame(['Efectivo', null], [$order->payment_method, $order->payment_reference]);
        $this->assertSame('Efectivo', CashMovement::sole()->payment_method);
    }

    public function test_amount_must_be_a_positive_number(): void
    {
        foreach (['' => 'required', '0' => 'min', '-5' => 'min', 'abc' => 'numeric', '100000000' => 'max'] as $amount => $rule) {
            $this->purchaseForm()
                ->set('total_amount', $amount)
                ->call('save')
                ->assertHasErrors(['total_amount' => $rule]);
        }
        $this->assertSame(0, SupplyOrder::count());
        $this->assertSame(0, CashMovement::count());
    }

    public function test_donations_and_exits_ask_no_payment_and_touch_no_cash(): void
    {
        // Donación: no aparece la sección y aunque quede un monto escrito, no se guarda.
        Volt::actingAs($this->pharmacist)->test('supply-orders.index')
            ->call('openForm', 'in')
            ->set('reason', 'compra')
            ->set('total_amount', '50')
            ->set('reason', 'donacion')
            ->assertDontSee('Pago de la compra')
            ->set('counterpart', 'Cruz Roja')
            ->set('lines.0.supply_id', $this->supply->id)
            ->set('lines.0.quantity', 5)
            ->call('save')
            ->assertHasNoErrors();

        $donation = SupplyOrder::sole();
        $this->assertNull($donation->total_amount);
        $this->assertNull($donation->payment_method);

        // Salida: tampoco.
        Volt::actingAs($this->pharmacist)->test('supply-orders.index')
            ->call('openForm', 'out')
            ->set('reason', 'ajuste')
            ->assertDontSee('Pago de la compra')
            ->set('lines.0.supply_id', $this->supply->id)
            ->set('lines.0.quantity', 2)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, CashMovement::count());
    }

    public function test_leaving_purchase_clears_payment_errors(): void
    {
        $this->purchaseForm()
            ->call('save')
            ->assertHasErrors(['total_amount'])
            ->set('reason', 'donacion')
            ->assertHasNoErrors(['total_amount', 'payment_method', 'payment_reference']);
    }

    public function test_action_refuses_purchase_without_payment_and_saves_nothing(): void
    {
        $register = new RegisterSupplyOrder;
        $line = [['supply_id' => $this->supply->id, 'quantity' => 3]];
        $base = ['type' => 'in', 'reason' => 'compra', 'counterpart' => 'Droguería', 'date' => '2026-12-15'];

        foreach ([
            $base,
            $base + ['total_amount' => 10, 'payment_method' => 'Bitcoin'],
            $base + ['total_amount' => 10, 'payment_method' => 'Transferencia', 'payment_reference' => '  '],
        ] as $data) {
            try {
                $register($data, $line, $this->pharmacist);
                $this->fail('Debió rechazar la compra sin pago válido.');
            } catch (DomainException) {
            }
        }

        $this->assertSame(0, SupplyOrder::count());
        $this->assertSame(0, CashMovement::count());
        $this->assertSame(0, $this->supply->fresh()->quantity);
    }

    public function test_payment_shows_in_list_print_and_cash(): void
    {
        $order = (new RegisterSupplyOrder)(
            ['type' => 'in', 'reason' => 'compra', 'counterpart' => 'Droguería Central', 'reference' => 'F-7', 'date' => '2026-12-15',
             'total_amount' => '75.25', 'payment_method' => 'Transferencia', 'payment_reference' => 'TR-555'],
            [['supply_id' => $this->supply->id, 'quantity' => 4]],
            $this->pharmacist,
        );

        Volt::actingAs($this->pharmacist)->test('supply-orders.index')
            ->assertSee('$75.25 · Transferencia (Ref: TR-555)')
            ->assertSee('Factura F-7')
            ->set('search', 'TR-555')
            ->assertSee($order->folio());

        $this->actingAs($this->pharmacist)->get(route('supply-orders.print', $order))
            ->assertOk()
            ->assertSee('N° de factura')
            ->assertSee('$75.25')
            ->assertSee('Transferencia (Ref: TR-555)');

        $admin = User::factory()->create(['role' => 'admin']);
        Volt::actingAs($admin)->test('cash.index')
            ->set('filterCategory', 'supply_purchase')
            ->assertSee('Compra de insumos ' . $order->folio())
            ->assertSee('Transferencia (Ref: TR-555)')
            ->assertSee('75.25');
    }
}
