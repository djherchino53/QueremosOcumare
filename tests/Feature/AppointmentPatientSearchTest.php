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

    public function test_new_appointment_finds_patient_by_cedula_in_any_format(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->set('patientQuery', '20111222') // guardada como V-20.111.222
            ->call('findPatient')
            ->assertSet('patient_id', $this->luis->id)
            ->assertSee('Luis Mora');
    }

    public function test_new_appointment_by_name_lists_matches(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->set('patientQuery', 'luis')
            ->call('findPatient')
            ->assertSet('patientMatches', [$this->luis->id])
            ->call('selectPatient', $this->luis->id)
            ->assertSet('patient_id', $this->luis->id);
    }

    public function test_new_appointment_scan_brings_existing_patient(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->call('applyScan', "CEDULA DE IDENTIDAD\nV 12.345.678\nAPELLIDOS PEREZ\nNOMBRES ANA")
            ->assertSet('patient_id', $this->ana->id)
            ->assertSee('Paciente ya registrado: Ana Pérez.');
    }

    public function test_new_appointment_registers_unknown_patient_and_saves(): void
    {
        $doctor = User::where('role', 'doctor')->first();

        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->call('applyScan', "V 9.876.543\nAPELLIDOS LOPEZ\nNOMBRES CARLOS\nF. NACIMIENTO 01/02/1970")
            ->assertSet('showNewPatient', true)
            ->call('registerPatient')
            ->assertHasNoErrors()
            ->set('doctor_id', $doctor->id)
            ->call('save')
            ->assertHasNoErrors();

        $carlos = Patient::where('dni', 'V-9876543')->sole();
        $this->assertSame('Carlos Lopez', $carlos->name);
        $this->assertTrue(Appointment::where('patient_id', $carlos->id)->exists());
    }

    public function test_new_appointment_without_patient_shows_clear_message(): void
    {
        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('openModal')
            ->set('doctor_id', User::where('role', 'doctor')->value('id'))
            ->call('save')
            ->assertHasErrors(['patient_id' => 'required'])
            ->assertSee('Busque, escanee o registre al paciente.');
    }

    public function test_editing_an_appointment_shows_its_patient(): void
    {
        $appointment = Appointment::where('patient_id', $this->luis->id)->first();

        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->assertSet('patient_id', $this->luis->id)
            ->assertSee('Luis Mora')
            ->assertSee('Cambiar');
    }

    public function test_doctor_name_search_only_lists_own_patients_but_cedula_finds_anyone(): void
    {
        $otherDoctor = User::factory()->create(['role' => 'doctor']);
        $sofia = Patient::create(['name' => 'Sofía Luna', 'dni' => 'V-30000000']);

        Volt::actingAs($otherDoctor)->test('appointments.index')
            ->call('openModal')
            ->set('patientQuery', 'luis')
            ->call('findPatient')
            ->assertSet('patientMatches', []) // Luis es paciente de otro médico
            ->set('patientQuery', '30000000')
            ->call('findPatient')
            ->assertSet('patient_id', $sofia->id);
    }
}
