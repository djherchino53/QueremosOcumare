<?php

namespace Tests\Feature;

use App\Models\MedicalSpecialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserDoctorSpecialtyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private MedicalSpecialty $cardio;
    private MedicalSpecialty $pedia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->cardio = MedicalSpecialty::create(['name' => 'Cardiología']);
        $this->pedia = MedicalSpecialty::create(['name' => 'Pediatría']);
    }

    private function newUserForm(string $role)
    {
        return Volt::actingAs($this->admin)
            ->test('users.index')
            ->call('openModal')
            ->set('name', 'Dra. Rosa Terán')
            ->set('email', 'rosa@example.com')
            ->set('password', 'secreto123')
            ->set('staffCategory', ['doctor' => 'medical', 'admin' => 'directive'][$role] ?? 'collaborator')
            ->set('staffPosition', ['doctor' => 'Médico', 'receptionist' => 'Secretaria', 'nurse' => 'Enfermera', 'admin' => 'Administrador', 'staff' => 'Personal de limpieza'][$role]);
    }

    public function test_specialties_appear_only_when_position_is_doctor(): void
    {
        $this->newUserForm('receptionist')->assertDontSee('Especialidad(es)')
            ->set('staffCategory', 'medical')->assertSee('Especialidad(es)')->assertSee('Cardiología');
    }

    public function test_creating_a_doctor_requires_at_least_one_specialty(): void
    {
        $this->newUserForm('doctor')
            ->call('save')
            ->assertHasErrors(['specialtyIds' => 'required'])
            ->assertSee('Seleccione al menos una especialidad para el médico.');

        $this->assertNull(User::where('email', 'rosa@example.com')->first());
    }

    public function test_creating_a_doctor_links_specialties_and_creates_profile(): void
    {
        $this->newUserForm('doctor')
            ->set('specialtyIds', [(string) $this->cardio->id, (string) $this->pedia->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('isModalOpen', false);

        $doctor = User::where('email', 'rosa@example.com')->first();
        $this->assertEqualsCanonicalizing([$this->cardio->id, $this->pedia->id], $doctor->specialties->pluck('id')->all());
        $this->assertNotNull($doctor->doctorProfile);
    }

    public function test_non_doctor_does_not_need_or_get_specialties(): void
    {
        $this->newUserForm('nurse')
            ->set('specialtyIds', [(string) $this->cardio->id]) // marcado antes de cambiar el rol
            ->call('save')
            ->assertHasNoErrors();

        $nurse = User::where('email', 'rosa@example.com')->first();
        $this->assertCount(0, $nurse->specialties);
        $this->assertNull($nurse->doctorProfile);
    }

    public function test_unknown_specialty_is_rejected(): void
    {
        $this->newUserForm('doctor')
            ->set('specialtyIds', ['999'])
            ->call('save')
            ->assertHasErrors('specialtyIds.0');

        $this->assertNull(User::where('email', 'rosa@example.com')->first());
    }

    public function test_editing_a_doctor_loads_and_updates_specialties(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        $doctor->specialties()->attach($this->cardio->id);

        Volt::actingAs($this->admin)
            ->test('users.index')
            ->call('edit', $doctor->id)
            ->assertSet('specialtyIds', [(string) $this->cardio->id])
            ->set('specialtyIds', [(string) $this->pedia->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$this->pedia->id], $doctor->fresh()->specialties->pluck('id')->all());
    }

    public function test_changing_role_away_from_doctor_keeps_previous_specialties(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        $doctor->specialties()->attach($this->cardio->id);

        Volt::actingAs($this->admin)
            ->test('users.index')
            ->call('edit', $doctor->id)
            ->set('staffCategory', 'directive')->set('staffPosition', 'Administrador')
            ->set('specialtyIds', [])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame([$this->cardio->id], $doctor->fresh()->specialties->pluck('id')->all());
    }

    public function test_error_clears_when_type_changes_or_form_reopens(): void
    {
        $this->newUserForm('doctor')
            ->call('save')
            ->assertHasErrors('specialtyIds')
            ->set('staffCategory', 'collaborator')->set('staffPosition', 'Personal de limpieza')
            ->assertHasNoErrors('specialtyIds')
            ->call('openModal')
            ->assertHasNoErrors();
    }
}
