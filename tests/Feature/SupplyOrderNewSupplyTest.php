<?php

namespace Tests\Feature;

use App\Models\Supply;
use App\Models\SupplyOrder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SupplyOrderNewSupplyTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00', 'America/Caracas')->utc());
        $this->manager = User::factory()->create(['role' => 'admin']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function entryForm()
    {
        return Volt::actingAs($this->manager)->test('supply-orders.index')
            ->call('openForm', 'in')
            ->set('reason', 'donacion')
            ->set('counterpart', 'Cruz Roja');
    }

    public function test_creates_a_classified_medication_and_registers_its_stock(): void
    {
        $form = $this->entryForm()
            ->assertSee('+ Nuevo insumo')
            ->assertSee('¿No está en la lista? Crear insumo')
            ->call('openNewSupply')
            ->assertSee('Nuevo insumo')
            ->set('newSupply.name', 'Amoxicilina 500 mg cápsulas')
            ->set('newSupply.type', 'medication')
            ->assertSee('Principio activo')
            ->set('newSupply.active_ingredient', 'Amoxicilina')
            ->set('newSupply.strength', '500')
            ->set('newSupply.strength_unit', 'mg')
            ->set('newSupply.min_stock', 20)
            ->call('createSupply')
            ->assertHasNoErrors()
            ->assertSet('showNewSupply', false)
            ->assertSee('Insumo "Amoxicilina 500 mg cápsulas" (Medicamento) creado y agregado a la orden.');

        $supply = Supply::sole();
        $this->assertSame(
            ['medication', 'Amoxicilina', '500.00', 'mg', 20, 0],
            [$supply->type, $supply->active_ingredient, $supply->strength, $supply->strength_unit, $supply->min_stock, $supply->quantity],
        );
        $form->assertSet('lines.0.supply_id', $supply->id);

        // Es medicamento: la orden exige el vencimiento del lote; con él, entra la existencia.
        $form->set('lines.0.quantity', 30)
            ->call('save')
            ->assertHasErrors('lines.0.expiration_date')
            ->set('lines.0.expiration_date', '2028-01-31')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(30, $supply->fresh()->quantity);
        $this->assertSame(1, SupplyOrder::count());
    }

    public function test_non_medication_keeps_no_medication_data(): void
    {
        $this->entryForm()
            ->call('openNewSupply')
            ->set('newSupply.name', 'Gasas estériles 10x10')
            ->set('newSupply.type', 'medication')
            ->set('newSupply.active_ingredient', 'Algo')
            ->set('newSupply.strength', '5')
            ->set('newSupply.type', 'medical_supply')
            ->assertDontSee('Principio activo')
            ->call('createSupply')
            ->assertHasNoErrors();

        $supply = Supply::sole();
        $this->assertSame(['medical_supply', null, null, null, 10],
            [$supply->type, $supply->active_ingredient, $supply->strength, $supply->strength_unit, $supply->min_stock]);
    }

    public function test_validation_uses_the_same_rules_and_messages_as_supply_control(): void
    {
        $this->entryForm()
            ->call('openNewSupply')
            ->set('newSupply.name', 'Ab')
            ->set('newSupply.min_stock', -1)
            ->call('createSupply')
            ->assertHasErrors(['newSupply.name' => 'min', 'newSupply.type' => 'required', 'newSupply.min_stock' => 'min'])
            ->assertSee('El nombre debe tener al menos 3 caracteres.')
            ->assertSee('Seleccione el tipo de insumo.')
            ->set('newSupply.name', 'Ibuprofeno 400 mg')
            ->set('newSupply.type', 'medication')
            ->set('newSupply.min_stock', 5)
            ->call('createSupply')
            ->assertHasErrors(['newSupply.active_ingredient' => 'required', 'newSupply.strength' => 'required'])
            ->assertSee('Indique el principio activo del medicamento.')
            // Al cambiar el tipo, los avisos de medicamento se van; Cancelar cierra sin crear nada.
            ->set('newSupply.type', 'consumable')
            ->assertHasNoErrors(['newSupply.active_ingredient', 'newSupply.strength'])
            ->call('cancelNewSupply')
            ->assertSet('showNewSupply', false)
            ->assertHasNoErrors();

        $this->assertSame(0, Supply::count());
    }

    public function test_refuses_a_name_already_in_the_catalog(): void
    {
        $existing = Supply::create(['name' => 'Alcohol isopropílico', 'type' => 'consumable']);

        $this->entryForm()
            ->call('openNewSupply')
            ->set('newSupply.name', '  alcohol   ISOPROPÍLICO ')
            ->set('newSupply.type', 'consumable')
            ->call('createSupply')
            ->assertHasErrors('newSupply.name')
            ->assertSee('Ya existe "Alcohol isopropílico" en el catálogo');

        $this->assertSame([$existing->id], Supply::pluck('id')->all());
    }

    public function test_new_supply_goes_to_the_chosen_line_or_a_new_one(): void
    {
        $other = Supply::create(['name' => 'Jeringas 5 ml', 'type' => 'medical_supply']);

        $form = $this->entryForm()
            ->call('addLine')
            ->set('lines.0.supply_id', $other->id)
            // Desde el enlace de la línea 2.
            ->call('openNewSupply', 1)
            ->set('newSupply.name', 'Guantes de látex')
            ->set('newSupply.type', 'medical_supply')
            ->call('createSupply')
            ->assertHasNoErrors()
            ->assertSet('lines.0.supply_id', $other->id);
        $gloves = Supply::where('name', 'Guantes de látex')->sole();
        $form->assertSet('lines.1.supply_id', $gloves->id);

        // Sin líneas vacías: se agrega una línea nueva para el insumo.
        $form->call('openNewSupply')
            ->set('newSupply.name', 'Tapabocas')
            ->set('newSupply.type', 'consumable')
            ->call('createSupply')
            ->assertHasNoErrors()
            ->assertCount('lines', 3)
            ->assertSet('lines.2.supply_id', Supply::where('name', 'Tapabocas')->value('id'));
    }

    public function test_exit_orders_do_not_offer_creating_supplies(): void
    {
        Volt::actingAs($this->manager)->test('supply-orders.index')
            ->call('openForm', 'out')
            ->assertDontSee('+ Nuevo insumo')
            ->assertDontSee('Crear insumo')
            ->call('openNewSupply')
            ->assertStatus(404);
    }

    public function test_supply_control_still_creates_with_the_shared_rules(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        Volt::actingAs($admin)->test('supplies.index')
            ->call('openModal')
            ->set('name', 'Paracetamol 500 mg')
            ->set('type', 'medication')
            ->call('save')
            ->assertHasErrors(['active_ingredient' => 'required'])
            ->set('active_ingredient', 'Paracetamol')
            ->set('strength', '500')
            ->call('save')
            ->assertHasNoErrors();

        $supply = Supply::sole();
        $this->assertSame(['Paracetamol', '500.00', 'mg', null],
            [$supply->active_ingredient, $supply->strength, $supply->strength_unit, $supply->description]);
    }

    public function test_type_filter_narrows_the_supply_list_and_keeps_chosen_ones(): void
    {
        $amoxi = Supply::create(['name' => 'Amoxicilina 500 mg', 'type' => 'medication', 'active_ingredient' => 'Amoxicilina', 'strength' => 500, 'strength_unit' => 'mg']);
        $gauze = Supply::create(['name' => 'Gasas estériles', 'type' => 'medical_supply']);
        $old = Supply::create(['name' => 'Algodón viejo']); // sin clasificar
        $option = fn (Supply $s) => '<option value="' . $s->id . '">' . e($s->name);

        $form = $this->entryForm()
            ->assertSeeHtml('id="line-type-filter"')
            ->assertSeeHtml($option($amoxi))->assertSeeHtml($option($gauze))->assertSeeHtml($option($old))
            ->set('lineTypeFilter', 'medical_supply')
            ->assertDontSeeHtml($option($amoxi))->assertSeeHtml($option($gauze))->assertDontSeeHtml($option($old))
            ->set('lineTypeFilter', 'none')
            ->assertDontSeeHtml($option($gauze))->assertSeeHtml($option($old))
            // Un insumo ya elegido sigue en la lista aunque el filtro sea de otro tipo.
            ->set('lineTypeFilter', 'medication')
            ->set('lines.0.supply_id', $amoxi->id)
            ->set('lineTypeFilter', 'consumable')
            ->assertSeeHtml($option($amoxi))
            ->assertDontSeeHtml($option($gauze))
            ->assertSet('lines.0.supply_id', $amoxi->id);

        // El filtro no cambia lo que se guarda.
        $form->set('lines.0.quantity', 2)->set('lines.0.expiration_date', '2028-01-01')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(2, $amoxi->fresh()->quantity);
    }

    public function test_new_supply_starts_with_the_filtered_type_and_filter_resets_on_new_order(): void
    {
        $this->entryForm()
            ->set('lineTypeFilter', 'surgical_material')
            ->call('openNewSupply')
            ->assertSet('newSupply.type', 'surgical_material')
            ->set('lineTypeFilter', 'none')
            ->call('openNewSupply')
            ->assertSet('newSupply.type', '')
            ->call('openForm', 'in')
            ->assertSet('lineTypeFilter', '');
    }
}
