<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PatientByCedulaTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;
    private User $doctor;

    private const SCAN = "REPUBLICA BOLIVARIANA DE VENEZUELA\nCEDULA DE IDENTIDAD\nV 12.345.678\nAPELLIDOS PEREZ GOMEZ\nNOMBRES ANA MARIA\nF. NACIMIENTO 03/07/1985";

    protected function setUp(): void
    {
        parent::setUp();
        $this->receptionist = User::factory()->create(['role' => 'receptionist']);
        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Luis']);
        DoctorProfile::create(['user_id' => $this->doctor->id]);
    }

    private function quickForm()
    {
        return Volt::actingAs($this->receptionist)->test('dashboard')->call('openModal');
    }

    // ---------- Búsqueda en la cita rápida ----------

    public function test_finds_existing_patient_by_cedula_in_any_format(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => '12345678']); // guardada solo con números

        foreach (['V-12.345.678', 'v12345678', '12.345.678', ' 12345678 '] as $typed) {
            $this->quickForm()
                ->set('patientQuery', $typed)
                ->call('findPatient')
                ->assertSet('patient_id', $ana->id)
                ->assertSet('showNewPatient', false)
                ->assertSee('Ana Pérez');
        }
    }

    public function test_unknown_cedula_opens_the_registration_form(): void
    {
        $this->quickForm()
            ->set('patientQuery', '20.111.222')
            ->call('findPatient')
            ->assertSet('patient_id', null)
            ->assertSet('showNewPatient', true)
            ->assertSet('newPatient.dni', 'V-20111222')
            ->assertSee('Paciente no registrado');
    }

    public function test_search_by_name_lists_matches_to_pick(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-1111111']);
        Patient::create(['name' => 'Luis Mora', 'dni' => 'V-2222222']);

        $this->quickForm()
            ->set('patientQuery', 'ana')
            ->call('findPatient')
            ->assertSet('patientMatches', [$ana->id])
            ->call('selectPatient', $ana->id)
            ->assertSet('patient_id', $ana->id);
    }

    public function test_empty_or_bad_search_shows_clear_message(): void
    {
        $this->quickForm()->call('findPatient')
            ->assertHasErrors('patientQuery')
            ->assertSee('Escriba la cédula o el nombre del paciente');

        $this->quickForm()->set('patientQuery', '123')->call('findPatient')
            ->assertHasErrors('patientQuery')
            ->assertSee('entre 5 y 9 números');

        $this->quickForm()->set('patientQuery', 'Nadie Así')->call('findPatient')
            ->assertHasErrors('patientQuery');
    }

    // ---------- Escaneo ----------

    public function test_scan_of_new_patient_prefills_the_form(): void
    {
        $this->quickForm()
            ->call('applyScan', self::SCAN)
            ->assertSet('showNewPatient', true)
            ->assertSet('newPatient.dni', 'V-12345678')
            ->assertSet('newPatient.first_names', 'Ana Maria')
            ->assertSet('newPatient.last_names', 'Perez Gomez')
            ->assertSet('newPatient.birth_date', '1985-07-03')
            ->assertSee('Revise que los datos leídos coincidan');

        $this->assertSame(0, Patient::count()); // nada se guarda sin confirmar
    }

    public function test_scan_of_existing_patient_selects_it_without_changing_data(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12.345.678', 'phone' => '04141234567']);

        $this->quickForm()
            ->call('applyScan', self::SCAN)
            ->assertSet('patient_id', $ana->id)
            ->assertSet('showNewPatient', false)
            ->assertSee('Paciente ya registrado: Ana Pérez.');

        $this->assertSame('Ana Pérez', $ana->fresh()->name);
    }

    public function test_partial_scan_says_what_was_not_read(): void
    {
        $this->quickForm()
            ->call('applyScan', "V 12.345.678\nAPELLIDOS PEREZ")
            ->assertSet('newPatient.dni', 'V-12345678')
            ->assertSee('No se pudo leer: nombres, fecha de nacimiento');
    }

    // ---------- Registro ----------

    public function test_registers_new_patient_and_selects_it_for_the_appointment(): void
    {
        $component = $this->quickForm()
            ->call('applyScan', self::SCAN)
            ->set('newPatient.first_names', 'ana maría') // corregido a mano
            ->set('newPatient.phone', '04141234567')
            ->call('registerPatient')
            ->assertHasNoErrors();

        $p = Patient::sole();
        $this->assertSame(['V-12345678', 'Ana María', 'Perez Gomez', 'Ana María Perez Gomez', '1985-07-03', '04141234567'],
            [$p->dni, $p->first_names, $p->last_names, $p->name, $p->birth_date->toDateString(), $p->phone]);
        $component->assertSet('patient_id', $p->id)->assertSet('showNewPatient', false);

        // Y la cita se programa con ese paciente.
        $component->set('doctor_id', $this->doctor->id)
            ->set('time', '09:00')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame($p->id, Appointment::sole()->patient_id);
    }

    public function test_registration_validates_required_fields_with_clear_messages(): void
    {
        $this->quickForm()
            ->set('patientQuery', '20111222')
            ->call('findPatient')
            ->set('newPatient.last_names', 'P3rez')
            ->set('newPatient.birth_date', '2099-01-01')
            ->set('newPatient.phone', '0414')
            ->call('registerPatient')
            ->assertHasErrors(['newPatient.first_names' => 'required', 'newPatient.last_names' => 'regex', 'newPatient.birth_date' => 'before_or_equal', 'newPatient.phone' => 'regex'])
            ->assertSee('Indique los nombres.')
            ->assertSee('Los apellidos solo pueden tener letras.')
            ->assertSee('La fecha de nacimiento no puede ser futura.');

        $this->assertSame(0, Patient::count());
    }

    public function test_registration_refuses_a_cedula_that_already_exists(): void
    {
        Patient::create(['name' => 'Ana Pérez', 'dni' => '12345678']);

        $this->quickForm()
            ->call('applyScan', "APELLIDOS PEREZ\nNOMBRES ANA\nF. NACIMIENTO 03/07/1985") // sin número
            ->set('newPatient.dni', 'V-12.345.678')
            ->call('registerPatient')
            ->assertHasErrors('newPatient.dni')
            ->assertSee('Esa cédula ya está registrada a nombre de Ana Pérez.');

        $this->assertSame(1, Patient::count());
    }

    public function test_appointment_requires_a_patient_and_change_resets_choice(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => '12345678']);

        $this->quickForm()
            ->set('doctor_id', $this->doctor->id)->set('time', '09:00')
            ->call('save')
            ->assertHasErrors(['patient_id' => 'required'])
            ->assertSee('Busque, escanee o registre al paciente.')
            ->set('patientQuery', '12345678')->call('findPatient')
            ->assertSet('patient_id', $ana->id)
            ->call('clearPatient')
            ->assertSet('patient_id', null)
            ->assertSet('patientQuery', '');
    }

    public function test_reopening_the_modal_clears_previous_patient(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => '12345678']);

        $this->quickForm()
            ->set('patientQuery', '12345678')->call('findPatient')
            ->assertSet('patient_id', $ana->id)
            ->call('openModal')
            ->assertSet('patient_id', null)
            ->assertSet('scanNotice', null);
    }

    // ---------- Formulario de Pacientes ----------

    public function test_patients_form_scan_fills_fields_and_saves_split_names(): void
    {
        Volt::actingAs($this->receptionist)->test('patients.index')
            ->call('openModal')
            ->call('applyScan', self::SCAN)
            ->assertSet('first_names', 'Ana Maria')
            ->assertSet('dni', 'V-12345678')
            ->call('save')
            ->assertHasNoErrors();

        $p = Patient::sole();
        $this->assertSame(['Ana Maria Perez Gomez', '1985-07-03'], [$p->name, $p->birth_date->toDateString()]);
    }

    public function test_patients_form_scan_of_existing_blocks_saving(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => '12345678']);

        $form = Volt::actingAs($this->receptionist)->test('patients.index')
            ->call('openModal')
            ->assertDontSeeHtml(self::PATIENT_SAVE_DISABLED)
            ->call('applyScan', self::SCAN)
            ->assertSet('isEditMode', false)
            ->assertSet('dni', 'V-12345678')
            ->assertSee('Este paciente ya está registrado:')
            ->assertSee('Ana Pérez (C.I. 12345678)')
            ->assertSeeHtml(self::PATIENT_SAVE_DISABLED);

        // Aunque se fuerce el guardado, no se crea un segundo registro.
        $form->call('save')->assertHasErrors('dni');
        $this->assertSame(1, Patient::count());

        // "Abrir su ficha" lleva al registro existente, que sí se puede guardar.
        $form->call('edit', $ana->id)
            ->assertSet('isEditMode', true)
            ->assertSet('patientId', $ana->id)
            ->assertDontSee('Este paciente ya está registrado:')
            ->assertDontSeeHtml(self::PATIENT_SAVE_DISABLED);
    }

    public function test_patients_form_typed_cedula_of_existing_blocks_saving_until_changed(): void
    {
        Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12345678']);
        $luis = Patient::create(['name' => 'Luis Mora', 'dni' => 'V-20111222']);

        Volt::actingAs($this->receptionist)->test('patients.index')
            ->call('openModal')
            ->set('dni', '12.345.678')
            ->assertSee('Este paciente ya está registrado:')
            ->assertSeeHtml(self::PATIENT_SAVE_DISABLED)
            ->set('dni', 'V-30000000')
            ->assertDontSee('Este paciente ya está registrado:')
            ->assertDontSeeHtml(self::PATIENT_SAVE_DISABLED)
            // Al editar a Luis, su propia cédula no cuenta como repetida; la de Ana sí.
            ->call('edit', $luis->id)
            ->assertDontSeeHtml(self::PATIENT_SAVE_DISABLED)
            ->set('dni', 'V-12345678')
            ->assertSeeHtml(self::PATIENT_SAVE_DISABLED);
    }

    private const PATIENT_SAVE_DISABLED = 'wire:click="save" type="button" disabled';

    public function test_appointment_registration_with_existing_cedula_blocks_register_button(): void
    {
        $ana = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12345678']);
        $registerDisabled = 'wire:click="registerPatient" disabled';

        $form = $this->quickForm()
            ->set('patientQuery', '20111222')->call('findPatient')
            ->assertSet('showNewPatient', true)
            ->assertDontSeeHtml($registerDisabled)
            // Se corrige la cédula a una que ya existe: el botón de registrar se desactiva.
            ->set('newPatient.dni', 'V-12.345.678')
            ->assertSee('Este paciente ya está registrado:')
            ->assertSeeHtml($registerDisabled);

        $form->call('registerPatient')->assertHasErrors('newPatient.dni');
        $this->assertSame(1, Patient::count());

        // "Usar este paciente" lo selecciona para la cita.
        $form->call('selectPatient', $ana->id)
            ->assertSet('patient_id', $ana->id)
            ->assertSet('showNewPatient', false);
    }

    public function test_patients_form_rejects_duplicate_cedula_in_other_format(): void
    {
        Patient::create(['name' => 'Ana Pérez', 'dni' => '12345678']);

        Volt::actingAs($this->receptionist)->test('patients.index')
            ->call('openModal')
            ->set('first_names', 'Otra')->set('last_names', 'Persona')->set('birth_date', '1990-01-01')
            ->set('dni', 'V-12.345.678')
            ->call('save')
            ->assertHasErrors('dni')
            ->assertSee('Esa cédula ya está registrada a nombre de Ana Pérez.');
    }

    public function test_patient_detail_shows_birth_date_and_age(): void
    {
        Carbon::setTestNow('2026-12-15');
        $p = Patient::create(['first_names' => 'Ana', 'last_names' => 'Pérez', 'dni' => 'V-12345678', 'birth_date' => '1985-07-03']);

        Volt::actingAs($this->receptionist)->test('patients.show', ['patient' => $p])
            ->assertSee('Nac. 03/07/1985 (41 años)');
        Carbon::setTestNow();
    }

    // ---------- Botón de guardar la cita ----------

    private const SAVE_DISABLED = 'wire:click="save" type="button" disabled';

    public function test_save_button_is_disabled_until_an_existing_patient_is_found(): void
    {
        Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12345678']);

        foreach (['dashboard', 'appointments.index'] as $page) {
            Volt::actingAs($this->receptionist)->test($page)->call('openModal')
                ->assertSeeHtml(self::SAVE_DISABLED)
                ->assertSee('Para guardar la cita, busque al paciente')
                // Cédula que no existe: se abre el registro y el botón sigue desactivado.
                ->set('patientQuery', '20111222')->call('findPatient')
                ->assertSet('showNewPatient', true)
                ->assertSeeHtml(self::SAVE_DISABLED)
                // Cédula registrada: el paciente queda seleccionado y el botón se activa.
                ->set('patientQuery', '12.345.678')->call('findPatient')
                ->assertDontSeeHtml(self::SAVE_DISABLED)
                // "Cambiar" quita el paciente y lo vuelve a desactivar.
                ->call('clearPatient')
                ->assertSeeHtml(self::SAVE_DISABLED);
        }
    }

    public function test_save_button_turns_on_after_registering_the_patient(): void
    {
        $this->quickForm()
            ->call('applyScan', self::SCAN)
            ->assertSeeHtml(self::SAVE_DISABLED)
            ->call('registerPatient')
            ->assertHasNoErrors()
            ->assertDontSeeHtml(self::SAVE_DISABLED);
    }

    public function test_save_button_stays_disabled_if_registration_fails(): void
    {
        $this->quickForm()
            ->call('applyScan', "V 12.345.678")
            ->call('registerPatient')
            ->assertHasErrors('newPatient.first_names')
            ->assertSet('patient_id', null)
            ->assertSeeHtml(self::SAVE_DISABLED);
    }

    public function test_editing_an_appointment_keeps_the_save_button_enabled(): void
    {
        $patient = Patient::create(['name' => 'Ana Pérez', 'dni' => 'V-12345678']);
        $appointment = Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $this->doctor->id, 'date' => today()->toDateString(), 'time' => '09:00', 'status' => 'pending']);

        Volt::actingAs($this->receptionist)->test('appointments.index')
            ->call('edit', $appointment->id)
            ->assertDontSeeHtml(self::SAVE_DISABLED);
    }
}
