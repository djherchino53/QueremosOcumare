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

class SocialCaseTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $other;
    private User $reception;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'America/Caracas')->utc());
        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Rosa']);
        $this->other = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Otro']);
        $this->reception = User::factory()->create(['role' => 'receptionist']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function patient(string $name = 'Ana Social'): Patient
    {
        return Patient::create(['name' => $name, 'dni' => (string) random_int(1000000, 99999999)]);
    }

    private function socialAppt(string $socialStatus = 'pending', string $status = 'pending', array $extra = []): Appointment
    {
        return Appointment::create(array_merge([
            'patient_id' => $this->patient()->id,
            'doctor_id' => $this->doctor->id,
            'date' => '2026-12-21', 'time' => '09:00', 'status' => $status, 'price' => 15,
            'social_case' => true, 'social_case_reason' => 'Sin recursos', 'social_case_status' => $socialStatus,
        ], $extra));
    }

    public function test_reception_marks_a_social_case_that_waits_for_the_doctor(): void
    {
        $patient = $this->patient();

        $component = Volt::actingAs($this->reception)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $patient->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('socialCase', true)
            ->call('save')
            ->assertHasErrors(['socialCaseReason' => 'required'])
            ->assertSee('Indique el motivo del caso social.');
        $this->assertSame(0, Appointment::count());

        $component->set('socialCaseReason', '  Paciente sin recursos  ')->call('save')->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertTrue($appointment->social_case);
        $this->assertSame('Paciente sin recursos', $appointment->social_case_reason);
        $this->assertSame('pending', $appointment->social_case_status);
        $this->assertNull($appointment->social_case_decided_by);
        $this->assertSame(15.0, (float) $appointment->price); // el valor del servicio se conserva como referencia
    }

    public function test_a_normal_appointment_is_not_a_social_case(): void
    {
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient()->id)
            ->set('doctor_id', $this->doctor->id)
            ->call('save')
            ->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertFalse($appointment->social_case);
        $this->assertNull($appointment->social_case_status);
        $this->assertTrue($appointment->isChargeable());
    }

    public function test_quick_appointment_on_home_page_can_be_a_social_case(): void
    {
        Volt::actingAs($this->reception)->test('dashboard')
            ->call('openModal')
            ->assertSee('Caso social (exonerar pago)')
            ->set('patient_id', $this->patient()->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('time', '11:00')
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Referido por la comunidad')
            ->call('save')
            ->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertTrue($appointment->socialCasePending());
        $this->assertSame('Referido por la comunidad', $appointment->social_case_reason);
    }

    public function test_doctor_who_registers_own_social_case_approves_it(): void
    {
        Volt::actingAs($this->doctor)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient()->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertTrue($appointment->isExonerated());
        $this->assertSame($this->doctor->id, $appointment->social_case_decided_by);

        // Si lo registra para otro médico, decide ese médico.
        Volt::actingAs($this->doctor)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient('Luis')->id)
            ->set('doctor_id', $this->other->id)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save');
        $this->assertTrue(Appointment::where('doctor_id', $this->other->id)->sole()->socialCasePending());
    }

    public function test_assigned_doctor_accepts_from_home_and_the_appointment_is_exonerated(): void
    {
        $appointment = $this->socialAppt();
        $cancelled = $this->socialAppt('pending', 'cancelled');

        Volt::actingAs($this->doctor)->test('dashboard')
            ->assertSee('Casos sociales por aprobar (1)')
            ->assertSee('Motivo:')
            ->assertSee('Sin recursos')
            ->assertSee('Caso social: por aprobar')
            ->call('decideSocialCase', $appointment->id, true)
            ->assertHasNoErrors()
            ->assertSee('la cita queda exonerada de pago')
            ->assertDontSee('Casos sociales por aprobar');

        $appointment->refresh();
        $this->assertSame('approved', $appointment->social_case_status);
        $this->assertSame($this->doctor->id, $appointment->social_case_decided_by);
        $this->assertNotNull($appointment->social_case_decided_at);
        $this->assertTrue($appointment->isExonerated());
        $this->assertSame('pending', $cancelled->fresh()->social_case_status);

        // Los demás no ven la lista de casos por aprobar.
        Volt::actingAs($this->other)->test('dashboard')->assertDontSee('Casos sociales por aprobar');
    }

    public function test_doctor_can_decide_from_the_appointments_list(): void
    {
        $appointment = $this->socialAppt();

        Volt::actingAs($this->doctor)->test('appointments.index')
            ->set('filterDate', '') // en SQLite la fecha guarda hora; se filtra por mes
            ->assertSee('Aceptar caso social')
            ->call('decideSocialCase', $appointment->id, false);
        $this->assertSame('rejected', $appointment->fresh()->social_case_status);

        Volt::actingAs($this->doctor)->test('appointments.index')
            ->set('filterDate', '')
            ->assertSee('Caso social: rechazado')
            ->assertDontSee('Aceptar caso social');
    }

    public function test_only_the_assigned_doctor_decides_and_only_once(): void
    {
        $appointment = $this->socialAppt();

        Volt::actingAs($this->other)->test('dashboard')->call('decideSocialCase', $appointment->id, true)->assertForbidden();
        Volt::actingAs($this->reception)->test('appointments.index')->call('decideSocialCase', $appointment->id, true)->assertForbidden();
        Volt::actingAs(User::factory()->create(['role' => 'admin']))->test('appointments.index')
            ->call('decideSocialCase', $appointment->id, true)->assertForbidden();
        $this->assertSame('pending', $appointment->fresh()->social_case_status);

        // Ya decidido: no se puede volver a cambiar desde aquí.
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $appointment->id, false);
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $appointment->id, true)->assertForbidden();
        $this->assertSame('rejected', $appointment->fresh()->social_case_status);

        // Una cita cancelada o que no es caso social tampoco.
        $cancelled = $this->socialAppt('pending', 'cancelled');
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $cancelled->id, true)->assertForbidden();
        $normal = Appointment::create(['patient_id' => $this->patient('Normal')->id, 'doctor_id' => $this->doctor->id,
            'date' => '2026-12-21', 'time' => '10:00', 'status' => 'pending', 'price' => 15]);
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $normal->id, true)->assertForbidden();
        $this->assertFalse($normal->fresh()->social_case);
    }

    public function test_pending_and_exonerated_social_cases_cannot_be_charged(): void
    {
        $pending = $this->socialAppt('pending', 'attended');
        $exonerated = $this->socialAppt('approved', 'attended');

        Volt::actingAs($this->reception)->test('appointments.index')
            ->set('filterDate', '')
            ->assertSee('Caso social por aprobar')
            ->assertSee('Exonerado (caso social)')
            ->call('openPaymentModal', $pending->id)
            ->assertSet('isPaymentModalOpen', false)
            ->call('openPaymentModal', $exonerated->id)
            ->assertSet('isPaymentModalOpen', false)
            // Aunque se fuerce desde el navegador, no se cobra.
            ->set('payAppointmentId', $exonerated->id)
            ->set('payAmount', 15)
            ->call('processPayment')
            ->assertHasErrors('payAmount')
            ->set('payAppointmentId', $pending->id)
            ->call('processPayment')
            ->assertHasErrors('payAmount');

        $this->assertSame('unpaid', $pending->fresh()->payment_status);
        $this->assertSame('unpaid', $exonerated->fresh()->payment_status);
        $this->assertSame(0, CashMovement::count());
    }

    public function test_rejected_social_case_is_charged_normally(): void
    {
        $appointment = $this->socialAppt('rejected', 'attended');

        Volt::actingAs($this->reception)->test('appointments.index')
            ->set('filterDate', '')
            ->assertSee('Cobrar (Pendiente)')
            ->call('openPaymentModal', $appointment->id)
            ->assertSet('isPaymentModalOpen', true)
            ->call('processPayment')
            ->assertHasNoErrors();

        $this->assertSame('paid', $appointment->fresh()->payment_status);
        $this->assertSame(1, CashMovement::count());
    }

    public function test_cash_only_lists_and_charges_chargeable_appointments(): void
    {
        $pending = $this->socialAppt('pending', 'attended');
        $exonerated = $this->socialAppt('approved', 'attended');
        $rejected = $this->socialAppt('rejected', 'attended');
        $normal = Appointment::create(['patient_id' => $this->patient('Normal')->id, 'doctor_id' => $this->doctor->id,
            'date' => '2026-12-21', 'time' => '10:00', 'status' => 'attended', 'price' => 15]);

        $this->assertEqualsCanonicalizing([$rejected->id, $normal->id], Appointment::chargeable()->pluck('id')->all());

        $admin = User::factory()->create(['role' => 'admin']);
        foreach ([$pending, $exonerated] as $appointment) {
            Volt::actingAs($admin)->test('cash.index')
                ->call('openModal', 'in')
                ->set('amount', 15)
                ->set('appointment_id', $appointment->id)
                ->call('save')
                ->assertHasErrors('appointment_id');
        }
        $this->assertSame(0, CashMovement::count());

        Volt::actingAs($admin)->test('cash.index')
            ->call('openModal', 'in')
            ->set('amount', 15)
            ->set('appointment_id', $rejected->id)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('paid', $rejected->fresh()->payment_status);
    }

    public function test_editing_keeps_the_decision_and_unchecking_clears_it(): void
    {
        $appointment = $this->socialAppt('approved');
        $appointment->update(['social_case_decided_by' => $this->doctor->id, 'social_case_decided_at' => now()]);

        // Editar el motivo no borra la aceptación del médico.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->assertSet('socialCase', true)
            ->assertSet('socialCaseReason', 'Sin recursos')
            ->set('socialCaseReason', 'Sin recursos, adulto mayor')
            ->call('save')
            ->assertHasNoErrors();
        $appointment->refresh();
        $this->assertSame('approved', $appointment->social_case_status);
        $this->assertSame('Sin recursos, adulto mayor', $appointment->social_case_reason);

        // Si la cita pasa a otro médico, ese médico vuelve a decidir.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->set('doctor_id', $this->other->id)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasNoErrors();
        $appointment->refresh();
        $this->assertSame('pending', $appointment->social_case_status);
        $this->assertNull($appointment->social_case_decided_by);

        // Al desmarcarlo se borra el caso y la cita se cobra normal.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->set('socialCase', false)
            ->call('save')
            ->assertHasNoErrors();
        $appointment->refresh();
        $this->assertFalse($appointment->social_case);
        $this->assertNull($appointment->social_case_reason);
        $this->assertNull($appointment->social_case_status);
        $this->assertTrue($appointment->isChargeable());
    }

    public function test_a_paid_appointment_cannot_become_a_social_case(): void
    {
        $appointment = Appointment::create(['patient_id' => $this->patient()->id, 'doctor_id' => $this->doctor->id,
            'date' => '2026-12-21', 'time' => '10:00', 'status' => 'pending', 'price' => 15, 'payment_status' => 'paid']);

        Volt::actingAs(User::factory()->create(['role' => 'admin']))->test('appointments.index')
            ->call('edit', $appointment->id)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasErrors('socialCase')
            ->assertSee('Esta cita ya fue cobrada; no se puede marcar como caso social.');

        $this->assertFalse($appointment->fresh()->social_case);
    }

    private function approvedFor(User $doctor, string $date, string $status = 'pending'): Appointment
    {
        return Appointment::create([
            'patient_id' => $this->patient('Aprobado ' . random_int(1, 999999))->id,
            'doctor_id' => $doctor->id, 'date' => $date, 'time' => '08:00', 'status' => $status, 'price' => 15,
            'social_case' => true, 'social_case_reason' => 'Sin recursos', 'social_case_status' => 'approved',
            'social_case_decided_by' => $doctor->id, 'social_case_decided_at' => now(),
        ]);
    }

    public function test_monthly_limit_counts_only_approved_cases_of_that_doctor_and_month(): void
    {
        $this->approvedFor($this->doctor, '2026-12-02');
        $this->approvedFor($this->doctor, '2026-12-15');
        $this->approvedFor($this->doctor, '2026-12-28', 'cancelled'); // cancelada: no cuenta
        $this->approvedFor($this->doctor, '2026-11-30');               // otro mes: no cuenta
        $this->approvedFor($this->other, '2026-12-10');                // otro médico: no cuenta
        $this->socialAppt('pending');                                  // por aprobar: no cuenta
        $this->socialAppt('rejected');                                 // rechazado: no cuenta

        $this->assertSame(2, Appointment::approvedSocialCasesInMonth($this->doctor->id, '2026-12-21'));
        $this->assertFalse(Appointment::socialQuotaFullFor($this->doctor->id, '2026-12-21'));

        $this->approvedFor($this->doctor, '2026-12-20');
        $this->assertSame(3, Appointment::approvedSocialCasesInMonth($this->doctor->id, '2026-12-01'));
        $this->assertTrue(Appointment::socialQuotaFullFor($this->doctor->id, '2026-12-21'));
        $this->assertFalse(Appointment::socialQuotaFullFor($this->doctor->id, '2027-01-05'));
    }

    public function test_doctor_cannot_accept_a_fourth_case_in_the_month_but_can_reject_it(): void
    {
        foreach (['2026-12-01', '2026-12-05', '2026-12-10'] as $date) {
            $this->approvedFor($this->doctor, $date);
        }
        $fourth = $this->socialAppt('pending');

        Volt::actingAs($this->doctor)->test('dashboard')
            ->assertSee('Aceptados en diciembre 2026:')
            ->assertSee('3 de 3')
            ->assertSee('Cupo de diciembre 2026 completo')
            ->call('decideSocialCase', $fourth->id, true)
            ->assertHasErrors('socialDecision')
            ->assertSee('Ya tiene 3 casos sociales aceptados en diciembre 2026 (máximo 3 por mes). Puede rechazarlo.');
        $this->assertSame('pending', $fourth->fresh()->social_case_status);

        Volt::actingAs($this->doctor)->test('appointments.index')
            ->call('decideSocialCase', $fourth->id, true)
            ->assertHasErrors('socialDecision');
        $this->assertSame('pending', $fourth->fresh()->social_case_status);

        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $fourth->id, false)->assertHasNoErrors();
        $this->assertSame('rejected', $fourth->fresh()->social_case_status);

        // En el mes siguiente sí puede aceptar.
        $january = $this->socialAppt('pending', 'pending', ['date' => '2027-01-04']);
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $january->id, true)->assertHasNoErrors();
        $this->assertSame('approved', $january->fresh()->social_case_status);
    }

    public function test_cannot_mark_a_social_case_when_the_doctor_is_at_the_limit(): void
    {
        foreach (['2026-12-01', '2026-12-05', '2026-12-10'] as $date) {
            $this->approvedFor($this->doctor, $date);
        }

        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient()->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('socialCase', true)
            ->assertSee('3 de 3')
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasErrors('socialCase')
            ->assertSee('Dra. Rosa ya tiene 3 casos sociales aceptados en diciembre 2026 (máximo 3 por mes).');

        Volt::actingAs($this->reception)->test('dashboard')
            ->call('openModal')
            ->set('patient_id', $this->patient('Pedro')->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('time', '11:00')
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasErrors('socialCase');

        // El propio médico tampoco puede pasarse del límite al registrarlo.
        Volt::actingAs($this->doctor)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient('Luisa')->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasErrors('socialCase');

        $this->assertSame(3, Appointment::where('social_case', true)->count());

        // Con otro médico, o sin caso social, sí se guarda.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient('Marta')->id)
            ->set('doctor_id', $this->other->id)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasNoErrors();
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('openModal')
            ->set('patient_id', $this->patient('Juan')->id)
            ->set('doctor_id', $this->doctor->id)
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_editing_an_accepted_case_at_the_limit_keeps_it_but_moving_month_rechecks(): void
    {
        $first = $this->approvedFor($this->doctor, '2026-12-22');
        $this->approvedFor($this->doctor, '2026-12-23');
        $this->approvedFor($this->doctor, '2026-12-24');

        // Editar uno de los tres aceptados (mismo mes) no choca con el límite y conserva la aceptación.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $first->id)
            ->set('socialCaseReason', 'Sin recursos, adulto mayor')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('approved', $first->fresh()->social_case_status);

        // Pasarlo a enero: vuelve a decidirse y deja libre un cupo de diciembre.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $first->id)
            ->set('date', '2027-01-05')
            ->call('save')
            ->assertHasNoErrors();
        $first->refresh();
        $this->assertSame('pending', $first->social_case_status);
        $this->assertNull($first->social_case_decided_by);
        $this->assertSame(2, Appointment::approvedSocialCasesInMonth($this->doctor->id, '2026-12-01'));
    }

    public function test_accepting_sets_the_price_to_zero_and_keeps_the_original(): void
    {
        $appointment = $this->socialAppt('pending', 'pending', ['price' => 35]);

        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $appointment->id, true);

        $appointment->refresh();
        $this->assertSame(0.0, (float) $appointment->price);
        $this->assertSame(35.0, (float) $appointment->social_case_original_price);
        $this->assertSame(35.0, $appointment->servicePrice());

        $appointment->update(['status' => 'attended']);
        Volt::actingAs($this->reception)->test('appointments.index')
            ->set('filterDate', '')
            ->assertSeeHtml('$0.00')
            ->assertSee('Valor del servicio: $35.00');
    }

    public function test_rejecting_keeps_the_price(): void
    {
        $appointment = $this->socialAppt('pending', 'pending', ['price' => 35]);

        Volt::actingAs($this->doctor)->test('appointments.index')->call('decideSocialCase', $appointment->id, false);

        $appointment->refresh();
        $this->assertSame(35.0, (float) $appointment->price);
        $this->assertNull($appointment->social_case_original_price);
    }

    public function test_doctor_registering_own_social_case_saves_it_at_zero(): void
    {
        Volt::actingAs($this->doctor)->test('dashboard')
            ->call('openModal')
            ->set('patient_id', $this->patient()->id)
            ->set('doctor_id', $this->doctor->id)
            ->set('time', '11:00')
            ->set('price', 40)
            ->set('socialCase', true)
            ->set('socialCaseReason', 'Sin recursos')
            ->call('save')
            ->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertTrue($appointment->isExonerated());
        $this->assertSame(0.0, (float) $appointment->price);
        $this->assertSame(40.0, (float) $appointment->social_case_original_price);
    }

    public function test_editing_an_exonerated_appointment_keeps_zero_and_unchecking_restores_the_price(): void
    {
        $appointment = $this->socialAppt('pending', 'pending', ['price' => 35]);
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $appointment->id, true);

        // El formulario muestra el valor del servicio, y al guardar sigue en $0.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->assertSet('price', 35.0)
            ->assertSet('socialCaseApproved', true)
            ->assertSee('Caso social aceptado: la cita se guarda en $0.00.')
            ->set('notes', 'Control')
            ->call('save')
            ->assertHasNoErrors();
        $appointment->refresh();
        $this->assertSame(0.0, (float) $appointment->price);
        $this->assertSame(35.0, (float) $appointment->social_case_original_price);

        // Al pasarlo a otro mes vuelve a "por aprobar" con su monto real.
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->set('date', '2027-01-05')
            ->call('save')
            ->assertHasNoErrors();
        $appointment->refresh();
        $this->assertSame('pending', $appointment->social_case_status);
        $this->assertSame(35.0, (float) $appointment->price);
        $this->assertNull($appointment->social_case_original_price);

        // Aceptado de nuevo y luego desmarcado: recupera el monto y se cobra normal.
        Volt::actingAs($this->doctor)->test('dashboard')->call('decideSocialCase', $appointment->id, true);
        $this->assertSame(0.0, (float) $appointment->fresh()->price);
        Volt::actingAs($this->reception)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->set('socialCase', false)
            ->call('save')
            ->assertHasNoErrors();
        $appointment->refresh();
        $this->assertSame(35.0, (float) $appointment->price);
        $this->assertNull($appointment->social_case_original_price);
        $this->assertTrue($appointment->isChargeable());
    }
}
