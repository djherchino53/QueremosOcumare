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

class ReportsChartsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00');
        $this->admin = User::factory()->create(['role' => 'admin']);

        CashMovement::create(['amount' => 100, 'type' => 'in', 'category' => 'Consulta', 'date' => '2026-11-10', 'user_id' => $this->admin->id]);
        CashMovement::create(['amount' => 30, 'type' => 'out', 'category' => 'Insumos', 'date' => '2026-11-20', 'user_id' => $this->admin->id]);
        CashMovement::create(['amount' => 50, 'type' => 'in', 'category' => 'Consulta', 'date' => '2026-12-05', 'user_id' => $this->admin->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_page_draws_the_charts_on_every_visit_not_only_on_full_load(): void
    {
        // El script va en @script (corre también al llegar desde el menú) y no depende de un CDN
        // ni del evento livewire:initialized, que solo ocurre al cargar la página completa.
        $this->actingAs($this->admin)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('window.loadChartJs()', false)
            ->assertSee('charts-updated', false)
            ->assertDontSee('cdn.jsdelivr.net/npm/chart.js', false)
            ->assertDontSee('livewire:initialized', false)
            ->assertSee('wire:ignore', false);
    }

    public function test_chart_data_covers_the_selected_period(): void
    {
        $data = Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-11-01')
            ->set('endDate', '2026-12-15')
            ->instance()->chartData();

        $this->assertSame(['2026-11', '2026-12'], $data['finance']['labels']->all());
        $this->assertEquals([100, 50], $data['finance']['income']->all());
        $this->assertEquals([30, 0], $data['finance']['expense']->all());
    }

    public function test_changing_dates_redraws_the_charts_with_the_new_data(): void
    {
        Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-12-01')
            ->assertDispatched('charts-updated', function ($event, $params) {
                $finance = collect($params['data']['finance'])->map(fn ($v) => collect($v)->all());

                return $finance['labels'] === ['2026-12'] && $finance['income'] == [50];
            })
            ->assertSee('$50.00');
    }

    public function test_other_changes_do_not_redraw_the_charts(): void
    {
        Volt::actingAs($this->admin)->test('reports.index')
            ->call('$refresh')
            ->assertNotDispatched('charts-updated');
    }

    public function test_doctor_chart_counts_attended_and_completed_appointments(): void
    {
        $luis = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Luis']);
        $rosa = User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Rosa']);
        $patient = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-123456']);
        $appt = fn (User $doctor, string $status, string $date = '2026-12-10') => Appointment::create([
            'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'date' => $date, 'time' => '09:00', 'status' => $status,
        ]);
        $appt($luis, 'attended');   // al guardar la historia médica
        $appt($luis, 'completed');
        $appt($rosa, 'attended');
        $appt($rosa, 'pending');    // no cuentan: aún sin atender, en consulta o canceladas
        $appt($rosa, 'attending');
        $appt($rosa, 'cancelled');
        $appt($luis, 'attended', '2026-11-30'); // fuera del período

        $component = Volt::actingAs($this->admin)->test('reports.index');
        $data = $component->instance()->chartData();

        $this->assertSame(['Dr. Luis', 'Dra. Rosa'], $data['doctor']['labels']->all());
        $this->assertEquals([2, 1], $data['doctor']['totals']->all());
        $component->assertSee('Atenciones por Médico (Citas Atendidas)')->assertSee('3 atendidas');
    }

    public function test_doctor_chart_has_an_empty_message(): void
    {
        Volt::actingAs($this->admin)->test('reports.index')
            ->assertSee('Sin citas atendidas en el período.');
        $this->assertSame([], Volt::actingAs($this->admin)->test('reports.index')->instance()->chartData()['doctor']['labels']->all());
    }

    public function test_patients_chart_is_daily_for_short_periods_with_zero_days(): void
    {
        Patient::create(['name' => 'Ana', 'dni' => '1'])->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();
        Patient::create(['name' => 'Beto', 'dni' => '2'])->forceFill(['created_at' => '2026-12-02 15:00:00'])->save();
        Patient::create(['name' => 'Carla', 'dni' => '3'])->forceFill(['created_at' => '2026-12-04 09:00:00'])->save();
        Patient::create(['name' => 'Viejo', 'dni' => '4'])->forceFill(['created_at' => '2026-10-01 09:00:00'])->save();

        $component = Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-12-01')
            ->set('endDate', '2026-12-05');
        $data = $component->instance()->chartData();

        $this->assertTrue($data['patient']['byDay']);
        $this->assertSame(['01/12', '02/12', '03/12', '04/12', '05/12'], $data['patient']['labels']);
        $this->assertSame([0, 2, 0, 1, 0], $data['patient']['totals']);
        $component->assertSee('Nuevos Registros por Día');
    }

    public function test_patients_chart_is_monthly_for_long_periods(): void
    {
        Patient::create(['name' => 'Ana', 'dni' => '1'])->forceFill(['created_at' => '2026-09-15 10:00:00'])->save();
        Patient::create(['name' => 'Beto', 'dni' => '2'])->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();

        $component = Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-09-01')
            ->set('endDate', '2026-12-15');
        $data = $component->instance()->chartData();

        $this->assertFalse($data['patient']['byDay']);
        $this->assertCount(4, $data['patient']['labels']);
        $this->assertSame([1, 0, 0, 1], $data['patient']['totals']);
        $component->assertSee('Nuevos Registros por Mes');
    }

    public function test_total_registered_patients_ignores_the_period(): void
    {
        Patient::create(['name' => 'Ana', 'dni' => '1'])->forceFill(['created_at' => '2025-01-10 10:00:00'])->save();
        Patient::create(['name' => 'Beto', 'dni' => '2'])->forceFill(['created_at' => '2026-12-02 10:00:00'])->save();

        Volt::actingAs($this->admin)->test('reports.index')
            ->assertSee('Pacientes Registrados')
            ->assertViewHas('summary', fn ($summary) => $summary['totalPatients'] === 2 && $summary['newPatients'] === 1);
    }

    public function test_reversed_dates_do_not_break_the_patients_chart(): void
    {
        $data = Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-12-10')
            ->set('endDate', '2026-12-01')
            ->instance()->chartData();

        $this->assertSame([], $data['patient']['labels']);
        $this->assertSame([], $data['patient']['totals']);
    }

    public function test_patients_are_counted_by_venezuela_day(): void
    {
        // 02/12 21:30 en Venezuela = 03/12 01:30 UTC: cuenta el 02/12.
        Patient::create(['name' => 'Noche', 'dni' => '1'])->forceFill(['created_at' => '2026-12-03 01:30:00'])->save();
        // 30/11 22:00 en Venezuela = 01/12 02:00 UTC: queda fuera de un período que empieza el 01/12.
        Patient::create(['name' => 'Noviembre', 'dni' => '2'])->forceFill(['created_at' => '2026-12-01 02:00:00'])->save();
        // 05/12 23:00 en Venezuela = 06/12 03:00 UTC: entra en un período que termina el 05/12.
        Patient::create(['name' => 'Ultimo', 'dni' => '3'])->forceFill(['created_at' => '2026-12-06 03:00:00'])->save();

        $component = Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-12-01')
            ->set('endDate', '2026-12-05');
        $data = $component->instance()->chartData();

        $this->assertSame([0, 1, 0, 0, 1], $data['patient']['totals']);
        $component->assertViewHas('summary', fn ($summary) => $summary['newPatients'] === 2);

        // Por mes también: el de las 22:00 del 30/11 es de noviembre.
        $monthly = Volt::actingAs($this->admin)->test('reports.index')
            ->set('startDate', '2026-09-01')
            ->set('endDate', '2026-12-15')
            ->instance()->chartData();
        $this->assertSame([0, 0, 1, 2], $monthly['patient']['totals']);
    }
}
