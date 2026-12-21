<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class QuickAppointmentDefaultsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_quick_form_starts_with_the_current_venezuela_date_and_time(): void
    {
        // 21/12 a las 21:30 en Caracas = 22/12 01:30 UTC: debe tomar la fecha y hora locales.
        Carbon::setTestNow(Carbon::parse('2026-12-21 21:30', 'America/Caracas')->utc());
        $doctor = User::factory()->create(['role' => 'doctor']);
        $patient = Patient::create(['name' => 'Ana', 'dni' => '12345678']);

        Volt::actingAs(User::factory()->create(['role' => 'receptionist']))->test('dashboard')
            ->call('openModal')
            ->assertSet('date', '2026-12-21')
            ->assertSet('time', '21:30')
            ->set('patient_id', $patient->id)
            ->set('doctor_id', $doctor->id)
            ->call('save')
            ->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertSame('2026-12-21', $appointment->date->toDateString());
        $this->assertSame('21:30', substr($appointment->time, 0, 5));
    }

    public function test_quick_form_errors_are_in_spanish(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'America/Caracas')->utc());

        Volt::actingAs(User::factory()->create(['role' => 'receptionist']))->test('dashboard')
            ->call('openModal')
            ->set('patient_id', Patient::create(['name' => 'Ana', 'dni' => '12345678'])->id)
            ->set('time', '')
            ->set('date', '2026-12-20')
            ->call('save')
            ->assertHasErrors(['time', 'date', 'doctor_id'])
            ->assertSee('Indique la hora de la cita.')
            ->assertSee('La fecha de la cita no puede ser anterior a hoy.')
            ->assertSee('Seleccione el médico.')
            ->assertDontSee('The time field is required.');
    }
}
