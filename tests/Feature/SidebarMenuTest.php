<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_menu_link_has_an_icon_and_the_menu_can_collapse(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('patients.index'))->assertOk();
        $html = $response->getContent();

        $response->assertSeeInOrder(['>Inicio<', '>Cola de Pacientes<', 'Gestión', '>Usuarios<', '>Pacientes<', '>Citas Médicas<',
            'Farmacia', '>Control de Insumos<', 'Inventario', '>Órdenes de Entrada y Salida<', 'Caja', '>Caja y Finanzas<',
            '>Pagos al Personal<', 'Reportes', '>Reportes y Estadísticas<'], false);

        // Un ícono por enlace del menú.
        preg_match('/aria-label="Menú principal">(.*?)<\/nav>/s', $html, $menu);
        $this->assertNotEmpty($menu);
        $this->assertSame(substr_count($menu[1], '<a '), substr_count($menu[1], '<svg'));
        $this->assertGreaterThan(10, substr_count($menu[1], '<a '));

        // Enlace actual marcado, y nombre visible para lectores de pantalla aun contraído.
        $this->assertMatchesRegularExpression('/href="[^"]*\/patients"[^>]*aria-current="page"/', $html);
        $this->assertStringContainsString('<span class="collapsed:md:sr-only">Pacientes</span>', $html);

        // Botón para contraer y estado recordado en el navegador.
        $response->assertSee('Contraer menú')
            ->assertSee('toggleCollapsed()', false)
            ->assertSee("localStorage.getItem('sidebarCollapsed')", false)
            ->assertSee('collapsed:md:w-16', false);
    }

    public function test_menu_still_respects_roles(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'receptionist']))->get(route('dashboard'))
            ->assertSee('>Citas Médicas<', false)
            ->assertSee('>Pacientes<', false)
            ->assertDontSee('>Usuarios<', false)
            ->assertDontSee('>Caja y Finanzas<', false)
            ->assertDontSee('Inventario')
            ->assertDontSee('>Control de Insumos<', false);

        // Farmacia: sin Citas ni Cola, y la sección Gestión solo con Pacientes.
        $this->actingAs(User::factory()->create(['role' => 'pharmacist']))->get(route('supplies.index'))
            ->assertSee('>Control de Insumos<', false)
            ->assertSee('>Entrega de Medicamentos a Pacientes<', false)
            ->assertDontSee('>Cola de Pacientes<', false)
            ->assertDontSee('>Citas Médicas<', false);

        $this->actingAs(User::factory()->create(['role' => 'doctor']))->get(route('dashboard'))
            ->assertSeeInOrder(['>Inicio<', '>Cola de Pacientes<', '>Mi Perfil<'], false)
            ->assertSee('>Historias Médicas<', false)
            ->assertDontSee('>Médicos<', false);
    }
}
