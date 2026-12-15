<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DoctorScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->doctor = User::factory()->create(['role' => 'doctor']);
    }

    public function test_new_profile_starts_with_no_working_days_and_default_hours(): void
    {
        $component = Volt::actingAs($this->doctor)->test('medical-doctors.profile');

        foreach (array_keys(DoctorProfile::DAYS) as $day) {
            $component->assertSet("schedule.$day.active", false)
                ->assertSet("schedule.$day.start", '08:00')
                ->assertSet("schedule.$day.end", '16:00');
        }
    }

    public function test_saves_a_different_range_for_each_day(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->set('schedule.monday.active', true)
            ->set('schedule.monday.start', '08:00')
            ->set('schedule.monday.end', '12:00')
            ->set('schedule.thursday.active', true)
            ->set('schedule.thursday.start', '14:00')
            ->set('schedule.thursday.end', '18:30')
            ->call('save')
            ->assertHasNoErrors();

        $profile = $this->doctor->doctorProfile()->first();
        $this->assertSame(['monday', 'thursday'], $profile->working_days);
        $this->assertSame([
            'monday' => ['start' => '08:00', 'end' => '12:00'],
            'thursday' => ['start' => '14:00', 'end' => '18:30'],
        ], $profile->schedule());
        $this->assertNull($profile->hoursFor('tuesday'));
    }

    public function test_unchecked_day_is_removed_and_other_days_keep_their_hours(): void
    {
        DoctorProfile::create([
            'user_id' => $this->doctor->id,
            'working_days' => ['monday', 'friday'],
            'working_hours' => [
                'monday' => ['start' => '07:00', 'end' => '11:00'],
                'friday' => ['start' => '13:00', 'end' => '17:00'],
            ],
        ]);

        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->assertSet('schedule.monday.start', '07:00')
            ->set('schedule.friday.active', false)
            ->call('save')
            ->assertHasNoErrors();

        $profile = $this->doctor->doctorProfile()->first();
        $this->assertSame(['monday' => ['start' => '07:00', 'end' => '11:00']], $profile->schedule());
    }

    public function test_end_before_start_shows_clear_message_and_does_not_save(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->set('schedule.tuesday.active', true)
            ->set('schedule.tuesday.start', '15:00')
            ->set('schedule.tuesday.end', '09:00')
            ->call('save')
            ->assertHasErrors(['schedule.tuesday.end' => 'after'])
            ->assertSee('Martes: la hora de cierre debe ser posterior a la de inicio.');

        $this->assertSame([], $this->doctor->doctorProfile()->first()->schedule());
    }

    public function test_missing_or_invalid_hours_are_rejected_only_on_active_days(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->set('schedule.wednesday.active', true)
            ->set('schedule.wednesday.start', '')
            ->set('schedule.saturday.start', 'basura') // inactivo: se ignora
            ->call('save')
            ->assertHasErrors(['schedule.wednesday.start' => 'required'])
            ->assertHasNoErrors('schedule.saturday.start');
    }

    public function test_previous_error_is_cleared_after_a_successful_save(): void
    {
        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->set('schedule.monday.active', true)
            ->set('schedule.monday.end', '07:00')
            ->call('save')
            ->assertHasErrors('schedule.monday.end')
            ->set('schedule.monday.end', '10:00')
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_legacy_shared_range_is_applied_to_every_working_day(): void
    {
        $profile = DoctorProfile::create([
            'user_id' => $this->doctor->id,
            'working_days' => ['monday', 'wednesday'],
            'working_hours' => ['start' => '09:00', 'end' => '13:00'],
        ]);

        $this->assertSame([
            'monday' => ['start' => '09:00', 'end' => '13:00'],
            'wednesday' => ['start' => '09:00', 'end' => '13:00'],
        ], $profile->schedule());

        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->assertSet('schedule.monday.active', true)
            ->assertSet('schedule.wednesday.start', '09:00')
            ->assertSet('schedule.tuesday.active', false);
    }

    public function test_unknown_days_in_stored_data_are_ignored(): void
    {
        $profile = new DoctorProfile([
            'working_days' => ['monday', 'holiday'],
            'working_hours' => ['monday' => ['start' => '08:00', 'end' => '10:00'], 'holiday' => ['start' => '1', 'end' => '2']],
        ]);

        $this->assertSame(['monday'], array_keys($profile->schedule()));
        $this->assertSame(
            ['working_days' => [], 'working_hours' => []],
            DoctorProfile::scheduleAttributes(['holiday' => ['active' => true, 'start' => '08:00', 'end' => '09:00']])
        );
    }

    public function test_admin_can_edit_a_doctor_schedule_but_another_doctor_cannot(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Volt::actingAs($admin)
            ->test('medical-doctors.profile', ['user' => $this->doctor])
            ->set('schedule.friday.active', true)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(['friday'], $this->doctor->doctorProfile()->first()->working_days);

        $otherDoctor = User::factory()->create(['role' => 'doctor']);
        Volt::actingAs($otherDoctor)
            ->test('medical-doctors.profile', ['user' => $this->doctor])
            ->assertForbidden();
    }

    public function test_dashboard_shows_each_day_its_own_hours(): void
    {
        DoctorProfile::create([
            'user_id' => $this->doctor->id,
            'working_days' => ['monday', 'thursday'],
            'working_hours' => [
                'monday' => ['start' => '08:00', 'end' => '12:00'],
                'thursday' => ['start' => '14:00', 'end' => '18:30'],
            ],
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        Volt::actingAs($admin)
            ->test('dashboard')
            ->assertSee('08:00')
            ->assertSee('12:00')
            ->assertSee('14:00')
            ->assertSee('18:30');
    }
}
