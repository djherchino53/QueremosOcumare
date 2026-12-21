<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AppointmentsListTimeColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_single_day_shows_only_the_time_and_other_filters_show_the_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00'));
        $doctor = User::factory()->create(['role' => 'doctor']);
        Appointment::create([
            'patient_id' => Patient::create(['name' => 'Ingri Liendo', 'dni' => '6256104'])->id,
            'doctor_id' => $doctor->id, 'date' => '2026-12-21', 'time' => '14:07:00', 'status' => 'pending', 'price' => 15,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        // Un solo día (en SQLite la fecha guarda hora, así que se fija el día con la propiedad y se revisa el encabezado).
        Volt::actingAs($admin)->test('appointments.index')
            ->assertViewHas('singleDay', true)
            ->assertSeeHtml('Hora</th>')
            ->assertDontSeeHtml('Fecha/Hora</th>');

        // Varios días (mes): fecha y hora, sin segundos.
        Volt::actingAs($admin)->test('appointments.index')
            ->set('filterDate', '')
            ->assertViewHas('singleDay', false)
            ->assertSeeHtml('Fecha/Hora</th>')
            ->assertSee('21/12/2026')
            ->assertSee('14:07')
            ->assertDontSee('14:07:00');

        // Búsqueda por paciente: todas sus fechas, así que se muestra la fecha.
        Volt::actingAs($admin)->test('appointments.index')
            ->set('filterPatientSearch', 'Ingri')
            ->assertViewHas('singleDay', false)
            ->assertSee('21/12/2026');

        Carbon::setTestNow();
    }
}
