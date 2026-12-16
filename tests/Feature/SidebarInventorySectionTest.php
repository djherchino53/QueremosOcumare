<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarInventorySectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_live_in_their_own_inventory_section_after_pharmacy(): void
    {
        foreach (['super_admin', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('supplies.index'))
                ->assertOk()
                ->assertSeeInOrder(['Farmacia', 'Control de Insumos', 'Entrega de Medicamentos a Pacientes', 'Inventario', 'Órdenes de Entrada y Salida']);
        }
    }

    public function test_pharmacy_and_nursing_keep_pharmacy_but_not_inventory(): void
    {
        foreach (['pharmacist', 'nurse'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('supplies.index'))
                ->assertOk()
                ->assertSee('Control de Insumos')
                ->assertDontSee('Inventario')
                ->assertDontSee('Órdenes de Entrada y Salida');
        }
    }
}
