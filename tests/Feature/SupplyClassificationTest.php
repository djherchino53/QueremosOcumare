<?php

namespace Tests\Feature;

use App\Actions\RegisterSupplyOrder;
use App\Models\Supply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SupplyClassificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function form()
    {
        return Volt::actingAs($this->admin)->test('supplies.index')->call('openModal');
    }

    private function stock(Supply $supply, int $qty, ?string $expires = '2030-01-01'): void
    {
        (new RegisterSupplyOrder)(
            ['type' => 'in', 'reason' => 'donacion', 'counterpart' => 'Cruz Roja', 'date' => today()->toDateString()],
            [['supply_id' => $supply->id, 'quantity' => $qty, 'lot_number' => 'L1', 'expiration_date' => $expires]],
            $this->admin,
        );
    }

    public function test_creates_a_medication_with_ingredient_strength_and_min_stock(): void
    {
        $this->form()
            ->set('name', 'Amoxicilina cápsulas')
            ->set('type', 'medication')
            ->set('active_ingredient', ' Amoxicilina ')
            ->set('strength', '500')
            ->set('strength_unit', 'mg')
            ->set('min_stock', 25)
            ->call('save')
            ->assertHasNoErrors();

        $s = Supply::sole();
        $this->assertSame(['medication', 'Amoxicilina', 'mg', 25], [$s->type, $s->active_ingredient, $s->strength_unit, $s->min_stock]);
        $this->assertSame('500 mg', $s->strengthLabel());
        $this->assertSame('Medicamento', $s->typeLabel());
    }

    public function test_medication_requires_ingredient_and_strength_with_clear_messages(): void
    {
        $this->form()
            ->set('name', 'Jarabe')
            ->set('type', 'medication')
            ->set('strength_unit', '')
            ->call('save')
            ->assertHasErrors(['active_ingredient' => 'required', 'strength' => 'required', 'strength_unit' => 'required'])
            ->assertSee('Indique el principio activo del medicamento.')
            ->assertSee('Indique la concentración del medicamento (por ejemplo 500).');

        $this->assertSame(0, Supply::count());
    }

    public function test_rejects_invalid_strength_unit_type_and_min_stock(): void
    {
        $this->form()
            ->set('name', 'Paracetamol')
            ->set('type', 'medication')
            ->set('active_ingredient', 'Paracetamol')
            ->set('strength', '0')
            ->set('strength_unit', 'kg')
            ->set('min_stock', -1)
            ->call('save')
            ->assertHasErrors(['strength' => 'gt', 'strength_unit' => 'in', 'min_stock' => 'min']);

        $this->form()->set('name', 'Algo raro')->set('type', 'otro')->call('save')
            ->assertHasErrors(['type' => 'in']);

        $this->form()->set('name', 'Sin tipo')->call('save')
            ->assertHasErrors(['type' => 'required'])
            ->assertSee('Seleccione el tipo de insumo.');
    }

    public function test_non_medication_does_not_need_or_keep_medication_fields(): void
    {
        $this->form()
            ->set('name', 'Bisturí N° 15')
            ->set('type', 'medication')
            ->set('active_ingredient', 'quedó escrito')
            ->set('strength', '5')
            ->set('type', 'surgical_material')
            ->assertDontSee('Principio activo')
            ->call('save')
            ->assertHasNoErrors();

        $s = Supply::sole();
        $this->assertSame('surgical_material', $s->type);
        $this->assertNull($s->active_ingredient);
        $this->assertNull($s->strength);
        $this->assertSame('', $s->strengthLabel());
    }

    public function test_edit_loads_fields_and_existing_unclassified_supply_must_be_classified(): void
    {
        $old = Supply::create(['name' => 'Insumo viejo']);
        $this->assertNull($old->type);
        $this->assertSame('Sin clasificar', $old->typeLabel());
        $this->assertSame(10, $old->fresh()->min_stock); // límite que se usaba antes

        $med = Supply::create(['name' => 'Ibuprofeno', 'type' => 'medication', 'active_ingredient' => 'Ibuprofeno', 'strength' => 2.5, 'strength_unit' => 'ml', 'min_stock' => 7]);
        $this->stock($med, 3, '2031-05-20');

        Volt::actingAs($this->admin)->test('supplies.index')
            ->call('edit', $med->id)
            ->assertSet('type', 'medication')
            ->assertSet('active_ingredient', 'Ibuprofeno')
            ->assertSet('strength', '2.5')
            ->assertSet('strength_unit', 'ml')
            ->assertSet('min_stock', 7)
            ->assertSee('20/05/2031')
            ->call('edit', $old->id)
            ->assertSet('type', '')
            ->call('save')
            ->assertHasErrors(['type' => 'required']);
    }

    public function test_list_shows_type_ingredient_and_restock_against_min_stock(): void
    {
        $low = Supply::create(['name' => 'Amoxicilina', 'type' => 'medication', 'active_ingredient' => 'Amoxicilina trihidrato', 'strength' => 500, 'strength_unit' => 'mg', 'min_stock' => 20]);
        $ok = Supply::create(['name' => 'Guantes', 'type' => 'consumable', 'min_stock' => 5]);
        $this->stock($low, 20); // igual al mínimo: hay que reponer
        $this->stock($ok, 6);   // por encima del mínimo

        $html = Volt::actingAs($this->admin)->test('supplies.index')
            ->assertSee('Amoxicilina trihidrato')
            ->assertSee('500 mg')
            ->assertSee('Consumible')
            ->assertSee('Mínimo: 20')
            ->html();

        $this->assertSame(1, substr_count($html, '>Reponer</span>'));
        $this->assertTrue($low->fresh()->needsRestock(20));
        $this->assertFalse($ok->fresh()->needsRestock(6));
    }

    public function test_filter_by_type_and_search_by_active_ingredient(): void
    {
        Supply::create(['name' => 'Tabletas A', 'type' => 'medication', 'active_ingredient' => 'Losartán', 'strength' => 50, 'strength_unit' => 'mg']);
        Supply::create(['name' => 'Sutura 3-0', 'type' => 'surgical_material']);
        Supply::create(['name' => 'Insumo viejo']);

        Volt::actingAs($this->admin)->test('supplies.index')
            ->set('filterType', 'surgical_material')
            ->assertSee('Sutura 3-0')->assertDontSee('Tabletas A')
            ->set('filterType', 'none')
            ->assertSee('Insumo viejo')->assertDontSee('Sutura 3-0')
            ->set('filterType', '')
            ->set('search', 'losart')
            ->assertSee('Tabletas A')->assertDontSee('Sutura 3-0');
    }

    public function test_entry_order_requires_expiration_only_for_medications(): void
    {
        $med = Supply::create(['name' => 'Omeprazol', 'type' => 'medication', 'active_ingredient' => 'Omeprazol', 'strength' => 20, 'strength_unit' => 'mg']);
        $gauze = Supply::create(['name' => 'Gasas', 'type' => 'medical_supply']);

        $component = Volt::actingAs($this->admin)->test('supply-orders.index')
            ->call('openForm', 'in')
            ->set('reason', 'donacion')
            ->set('counterpart', 'Cruz Roja')
            ->set('lines.0.supply_id', $med->id)
            ->set('lines.0.quantity', 10)
            ->call('addLine')
            ->set('lines.1.supply_id', $gauze->id)
            ->set('lines.1.quantity', 5)
            ->call('save')
            ->assertHasErrors('lines.0.expiration_date')
            ->assertHasNoErrors('lines.1.expiration_date')
            ->assertSee('Indique el vencimiento: Omeprazol es un medicamento.');

        $this->assertSame(0, $med->fresh()->quantity);

        $component->set('lines.0.expiration_date', '2030-06-30')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(10, $med->fresh()->quantity);
        $this->assertSame('2030-06-30', $med->fresh()->expiration_date->toDateString());
        $this->assertSame(5, $gauze->fresh()->quantity);
    }

    public function test_dashboard_counts_supplies_at_or_below_their_min_stock(): void
    {
        $a = Supply::create(['name' => 'A', 'type' => 'consumable', 'min_stock' => 5]);
        $b = Supply::create(['name' => 'B', 'type' => 'consumable', 'min_stock' => 2]);
        $this->stock($a, 5);  // en el mínimo: crítico
        $this->stock($b, 50); // bien

        Volt::actingAs($this->admin)->test('dashboard')->assertViewHas('stats', fn ($stats) => $stats['critical_supplies'] === 1);
    }
}
