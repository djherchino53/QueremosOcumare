<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DoctorDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'America/Caracas')->utc());
        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Rosa', 'phone' => '04141111111']);
        $this->other = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Otro', 'phone' => '04142222222']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function appt(string $patient, string $status, ?User $doctor = null, string $date = '2026-12-21', string $time = '09:00'): Appointment
    {
        return Appointment::create([
            'patient_id' => Patient::create(['name' => $patient, 'dni' => 'V-' . random_int(1000000, 99999999)])->id,
            'doctor_id' => ($doctor ?? $this->doctor)->id, 'date' => $date, 'time' => $time, 'status' => $status, 'price' => 15, 'payment_status' => 'paid', // pagada: lista para atenderse
        ]);
    }

    public function test_doctor_home_hides_availability_and_contacts(): void
    {
        Volt::actingAs($this->doctor)->test('dashboard')
            ->assertSee('Agenda de Hoy')
            ->assertDontSee('Disponibilidad Semanal de Médicos')
            ->assertDontSee('Contactos de Médicos')
            ->assertDontSee('04142222222');

        // El resto de los roles los sigue viendo.
        foreach (['admin', 'receptionist'] as $role) {
            Volt::actingAs(User::factory()->create(['role' => $role]))->test('dashboard')
                ->assertSee('Disponibilidad Semanal de Médicos')
                ->assertSee('Contactos de Médicos');
        }
    }

    public function test_doctor_agenda_offers_attend_or_continue_by_status(): void
    {
        $this->appt('Ana Pendiente', 'pending', null, '2026-12-21', '09:00');
        $this->appt('Beto Confirmado', 'confirmed', null, '2026-12-21', '09:30');
        $this->appt('Carla Consulta', 'attending', null, '2026-12-21', '08:30');
        $this->appt('Dario Listo', 'attended', null, '2026-12-21', '08:00');
        $this->appt('Eva Ajena', 'pending', $this->other);

        Volt::actingAs($this->doctor)->test('dashboard')
            ->assertSeeHtml('aria-label="Atender a Ana Pendiente"')
            ->assertSeeHtml('aria-label="Atender a Beto Confirmado"')
            ->assertSeeHtml('aria-label="Continuar a Carla Consulta"')
            ->assertDontSeeHtml('a Dario Listo"')
            ->assertSee('Dario Listo')
            ->assertDontSee('Eva Ajena')
            ->assertDontSee('Ver en Agenda');
    }

    public function test_attend_starts_consultation_and_opens_medical_history(): void
    {
        $appointment = $this->appt('Ana Pendiente', 'pending');

        Volt::actingAs($this->doctor)->test('dashboard')
            ->call('attend', $appointment->id)
            ->assertRedirect(route('medical-histories.index', ['patient_id' => $appointment->patient_id, 'appointment_id' => $appointment->id]));

        $this->assertSame('attending', $appointment->fresh()->status);
    }

    public function test_continue_keeps_attending_status(): void
    {
        $appointment = $this->appt('Carla Consulta', 'attending');
        Appointment::whereKey($appointment->id)->toBase()->update(['updated_at' => '2026-12-21 13:30:00']);

        Volt::actingAs($this->doctor)->test('dashboard')
            ->call('attend', $appointment->id)
            ->assertRedirect();

        $this->assertSame('attending', $appointment->fresh()->status);
        $this->assertSame('2026-12-21 13:30:00', $appointment->fresh()->updated_at->format('Y-m-d H:i:s'), 'Continuar no cuenta como un nuevo llamado en la cola.');
    }

    public function test_cannot_attend_other_doctors_past_or_finished_appointments(): void
    {
        $other = $this->appt('Eva Ajena', 'pending', $this->other);
        $attend = fn (User $user, Appointment $a) => Volt::actingAs($user)->test('dashboard')->call('attend', $a->id);

        $attend($this->doctor, $other)->assertForbidden();
        $attend($this->doctor, $this->appt('Fito Ayer', 'pending', null, '2026-12-20'))->assertNotFound();
        $attend($this->doctor, $this->appt('Dario Listo', 'attended'))->assertNotFound();
        $attend($this->doctor, $this->appt('Gabi Cancelada', 'cancelled'))->assertNotFound();
        // Recepción no atiende pacientes desde el inicio.
        $attend(User::factory()->create(['role' => 'receptionist']), $this->appt('Hugo', 'pending'))->assertForbidden();

        $this->assertSame('pending', $other->fresh()->status);
        $this->assertSame(0, Appointment::where('status', 'attending')->count());
    }
}
