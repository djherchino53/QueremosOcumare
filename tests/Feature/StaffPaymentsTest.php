<?php

namespace Tests\Feature;

use App\Actions\RegisterStaffPayment;
use App\Models\Appointment;
use App\Models\CashMovement;
use App\Models\Patient;
use App\Models\StaffMember;
use App\Models\StaffPayment;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class StaffPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $doctor;
    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00', 'America/Caracas')->utc());
        $this->admin = User::factory()->create(['role' => 'admin', 'name' => 'Ana Admin']);
        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Juan', 'dni' => 'V-11111111']);
        $this->patient = Patient::create(['name' => 'Luis Mora', 'dni' => 'V-20111222']);
        StaffMember::syncUsers();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staffOf(User $user): StaffMember
    {
        return StaffMember::where('user_id', $user->id)->firstOrFail();
    }

    private function cleaner(array $attrs = []): StaffMember
    {
        return StaffMember::create($attrs + ['name' => 'Rosa Limpieza', 'position' => 'Limpieza', 'category' => 'collaborator', 'pay_frequency' => 'biweekly', 'base_salary' => 100]);
    }

    private function appointment(string $date, float $price, string $paymentStatus = 'paid', ?User $doctor = null, string $status = 'completed'): Appointment
    {
        return Appointment::create([
            'patient_id' => $this->patient->id, 'doctor_id' => ($doctor ?? $this->doctor)->id,
            'date' => $date, 'time' => '09:00', 'status' => $status, 'price' => $price, 'payment_status' => $paymentStatus,
        ]);
    }

    private function payroll(StaffMember $staff, array $data = []): StaffPayment
    {
        return app(RegisterStaffPayment::class)->payroll($staff, $data + [
            'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'base_amount' => $staff->base_salary,
            'payment_method' => 'Efectivo', 'date' => '2026-12-16',
        ], $this->admin);
    }

    private function advance(StaffMember $staff, float $amount, array $data = []): StaffPayment
    {
        return app(RegisterStaffPayment::class)->advance($staff, $data + [
            'amount' => $amount, 'payment_method' => 'Efectivo', 'date' => '2026-12-10',
        ], $this->admin);
    }

    // ---------- Personal ----------

    public function test_every_user_gets_a_staff_record_once_with_role_position(): void
    {
        StaffMember::syncUsers();

        $this->assertSame(2, StaffMember::count());
        $this->assertSame('Médico', $this->staffOf($this->doctor)->position);
        $this->assertSame('V-11111111', $this->staffOf($this->doctor)->dni);
        $this->assertSame(['medical', 'daily'], [$this->staffOf($this->doctor)->category, $this->staffOf($this->doctor)->pay_frequency]);
        $this->assertSame(['directive', 'monthly', 'Administrador'], [$this->staffOf($this->admin)->category, $this->staffOf($this->admin)->pay_frequency, $this->staffOf($this->admin)->position]);
    }

    public function test_sync_keeps_salary_and_position_but_follows_user_name(): void
    {
        $this->staffOf($this->doctor)->update(['position' => 'Pediatra', 'base_salary' => 300, 'pay_frequency' => 'monthly']);
        $this->doctor->update(['name' => 'Dr. Juan Pérez']);

        StaffMember::syncUsers();

        $staff = $this->staffOf($this->doctor);
        $this->assertSame(['Dr. Juan Pérez', 'Pediatra', '300.00', 'monthly'], [$staff->name, $staff->position, $staff->base_salary, $staff->pay_frequency]);
    }

    public function test_admin_adds_staff_without_account(): void
    {
        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff')
            ->set('staffForm.name', 'Pedro Vigilante')
            ->set('staffForm.dni', 'V-9999999')
            ->set('staffForm.phone', '04141234567')
            ->set('staffForm.position', 'Tesorero')
            ->set('staffForm.category', 'directive')
            ->assertSee('Cobra mensual: Presidente, Vicepresidente, Tesorero')
            ->assertSee('Sueldo base por mes')
            ->set('staffForm.base_salary', '80')
            ->set('staffForm.consultation_percentage', '50')
            ->call('saveStaff')
            ->assertHasNoErrors()
            ->assertSee('Pedro Vigilante');

        $staff = StaffMember::where('name', 'Pedro Vigilante')->firstOrFail();
        $this->assertNull($staff->user_id);
        $this->assertSame(['directive', 'monthly'], [$staff->category, $staff->pay_frequency]);
        $this->assertNull($staff->consultation_percentage, 'Solo los médicos cobran porcentaje.');
    }

    public function test_staff_form_validation_messages(): void
    {
        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff')
            ->set('staffForm.name', '')
            ->set('staffForm.position', '')
            ->set('staffForm.base_salary', '-5')
            ->set('staffForm.phone', '0414-123')
            ->call('saveStaff')
            ->assertHasErrors(['staffForm.name', 'staffForm.position', 'staffForm.base_salary', 'staffForm.phone'])
            ->assertSee('Indique el nombre de la persona.')
            ->assertSee('El sueldo base no puede ser negativo.');

        $this->assertSame(2, StaffMember::count());
    }

    public function test_doctor_percentage_is_saved_and_linked_name_is_not_overwritten(): void
    {
        $staff = $this->staffOf($this->doctor);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff', $staff->id)
            ->set('staffForm.name', 'Otro nombre')
            ->set('staffForm.consultation_percentage', '40')
            ->set('staffForm.consultation_percentage', '40')
            ->call('saveStaff')
            ->assertHasNoErrors();

        $staff->refresh();
        $this->assertSame('40.00', $staff->consultation_percentage);
        $this->assertSame('Dr. Juan', $staff->name);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff', $staff->id)
            ->set('staffForm.consultation_percentage', '120')
            ->call('saveStaff')
            ->assertHasErrors(['staffForm.consultation_percentage'])
            ->assertSee('El porcentaje no puede pasar de 100.');
    }

    // ---------- Períodos ----------

    public function test_next_period_by_frequency_and_after_last_payment(): void
    {
        $today = CarbonImmutable::parse('2026-12-16');
        $staff = $this->cleaner();

        $this->assertSame(['2026-12-16', '2026-12-31'], array_map(fn ($d) => $d->toDateString(), $staff->nextPeriod($today)));

        $staff->update(['pay_frequency' => 'daily']);
        $this->assertSame(['2026-12-16', '2026-12-16'], array_map(fn ($d) => $d->toDateString(), $staff->nextPeriod($today)));

        $staff->update(['pay_frequency' => 'monthly']);
        $this->assertSame(['2026-12-01', '2026-12-31'], array_map(fn ($d) => $d->toDateString(), $staff->nextPeriod($today)));

        $staff->update(['pay_frequency' => 'biweekly']);
        $this->payroll($staff);
        $this->assertSame(['2026-12-16', '2026-12-31'], array_map(fn ($d) => $d->toDateString(), $staff->fresh()->nextPeriod($today)));
    }

    public function test_period_end_handles_month_lengths(): void
    {
        $this->assertSame('2027-02-28', StaffMember::periodEnd(CarbonImmutable::parse('2027-02-16'), 'biweekly')->toDateString());
        $this->assertSame('2027-02-28', StaffMember::periodEnd(CarbonImmutable::parse('2027-02-01'), 'monthly')->toDateString());
        $this->assertSame('2027-02-09', StaffMember::periodEnd(CarbonImmutable::parse('2027-01-10'), 'monthly')->toDateString());
    }

    // ---------- Honorarios ----------

    public function test_doctor_commission_counts_only_paid_appointments_of_the_period(): void
    {
        $staff = $this->staffOf($this->doctor);
        $staff->update(['consultation_percentage' => 40, 'base_salary' => 0]);
        $this->appointment('2026-12-02', 50);
        $this->appointment('2026-12-15', 30);
        $this->appointment('2026-12-10', 100, 'unpaid');
        $this->appointment('2026-11-30', 100);
        $this->appointment('2026-12-05', 100, 'paid', User::factory()->create(['role' => 'doctor']));
        $this->appointment('2026-12-06', 100, 'paid', null, 'pending');   // cobrada pero no atendida
        $this->appointment('2026-12-07', 100, 'paid', null, 'cancelled');
        $this->appointment('2026-12-08', 10, 'paid', null, 'attended');

        $this->assertSame(['count' => 3, 'total' => 90.0, 'percentage' => 40.0, 'amount' => 36.0], $staff->commissionFor('2026-12-01', '2026-12-15'));
    }

    public function test_non_doctor_or_without_percentage_has_no_commission(): void
    {
        $this->appointment('2026-12-02', 50);

        $this->assertSame(0.0, $this->staffOf($this->doctor)->commissionFor('2026-12-01', '2026-12-15')['amount']);
        $this->assertSame(0.0, $this->staffOf($this->admin)->commissionFor('2026-12-01', '2026-12-15')['amount']);
    }

    // ---------- Pago de nómina ----------

    public function test_payroll_computes_net_and_registers_cash_expense(): void
    {
        $staff = $this->staffOf($this->doctor);
        $staff->update(['consultation_percentage' => 50, 'base_salary' => 200]);
        $this->appointment('2026-12-03', 60);

        $payment = $this->payroll($staff, [
            'base_amount' => '200',
            'bonuses' => [['description' => 'Guardia', 'amount' => '25.50'], ['description' => '', 'amount' => '']],
            'deductions' => [['description' => 'Falta del 05/12', 'amount' => '10']],
            'payment_method' => 'Pago Móvil', 'payment_reference' => '00123456',
        ]);

        $this->assertSame('30.00', $payment->commission_amount);
        $this->assertSame('245.50', $payment->net_amount); // 200 + 30 + 25.50 − 10
        $this->assertSame(2, $payment->items()->count());

        $cash = CashMovement::findOrFail($payment->cash_movement_id);
        $this->assertSame(['out', 'staff_payment', 'Pago Móvil (Ref: 00123456)', $this->doctor->id], [$cash->type, $cash->category, $cash->payment_method, $cash->doctor_id]);
        $this->assertEquals(245.50, (float) $cash->amount);
        $this->assertStringContainsString($payment->folio(), $cash->description);
    }

    public function test_advance_registers_expense_and_is_deducted_once_in_next_payroll(): void
    {
        $staff = $this->cleaner();
        $advance = $this->advance($staff, 40, ['payment_method' => 'Transferencia', 'payment_reference' => '777']);

        $this->assertSame('staff_advance', CashMovement::find($advance->cash_movement_id)->category);
        $this->assertSame(1, $staff->pendingAdvances()->count());

        $first = $this->payroll($staff);
        $this->assertSame('40.00', $first->advances_total);
        $this->assertSame('60.00', $first->net_amount);
        $this->assertSame($first->id, $advance->fresh()->settled_payment_id);

        $second = $this->payroll($staff, ['period_start' => '2026-12-16', 'period_end' => '2026-12-31']);
        $this->assertSame('0.00', $second->advances_total, 'Un adelanto solo se descuenta una vez.');
        $this->assertSame('100.00', $second->net_amount);
    }

    public function test_advances_covering_the_whole_pay_leave_no_cash_expense(): void
    {
        $staff = $this->cleaner();
        $this->advance($staff, 100);
        $before = CashMovement::count();

        $payment = $this->payroll($staff, ['payment_method' => null]);

        $this->assertSame('0.00', $payment->net_amount);
        $this->assertNull($payment->cash_movement_id);
        $this->assertSame($before, CashMovement::count());
    }

    public function test_overlapping_period_is_rejected(): void
    {
        $staff = $this->cleaner();
        $this->payroll($staff);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Ya hay un pago de Rosa Limpieza');
        $this->payroll($staff, ['period_start' => '2026-12-10', 'period_end' => '2026-12-25']);
    }

    public function test_periods_sharing_a_single_day_overlap_but_adjacent_ones_do_not(): void
    {
        $staff = $this->cleaner();
        $this->payroll($staff, ['period_start' => '2026-12-16', 'period_end' => '2026-12-31']);

        $this->payroll($staff, ['period_start' => '2026-12-01', 'period_end' => '2026-12-15']);
        $this->assertSame(2, $staff->payments()->count());

        $this->expectException(DomainException::class);
        $this->payroll($staff, ['period_start' => '2026-11-20', 'period_end' => '2026-12-01']);
    }

    public function test_invalid_payrolls_save_nothing(): void
    {
        $staff = $this->cleaner();
        $this->advance($staff, 50);
        $payments = StaffPayment::count();
        $cash = CashMovement::count();

        foreach ([
            [['base_amount' => 0], 'El pago está en cero'],
            [['base_amount' => 30], 'superan lo que se paga'],
            [['payment_method' => 'Bitcoin'], 'Indique el método de pago'],
            [['payment_method' => 'Pago Móvil', 'payment_reference' => ' '], 'número de referencia del Pago Móvil'],
        ] as [$data, $message]) {
            try {
                $this->payroll($staff, $data);
                $this->fail("Debió rechazarse: $message");
            } catch (DomainException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }

        $this->assertSame([$payments, $cash], [StaffPayment::count(), CashMovement::count()]);
        $this->assertSame(1, $staff->pendingAdvances()->count(), 'El adelanto sigue pendiente.');
    }

    public function test_cash_reference_is_dropped_for_cash_payments_and_advance_needs_positive_amount(): void
    {
        $staff = $this->cleaner();
        $payment = $this->payroll($staff, ['payment_reference' => '123']);
        $this->assertNull($payment->payment_reference);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('mayor que cero');
        $this->advance($staff, 0);
    }

    // ---------- Pantalla ----------

    public function test_pay_screen_proposes_period_and_shows_breakdown(): void
    {
        $staff = $this->staffOf($this->doctor);
        $staff->update(['consultation_percentage' => 50, 'base_salary' => 100, 'pay_frequency' => 'biweekly']);
        $this->appointment('2026-12-17', 40);
        $this->advance($staff, 20);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openPay', $staff->id)
            ->assertSet('pay.period_start', '2026-12-16')
            ->assertSet('pay.period_end', '2026-12-31')
            ->assertSet('pay.base_amount', '100')
            ->assertSee('1 paciente(s) atendido(s) y cobrado(s)')
            ->assertSee('Adelantos que se descuentan en este pago')
            ->call('addPayItem', 'bonuses')
            ->set('pay.bonuses.0.description', 'Guardia')
            ->set('pay.bonuses.0.amount', '5')
            ->assertSee('$105.00') // 100 + 20 + 5 − 20
            ->set('pay.period_start', '2027-01-01')
            ->assertSet('pay.period_end', '2027-01-15');
    }

    public function test_pay_screen_registers_payment_and_shows_receipt_link(): void
    {
        $staff = $this->cleaner();

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openPay', $staff->id)
            ->set('pay.payment_method', 'Transferencia')
            ->call('savePay')
            ->assertHasErrors(['pay.payment_reference'])
            ->assertSee('Indique el número de referencia del Transferencia.')
            ->set('pay.payment_reference', 'TR-55')
            ->call('savePay')
            ->assertHasNoErrors()
            ->assertSee('Pago de nómina PN-')
            ->assertSee('Egreso registrado en Caja · Transferencia (Ref: TR-55)');

        $payment = StaffPayment::firstOrFail();
        $this->actingAs($this->admin)->get(route('staff-payments.print', $payment))
            ->assertSee('images/logo.png', false)
            ->assertOk()->assertSee('Rosa Limpieza')->assertSee('Neto pagado')->assertSee('$100.00');
    }

    public function test_pay_screen_shows_action_errors_and_validates_items(): void
    {
        $staff = $this->cleaner();
        $this->payroll($staff);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openPay', $staff->id)
            ->set('pay.period_start', '2026-12-01')
            ->set('pay.period_end', '2026-12-15')
            ->call('savePay')
            ->assertHasErrors(['pay'])
            ->assertSee('Ya hay un pago de Rosa Limpieza')
            ->set('pay.period_start', '2026-12-16')
            ->call('addPayItem', 'deductions')
            ->set('pay.deductions.0.amount', '5')
            ->call('savePay')
            ->assertHasErrors(['pay.deductions.0.description'])
            ->assertHasNoErrors(['pay'])
            ->assertSee('Indique el concepto de la deducción');
    }

    public function test_history_filters_and_caja_shows_staff_category(): void
    {
        $staff = $this->cleaner();
        $this->payroll($staff);
        $this->advance($this->staffOf($this->doctor), 15);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->set('tab', 'history')
            ->assertSee('Rosa Limpieza')->assertSee('Dr. Juan')
            ->set('filterStaffId', (string) $staff->id)
            ->assertSee('Rosa Limpieza')->assertDontSee('Pendiente por descontar');

        Volt::actingAs($this->admin)->test('cash.index')
            ->set('filterDate', '2026-12-16')
            ->set('filterCategory', 'staff_payment')
            ->assertSee('Pago de nómina')
            ->assertDontSee('Adelanto AD-');
    }

    public function test_user_who_registered_payments_cannot_be_deleted_but_paid_staff_keeps_history(): void
    {
        $payer = User::factory()->create(['role' => 'admin', 'name' => 'Carla Caja']);
        $cleaner = $this->cleaner();
        app(RegisterStaffPayment::class)->payroll($cleaner, [
            'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'base_amount' => 100, 'payment_method' => 'Efectivo', 'date' => '2026-12-16',
        ], $payer);
        \App\Models\CashMovement::query()->delete(); // solo cuenta el pago al personal

        Volt::actingAs($this->admin)->test('users.index')
            ->call('delete', $payer->id)
            ->assertSee('No se puede eliminar a Carla Caja porque tiene 1 pagos al personal');
        $this->assertModelExists($payer);

        // Quien recibió pagos sí se puede eliminar: su ficha queda como personal sin cuenta, con su historial.
        $staff = $this->staffOf($this->doctor);
        $this->advance($staff, 10);
        $this->doctor->delete();
        $this->assertNull($staff->fresh()->user_id);
        $this->assertSame(1, $staff->payments()->count());
    }

    public function test_staff_type_fixes_frequency_and_edit_moves_between_types(): void
    {
        $staff = $this->staffOf($this->admin);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff', $staff->id)
            ->assertSet('staffForm.category', 'directive')
            ->set('staffForm.category', 'collaborator')
            ->call('saveStaff');
        $this->assertSame(['collaborator', 'biweekly'], [$staff->fresh()->category, $staff->fresh()->pay_frequency]);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff', $staff->id)
            ->set('staffForm.category', 'directive')
            ->set('staffForm.position', 'Presidente')
            ->call('saveStaff')
            ->assertHasNoErrors();
        $this->assertSame(['directive', 'monthly', 'Presidente'], [$staff->fresh()->category, $staff->fresh()->pay_frequency, $staff->fresh()->position]);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openStaff', $staff->id)
            ->set('staffForm.category', 'jefe')
            ->call('saveStaff')
            ->assertHasErrors(['staffForm.category'])
            ->assertSee('Elija Personal médico, Colaborador o Directivo.');
        $this->assertSame('directive', $staff->fresh()->category);
    }

    public function test_type_filter_narrows_staff_list_and_history(): void
    {
        $this->cleaner();
        StaffMember::create(['name' => 'Marta Presidenta', 'position' => 'Presidente', 'category' => 'directive', 'pay_frequency' => 'monthly', 'base_salary' => 500]);
        $this->advance($this->staffOf($this->doctor), 15);
        $this->advance(StaffMember::where('name', 'Marta Presidenta')->first(), 20);

        $page = Volt::actingAs($this->admin)->test('staff-payments.index')
            ->assertSee('Rosa Limpieza')->assertSee('Marta Presidenta')->assertSee('Dr. Juan')
            ->set('filterCategory', 'directive')
            ->assertSee('Marta Presidenta')->assertSee('Ana Admin')->assertDontSee('Rosa Limpieza')->assertDontSee('Dr. Juan')
            ->set('filterCategory', 'medical')
            ->assertSee('Dr. Juan')->assertDontSee('Marta Presidenta')
            ->set('filterCategory', 'collaborator')
            ->assertSee('Rosa Limpieza')->assertDontSee('Ana Admin')->assertDontSee('Dr. Juan');

        $page->set('tab', 'history')->set('filterCategory', 'directive')
            ->assertSee('Marta Presidenta')->assertSee('$20.00')->assertDontSee('$15.00')
            ->set('filterCategory', '')
            ->assertSee('$15.00')->assertSee('$20.00');
    }

    public function test_doctor_is_paid_daily_for_patients_attended_that_day(): void
    {
        $staff = $this->staffOf($this->doctor);
        $staff->update(['consultation_percentage' => 50]);
        $this->appointment('2026-12-16', 40);
        $this->appointment('2026-12-16', 20, 'paid', null, 'attended');
        $this->appointment('2026-12-15', 100);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openPay', $staff->id)
            ->assertSet('pay.period_start', '2026-12-16')
            ->assertSet('pay.period_end', '2026-12-16')
            ->assertSee('2 paciente(s) atendido(s) y cobrado(s)')
            ->call('savePay')
            ->assertHasNoErrors();

        $payment = StaffPayment::firstOrFail();
        $this->assertSame(['30.00', '30.00', 2], [$payment->commission_amount, $payment->net_amount, $payment->consultation_count]);

        Volt::actingAs($this->admin)->test('staff-payments.index')
            ->call('openPay', $staff->id)
            ->assertSet('pay.period_start', '2026-12-17')
            ->set('pay.period_start', '2026-12-15')
            ->assertSet('pay.period_end', '2026-12-15');
    }

    public function test_super_admin_is_not_on_payroll(): void
    {
        $super = User::factory()->create(['role' => 'super_admin', 'name' => 'Soporte Técnico']);
        StaffMember::syncUsers();

        $this->assertNull($super->staffMember()->first());
        Volt::actingAs($super)->test('staff-payments.index')
            ->assertDontSee('Soporte Técnico')
            ->set('filterCategory', 'directive')->assertDontSee('Soporte Técnico');

        // Aunque exista una ficha vieja, no se le puede pagar.
        $old = StaffMember::create(['user_id' => $super->id, 'name' => 'Soporte Técnico', 'position' => 'X', 'category' => 'directive', 'pay_frequency' => 'monthly', 'base_salary' => 100]);
        Volt::actingAs($super)->test('staff-payments.index')->assertDontSee('Soporte Técnico');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('El super administrador no entra en la nómina.');
        $this->payroll($old);
    }

    // ---------- Permisos ----------

    public function test_only_admins_reach_staff_payments(): void
    {
        foreach (['doctor', 'nurse', 'receptionist', 'pharmacist'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('staff-payments.index'))->assertForbidden();
            $this->actingAs($user)->get(route('staff-payments.print', $this->advance($this->cleaner(['name' => "X $role"]), 1)))->assertForbidden();

            try {
                app(RegisterStaffPayment::class)->advance($this->cleaner(['name' => "Y $role"]), ['amount' => 5, 'payment_method' => 'Efectivo', 'date' => '2026-12-16'], $user);
                $this->fail("$role no debería registrar pagos");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        foreach (['admin', 'super_admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('staff-payments.index'))
                ->assertOk()->assertSee('Pagos al Personal');
        }
    }
}
