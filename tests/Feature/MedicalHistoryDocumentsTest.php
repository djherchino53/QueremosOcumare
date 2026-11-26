<?php

namespace Tests\Feature;

use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Supply;
use App\Models\SupplyMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class MedicalHistoryDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private Patient $patient;
    private Supply $supply;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->doctor = User::factory()->create(['role' => 'doctor']);
        $this->patient = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-123']);
        $this->supply = Supply::create(['name' => 'Ibuprofeno 400mg']);
        $this->supply->batches()->create(['lot_number' => 'L1', 'expiration_date' => '2030-01-01', 'quantity' => 10]);
        $this->supply->refreshTotals();
    }

    private function createHistory(int $internalQty = 3): MedicalHistory
    {
        Volt::actingAs($this->doctor)
            ->test('medical-histories.index')
            ->call('openModal')
            ->set('patient_id', $this->patient->id)
            ->set('diagnosis', 'Faringitis aguda')
            ->set('treatment', 'Reposo e hidratación')
            ->call('addItem', true)
            ->set('items.0.supply_id', $this->supply->id)
            ->set('items.0.quantity', $internalQty)
            ->set('items.0.indications', '1 tab c/8h')
            ->call('addItem', false)
            ->set('items.1.name', 'Amoxicilina 500mg')
            ->set('uploadType', 'rx')
            ->set('upload', UploadedFile::fake()->create('torax.pdf', 200, 'application/pdf'))
            ->set('certificate_type', 'rest')
            ->set('rest_from', '2026-11-26')
            ->set('rest_to', '2026-11-28')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('printHistoryId', fn ($id) => $id !== null);

        return MedicalHistory::latest('id')->firstOrFail();
    }

    public function test_doctor_saves_history_with_medications_exam_and_rest(): void
    {
        $history = $this->createHistory();

        $this->assertSame($this->supply->id, $history->internalItems()->first()->supply_id);
        $this->assertSame('Ibuprofeno 400mg', $history->internalItems()->first()->name);
        $this->assertSame('Amoxicilina 500mg', $history->externalItems()->first()->name);
        $this->assertSame(3, $history->restDays());

        $attachment = $history->attachments()->first();
        $this->assertSame('rx', $attachment->type);
        Storage::disk('local')->assertExists($attachment->path);

        $this->actingAs($this->doctor)->get(route('medical-attachments.show', $attachment))->assertOk();
    }

    public function test_inventory_item_without_selection_is_rejected(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-histories.index')
            ->call('openModal')
            ->set('patient_id', $this->patient->id)
            ->set('diagnosis', 'Control')
            ->set('treatment', 'Ninguno')
            ->call('addItem', true)
            ->call('save')
            ->assertHasErrors(['items.0.supply_id']);

        $this->assertSame(0, MedicalHistory::count());
    }

    public function test_documents_print_with_their_own_medications(): void
    {
        $history = $this->createHistory();
        $this->actingAs($this->doctor);

        $this->get(route('medical-histories.print', [$history, 'informe']))
            ->assertOk()->assertSee('Informe Médico')->assertSee('Faringitis aguda')->assertSee('Indicaciones Médicas');

        $this->get(route('medical-histories.print', [$history, 'recipe-farmacia']))
            ->assertOk()->assertSee('Ibuprofeno 400mg')->assertDontSee('Amoxicilina 500mg')->assertSee('Comprobante de retiro');

        $this->get(route('medical-histories.print', [$history, 'recipe-externo']))
            ->assertOk()->assertSee('Amoxicilina 500mg')->assertDontSee('Ibuprofeno 400mg');

        $this->get(route('medical-histories.print', [$history, 'constancia']))
            ->assertOk()->assertSee('Reposo Médico')->assertSee('3 día(s)');
    }

    public function test_print_all_includes_every_available_document(): void
    {
        $history = $this->createHistory();

        // Los 4 documentos en sus cuadrantes, en orden fijo.
        $this->actingAs($this->doctor)->get(route('medical-histories.print', [$history, 'todos']))
            ->assertOk()
            ->assertSeeInOrder(['data-doc="informe"', 'data-doc="recipe-farmacia"', 'data-doc="recipe-externo"', 'data-doc="constancia"'], false)
            ->assertSee('Faringitis aguda')
            ->assertSee('Amoxicilina 500mg')
            ->assertSee('3 día(s)');

        // Selección: solo informe y constancia; los récipes quedan en blanco.
        $this->get(route('medical-histories.print', [$history, 'constancia,informe']))
            ->assertOk()
            ->assertSeeInOrder(['data-doc="informe"', 'data-doc="constancia"'], false)
            ->assertDontSee('data-doc="recipe-farmacia"', false)
            ->assertDontSee('Farmacia Externa');

        $this->get(route('medical-histories.print', [$history, 'informe,inventado']))->assertNotFound();

        // Sin récipe externo ni constancia, "todos" solo trae lo que aplica.
        $history->externalItems()->delete();
        $history->update(['certificate_type' => null]);
        $this->get(route('medical-histories.print', [$history, 'todos']))
            ->assertOk()->assertSee('data-doc="recipe-farmacia"', false)->assertDontSee('data-doc="constancia"', false);
        $this->get(route('medical-histories.print', [$history, 'constancia']))->assertNotFound();

        $pharmacist = User::factory()->create(['role' => 'pharmacist']);
        $this->actingAs($pharmacist)->get(route('medical-histories.print', [$history, 'todos']))->assertForbidden();
    }

    public function test_other_doctor_cannot_print_or_download(): void
    {
        $history = $this->createHistory();
        $other = User::factory()->create(['role' => 'doctor']);

        $this->actingAs($other)->get(route('medical-histories.print', [$history, 'informe']))->assertForbidden();
        $this->actingAs($other)->get(route('medical-attachments.show', $history->attachments()->first()))->assertForbidden();
    }

    public function test_only_treating_doctor_and_admins_can_print(): void
    {
        $history = $this->createHistory();

        foreach (['pharmacist', 'nurse', 'receptionist'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('medical-histories.print', [$history, 'recipe-farmacia']))->assertForbidden();
        }

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('medical-histories.print', [$history, 'todos']))->assertOk();
    }

    public function test_nurse_note_does_not_offer_printing(): void
    {
        $nurse = User::factory()->create(['role' => 'nurse']);

        Volt::actingAs($nurse)->test('medical-histories.index')
            ->call('openModal')
            ->set('patient_id', $this->patient->id)
            ->set('diagnosis', 'Signos vitales estables')
            ->set('treatment', 'Ninguna')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('printHistoryId', null);

        $history = MedicalHistory::firstOrFail();
        $this->actingAs($nurse)->get(route('medical-histories.print', [$history, 'informe']))->assertForbidden();
    }

    public function test_pharmacist_delivers_recipe_and_stock_is_discounted(): void
    {
        $history = $this->createHistory(3);
        $pharmacist = User::factory()->create(['role' => 'pharmacist']);

        Volt::actingAs($pharmacist)->test('prescriptions.index')
            ->assertSee('Ana Pérez')
            ->call('deliver', $history->id);

        $this->assertSame(7, $this->supply->fresh()->quantity);
        $this->assertNotNull($history->internalItems()->first()->delivered_at);
        $this->assertDatabaseHas('supply_movements', [
            'supply_id' => $this->supply->id, 'patient_id' => $this->patient->id, 'type' => 'out', 'quantity' => 3,
        ]);

        // Una segunda entrega no vuelve a descontar.
        Volt::actingAs($pharmacist)->test('prescriptions.index')->call('deliver', $history->id);
        $this->assertSame(7, $this->supply->fresh()->quantity);
        $this->assertSame(1, SupplyMovement::count());
    }

    public function test_supplies_page_no_longer_delivers_to_patients(): void
    {
        $pharmacist = User::factory()->create(['role' => 'pharmacist']);

        Volt::actingAs($pharmacist)->test('supplies.index')
            ->assertSee('Ibuprofeno 400mg')
            ->assertDontSee('Entregar a Paciente');

        $this->actingAs($pharmacist)->get(route('prescriptions.index'))
            ->assertOk()->assertSee('Entrega de Medicamentos a Pacientes');
    }

    public function test_delivery_is_blocked_without_enough_stock(): void
    {
        $history = $this->createHistory(15);
        $pharmacist = User::factory()->create(['role' => 'pharmacist']);

        Volt::actingAs($pharmacist)->test('prescriptions.index')->call('deliver', $history->id);

        $this->assertSame(10, $this->supply->fresh()->quantity);
        $this->assertNull($history->internalItems()->first()->delivered_at);
        $this->assertSame(0, SupplyMovement::count());
    }

    public function test_editing_keeps_delivered_items(): void
    {
        $history = $this->createHistory(2);
        $pharmacist = User::factory()->create(['role' => 'pharmacist']);
        Volt::actingAs($pharmacist)->test('prescriptions.index')->call('deliver', $history->id);

        Volt::actingAs($this->doctor)->test('medical-histories.index')
            ->call('edit', $history->id)
            ->call('removeItem', 0) // entregado: no se quita
            ->call('removeItem', 1) // externo: sí
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, $history->prescriptionItems()->count());
        $this->assertNotNull($history->prescriptionItems()->first()->delivered_at);
    }
}
