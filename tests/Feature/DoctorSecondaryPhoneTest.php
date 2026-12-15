<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DoctorSecondaryPhoneTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->doctor = User::factory()->create(['role' => 'doctor', 'phone' => '04121111111']);
    }

    public function test_doctor_saves_a_secondary_phone_without_touching_the_main_one(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->assertSet('secondary_phone', null)
            ->set('secondary_phone', '04142222222')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('04142222222', $this->doctor->doctorProfile()->value('secondary_phone'));
        $this->assertSame('04121111111', $this->doctor->fresh()->phone);
    }

    public function test_saved_secondary_phone_is_loaded_and_can_be_cleared(): void
    {
        DoctorProfile::create(['user_id' => $this->doctor->id, 'secondary_phone' => '04142222222']);

        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->assertSet('secondary_phone', '04142222222')
            ->set('secondary_phone', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($this->doctor->doctorProfile()->value('secondary_phone'));
    }

    public function test_secondary_phone_must_differ_from_main(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->set('secondary_phone', '04121111111')
            ->call('save')
            ->assertHasErrors(['secondary_phone' => 'different'])
            ->assertSee('El teléfono secundario debe ser distinto del principal.');

        $this->assertNull($this->doctor->doctorProfile()->value('secondary_phone'));
    }

    public function test_admin_can_set_a_doctor_secondary_phone(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        Volt::actingAs($admin)
            ->test('medical-doctors.profile', ['user' => $this->doctor])
            ->set('secondary_phone', '04243333333')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('04243333333', $this->doctor->doctorProfile()->value('secondary_phone'));
    }

    public function test_dashboard_directory_shows_both_phones(): void
    {
        DoctorProfile::create(['user_id' => $this->doctor->id, 'secondary_phone' => '04142222222']);
        $admin = User::factory()->create(['role' => 'admin']);

        Volt::actingAs($admin)
            ->test('dashboard')
            ->assertSee('04121111111')
            ->assertSee('04142222222');
    }
}
