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

    public function test_doctor_and_patient_series(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Luis']);
        $patient = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-123456']);
        Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'date' => '2026-12-10', 'time' => '09:00', 'status' => 'completed']);

        $data = Volt::actingAs($this->admin)->test('reports.index')->instance()->chartData();

        $this->assertSame(['Dr. Luis'], $data['doctor']['labels']->all());
        $this->assertEquals([1], $data['doctor']['totals']->all());
        $this->assertSame(['2026-12'], $data['patient']['labels']->all());
        $this->assertEquals([1], $data['patient']['totals']->all());
    }
}
