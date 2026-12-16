<?php

namespace Tests\Feature;

use App\Models\MedicalSpecialty;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserStaffCategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function newUserForm()
    {
        return Volt::actingAs($this->admin)->test('users.index')
            ->call('openModal')
            ->set('name', 'Marta Rivas')
            ->set('email', 'marta@example.com')
            ->set('password', 'secreto123');
    }

    private function staffOf(string $email): StaffMember
    {
        return User::where('email', $email)->firstOrFail()->staffMember()->firstOrFail();
    }

    public function test_position_is_disabled_until_type_is_chosen_and_lists_only_that_type(): void
    {
        $form = $this->newUserForm()
            ->assertSet('staffCategory', '')
            ->assertSet('staffPosition', '')
            ->assertSee('Primero elija el tipo de personal')
            ->assertSeeHtml('id="user-staff-position" wire:model.live="staffPosition" disabled');

        $form->set('staffCategory', 'collaborator')
            ->assertDontSeeHtml('id="user-staff-position" wire:model.live="staffPosition" disabled')
            ->assertSee('Seleccione el cargo…')
            ->assertSeeHtml('<option value="Enfermera">')
            ->assertSeeHtml('<option value="Personal de limpieza">')
            ->assertDontSeeHtml('<option value="Tesorero">');

        $form->set('staffCategory', 'directive')
            ->assertSeeHtml('<option value="Presidente">')
            ->assertSeeHtml('<option value="Asesor Jurídico">')
            ->assertDontSeeHtml('<option value="Enfermera">');
    }

    public function test_position_sets_the_system_role(): void
    {
        $form = $this->newUserForm()->set('staffCategory', 'collaborator');

        foreach (['Enfermera' => 'nurse', 'Secretaria' => 'receptionist', 'Farmacéutico' => 'pharmacist', 'Personal de limpieza' => 'staff'] as $position => $role) {
            $form->set('staffPosition', $position)->assertSet('role', $role);
        }
        $form->set('staffPosition', 'Secretaria')->assertSee('Acceso al sistema: Recepción: citas y pacientes');
    }

    public function test_every_directive_position_gets_administrator_profile(): void
    {
        $form = $this->newUserForm()->set('staffCategory', 'directive');

        foreach (['Presidente', 'Vicepresidente', 'Tesorero', 'Administrador', 'Asesor Jurídico'] as $position) {
            $form->set('staffPosition', $position)
                ->assertSet('role', 'admin')
                ->assertSee('Acceso al sistema: Administración: todo el sistema');
        }

        $form->call('save')->assertHasNoErrors();
        $this->assertSame('admin', User::where('email', 'marta@example.com')->value('role'));
        $this->assertSame('Asesor Jurídico', $this->staffOf('marta@example.com')->position);
    }

    public function test_medical_type_selects_doctor_automatically_and_changing_type_clears_position(): void
    {
        $this->newUserForm()
            ->set('staffCategory', 'medical')
            ->assertSet('staffPosition', 'Médico')
            ->assertSet('role', 'doctor')
            ->assertSee('Especialidad(es)')
            ->set('staffCategory', 'directive')
            ->assertSet('staffPosition', '')
            ->assertSet('role', '')
            ->assertDontSee('Especialidad(es)');
    }

    public function test_creating_directive_saves_role_position_and_monthly_pay(): void
    {
        $this->newUserForm()
            ->set('staffCategory', 'directive')
            ->set('staffPosition', 'Tesorero')
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('email', 'marta@example.com')->firstOrFail();
        $staff = $this->staffOf('marta@example.com');
        $this->assertSame('admin', $user->role);
        $this->assertSame(['directive', 'monthly', 'Tesorero'], [$staff->category, $staff->pay_frequency, $staff->position]);
    }

    public function test_doctor_is_created_as_medical_staff_paid_daily(): void
    {
        $specialty = MedicalSpecialty::create(['name' => 'Pediatría']);

        $this->newUserForm()
            ->set('staffCategory', 'medical')
            ->set('specialtyIds', [(string) $specialty->id])
            ->call('save')
            ->assertHasNoErrors();

        $staff = $this->staffOf('marta@example.com');
        $this->assertSame(['medical', 'daily', 'Médico'], [$staff->category, $staff->pay_frequency, $staff->position]);
    }

    public function test_missing_or_mismatched_choices_are_rejected_and_nothing_is_saved(): void
    {
        $this->newUserForm()
            ->call('save')
            ->assertHasErrors(['staffCategory', 'staffPosition'])
            ->assertSee('Elija el tipo de personal')
            ->assertSee('Elija el cargo.');

        // Un cargo de otro tipo (o un rol forzado desde el navegador) no pasa.
        $this->newUserForm()
            ->set('staffCategory', 'collaborator')
            ->set('staffPosition', 'Presidente')
            ->set('role', 'super_admin')
            ->call('save')
            ->assertHasErrors(['staffPosition'])
            ->assertSee('Ese cargo no corresponde al tipo de personal elegido.');

        $this->assertDatabaseMissing('users', ['email' => 'marta@example.com']);
        $this->assertSame(0, StaffMember::count());
    }

    public function test_super_admin_is_a_separate_profile_only_a_super_admin_can_give(): void
    {
        // Un administrador no ve la opción, y Super Administrador ya no es un cargo de directivo.
        $this->newUserForm()
            ->assertDontSeeHtml('<option value="super_admin">')
            ->set('staffCategory', 'directive')
            ->assertDontSeeHtml('<option value="Super Administrador">')
            ->set('staffCategory', 'super_admin')
            ->set('staffPosition', 'Super Administrador')
            ->call('save')
            ->assertHasErrors(['staffCategory']);
        $this->assertDatabaseMissing('users', ['email' => 'marta@example.com']);

        $super = User::factory()->create(['role' => 'super_admin']);
        Volt::actingAs($super)->test('users.index')
            ->call('openModal')
            ->set('name', 'Soporte')->set('email', 'soporte@example.com')->set('password', 'secreto123')
            ->assertSeeHtml('<option value="super_admin">Super administrador</option>')
            ->set('staffCategory', 'super_admin')
            ->assertSet('staffPosition', 'Super Administrador')
            ->assertSet('role', 'super_admin')
            ->assertSee('No entra en la nómina')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Super administrador (fuera de nómina)');

        $created = User::where('email', 'soporte@example.com')->firstOrFail();
        $this->assertSame('super_admin', $created->role);
        $this->assertNull($created->staffMember()->first(), 'El super administrador no tiene ficha de nómina.');
    }

    public function test_promoting_to_super_admin_removes_payroll_record_or_deactivates_it_if_paid(): void
    {
        $super = User::factory()->create(['role' => 'super_admin']);
        $clean = User::factory()->create(['role' => 'admin']);
        $paid = User::factory()->create(['role' => 'admin']);
        StaffMember::syncUser($clean);
        $paidStaff = StaffMember::syncUser($paid);
        app(\App\Actions\RegisterStaffPayment::class)->advance($paidStaff, ['amount' => 10, 'payment_method' => 'Efectivo', 'date' => now()->toDateString()], $this->admin);

        foreach ([$clean, $paid] as $user) {
            Volt::actingAs($super)->test('users.index')
                ->call('edit', $user->id)
                ->set('staffCategory', 'super_admin')
                ->call('save')
                ->assertHasNoErrors();
        }

        $this->assertNull($clean->staffMember()->first());
        $this->assertFalse($paid->staffMember()->first()->is_active, 'Con pagos se conserva el historial, inactiva.');

        // Editado por un administrador, conserva su perfil y tampoco vuelve a la nómina.
        Volt::actingAs($this->admin)->test('users.index')
            ->call('edit', $clean->id)
            ->assertSet('staffCategory', 'super_admin')
            ->assertSet('staffPosition', 'Super Administrador')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('super_admin', $clean->fresh()->role);
        $this->assertNull($clean->staffMember()->first());
    }

    public function test_editing_loads_type_and_position_and_keeps_salary(): void
    {
        $user = User::factory()->create(['role' => 'nurse']);
        StaffMember::syncUser($user)->update(['base_salary' => 250]);

        Volt::actingAs($this->admin)->test('users.index')
            ->call('edit', $user->id)
            ->assertSet('staffCategory', 'collaborator')
            ->assertSet('staffPosition', 'Enfermera')
            ->set('staffCategory', 'directive')
            ->set('staffPosition', 'Vicepresidente')
            ->call('save')
            ->assertHasNoErrors();

        $staff = $user->staffMember()->first();
        $this->assertSame('admin', $user->fresh()->role);
        $this->assertSame(['directive', 'monthly', '250.00', 'Vicepresidente'], [$staff->category, $staff->pay_frequency, $staff->base_salary, $staff->position]);
        $this->assertSame(1, StaffMember::where('user_id', $user->id)->count());
    }

    public function test_editing_user_with_custom_position_proposes_the_one_matching_its_role(): void
    {
        $user = User::factory()->create(['role' => 'receptionist']);
        StaffMember::syncUser($user)->update(['position' => 'Jefa de citas']);

        Volt::actingAs($this->admin)->test('users.index')
            ->call('edit', $user->id)
            ->assertSet('staffCategory', 'collaborator')
            ->assertSet('staffPosition', 'Secretaria')
            ->assertSet('role', 'receptionist');
    }

    public function test_user_without_payroll_record_is_classified_on_save_and_list_shows_type(): void
    {
        $user = User::factory()->create(['role' => 'pharmacist', 'name' => 'Luisa Farmacia']);

        Volt::actingAs($this->admin)->test('users.index')
            ->assertSee('Sin clasificar')
            ->call('edit', $user->id)
            ->assertSet('staffPosition', 'Farmacéutico')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Colaborador');

        $this->assertSame(['collaborator', 'Farmacéutico'], [$user->staffMember()->first()->category, $user->staffMember()->first()->position]);
    }
}
