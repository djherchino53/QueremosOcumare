<?php

namespace Tests\Feature;

use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class MedicalHistoryPatientSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;
    private Patient $ana;
    private Patient $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->doctor = User::factory()->create(['role' => 'doctor']);
        $this->ana = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12.345.678']);
        $this->luis = Patient::create(['name' => 'Luis Mora', 'dni' => 'V-20.111.222']);

        foreach ([$this->ana, $this->luis] as $patient) {
            MedicalHistory::create([
                'patient_id' => $patient->id, 'doctor_id' => $this->doctor->id,
                'diagnosis' => 'Control de ' . $patient->name, 'treatment' => 'x', 'date' => '2026-11-20',
            ]);
        }
    }

    public function test_list_search_by_name_or_cedula_in_any_format(): void
    {
        foreach (['ana pé', 'V-12.345.678', '12345678', '345.678'] as $term) {
            Volt::actingAs($this->doctor)->test('medical-histories.index')
                ->set('search', $term)
                ->assertSee('Control de Ana Pérez')
                ->assertDontSee('Control de Luis Mora');
        }
    }

    public function test_form_search_filters_and_autoselects_single_match(): void
    {
        Volt::actingAs($this->doctor)->test('medical-histories.index')
            ->call('openModal')
            ->set('formPatientSearch', '20.111')
            ->assertSet('patient_id', $this->luis->id)
            ->assertViewHas('patients', fn ($patients) => $patients->pluck('id')->all() === [$this->luis->id])
            // El paciente elegido se conserva aunque la búsqueda cambie.
            ->set('formPatientSearch', 'zzz')
            ->assertViewHas('patients', fn ($patients) => $patients->pluck('id')->all() === [$this->luis->id]);

        Volt::actingAs($this->doctor)->test('medical-histories.index')
            ->call('openModal')
            ->set('formPatientSearch', 'zzz')
            ->assertSee('Ningún paciente coincide');
    }

    public function test_form_search_is_cleared_when_reopening(): void
    {
        Volt::actingAs($this->doctor)->test('medical-histories.index')
            ->call('openModal')
            ->set('formPatientSearch', 'Ana')
            ->call('closeModal')
            ->call('openModal')
            ->assertSet('formPatientSearch', '')
            ->assertViewHas('patients', fn ($patients) => $patients->count() === 2);
    }
}
