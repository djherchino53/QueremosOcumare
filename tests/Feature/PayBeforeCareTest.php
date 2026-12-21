<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\CashMovement;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** La cita se cobra (o el médico acepta el caso social) antes de entrar a la cola y de poder atenderse. */
class PayBeforeCareTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'America/Caracas')->utc());
        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Rosa']);
        $this->reception = User::factory()->create(['role' => 'receptionist']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function appt(string $name, array $extra = []): Appointment
    {
        return Appointment::create(array_merge([
            'patient_id' => Patient::create(['name' => $name, 'dni' => (string) random_int(1000000, 99999999)])->id,
            'doctor_id' => $this->doctor->id, 'date' => '2026-12-21', 'time' => '09:00', 'status' => 'pending', 'price' => 15,
        ], $extra));
    }

    public function test_ready_for_care_is_paid_or_accepted_social_case(): void
    {
        $unpaid = $this->appt('Sin Pagar');
        $paid = $this->appt('Pagada', ['payment_status' => 'paid']);
        $accepted = $this->appt('Exonerada', ['social_case' => true, 'social_case_reason' => 'x', 'social_case_status' => 'approved', 'price' => 0]);
        $pendingSocial = $this->appt('Por Aprobar', ['social_case' => true, 'social_case_reason' => 'x', 'social_case_status' => 'pending']);
        $rejected = $this->appt('Rechazada', ['social_case' => true, 'social_case_reason' => 'x', 'social_case_status' => 'rejected']);

        $this->assertFalse($unpaid->isReadyForCare());
        $this->assertSame('Por pagar', $unpaid->careBlockedReason());
        $this->assertTrue($paid->isReadyForCare());
        $this->assertNull($paid->careBlockedReason());
        $this->assertTrue($accepted->isReadyForCare());
        $this->assertFalse($pendingSocial->isReadyForCare());
        $this->assertSame('Caso social por aprobar', $pendingSocial->careBlockedReason());
        $this->assertFalse($rejected->isReadyForCare());
        $this->assertSame('Por pagar', $rejected->careBlockedReason());

        $this->assertEqualsCanonicalizing([$paid->id, $accepted->id], Appointment::readyForCare()->pluck('id')->all());
    }

    public function test_queue_only_shows_paid_or_accepted_while_waiting(): void
    {
        $this->appt('Ana Pagada', ['payment_status' => 'paid']);
        $this->appt('Beto Exonerado', ['social_case' => true, 'social_case_reason' => 'x', 'social_case_status' => 'approved', 'price' => 0]);
        $this->appt('Carla Debe');
        $this->appt('Dario Social', ['social_case' => true, 'social_case_reason' => 'x', 'social_case_status' => 'pending']);
        // Ya en consulta: se sigue viendo aunque sea una cita anterior a esta regla.
        $this->appt('Eva Consulta', ['status' => 'attending']);

        Volt::actingAs($this->reception)->test('queue.index')
            ->assertSee('Ana Pagada')
            ->assertSee('Beto Exonerado')
            ->assertSee('Eva Consulta')
            ->assertDontSee('Carla Debe')
            ->assertDontSee('Dario Social');
    }

    public function test_charging_before_care_puts_the_patient_in_the_queue(): void
    {
        $appointment = $this->appt('Ana Cobrar');

        Volt::actingAs($this->reception)->test('queue.index')->assertDontSee('Ana Cobrar');

        Volt::actingAs($this->reception)->test('appointments.index')
            ->set('filterDate', '') // en SQLite la fecha guarda hora; se filtra por mes
            ->assertSee('Por Cobrar')
            ->call('openPaymentModal', $appointment->id)
            ->assertSet('isPaymentModalOpen', true)
            ->call('processPayment')
            ->assertHasNoErrors();

        $this->assertSame('paid', $appointment->fresh()->payment_status);
        $this->assertSame(1, CashMovement::count());
        Volt::actingAs($this->reception)->test('queue.index')->assertSee('Ana Cobrar');
    }

    public function test_cancelled_appointment_cannot_be_charged(): void
    {
        $appointment = $this->appt('Cancelada', ['status' => 'cancelled']);

        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('openPaymentModal', $appointment->id)
            ->assertSet('isPaymentModalOpen', false);
    }

    public function test_attend_is_disabled_until_paid_in_appointments(): void
    {
        $appointment = $this->appt('Ana Debe');

        Volt::actingAs($this->doctor)->test('appointments.index')
            ->set('filterDate', '')
            ->assertSeeHtml('Por pagar: se habilita cuando la cita esté pagada o el médico acepte el caso social')
            ->call('attendPatient', $appointment->id)
            ->assertForbidden();
        $this->assertSame('pending', $appointment->fresh()->status);

        $appointment->update(['payment_status' => 'paid']);
        Volt::actingAs($this->doctor)->test('appointments.index')
            ->call('attendPatient', $appointment->id)
            ->assertRedirect(route('medical-histories.index', ['patient_id' => $appointment->patient_id, 'appointment_id' => $appointment->id]));
        $this->assertSame('attending', $appointment->fresh()->status);
    }

    public function test_doctor_home_disables_attend_until_paid_or_social_case_accepted(): void
    {
        $unpaid = $this->appt('Ana Debe', ['time' => '09:00']);
        $social = $this->appt('Beto Social', ['time' => '09:30', 'social_case' => true, 'social_case_reason' => 'x', 'social_case_status' => 'pending']);

        Volt::actingAs($this->doctor)->test('dashboard')
            ->assertSeeHtml('aria-label="Atender a Ana Debe: Por pagar"')
            ->assertSeeHtml('aria-label="Atender a Beto Social: Caso social por aprobar"')
            ->call('attend', $unpaid->id)->assertForbidden();
        Volt::actingAs($this->doctor)->test('dashboard')->call('attend', $social->id)->assertForbidden();
        $this->assertSame('pending', $unpaid->fresh()->status);

        // Al aceptar el caso social se habilita "Atender".
        Volt::actingAs($this->doctor)->test('dashboard')
            ->call('decideSocialCase', $social->id, true)
            ->assertSeeHtml('aria-label="Atender a Beto Social"');
        Volt::actingAs($this->doctor)->test('dashboard')
            ->call('attend', $social->id)
            ->assertRedirect(route('medical-histories.index', ['patient_id' => $social->patient_id, 'appointment_id' => $social->id]));
    }

    public function test_an_appointment_already_in_consultation_can_always_continue(): void
    {
        $appointment = $this->appt('Eva Consulta', ['status' => 'attending']);

        Volt::actingAs($this->doctor)->test('dashboard')
            ->assertSeeHtml('aria-label="Continuar a Eva Consulta"')
            ->call('attend', $appointment->id)
            ->assertRedirect(route('medical-histories.index', ['patient_id' => $appointment->patient_id, 'appointment_id' => $appointment->id]));
    }
}
