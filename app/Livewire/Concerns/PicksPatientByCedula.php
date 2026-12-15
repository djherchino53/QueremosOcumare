<?php

namespace App\Livewire\Concerns;

use App\Models\Patient;
use App\Support\CedulaParser;
use App\Support\Phone;

/**
 * Elegir el paciente de un formulario por cédula (escrita o escaneada) o por nombre;
 * si la cédula no está registrada, permite registrarlo ahí mismo.
 * El componente que lo usa debe tener la propiedad pública $patient_id.
 */
trait PicksPatientByCedula
{
    public $patientQuery = '';
    public array $patientMatches = [];
    public bool $showNewPatient = false;
    public array $newPatient = ['dni' => '', 'first_names' => '', 'last_names' => '', 'birth_date' => '', 'phone' => ''];
    public ?string $scanNotice = null;

    protected function resetPatientPicker(): void
    {
        $this->reset(['patientQuery', 'patientMatches', 'showNewPatient', 'newPatient', 'scanNotice']);
        $this->patient_id = null;
        $this->resetErrorBag(['patientQuery', 'patient_id', 'newPatient.dni', 'newPatient.first_names', 'newPatient.last_names', 'newPatient.birth_date', 'newPatient.phone']);
    }

    /** Para restringir la búsqueda por nombre (p. ej. un médico solo a sus pacientes). */
    protected function scopePatientNameSearch($query)
    {
        return $query;
    }

    private static function looksLikeDni(string $value): bool
    {
        return (bool) preg_match('/^[VvEe]?[\s.\-]*\d[\d.\s]*$/', $value);
    }

    /** Busca por cédula (exacta, sin importar puntos o la letra) o por nombre. */
    public function findPatient(): void
    {
        $query = trim((string) $this->patientQuery);
        $this->resetPatientPicker();
        $this->patientQuery = $query;

        if ($query === '') {
            $this->addError('patientQuery', 'Escriba la cédula o el nombre del paciente, o escanee su cédula.');
            return;
        }

        if (self::looksLikeDni($query)) {
            $dni = CedulaParser::normalizeDni($query);
            if ($dni === null) {
                $this->addError('patientQuery', 'La cédula debe tener entre 5 y 9 números (ej. V-12345678).');
                return;
            }
            if ($patient = Patient::findByDni($dni)) {
                $this->selectPatient($patient->id);
                return;
            }
            $this->showNewPatient = true;
            $this->newPatient['dni'] = $dni;
            return;
        }

        $this->patientMatches = $this->scopePatientNameSearch(Patient::search($query))
            ->orderBy('name')->limit(8)->pluck('id')->all();
        if (!$this->patientMatches) {
            $this->addError('patientQuery', 'No hay pacientes con ese nombre. Para registrar uno nuevo, busque por su cédula o escanéela.');
        }
    }

    public function selectPatient($id): void
    {
        $patient = Patient::findOrFail($id);
        $this->patient_id = $patient->id;
        $this->patientQuery = $patient->dni;
        $this->patientMatches = [];
        $this->showNewPatient = false;
        $this->resetErrorBag(['patientQuery', 'patient_id']);
    }

    public function clearPatient(): void
    {
        $this->resetPatientPicker();
    }

    /** Recibe el texto que el navegador leyó de la foto de la cédula. */
    public function applyScan(string $text): void
    {
        $data = CedulaParser::parse(mb_substr($text, 0, 5000));
        $this->resetPatientPicker();

        if ($data['dni'] && ($patient = Patient::findByDni($data['dni']))) {
            $this->selectPatient($patient->id);
            $this->scanNotice = "Paciente ya registrado: {$patient->name}.";
            return;
        }

        $this->showNewPatient = true;
        $this->patientQuery = $data['dni'] ?? '';
        $this->newPatient = [
            'dni' => $data['dni'] ?? '',
            'first_names' => $data['first_names'] ?? '',
            'last_names' => $data['last_names'] ?? '',
            'birth_date' => $data['birth_date'] ?? '',
            'phone' => '',
        ];

        $missing = array_keys(array_filter([
            'número de cédula' => !$data['dni'],
            'nombres' => !$data['first_names'],
            'apellidos' => !$data['last_names'],
            'fecha de nacimiento' => !$data['birth_date'],
        ]));

        $this->scanNotice = $missing
            ? 'Revise los datos leídos. No se pudo leer: ' . implode(', ', $missing) . '; pídaselo al paciente.'
            : 'Revise que los datos leídos coincidan con la cédula antes de registrar.';
    }

    public function registerPatient(): void
    {
        $this->resetErrorBag();
        // Lo primero: si la cédula ya está registrada no se registra de nuevo, falte lo que falte.
        if ($existing = Patient::duplicateOf($this->newPatient['dni'] ?? null)) {
            $this->addError('newPatient.dni', "Esa cédula ya está registrada a nombre de {$existing->name}.");
            return;
        }
        $letters = 'regex:/^[\pL\s\'.-]+$/u';

        $this->validate([
            'newPatient.dni' => ['required', 'string', 'max:20'],
            'newPatient.first_names' => ['required', 'string', 'min:2', 'max:100', $letters],
            'newPatient.last_names' => ['required', 'string', 'min:2', 'max:100', $letters],
            'newPatient.birth_date' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'newPatient.phone' => Phone::rules(),
        ], [
            'newPatient.dni.required' => 'Indique el número de cédula.',
            'newPatient.first_names.required' => 'Indique los nombres.',
            'newPatient.first_names.min' => 'Los nombres deben tener al menos 2 letras.',
            'newPatient.first_names.regex' => 'Los nombres solo pueden tener letras.',
            'newPatient.last_names.required' => 'Indique los apellidos.',
            'newPatient.last_names.min' => 'Los apellidos deben tener al menos 2 letras.',
            'newPatient.last_names.regex' => 'Los apellidos solo pueden tener letras.',
            'newPatient.birth_date.required' => 'Indique la fecha de nacimiento.',
            'newPatient.birth_date.date' => 'La fecha de nacimiento no es válida.',
            'newPatient.birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'newPatient.birth_date.after' => 'La fecha de nacimiento no es válida.',
        ] + Phone::messages('newPatient.phone'));

        $dni = CedulaParser::normalizeDni($this->newPatient['dni']);
        if ($dni === null) {
            $this->addError('newPatient.dni', 'La cédula debe tener entre 5 y 9 números, con V o E delante (ej. V-12345678).');
            return;
        }
        if ($existing = Patient::duplicateOf($dni)) {
            $this->addError('newPatient.dni', "Esa cédula ya está registrada a nombre de {$existing->name}.");
            return;
        }

        $clean = fn ($v) => mb_convert_case(trim(preg_replace('/\s+/', ' ', $v)), MB_CASE_TITLE, 'UTF-8');
        $patient = Patient::create([
            'dni' => $dni,
            'first_names' => $clean($this->newPatient['first_names']),
            'last_names' => $clean($this->newPatient['last_names']),
            'birth_date' => $this->newPatient['birth_date'],
            'phone' => filled($this->newPatient['phone']) ? $this->newPatient['phone'] : null,
        ]);

        $this->selectPatient($patient->id);
        $this->scanNotice = "Paciente {$patient->name} registrado.";
    }
}
