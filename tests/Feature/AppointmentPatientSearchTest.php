<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AppointmentPatientSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;
    private Patient $ana;
    private Patient $luis;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-26 15:00', 'America/Caracas')->utc());

        $this->receptionist = User::factory()->create(['role' => 'receptionist']);
        $doctor = User::factory()->create(['role' => 'doctor']);
        $this->ana = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12.345.678']);
        $this->luis = Patient::create(['name' => 'Luis Mora', 'dni' => 'V-20.111.222']);

        // La cita de Ana es de otro mes: el filtro de hoy no la muestra.
        Appointment::create(['patient_id' => $this->ana->id, 'doctor_id' => $doctor->id, 'date' => '2026-09-10', 'time' => '09:00', 'status' => 'attended']);
        Appointment::create(['patient_id' => $this->luis->id, 'doctor_id' => $doctor->id, 'date' => '2026-11-26', 'time' => '10:00', 'status' => 'pending']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_search_by_name_finds_appointments_on_any_date(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->assertDontSee('Ana Pérez')
            ->set('filterPatientSearch', 'ana pé')
            ->assertSee('Ana Pérez')
            ->assertSee('10/09/2026')
            ->assertDontSee('Luis Mora')
            ->assertSee('en todas las fechas');
    }

    public function test_search_by_cedula_with_or_without_format(): void
    {
        foreach (['V-12.345.678', '12345678', '12.345', '345678'] as $term) {
            Volt::actingAs($this->receptionist)->test('appointments.index')
                ->set('filterPatientSearch', $term)
                ->assertSee('Ana Pérez')
                ->assertDontSee('Luis Mora');
        }
    }

    public function test_clearing_search_restores_date_filters(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->set('filterPatientSearch', 'Ana')
            ->assertSee('Ana Pérez')
            ->set('filterPatientSearch', '')
            ->assertDontSee('Ana Pérez') // vuelve a aplicar el filtro de fecha (hoy)
            ->assertDontSee('en todas las fechas');
    }

    public function test_form_search_filters_and_autoselects_single_match(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->set('formPatientSearch', '20111222')
            ->assertSet('patient_id', $this->luis->id)
            ->assertViewHas('patients', fn ($patients) => $patients->pluck('id')->all() === [$this->luis->id])
            // El paciente ya elegido no desaparece de la lista aunque la búsqueda no coincida.
            ->set('formPatientSearch', 'zzz')
            ->assertViewHas('patients', fn ($patients) => $patients->pluck('id')->all() === [$this->luis->id]);

        // Sin paciente elegido y sin coincidencias: se avisa.
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->set('formPatientSearch', 'zzz')
            ->assertSee('Ningún paciente coincide');
    }
}
