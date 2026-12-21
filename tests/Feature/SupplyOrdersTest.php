<?php

namespace Tests\Feature;

use App\Actions\DeliverPrescription;
use App\Actions\RegisterSupplyOrder;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Supply;
use App\Models\SupplyMovement;
use App\Models\SupplyOrder;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SupplyOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $pharmacist;
    private User $admin; // Inventario (órdenes) es solo de administración
    private Supply $supply;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-26 15:00', 'America/Caracas')->utc());

        $this->pharmacist = User::factory()->create(['role' => 'pharmacist']);
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->supply = Supply::create(['name' => 'Amoxicilina 500mg']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function entry(array $lines, string $reason = 'donacion', ?string $counterpart = 'Cruz Roja'): SupplyOrder
    {
        return (new RegisterSupplyOrder)(
            ['type' => 'in', 'reason' => $reason, 'counterpart' => $counterpart, 'reference' => 'ACTA-1', 'date' => '2026-11-26'],
            $lines,
            $this->admin,
        );
    }

    private function exit(array $lines, string $reason = 'ajuste'): SupplyOrder
    {
        return (new RegisterSupplyOrder)(
            ['type' => 'out', 'reason' => $reason, 'counterpart' => $reason === 'traslado' ? 'Hospital X' : null, 'date' => '2026-11-26'],
            $lines,
            $this->admin,
        );
    }

    /** Tres lotes: vencido (5), vence en enero (10), vence en 2028 (20). */
    private function stockThreeLots(): void
    {
        $this->entry([
            ['supply_id' => $this->supply->id, 'quantity' => 20, 'lot_number' => 'C', 'expiration_date' => '2028-01-01'],
            ['supply_id' => $this->supply->id, 'quantity' => 5, 'lot_number' => 'A', 'expiration_date' => '2026-10-01'],
            ['supply_id' => $this->supply->id, 'quantity' => 10, 'lot_number' => 'B', 'expiration_date' => '2027-01-15'],
        ]);
    }

    private function lot(string $lot): int
    {
        return $this->supply->batches()->where('lot_number', $lot)->value('quantity');
    }

    public function test_entry_order_creates_batches_movements_and_totals(): void
    {
        $order = $this->entry([
            ['supply_id' => $this->supply->id, 'quantity' => 30, 'lot_number' => 'L-77', 'expiration_date' => '2027-06-30'],
        ]);

        $this->assertSame('OE-' . str_pad($order->id, 6, '0', STR_PAD_LEFT), $order->folio());
        $this->supply->refresh();
        $this->assertSame(30, $this->supply->quantity);
        $this->assertSame('2027-06-30', $this->supply->expiration_date->format('Y-m-d'));
        $this->assertDatabaseHas('supply_movements', [
            'supply_order_id' => $order->id, 'type' => 'in', 'quantity' => 30, 'reason' => 'Donación',
        ]);

        // Mismo lote y vencimiento: se suma al lote existente.
        $this->entry([['supply_id' => $this->supply->id, 'quantity' => 5, 'lot_number' => 'L-77', 'expiration_date' => '2027-06-30']]);
        $this->assertSame(1, $this->supply->batches()->count());
        $this->assertSame(35, $this->supply->fresh()->quantity);
    }

    public function test_exit_takes_first_expiring_lot_including_expired_for_adjustments(): void
    {
        $this->stockThreeLots();

        $order = $this->exit([['supply_id' => $this->supply->id, 'quantity' => 8]], 'ajuste');

        $this->assertSame(0, $this->lot('A'));  // vencido, sale primero
        $this->assertSame(7, $this->lot('B'));
        $this->assertSame(20, $this->lot('C'));
        $this->assertSame(27, $this->supply->fresh()->quantity);
        $this->assertSame(2, $order->items()->count()); // una línea por lote afectado
        $this->assertStringStartsWith('OS-', $order->folio());
    }

    public function test_entries_and_exits_have_their_own_consecutive_numbers(): void
    {
        $line = [['supply_id' => $this->supply->id, 'quantity' => 5]];

        $this->assertSame('OE-000001', $this->entry($line)->folio());
        $this->assertSame('OS-000001', $this->exit([['supply_id' => $this->supply->id, 'quantity' => 1]])->folio());
        $this->assertSame('OE-000002', $this->entry($line)->folio());
        $this->assertSame('OS-000002', $this->exit([['supply_id' => $this->supply->id, 'quantity' => 1]])->folio());
    }

    public function test_exit_from_specific_lot(): void
    {
        $this->stockThreeLots();
        $lotC = $this->supply->batches()->where('lot_number', 'C')->value('id');

        $this->exit([['supply_id' => $this->supply->id, 'quantity' => 4, 'supply_batch_id' => $lotC]], 'danado');

        $this->assertSame(16, $this->lot('C'));
        $this->assertSame(5, $this->lot('A'));
    }

    public function test_transfer_never_sends_expired_stock(): void
    {
        $this->stockThreeLots();

        $this->exit([['supply_id' => $this->supply->id, 'quantity' => 12]], 'traslado');

        $this->assertSame(5, $this->lot('A'));   // vencido intacto
        $this->assertSame(0, $this->lot('B'));
        $this->assertSame(18, $this->lot('C'));
    }

    public function test_insufficient_stock_saves_nothing(): void
    {
        $this->stockThreeLots();
        $ordersBefore = SupplyOrder::count();
        $movementsBefore = SupplyMovement::count();

        try {
            $this->exit([['supply_id' => $this->supply->id, 'quantity' => 36]]);
            $this->fail('Debió rechazar la salida');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Stock insuficiente', $e->getMessage());
        }

        $this->assertSame($ordersBefore, SupplyOrder::count());
        $this->assertSame($movementsBefore, SupplyMovement::count());
        $this->assertSame(35, $this->supply->fresh()->quantity);
    }

    public function test_patient_delivery_skips_expired_lots(): void
    {
        $this->stockThreeLots();
        $doctor = User::factory()->create(['role' => 'doctor']);
        $patient = Patient::create(['name' => 'Ana', 'dni' => 'V-1']);
        $history = MedicalHistory::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'diagnosis' => 'x', 'treatment' => 'y', 'date' => '2026-11-26']);
        $history->prescriptionItems()->create(['supply_id' => $this->supply->id, 'name' => 'Amoxicilina 500mg', 'quantity' => 12]);

        $this->assertNull((new DeliverPrescription)($history->id, $this->pharmacist));

        $this->assertSame(5, $this->lot('A'));   // el vencido no se entrega
        $this->assertSame(0, $this->lot('B'));
        $this->assertSame(18, $this->lot('C'));

        // Solo quedan 18 entregables (+5 vencidos): pedir 20 falla y no toca nada.
        $history2 = MedicalHistory::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'diagnosis' => 'x', 'treatment' => 'y', 'date' => '2026-11-26']);
        $history2->prescriptionItems()->create(['supply_id' => $this->supply->id, 'name' => 'Amoxicilina 500mg', 'quantity' => 20]);
        $this->assertStringContainsString('Stock insuficiente', (new DeliverPrescription)($history2->id, $this->pharmacist));
        $this->assertSame(23, $this->supply->fresh()->quantity);
    }

    public function test_form_registers_entry_and_validates(): void
    {
        Volt::actingAs($this->admin)->test('supply-orders.index')
            ->call('openForm', 'in')
            ->set('reason', 'compra')
            ->set('lines.0.supply_id', $this->supply->id)
            ->set('lines.0.quantity', 12)
            ->set('lines.0.lot_number', 'X1')
            ->set('lines.0.expiration_date', '2027-03-01')
            ->call('save')
            ->assertHasErrors(['counterpart', 'total_amount']) // compra exige proveedor y monto
            ->set('counterpart', 'Droguería Central')
            ->set('total_amount', '120')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('savedOrderId', fn ($id) => $id !== null);

        $this->assertSame(12, $this->supply->fresh()->quantity);
        $order = SupplyOrder::firstOrFail();

        $this->actingAs($this->admin)->get(route('supply-orders.print', $order))
            ->assertSee('images/logo.png', false)
            ->assertOk()->assertSee($order->folio())->assertSee('Droguería Central')->assertSee('X1');
    }

    public function test_form_shows_stock_error_on_exit(): void
    {
        Volt::actingAs($this->admin)->test('supply-orders.index')
            ->call('openForm', 'out')
            ->set('reason', 'vencido')
            ->set('lines.0.supply_id', $this->supply->id)
            ->set('lines.0.quantity', 3)
            ->call('save')
            ->assertHasErrors(['lines']);

        $this->assertSame(0, SupplyOrder::count());
    }

    public function test_only_admins_manage_orders(): void
    {
        $order = $this->entry([['supply_id' => $this->supply->id, 'quantity' => 1]]);

        foreach (['pharmacist', 'doctor', 'nurse', 'receptionist'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('supply-orders.index'))->assertForbidden();
            $this->actingAs($user)->get(route('supply-orders.print', $order))->assertForbidden();
            // Tampoco sin pasar por la ruta: el componente y la acción también lo impiden.
            Volt::actingAs($user)->test('supply-orders.index')->assertForbidden();
            try {
                (new RegisterSupplyOrder)(['type' => 'in', 'reason' => 'ajuste', 'date' => '2026-11-26'], [['supply_id' => $this->supply->id, 'quantity' => 1]], $user);
                $this->fail("$role no debería registrar órdenes.");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        foreach (['super_admin', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('supply-orders.index'))->assertOk();
            $this->actingAs($user)->get(route('supply-orders.print', $order))->assertOk();
        }
        $this->assertSame(1, SupplyOrder::count());
    }

    public function test_pharmacy_sees_supplies_without_order_buttons_or_links(): void
    {
        $order = $this->entry([['supply_id' => $this->supply->id, 'quantity' => 3]]);

        Volt::actingAs($this->pharmacist)->test('supplies.index')
            ->assertSee('Nuevo insumo')
            ->assertDontSee('+ Orden de entrada')
            ->assertDontSee('− Orden de salida')
            ->assertSee($order->folio())
            ->assertDontSeeHtml(route('supply-orders.print', $order));

        Volt::actingAs($this->admin)->test('supplies.index')
            ->assertSee('+ Orden de entrada')
            ->assertSeeHtml(route('supply-orders.print', $order));
    }

    public function test_supply_catalog_no_longer_edits_quantity(): void
    {
        $this->stockThreeLots();
        $admin = User::factory()->create(['role' => 'admin']);

        Volt::actingAs($admin)->test('supplies.index')
            ->assertSee('Amoxicilina 500mg')
            ->assertSee('vencido(s) por desincorporar')
            ->call('edit', $this->supply->id)
            ->set('name', 'Amoxicilina 500mg cápsulas')
            ->set('type', 'medication')
            ->set('active_ingredient', 'Amoxicilina')
            ->set('strength', '500')
            ->set('strength_unit', 'mg')
            ->call('save')
            ->assertHasNoErrors()
            // Con movimientos no se puede borrar.
            ->call('delete', $this->supply->id);

        $this->supply->refresh();
        $this->assertSame('Amoxicilina 500mg cápsulas', $this->supply->name);
        $this->assertSame(35, $this->supply->quantity);

        // Insumo nuevo: se crea sin existencia.
        Volt::actingAs($this->pharmacist)->test('supplies.index')
            ->call('openModal')->set('name', 'Gasas estériles')->set('type', 'medical_supply')->call('save')->assertHasNoErrors();
        $this->assertSame(0, Supply::where('name', 'Gasas estériles')->value('quantity'));
    }
}
