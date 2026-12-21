<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ConsultingRoom;
use App\Models\ConsultingRoomAssignment;
use App\Models\MedicalSpecialty;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PatientQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $reception;
    private User $cardio;   // Dr. Corazón, Cardiología
    private User $pedia;    // Dra. Niños, Pediatría y Cardiología
    private MedicalSpecialty $cardiology;
    private MedicalSpecialty $pediatrics;

    protected function setUp(): void
    {
        parent::setUp();
        // Lunes 21/12/2026, 10:00 en Caracas
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00', 'America/Caracas')->utc());
        $this->reception = User::factory()->create(['role' => 'receptionist']);
        $this->cardiology = MedicalSpecialty::create(['name' => 'Cardiología']);
        $this->pediatrics = MedicalSpecialty::create(['name' => 'Pediatría']);
        $this->cardio = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Corazón']);
        $this->cardio->specialties()->attach($this->cardiology->id);
        $this->pedia = User::factory()->create(['role' => 'doctor', 'name' => 'Dra. Niños']);
        $this->pedia->specialties()->attach([$this->pediatrics->id, $this->cardiology->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function appt(User $doctor, string $patient, string $time, string $status, string $date = '2026-12-21', array $names = []): Appointment
    {
        return Appointment::create([
            'patient_id' => Patient::create(['name' => $patient, 'dni' => 'V-' . random_int(1000000, 99999999)] + $names)->id,
            'doctor_id' => $doctor->id, 'date' => $date, 'time' => $time, 'status' => $status, 'price' => 15, 'payment_status' => 'paid', // pagada: lista para atenderse
        ]);
    }

    private function monitor(?User $as = null)
    {
        return Volt::actingAs($as ?? $this->reception)->test('queue.index');
    }

    public function test_shows_patient_in_consultation_and_next_ones_in_time_order(): void
    {
        $this->appt($this->cardio, 'Ana Consulta', '09:00', 'attending');
        $this->appt($this->cardio, 'Beto Segundo', '10:30', 'confirmed');
        $this->appt($this->cardio, 'Carla Primera', '09:30', 'pending');
        $this->appt($this->cardio, 'Dario Listo', '08:00', 'attended');
        $this->appt($this->cardio, 'Eva Cancelada', '11:00', 'cancelled');
        $this->appt($this->cardio, 'Fito Mañana', '09:00', 'pending', '2026-12-22');

        $this->monitor()
            ->assertSeeHtmlInOrder(['>Dr. Corazón</h3>', 'En consulta', 'Ana Consulta', 'Siguientes', 'Carla Primera', 'Beto Segundo'])
            ->assertDontSee('Dario Listo')
            ->assertDontSee('Eva Cancelada')
            ->assertDontSee('Fito Mañana');
    }

    public function test_monitor_shows_only_names_without_filters_hours_or_counters(): void
    {
        $this->appt($this->cardio, 'Carla Primera', '09:30', 'pending');

        $this->monitor()
            ->assertDontSeeHtml('<select')
            ->assertDontSee('09:30')
            ->assertDontSee('Pendiente')
            ->assertDontSee('Atendidos hoy')
            ->assertSee('10:00 AM') // reloj de la pantalla
            ->assertSeeHtml('wire:poll.5s.visible')
            ->assertSeeHtml('md:grid-cols-3'); // tres columnas de médicos
    }

    public function test_screen_name_is_first_name_and_first_surname(): void
    {
        $this->appt($this->cardio, 'x', '10:30', 'pending', '2026-12-21', ['first_names' => 'María José', 'last_names' => 'Pérez Gómez']);
        $this->appt($this->cardio, 'Luis Alberto Mora Díaz', '11:00', 'pending');
        $this->appt($this->cardio, 'Rosa Terán', '11:30', 'pending');

        $this->monitor()
            ->assertSee('María Pérez')->assertDontSee('María José Pérez Gómez')
            ->assertSee('Luis Mora')->assertDontSee('Luis Alberto Mora Díaz')
            ->assertSee('Rosa Terán');
    }

    public function test_all_doctors_share_one_three_column_grid_with_specialty_on_each_card(): void
    {
        $general = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. General']);
        $done = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Terminó']);
        $this->appt($general, 'Paco Sin', '11:00', 'pending');
        $this->appt($this->cardio, 'Ana Uno', '11:00', 'pending');
        $this->appt($this->pedia, 'Nico Dos', '11:00', 'pending');
        $this->appt($this->pedia, 'Lola Tres', '11:30', 'pending');
        $this->appt($done, 'Lito Fin', '08:00', 'attended');
        $room = ConsultingRoom::create(['name' => 'C-3', 'opens_at' => '07:00', 'closes_at' => '19:00']);
        ConsultingRoomAssignment::create(['consulting_room_id' => $room->id, 'doctor_id' => $this->cardio->id, 'day' => 'monday', 'start_time' => '08:00', 'end_time' => '12:00']);

        $html = $this->monitor()
            // Por especialidad y luego por médico; un médico con dos especialidades tiene una sola tarjeta.
            ->assertSeeHtmlInOrder([
                'md:grid-cols-3',
                '>Cardiología</p>', '>Dr. Corazón</h3>',
                '>Cardiología · Pediatría</p>', '>Dra. Niños</h3>', 'Nico Dos', 'Lola Tres',
                '>Medicina general</p>', '>Dr. General</h3>',
            ])
            ->assertDontSee('Consultorio')
            ->assertDontSee('C-3')
            ->assertDontSee('Dr. Terminó')
            ->html();

        $this->assertSame(1, substr_count($html, 'md:grid-cols-3'), 'Una sola cuadrícula para todos los médicos.');
        $this->assertSame(1, substr_count($html, '>Dra. Niños</h3>'));
    }

    private function calledAt(Appointment $appointment, string $time): void
    {
        // Hora en que la cita pasó a "Atendiendo" (se guarda en updated_at).
        Appointment::whereKey($appointment->id)->toBase()->update(['updated_at' => Carbon::parse("2026-12-21 $time", 'America/Caracas')->utc()]);
    }

    public function test_last_called_doctor_moves_to_top_left_and_is_highlighted(): void
    {
        $general = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. General']);
        $this->appt($general, 'Paco Espera', '11:00', 'pending');                     // nadie en consulta
        $this->calledAt($this->appt($this->cardio, 'Ana Corazón', '09:00', 'attending'), '09:50:00');
        $this->calledAt($this->appt($this->pedia, 'Nico Niño', '09:30', 'attending'), '09:59:55'); // hace 5 s

        $this->monitor()
            ->assertSeeHtmlInOrder(['>Dra. Niños</h3>', '¡Pase a consulta!', 'Nico Niño', '>Dr. Corazón</h3>', 'Ana Corazón', '>Dr. General</h3>'])
            ->assertSeeHtml('ring-amber-400');

        // Dr. Corazón llama a su siguiente paciente: pasa al primer lugar y la Dra. Niños se corre uno.
        $this->appt($this->cardio, 'Beto Nuevo', '10:00', 'pending');
        Appointment::where('status', 'attending')->where('doctor_id', $this->cardio->id)->update(['status' => 'attended']);
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:10', 'America/Caracas')->utc());
        Appointment::whereHas('patient', fn ($q) => $q->where('name', 'Beto Nuevo'))->first()->update(['status' => 'attending']);

        $html = $this->monitor()
            ->assertSeeHtmlInOrder(['>Dr. Corazón</h3>', 'Beto Nuevo', '>Dra. Niños</h3>', '>Dr. General</h3>'])
            ->html();
        $this->assertSame(2, substr_count($html, '¡Pase a consulta!'), 'Los dos llamados de los últimos 15 s siguen resaltados.');

        // Pasados los 15 segundos, ya nadie queda resaltado, pero el orden se mantiene.
        Carbon::setTestNow(Carbon::parse('2026-12-21 10:00:40', 'America/Caracas')->utc());
        $this->monitor()
            ->assertSeeHtmlInOrder(['>Dr. Corazón</h3>', '>Dra. Niños</h3>', '>Dr. General</h3>'])
            ->assertDontSee('¡Pase a consulta!')
            ->assertDontSeeHtml('ring-amber-400');
    }

    public function test_doctor_sees_only_own_queue(): void
    {
        $this->appt($this->cardio, 'Ana Mía', '11:00', 'pending');
        $this->appt($this->pedia, 'Nico Ajeno', '11:00', 'pending');

        $this->monitor($this->cardio)->assertSee('Ana Mía')->assertDontSee('Nico Ajeno');
    }

    public function test_empty_queue_message(): void
    {
        $this->monitor()->assertSee('No hay pacientes en espera');
    }

    public function test_menu_item_sits_right_under_home_and_queue_page_has_no_menu(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('dashboard'))
            ->assertSeeInOrder(['>Inicio<', '>Cola de Pacientes<', 'Gestión', 'Usuarios'], false);
        $this->actingAs($this->cardio)->get(route('dashboard'))
            ->assertSeeInOrder(['>Inicio<', '>Cola de Pacientes<', '>Mi Perfil<'], false);

        $this->actingAs($admin)->get(route('queue.index'))
            ->assertOk()
            // Botón visible arriba, junto al reloj (no escondido al pie de la página).
            ->assertSeeInOrder(['Cola de Pacientes', 'Volver al inicio', 'En vivo'])
            ->assertSeeHtml('href="' . route('dashboard') . '"')
            ->assertSeeHtml('bg-indigo-600 text-white text-xs font-semibold')
            ->assertDontSee('Gestión')
            ->assertDontSee('Caja y Finanzas')
            ->assertDontSeeHtml('id="sidebar"');
    }

    public function test_access_and_menu_by_role(): void
    {
        foreach (['super_admin', 'admin', 'doctor', 'receptionist', 'nurse'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('queue.index'))
                ->assertOk()->assertSee('Cola de Pacientes');
        }
        foreach (['pharmacist', 'staff'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('queue.index'))->assertForbidden();
            $this->actingAs($user)->get(route('dashboard'))->assertDontSee('Cola de Pacientes')->assertDontSee('Citas Médicas');
        }
    }
}
