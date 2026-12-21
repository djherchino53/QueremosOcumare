<?php

namespace Tests\Feature;

use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\Supply;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryReportTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private User $pharmacist;
    private User $otherPharmacist;
    private Supply $supply;

    protected function setUp(): void
    {
        parent::setUp();

        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Rivas']);
        $this->pharmacist = User::factory()->create(['role' => 'pharmacist', 'name' => 'Farma Uno']);
        $this->otherPharmacist = User::factory()->create(['role' => 'pharmacist', 'name' => 'Farma Dos']);
        $this->supply = Supply::create(['name' => 'Ibuprofeno 400mg']);
        $this->supply->batches()->create(['lot_number' => 'L1', 'expiration_date' => '2030-01-01', 'quantity' => 100]);
        $this->supply->refreshTotals();

        // "Ahora" es 26/11/2026 15:00 en Caracas (19:00 UTC), un jueves.
        Carbon::setTestNow(Carbon::parse('2026-11-26 15:00', 'America/Caracas')->utc()); // el servidor corre en UTC
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Registra una entrega a la hora local indicada. */
    private function delivered(string $patientName, string $localDateTime, User $by, int $qty = 2, string $medicine = 'Ibuprofeno 400mg'): void
    {
        $patient = Patient::create(['name' => $patientName, 'dni' => 'V-' . random_int(1000, 9999)]);
        $history = MedicalHistory::create([
            'patient_id' => $patient->id, 'doctor_id' => $this->doctor->id,
            'diagnosis' => 'x', 'treatment' => 'y', 'date' => '2026-11-01',
        ]);
        $history->prescriptionItems()->create([
            'supply_id' => $this->supply->id, 'name' => $medicine, 'quantity' => $qty,
            'delivered_at' => Carbon::parse($localDateTime, 'America/Caracas')->utc(),
            'delivered_by' => $by->id,
        ]);
    }

    public function test_default_is_today_and_only_own_deliveries(): void
    {
        $this->delivered('Paciente Hoy', '2026-11-26 09:00', $this->pharmacist, 3);
        $this->delivered('Paciente Noche', '2026-11-26 22:30', $this->pharmacist, 1); // 02:30 UTC del 27
        $this->delivered('Paciente Ayer', '2026-11-25 23:59', $this->pharmacist);
        $this->delivered('Paciente De Otro', '2026-11-26 10:00', $this->otherPharmacist);

        $this->actingAs($this->pharmacist)->get(route('prescriptions.report'))
            ->assertSee('images/logo.png', false)
            ->assertOk()
            ->assertSee('Paciente Hoy')
            ->assertSee('Paciente Noche')
            ->assertDontSee('Paciente Ayer')
            ->assertDontSee('Paciente De Otro')
            ->assertSee('Farma Uno')
            ->assertSee('26/11/2026 10:30 PM');
    }

    public function test_pharmacist_cannot_see_another_pharmacist(): void
    {
        $this->delivered('Paciente De Otro', '2026-11-26 10:00', $this->otherPharmacist);

        $this->actingAs($this->pharmacist)
            ->get(route('prescriptions.report', ['farmaceutico' => $this->otherPharmacist->id]))
            ->assertOk()
            ->assertDontSee('Paciente De Otro');
    }

    public function test_week_month_and_range(): void
    {
        $this->delivered('Paciente Lunes', '2026-11-23 08:00', $this->pharmacist);      // misma semana
        $this->delivered('Paciente Domingo', '2026-11-22 18:00', $this->pharmacist);    // semana anterior, mismo mes
        $this->delivered('Paciente Octubre', '2026-10-31 18:00', $this->pharmacist);    // mes anterior

        $this->actingAs($this->pharmacist);

        $this->get(route('prescriptions.report', ['periodo' => 'semana']))
            ->assertSee('Paciente Lunes')->assertDontSee('Paciente Domingo');

        $this->get(route('prescriptions.report', ['periodo' => 'mes']))
            ->assertSee('Paciente Lunes')->assertSee('Paciente Domingo')->assertDontSee('Paciente Octubre');

        $this->get(route('prescriptions.report', ['periodo' => 'rango', 'desde' => '2026-10-31', 'hasta' => '2026-11-22']))
            ->assertSee('Paciente Octubre')->assertSee('Paciente Domingo')->assertDontSee('Paciente Lunes');

        $this->get(route('prescriptions.report', ['periodo' => 'rango', 'desde' => '2026-11-22', 'hasta' => '2026-11-01']))
            ->assertSessionHasErrors('hasta');
    }

    public function test_summary_totals_per_medicine(): void
    {
        $this->delivered('Ana', '2026-11-26 09:00', $this->pharmacist, 3);
        $this->delivered('Luis', '2026-11-26 10:00', $this->pharmacist, 4);

        $this->actingAs($this->pharmacist)->get(route('prescriptions.report'))
            ->assertSeeInOrder(['Resumen por medicamento', 'Ibuprofeno 400mg', '2', '7', 'Detalle de entregas']);
    }

    public function test_admin_sees_all_or_filters_by_pharmacist(): void
    {
        $this->delivered('Paciente Uno', '2026-11-26 09:00', $this->pharmacist);
        $this->delivered('Paciente Dos', '2026-11-26 10:00', $this->otherPharmacist);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('prescriptions.report'))
            ->assertSee('Paciente Uno')->assertSee('Paciente Dos')->assertSee('Entregó');

        $this->actingAs($admin)->get(route('prescriptions.report', ['farmaceutico' => $this->otherPharmacist->id]))
            ->assertDontSee('Paciente Uno')->assertSee('Paciente Dos');
    }

    public function test_other_roles_cannot_print_report(): void
    {
        foreach (['doctor', 'nurse', 'receptionist'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('prescriptions.report'))->assertForbidden();
        }
    }
}
