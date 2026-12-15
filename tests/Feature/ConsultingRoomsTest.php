<?php

namespace Tests\Feature;

use App\Models\ConsultingRoom;
use App\Models\ConsultingRoomAssignment;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ConsultingRoomsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $doctor;
    private ConsultingRoom $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->doctor = $this->makeDoctor('Dra. Ana', [
            'monday' => ['start' => '08:00', 'end' => '12:00'],
            'wednesday' => ['start' => '14:00', 'end' => '18:00'],
        ]);
        $this->room = ConsultingRoom::create(['name' => 'Consultorio 1', 'opens_at' => '07:00', 'closes_at' => '19:00']);
    }

    private function makeDoctor(string $name, array $hours, array $attrs = []): User
    {
        $doctor = User::factory()->create(['role' => 'doctor', 'name' => $name] + $attrs);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'working_days' => array_keys($hours),
            'working_hours' => $hours,
        ]);

        return $doctor;
    }

    private function assign(User $doctor, string $day, string $start, string $end, ?ConsultingRoom $room = null): ConsultingRoomAssignment
    {
        return ConsultingRoomAssignment::create([
            'consulting_room_id' => ($room ?? $this->room)->id,
            'doctor_id' => $doctor->id,
            'day' => $day,
            'start_time' => $start,
            'end_time' => $end,
        ]);
    }

    private function data(array $override = []): array
    {
        return array_merge([
            'consulting_room_id' => $this->room->id,
            'doctor_id' => $this->doctor->id,
            'day' => 'monday',
            'start_time' => '08:00',
            'end_time' => '12:00',
        ], $override);
    }

    // ---------- Acceso ----------

    public function test_only_admin_and_super_admin_can_open_the_panel(): void
    {
        $this->actingAs($this->admin)->get('/consulting-rooms')->assertOk()->assertSee('Consultorio 1');
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/consulting-rooms')->assertOk();

        foreach (['doctor', 'receptionist', 'nurse', 'pharmacist'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/consulting-rooms')->assertForbidden();
        }
    }

    public function test_component_actions_are_rejected_for_non_admins(): void
    {
        Volt::actingAs($this->doctor)->test('consulting-rooms.index')->assertForbidden();
    }

    // ---------- CRUD de consultorios ----------

    public function test_admin_creates_a_room(): void
    {
        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('createRoom')
            ->set('name', 'Consultorio 2')
            ->set('location', 'Planta alta')
            ->set('opens_at', '08:00')
            ->set('closes_at', '16:00')
            ->call('saveRoom')
            ->assertHasNoErrors()
            ->assertSet('roomModal', false);

        $room = ConsultingRoom::where('name', 'Consultorio 2')->first();
        $this->assertSame('Planta alta', $room->location);
        $this->assertSame(['08:00', '16:00'], [$room->opens_at, $room->closes_at]);
        $this->assertTrue($room->is_active);
    }

    public function test_room_validation_shows_clear_messages(): void
    {
        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('createRoom')
            ->set('name', 'Consultorio 1')
            ->set('opens_at', '18:00')
            ->set('closes_at', '08:00')
            ->call('saveRoom')
            ->assertHasErrors(['name' => 'unique', 'closes_at' => 'after'])
            ->assertSee('Ya existe un consultorio con ese nombre.')
            ->assertSee('La hora de cierre debe ser posterior a la de apertura.');

        $this->assertSame(1, ConsultingRoom::count());
    }

    public function test_admin_updates_a_room_keeping_its_own_name(): void
    {
        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('editRoom', $this->room->id)
            ->assertSet('name', 'Consultorio 1')
            ->set('location', 'Pasillo B')
            ->set('is_active', false)
            ->call('saveRoom')
            ->assertHasNoErrors();

        $this->room->refresh();
        $this->assertSame('Pasillo B', $this->room->location);
        $this->assertFalse($this->room->is_active);
    }

    public function test_cannot_shrink_room_hours_over_existing_assignments(): void
    {
        $this->assign($this->doctor, 'monday', '08:00', '12:00');

        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('editRoom', $this->room->id)
            ->set('opens_at', '09:00')
            ->call('saveRoom')
            ->assertHasErrors('opens_at');

        $this->assertSame('07:00', $this->room->refresh()->opens_at);
    }

    public function test_deleting_a_room_removes_its_assignments_only(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $this->assign($this->doctor, 'monday', '08:00', '10:00');
        $kept = $this->assign($this->doctor, 'monday', '10:00', '12:00', $other);

        Volt::actingAs($this->admin)->test('consulting-rooms.index')->call('deleteRoom', $this->room->id);

        $this->assertNull(ConsultingRoom::find($this->room->id));
        $this->assertSame([$kept->id], ConsultingRoomAssignment::pluck('id')->all());
    }

    // ---------- Disponibilidad ----------

    public function test_empty_room_is_free_all_day(): void
    {
        $this->assertSame([['start' => '07:00', 'end' => '19:00']], $this->room->freeSlots('monday'));
    }

    public function test_free_slots_are_the_gaps_between_assignments(): void
    {
        $other = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '12:00', 'end' => '19:00']]);
        $this->assign($this->doctor, 'monday', '08:00', '10:00');
        $this->assign($other, 'monday', '12:00', '13:00');
        $this->assign($other, 'monday', '13:00', '19:00'); // contiguo y hasta el cierre

        $this->assertSame([
            ['start' => '07:00', 'end' => '08:00'],
            ['start' => '10:00', 'end' => '12:00'],
        ], $this->room->refresh()->freeSlots('monday'));
        $this->assertSame([['start' => '07:00', 'end' => '19:00']], $this->room->freeSlots('tuesday'));
    }

    // ---------- Reglas de asignación ----------

    public function test_valid_assignment_has_no_conflicts_and_back_to_back_is_allowed(): void
    {
        $this->assertSame([], ConsultingRoomAssignment::conflicts($this->data()));

        $other = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '12:00', 'end' => '16:00']]);
        $this->assign($this->doctor, 'monday', '08:00', '12:00');
        $this->assertSame([], ConsultingRoomAssignment::conflicts($this->data([
            'doctor_id' => $other->id, 'start_time' => '12:00', 'end_time' => '16:00',
        ])));
    }

    public function test_rejects_day_the_doctor_does_not_work(): void
    {
        $this->assertSame(
            ['doctor_id' => 'Dra. Ana no atiende el día Martes según su perfil médico.'],
            ConsultingRoomAssignment::conflicts($this->data(['day' => 'tuesday']))
        );
    }

    public function test_rejects_hours_outside_the_doctor_schedule(): void
    {
        $conflicts = ConsultingRoomAssignment::conflicts($this->data(['start_time' => '07:30', 'end_time' => '11:00']));
        $this->assertSame(['start_time' => 'El horario de Dra. Ana el Lunes es de 08:00 a 12:00.'], $conflicts);
    }

    public function test_rejects_hours_outside_the_room_schedule(): void
    {
        $this->room->update(['opens_at' => '09:00']);
        $conflicts = ConsultingRoomAssignment::conflicts($this->data());
        $this->assertArrayHasKey('start_time', $conflicts);
        $this->assertStringContainsString('abre de 09:00 a 19:00', $conflicts['start_time']);
    }

    public function test_rejects_end_not_after_start(): void
    {
        $this->assertArrayHasKey('end_time', ConsultingRoomAssignment::conflicts($this->data(['start_time' => '10:00', 'end_time' => '10:00'])));
    }

    public function test_rejects_overlap_in_the_same_room(): void
    {
        $other = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00']]);
        $this->assign($other, 'monday', '09:00', '10:00');

        $conflicts = ConsultingRoomAssignment::conflicts($this->data());
        $this->assertSame(['start_time' => 'El consultorio Consultorio 1 ya está ocupado por Dr. Luis el Lunes de 09:00 a 10:00. No se pueden asignar dos médicos en el mismo consultorio a la misma hora.'], $conflicts);
    }

    public function test_panel_alerts_as_soon_as_the_chosen_time_is_taken_and_blocks_saving(): void
    {
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00']]);
        $this->assign($luis, 'monday', '09:00', '11:00');

        $component = Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'monday')
            ->set('a_start', '10:00')
            ->set('a_end', '12:00')
            ->assertSee('Consultorio ocupado')
            ->assertSee('Dr. Luis está asignado el Lunes de 09:00 a 11:00.');

        $this->assertMatchesRegularExpression('/<button type="submit"\s+disabled/', $component->html());

        // Aunque se fuerce el envío, el servidor tampoco lo guarda.
        $component->set('a_doctor_id', $this->doctor->id)
            ->set('a_start', '10:00')
            ->set('a_end', '12:00')
            ->call('saveAssignment')
            ->assertHasErrors('a_start')
            ->assertSet('assignModal', true);

        $this->assertSame(1, ConsultingRoomAssignment::count());
    }

    public function test_no_alert_when_the_time_is_free_or_only_touches_another_block(): void
    {
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00']]);
        $this->assign($luis, 'monday', '08:00', '10:00');

        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'monday')
            ->set('a_doctor_id', $this->doctor->id)
            ->set('a_start', '10:00')
            ->set('a_end', '12:00')
            ->assertDontSee('Consultorio ocupado')
            ->call('saveAssignment')
            ->assertHasNoErrors();

        $this->assertSame(2, ConsultingRoomAssignment::count());
    }

    public function test_save_rechecks_inside_the_transaction_for_simultaneous_saves(): void
    {
        // Otra persona guardó a Dr. Luis después de que se revisó el formulario.
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00']]);
        $this->assign($luis, 'monday', '08:00', '12:00');

        try {
            ConsultingRoomAssignment::saveMoving($this->data());
            $this->fail('Debió rechazar el segundo médico en el mismo consultorio y horario.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('start_time', $e->errors());
        }

        $this->assertSame([$luis->id], ConsultingRoomAssignment::pluck('doctor_id')->all());
    }

    // ---------- Unión de bloques del mismo médico ----------

    private function blocks(): array
    {
        return ConsultingRoomAssignment::orderBy('day')->orderBy('start_time')
            ->get(['consulting_room_id', 'doctor_id', 'day', 'start_time', 'end_time'])
            ->map(fn ($a) => "{$a->consulting_room_id}|{$a->doctor_id}|{$a->day}|{$a->start_time}-{$a->end_time}")
            ->all();
    }

    public function test_back_to_back_blocks_of_the_same_doctor_become_one(): void
    {
        $this->doctor->doctorProfile->update(['working_hours' => ['monday' => ['start' => '08:00', 'end' => '16:00']], 'working_days' => ['monday']]);
        $this->assign($this->doctor, 'monday', '08:00', '12:00');

        ConsultingRoomAssignment::saveMoving($this->data(['start_time' => '12:00', 'end_time' => '16:00']));

        $this->assertSame(["{$this->room->id}|{$this->doctor->id}|monday|08:00-16:00"], $this->blocks());
    }

    public function test_a_block_that_fills_a_gap_joins_both_sides(): void
    {
        $this->doctor->doctorProfile->update(['working_hours' => ['monday' => ['start' => '08:00', 'end' => '16:00']], 'working_days' => ['monday']]);
        $this->assign($this->doctor, 'monday', '08:00', '10:00');
        $this->assign($this->doctor, 'monday', '12:00', '16:00');

        ConsultingRoomAssignment::saveMoving($this->data(['start_time' => '10:00', 'end_time' => '12:00']));

        $this->assertSame(["{$this->room->id}|{$this->doctor->id}|monday|08:00-16:00"], $this->blocks());
    }

    public function test_editing_a_block_until_it_touches_another_merges_them(): void
    {
        $this->doctor->doctorProfile->update(['working_hours' => ['monday' => ['start' => '08:00', 'end' => '16:00']], 'working_days' => ['monday']]);
        $first = $this->assign($this->doctor, 'monday', '08:00', '10:00');
        $this->assign($this->doctor, 'monday', '12:00', '16:00');

        $kept = ConsultingRoomAssignment::saveMoving($this->data(['start_time' => '08:00', 'end_time' => '12:00']), $first->id);

        $this->assertSame($first->id, $kept->id);
        $this->assertSame(["{$this->room->id}|{$this->doctor->id}|monday|08:00-16:00"], $this->blocks());
    }

    public function test_blocks_are_not_merged_across_gaps_rooms_days_or_doctors(): void
    {
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '12:00', 'end' => '19:00']]);
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $this->assign($luis, 'monday', '12:00', '14:00');              // otro médico pegado
        $this->assign($this->doctor, 'wednesday', '14:00', '18:00');   // otro día
        $this->doctor->doctorProfile->update(['working_hours' => [
            'monday' => ['start' => '07:00', 'end' => '12:00'],
            'wednesday' => ['start' => '14:00', 'end' => '18:00'],
        ]]);
        $this->assign($this->doctor, 'monday', '07:00', '08:00', $other); // otro consultorio pegado
        $this->assign($this->doctor, 'monday', '11:30', '12:00');           // separado por un hueco

        ConsultingRoomAssignment::saveMoving($this->data(['start_time' => '08:00', 'end_time' => '11:00']));

        $this->assertSame(5, ConsultingRoomAssignment::count());
        $this->assertContains("{$this->room->id}|{$this->doctor->id}|monday|08:00-11:00", $this->blocks());
    }

    public function test_panel_assigning_the_next_free_slot_shows_a_single_block(): void
    {
        $this->doctor->doctorProfile->update(['working_hours' => ['monday' => ['start' => '08:00', 'end' => '16:00']], 'working_days' => ['monday']]);
        $this->assign($this->doctor, 'monday', '08:00', '12:00');

        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'monday', '12:00', '19:00')
            ->set('a_doctor_id', $this->doctor->id)
            ->assertSet('a_start', '12:00')
            ->assertSet('a_end', '16:00')
            ->call('saveAssignment')
            ->assertHasNoErrors()
            ->assertSee('08:00 – 16:00')
            ->assertDontSee('08:00 – 12:00');

        $this->assertSame(1, ConsultingRoomAssignment::count());
    }

    public function test_migration_merges_blocks_already_saved_apart(): void
    {
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '16:00', 'end' => '19:00']]);
        $this->assign($this->doctor, 'monday', '08:00', '12:00');
        $this->assign($this->doctor, 'monday', '12:00', '14:00');
        $this->assign($this->doctor, 'monday', '13:00', '15:00'); // cruzado
        $this->assign($this->doctor, 'monday', '17:00', '18:00'); // separado
        $this->assign($luis, 'monday', '15:00', '17:00');         // otro médico

        (require database_path('migrations/2026_12_15_000003_merge_contiguous_consulting_room_assignments.php'))->up();

        $r = $this->room->id;
        $this->assertSame([
            "$r|{$this->doctor->id}|monday|08:00-15:00",
            "$r|{$luis->id}|monday|15:00-17:00",
            "$r|{$this->doctor->id}|monday|17:00-18:00",
        ], $this->blocks());
    }

    // ---------- Alerta de médicos sin consultorio ----------

    private function uncovered(User $doctor): array
    {
        return ConsultingRoomAssignment::uncoveredSchedule(
            $doctor->fresh('doctorProfile'),
            ConsultingRoomAssignment::with('room')->where('doctor_id', $doctor->id)->get()
        );
    }

    public function test_doctor_without_any_room_has_their_whole_schedule_uncovered(): void
    {
        $this->assertSame([
            'monday' => [['start' => '08:00', 'end' => '12:00']],
            'wednesday' => [['start' => '14:00', 'end' => '18:00']],
        ], $this->uncovered($this->doctor));
    }

    public function test_partial_coverage_leaves_only_the_missing_pieces(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $this->assign($this->doctor, 'monday', '09:00', '10:00');
        $this->assign($this->doctor, 'monday', '11:00', '12:00', $other); // cuenta aunque sea otro consultorio
        $this->assign($this->doctor, 'wednesday', '14:00', '18:00');

        $this->assertSame([
            'monday' => [['start' => '08:00', 'end' => '09:00'], ['start' => '10:00', 'end' => '11:00']],
        ], $this->uncovered($this->doctor));
    }

    public function test_fully_covered_doctor_has_nothing_pending(): void
    {
        $this->assign($this->doctor, 'monday', '08:00', '12:00');
        $this->assign($this->doctor, 'wednesday', '14:00', '18:00');

        $this->assertSame([], $this->uncovered($this->doctor));
    }

    public function test_blocks_in_inactive_rooms_do_not_count_as_covered(): void
    {
        $this->assign($this->doctor, 'monday', '08:00', '12:00');
        $this->room->update(['is_active' => false]);

        $this->assertArrayHasKey('monday', $this->uncovered($this->doctor));
    }

    public function test_doctor_without_schedule_has_nothing_uncovered(): void
    {
        $noSchedule = User::factory()->create(['role' => 'doctor']);
        $this->assertSame([], $this->uncovered($noSchedule));
    }

    public function test_panel_alerts_doctors_without_room_and_hides_covered_ones(): void
    {
        $luis = $this->makeDoctor('Dr. Luis', ['friday' => ['start' => '08:00', 'end' => '12:00']]);
        $this->assign($luis, 'friday', '08:00', '12:00');
        $this->makeDoctor('Dr. Inactivo', ['friday' => ['start' => '08:00', 'end' => '12:00']], ['is_active' => false]);
        User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Sin Horario']);

        $html = Volt::actingAs($this->admin)->test('consulting-rooms.index')
            ->assertSee('1 médico tiene horas de atención sin consultorio asignado')
            ->assertSee('Sin ningún consultorio')
            ->assertSee('Lunes 08:00 – 12:00')
            ->assertSee('Miércoles 14:00 – 18:00')
            ->assertSee('Sin horario de atención en su perfil')
            ->assertSee('Dra. Sin Horario')
            ->assertDontSee('Dr. Inactivo')
            ->html();

        $alert = substr($html, strpos($html, 'sin consultorio asignado'), 3000);
        $this->assertStringNotContainsString('Dr. Luis', $alert);
    }

    public function test_no_alert_when_every_doctor_is_covered(): void
    {
        $this->assign($this->doctor, 'monday', '08:00', '12:00');
        $this->assign($this->doctor, 'wednesday', '14:00', '18:00');

        Volt::actingAs($this->admin)->test('consulting-rooms.index')
            ->assertDontSee('sin consultorio asignado');
    }

    public function test_assign_from_alert_prefills_doctor_range_and_a_free_room(): void
    {
        $busy = ConsultingRoom::create(['name' => 'A Consultorio ocupado']); // primero por nombre
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00']]);
        $this->assign($luis, 'monday', '08:00', '12:00', $busy);

        Volt::actingAs($this->admin)->test('consulting-rooms.index')
            ->call('assignUncovered', $this->doctor->id, 'monday', '08:00', '12:00')
            ->assertSet('assignModal', true)
            ->assertSet('a_room_id', $this->room->id)
            ->assertSet('a_doctor_id', $this->doctor->id)
            ->assertSet('a_day', 'monday')
            ->assertSet('a_start', '08:00')
            ->assertSet('a_end', '12:00')
            ->assertDontSee('No se pueden asignar dos médicos en el mismo consultorio')
            ->call('saveAssignment')
            ->assertHasNoErrors()
            ->assertSee('Miércoles 14:00 – 18:00')
            ->assertDontSeeHtml('Lunes 08:00 – 12:00 <span');

        $this->assertSame($this->room->id, ConsultingRoomAssignment::where('doctor_id', $this->doctor->id)->sole()->consulting_room_id);
    }

    public function test_assign_from_alert_without_active_rooms_explains_why(): void
    {
        $this->room->update(['is_active' => false]);

        Volt::actingAs($this->admin)->test('consulting-rooms.index')
            ->call('assignUncovered', $this->doctor->id, 'monday', '08:00', '12:00')
            ->assertSet('assignModal', false)
            ->assertSee('No hay consultorios activos.');
    }

    public function test_room_can_be_changed_in_the_assignment_form(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);

        Volt::actingAs($this->admin)->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'monday')
            ->set('a_room_id', (string) $other->id)
            ->set('a_doctor_id', $this->doctor->id)
            ->set('a_start', '08:00')
            ->set('a_end', '12:00')
            ->call('saveAssignment')
            ->assertHasNoErrors();

        $this->assertSame($other->id, ConsultingRoomAssignment::sole()->consulting_room_id);
    }

    public function test_room_clashes_only_lists_other_doctors_in_the_same_room_and_day(): void
    {
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00'], 'tuesday' => ['start' => '08:00', 'end' => '12:00']]);
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $clash = $this->assign($luis, 'monday', '08:00', '09:00');
        $this->assign($luis, 'tuesday', '08:00', '12:00');           // otro día
        $this->assign($this->doctor, 'monday', '10:00', '12:00', $other); // otro consultorio
        $this->assign($this->doctor, 'monday', '11:00', '12:00');    // el mismo médico

        $this->assertSame([$clash->id], ConsultingRoomAssignment::roomClashes($this->data())->pluck('id')->all());
    }

    public function test_doctor_busy_in_another_room_is_not_a_blocking_conflict(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $old = $this->assign($this->doctor, 'monday', '11:00', '12:00', $other);

        $this->assertSame([], ConsultingRoomAssignment::conflicts($this->data()));
        $this->assertSame([$old->id], ConsultingRoomAssignment::doctorClashes($this->data())->pluck('id')->all());
    }

    public function test_moving_releases_the_whole_old_block_when_fully_covered(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $old = $this->assign($this->doctor, 'monday', '08:00', '12:00', $other);

        $new = ConsultingRoomAssignment::saveMoving($this->data());

        $this->assertNull(ConsultingRoomAssignment::find($old->id));
        $this->assertSame([$new->id], ConsultingRoomAssignment::pluck('id')->all());
        $this->assertSame($this->room->id, $new->consulting_room_id);
    }

    public function test_moving_keeps_the_parts_of_the_old_block_that_do_not_overlap(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $old = $this->assign($this->doctor, 'monday', '08:00', '12:00', $other);
        $untouched = $this->assign($this->doctor, 'wednesday', '14:00', '18:00', $other); // otro día: no cambia

        ConsultingRoomAssignment::saveMoving($this->data(['start_time' => '09:00', 'end_time' => '10:30']));

        $left = ConsultingRoomAssignment::where('consulting_room_id', $other->id)->where('day', 'monday')
            ->orderBy('start_time')->get(['start_time', 'end_time'])->toArray();
        $this->assertSame([
            ['start_time' => '08:00', 'end_time' => '09:00'],
            ['start_time' => '10:30', 'end_time' => '12:00'],
        ], $left);
        $this->assertSame($old->id, ConsultingRoomAssignment::where('start_time', '08:00')->value('id'));
        $this->assertSame(['14:00', '18:00'], [$untouched->fresh()->start_time, $untouched->fresh()->end_time]);
    }

    public function test_moving_trims_only_the_overlapping_edge(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $old = $this->assign($this->doctor, 'monday', '08:00', '12:00', $other);

        ConsultingRoomAssignment::saveMoving($this->data(['start_time' => '10:00', 'end_time' => '12:00']));

        $this->assertSame(['08:00', '10:00'], [$old->fresh()->start_time, $old->fresh()->end_time]);
        $this->assertSame(2, ConsultingRoomAssignment::count());
    }

    public function test_other_doctors_blocks_are_never_touched_by_a_move(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $luis = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '08:00', 'end' => '12:00']]);
        $luisBlock = $this->assign($luis, 'monday', '08:00', '12:00', $other);

        ConsultingRoomAssignment::saveMoving($this->data());

        $this->assertNotNull($luisBlock->fresh());
    }

    public function test_assigning_from_the_panel_moves_the_doctor_and_says_so(): void
    {
        $other = ConsultingRoom::create(['name' => 'Consultorio 2']);
        $this->assign($this->doctor, 'wednesday', '14:00', '18:00', $other);

        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'wednesday')
            ->set('a_doctor_id', $this->doctor->id)
            ->assertSet('a_start', '14:00')
            ->assertSet('a_end', '18:00')
            ->assertSee('Este médico ya tiene un bloque en ese horario')
            ->assertSee('Mover aquí')
            ->call('saveAssignment')
            ->assertHasNoErrors()
            ->assertSet('assignModal', false)
            ->assertSee('Se liberó su horario en Consultorio 2.');

        $a = ConsultingRoomAssignment::sole();
        $this->assertSame($this->room->id, $a->consulting_room_id);
    }

    public function test_editing_an_assignment_does_not_clash_with_itself(): void
    {
        $a = $this->assign($this->doctor, 'monday', '08:00', '10:00');
        $this->assertSame([], ConsultingRoomAssignment::conflicts($this->data(['end_time' => '11:00']), $a->id));
    }

    public function test_rejects_inactive_room_inactive_doctor_and_non_doctor(): void
    {
        $inactive = $this->makeDoctor('Dr. Baja', ['monday' => ['start' => '08:00', 'end' => '12:00']], ['is_active' => false]);
        $this->assertArrayHasKey('doctor_id', ConsultingRoomAssignment::conflicts($this->data(['doctor_id' => $inactive->id])));
        $this->assertArrayHasKey('doctor_id', ConsultingRoomAssignment::conflicts($this->data(['doctor_id' => $this->admin->id])));

        $this->room->update(['is_active' => false]);
        $this->assertArrayHasKey('consulting_room_id', ConsultingRoomAssignment::conflicts($this->data()));
    }

    // ---------- Pantalla de asignación ----------

    public function test_choosing_a_doctor_suggests_the_free_part_of_their_schedule(): void
    {
        $other = $this->makeDoctor('Dr. Luis', ['monday' => ['start' => '07:00', 'end' => '09:00']]);
        $this->assign($other, 'monday', '07:00', '09:00');

        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'monday')
            ->set('a_doctor_id', $this->doctor->id)
            ->assertSet('a_start', '09:00')
            ->assertSet('a_end', '12:00');
    }

    public function test_admin_assigns_edits_and_removes_a_doctor(): void
    {
        $component = Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'wednesday', '14:00', '16:00')
            ->set('a_doctor_id', $this->doctor->id)
            ->set('a_start', '14:00')
            ->set('a_end', '16:00')
            ->call('saveAssignment')
            ->assertHasNoErrors()
            ->assertSet('assignModal', false);

        $a = ConsultingRoomAssignment::sole();
        $this->assertSame(['wednesday', '14:00', '16:00'], [$a->day, $a->start_time, $a->end_time]);

        $component->call('editAssignment', $a->id)
            ->set('a_end', '18:00')
            ->call('saveAssignment')
            ->assertHasNoErrors();
        $this->assertSame('18:00', $a->refresh()->end_time);

        $component->call('deleteAssignment', $a->id);
        $this->assertSame(0, ConsultingRoomAssignment::count());
    }

    public function test_conflict_is_shown_and_cleared_on_next_successful_save(): void
    {
        Volt::actingAs($this->admin)
            ->test('consulting-rooms.index')
            ->call('openAssign', $this->room->id, 'monday')
            ->set('a_doctor_id', $this->doctor->id)
            ->set('a_start', '06:00')
            ->set('a_end', '12:00')
            ->call('saveAssignment')
            ->assertHasErrors('a_start')
            ->assertSee('abre de 07:00 a 19:00')
            ->set('a_start', '08:00')
            ->call('saveAssignment')
            ->assertHasNoErrors();

        $this->assertSame(1, ConsultingRoomAssignment::count());
    }

    public function test_block_is_flagged_when_doctor_schedule_changes_later(): void
    {
        $a = $this->assign($this->doctor, 'monday', '08:00', '12:00');
        $this->assertTrue($a->isWithinDoctorSchedule());

        $this->doctor->doctorProfile->update(['working_hours' => [
            'monday' => ['start' => '10:00', 'end' => '12:00'],
            'wednesday' => ['start' => '14:00', 'end' => '18:00'],
        ]]);

        $this->assertFalse($a->fresh()->isWithinDoctorSchedule());
        $this->actingAs($this->admin)->get('/consulting-rooms')->assertSee('Fuera de su horario');
    }

    public function test_doctor_sees_assigned_rooms_in_their_profile(): void
    {
        $this->assign($this->doctor, 'monday', '08:00', '12:00');

        Volt::actingAs($this->doctor)
            ->test('medical-doctors.profile')
            ->assertSee('Consultorios asignados')
            ->assertSee('Consultorio 1')
            ->assertDontSee('Gestionar consultorios');
    }
}
