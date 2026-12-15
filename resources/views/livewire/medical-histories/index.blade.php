<?php
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use App\Models\MedicalHistory;
use App\Models\MedicalHistoryAttachment;
use App\Models\Patient;
use App\Models\Appointment;
use App\Models\PrescriptionItem;
use App\Models\Supply;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

new class extends Component {
    use WithFileUploads;

    public $histories;
    public $patient_id, $diagnosis, $treatment, $notes, $date;
    public $historyId;
    public $isModalOpen = false;
    public $isEditMode = false;
    public $search = '';
    public $formPatientSearch = ''; // buscador de paciente en el formulario
    public $patient_id_filter = null;
    public $appointment_id_filter = null;

    // Medicamentos del récipe: [id, internal, supply_id, name, indications, quantity, delivered]
    public array $items = [];

    // Exámenes adicionales pendientes de guardar
    public $upload;
    public string $uploadType = 'laboratorio';
    public array $pendingFiles = [];
    public array $pendingTypes = [];

    // Constancia / reposo opcional
    // Constancia de asistencia y reposo médico: se puede marcar ninguna, una o ambas.
    public bool $certificate_attendance = false;
    public bool $certificate_rest = false;
    public $rest_from, $rest_to, $certificate_notes;

    // Tras guardar se ofrece imprimir los documentos
    public ?int $printHistoryId = null;

    public function mount()
    {
        $patientId = request()->query('patient_id');
        if ($patientId) {
            $this->patient_id_filter = $patientId;
            $patient = Patient::find($patientId);
            if ($patient) {
                $this->search = $patient->dni;
            }
        }

        $appointmentId = request()->query('appointment_id');
        if ($appointmentId) {
            $this->appointment_id_filter = $appointmentId;
        }
    }

    public function with()
    {
        $user = Auth::user();
        $query = MedicalHistory::with(['patient', 'doctor'])
            ->withCount(['attachments', 'internalItems', 'externalItems'])
            ->orderBy('date', 'desc');

        // Admins y enfermería consultan todas las historias; un médico, solo las suyas.
        if (!in_array($user->role, ['super_admin', 'admin', 'nurse'])) {
            $query->where('doctor_id', $user->id);
        }

        if (trim($this->search) !== '') {
            $query->whereHas('patient', fn ($q) => $q->search($this->search));
        }

        // En el formulario, la lista de pacientes se filtra con el buscador (sin perder el ya seleccionado).
        $formSearch = trim($this->formPatientSearch);
        $patients = $formSearch === ''
            ? Patient::orderBy('name')->get()
            : Patient::where(fn ($q) => $q->search($formSearch)
                ->when($this->patient_id, fn ($q) => $q->orWhere('id', $this->patient_id)))
                ->orderBy('name')->get();

        return [
            'historiesList' => $query->get(),
            'patients' => $patients,
            'supplies' => $this->isModalOpen ? Supply::withUsableQuantity()->orderBy('name')->get(['id', 'name']) : collect(),
            'attachmentTypes' => MedicalHistoryAttachment::TYPES,
            'existingAttachments' => $this->historyId
                ? MedicalHistoryAttachment::where('medical_history_id', $this->historyId)->latest()->get()
                : collect(),
            'printHistory' => $this->printHistoryId
                ? MedicalHistory::withCount(['internalItems', 'externalItems'])->find($this->printHistoryId)
                : null,
        ];
    }

    public function rules()
    {
        return [
            'patient_id' => 'required|exists:patients,id',
            'diagnosis' => 'required|min:3',
            'treatment' => 'required',
            'date' => 'required|date',
            'items' => 'array',
            'items.*.supply_id' => 'required_if_accepted:items.*.internal|nullable|exists:supplies,id',
            'items.*.name' => 'required|string|max:255',
            'items.*.indications' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'pendingFiles.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,gif,bmp,dcm,doc,docx',
            'pendingTypes.*' => 'in:' . implode(',', array_keys(MedicalHistoryAttachment::TYPES)),
            'certificate_attendance' => 'boolean',
            'certificate_rest' => 'boolean',
            // Las fechas solo cuentan si se marcó el reposo; si no, se ignoran (y no se guardan).
            'rest_from' => $this->certificate_rest ? 'required_if_accepted:certificate_rest|date' : 'nullable',
            'rest_to' => $this->certificate_rest ? 'required_if_accepted:certificate_rest|date|after_or_equal:rest_from' : 'nullable',
            'certificate_notes' => 'nullable|string',
        ];
    }

    protected function messages()
    {
        return [
            'rest_from.required_if_accepted' => 'Indique desde qué día es el reposo.',
            'rest_to.required_if_accepted' => 'Indique hasta qué día es el reposo.',
            'rest_to.after_or_equal' => 'El fin del reposo no puede ser anterior a su inicio.',
        ];
    }

    /** Al quitar el reposo, sus fechas dejan de ser obligatorias: se borran sus avisos. */
    public function updatedCertificateRest($value): void
    {
        if (!$value) {
            $this->resetErrorBag(['rest_from', 'rest_to']);
        }
    }

    protected function validationAttributes()
    {
        return [
            'diagnosis' => 'informe médico',
            'treatment' => 'indicaciones médicas',
            'items.*.name' => 'medicamento',
            'items.*.supply_id' => 'medicamento del inventario',
            'items.*.quantity' => 'cantidad',
            'pendingFiles.*' => 'archivo',
            'rest_from' => 'inicio del reposo',
            'rest_to' => 'fin del reposo',
        ];
    }

    private function resetForm(): void
    {
        $this->reset([
            'patient_id', 'formPatientSearch', 'diagnosis', 'treatment', 'notes', 'date', 'historyId', 'isEditMode',
            'items', 'upload', 'pendingFiles', 'pendingTypes', 'certificate_attendance', 'certificate_rest', 'rest_from', 'rest_to', 'certificate_notes',
        ]);
        $this->resetValidation();
    }

    public function openModal()
    {
        $this->resetForm();
        $this->printHistoryId = null;

        // Si venimos de "Atender Paciente", pre-seleccionamos el paciente
        if ($this->patient_id_filter) {
            $this->patient_id = $this->patient_id_filter;
        }

        $this->date = now(config('app.local_timezone'))->format('Y-m-d');
        $this->isModalOpen = true;
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
    }

    public function edit($id)
    {
        $history = MedicalHistory::with('prescriptionItems')->find($id);

        if (!$history || !$history->canBeEditedBy(Auth::user())) {
            return;
        }

        $this->resetForm();
        $this->printHistoryId = null;
        $this->historyId = $history->id;
        $this->patient_id = $history->patient_id;
        $this->diagnosis = $history->diagnosis;
        $this->treatment = $history->treatment;
        $this->notes = $history->notes;
        $this->date = $history->date->format('Y-m-d');
        $this->certificate_attendance = $history->hasAttendanceCertificate();
        $this->certificate_rest = $history->hasRestCertificate();
        $this->rest_from = $history->rest_from?->format('Y-m-d');
        $this->rest_to = $history->rest_to?->format('Y-m-d');
        $this->certificate_notes = $history->certificate_notes;
        $this->items = $history->prescriptionItems->map(fn ($item) => [
            'id' => $item->id,
            'internal' => $item->supply_id !== null,
            'supply_id' => $item->supply_id,
            'name' => $item->name,
            'indications' => $item->indications,
            'quantity' => $item->quantity,
            'delivered' => $item->delivered_at !== null,
        ])->all();
        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function updatedFormPatientSearch()
    {
        // Si la búsqueda deja un solo paciente, se selecciona solo.
        if (trim($this->formPatientSearch) === '' || $this->patient_id_filter) {
            return;
        }
        $matches = Patient::search($this->formPatientSearch)->limit(2)->pluck('id');
        if ($matches->count() === 1) {
            $this->patient_id = $matches->first();
        }
    }

    // --- Medicamentos ---

    public function addItem(bool $internal)
    {
        $this->items[] = [
            'id' => null,
            'internal' => $internal,
            'supply_id' => '',
            'name' => '',
            'indications' => '',
            'quantity' => 1,
            'delivered' => false,
        ];
    }

    public function removeItem(int $index)
    {
        // Lo ya entregado por la farmacia no se puede quitar del récipe.
        if (!empty($this->items[$index]['delivered'])) {
            return;
        }
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function updatedItems($value, $key)
    {
        // Al elegir un medicamento del inventario se copia su nombre.
        [$index, $field] = array_pad(explode('.', $key), 2, null);
        if ($field === 'supply_id') {
            $this->items[$index]['name'] = $value ? (Supply::find($value)?->name ?? '') : '';
        }
    }

    // --- Exámenes adicionales ---

    public function updatedUpload()
    {
        $this->validate([
            'upload' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,gif,bmp,dcm,doc,docx',
            'uploadType' => 'in:' . implode(',', array_keys(MedicalHistoryAttachment::TYPES)),
        ], [], ['upload' => 'archivo']);

        $this->pendingFiles[] = $this->upload;
        $this->pendingTypes[] = $this->uploadType;
        $this->upload = null;
    }

    public function removePending(int $index)
    {
        unset($this->pendingFiles[$index], $this->pendingTypes[$index]);
        $this->pendingFiles = array_values($this->pendingFiles);
        $this->pendingTypes = array_values($this->pendingTypes);
    }

    public function deleteAttachment(int $id)
    {
        $attachment = MedicalHistoryAttachment::with('medicalHistory')->find($id);
        if ($attachment && $attachment->medicalHistory->canBeEditedBy(Auth::user())) {
            $attachment->delete();
        }
    }

    // --- Guardar ---

    public function save()
    {
        $this->validate();

        $data = [
            'patient_id' => $this->patient_id,
            'diagnosis'  => $this->diagnosis,
            'treatment'  => $this->treatment,
            'notes'      => $this->notes,
            'date'       => $this->date,
            'certificate_type' => MedicalHistory::certificateType($this->certificate_attendance, $this->certificate_rest),
            'rest_from' => $this->certificate_rest ? $this->rest_from : null,
            'rest_to' => $this->certificate_rest ? $this->rest_to : null,
            'certificate_notes' => $this->certificate_attendance || $this->certificate_rest ? $this->certificate_notes : null,
        ];

        if ($this->isEditMode) {
            $history = MedicalHistory::find($this->historyId);
            if (!$history || !$history->canBeEditedBy(Auth::user())) {
                return;
            }
        }

        $disk = config('filesystems.attachments_disk');
        $storedPaths = [];

        try {
            $history = DB::transaction(function () use ($data, $disk, &$storedPaths) {
                if ($this->isEditMode) {
                    $history = MedicalHistory::find($this->historyId);
                    $history->update($data);
                } else {
                    $data['doctor_id'] = Auth::id();
                    $history = MedicalHistory::create($data);
                }

                $this->syncItems($history);

                foreach ($this->pendingFiles as $i => $file) {
                    $path = $file->store('medical-histories/' . $history->id, $disk);
                    $storedPaths[] = $path;
                    $history->attachments()->create([
                        'type' => $this->pendingTypes[$i] ?? 'otro',
                        'original_name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'disk' => $disk,
                        'mime_type' => $file->getMimeType(),
                        'size' => $file->getSize(),
                        'uploaded_by' => Auth::id(),
                    ]);
                }

                return $history;
            });
        } catch (\Throwable $e) {
            // Si falla la base de datos, no dejar archivos huérfanos en el almacenamiento.
            foreach ($storedPaths as $path) {
                \Illuminate\Support\Facades\Storage::disk($disk)->delete($path);
            }
            throw $e;
        }

        $this->markAppointmentAttended();

        $this->closeModal();
        $this->resetForm();
        // Solo el médico tratante (o un admin) recibe la opción de imprimir.
        $this->printHistoryId = $history->canBePrintedBy(Auth::user()) ? $history->id : null;
    }

    /**
     * Reemplaza los medicamentos no entregados por los del formulario; lo ya entregado se conserva.
     */
    private function syncItems(MedicalHistory $history): void
    {
        $history->prescriptionItems()->whereNull('delivered_at')->delete();

        foreach ($this->items as $item) {
            if (!empty($item['delivered'])) {
                continue;
            }
            $history->prescriptionItems()->create([
                'supply_id' => $item['internal'] ? $item['supply_id'] : null,
                'name' => trim($item['name']),
                'indications' => $item['indications'] ?: null,
                'quantity' => (int) $item['quantity'],
            ]);
        }
    }

    private function markAppointmentAttended(): void
    {
        // Las notas de enfermería no cierran la cita: eso le corresponde al médico.
        if (Auth::user()->role === 'nurse') {
            $this->appointment_id_filter = null;
            return;
        }

        // Marcar la cita como 'atendido' (aplica tanto al crear como al editar una historia médica)
        $appointment = null;
        if ($this->appointment_id_filter) {
            $appointment = Appointment::find($this->appointment_id_filter);
        }
        if (!$appointment && $this->patient_id) {
            $query = Appointment::where('patient_id', $this->patient_id)
                ->whereIn('status', ['attending', 'pending', 'confirmed']);
            if (Auth::user()->role === 'doctor') {
                $query->where('doctor_id', Auth::id());
            }
            $appointment = $query->orderBy('date', 'desc')->first();
        }

        if ($appointment && in_array($appointment->status, ['attending', 'pending', 'confirmed'])) {
            $appointment->update(['status' => 'attended']);
        }
        $this->appointment_id_filter = null;
    }

    public function showPrint(int $id)
    {
        $history = MedicalHistory::find($id);
        if ($history && $history->canBePrintedBy(Auth::user())) {
            $this->printHistoryId = $id;
        }
    }

    public function closePrint()
    {
        $this->printHistoryId = null;
    }

    public function delete($id)
    {
        $history = MedicalHistory::find($id);
        if (!$history || !$history->canBeEditedBy(Auth::user())) {
            return;
        }
        // No borrar una historia cuya medicación ya salió del inventario.
        if ($history->prescriptionItems()->whereNotNull('delivered_at')->exists()) {
            session()->flash('error', 'No se puede eliminar: la farmacia ya entregó medicamentos de este récipe.');
            return;
        }
        $history->delete();
    }
};
?>

<div>
    @if($appointment_id_filter)
        <div class="mb-4 flex items-center gap-3 bg-orange-50 border border-orange-200 rounded-lg px-4 py-3">
            <svg class="w-5 h-5 text-orange-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                </path>
            </svg>
            <div class="flex-1">
                <p class="text-sm font-bold text-orange-700">Consultando paciente — Cita #{{ $appointment_id_filter }}</p>
                <p class="text-xs text-orange-600">Al guardar la historia médica, el estado de la cita cambiará a <strong>Atendido</strong>.</p>
            </div>
            <span class="px-2 py-1 bg-orange-100 text-orange-700 text-xs font-bold rounded-full border border-orange-300">Atendiendo</span>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-4 py-3">{{ session('error') }}</div>
    @endif

    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-xl md:text-3xl font-bold text-gray-800">Historias Médicas</h1>
        <div class="flex gap-2 items-center">
            @if($patient_id_filter)
                <span
                    class="text-sm bg-indigo-50 text-indigo-700 px-3 py-1 rounded-full border border-indigo-100 flex items-center gap-2">
                    Filtrado por Paciente
                    <button wire:click="$set('patient_id_filter', null)"
                        class="text-indigo-900 hover:text-red-600 font-bold">×</button>
                </span>
            @endif
            <input wire:model.live.debounce.300ms="search" type="search" placeholder="Paciente: nombre o cédula"
                class="rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 text-sm">
            <button wire:click="openModal"
                class="bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700 transition font-bold shadow-sm">
                + Nueva Historia
            </button>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow overflow-x-auto border border-gray-200">
        <table class="w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Paciente</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Informe Médico</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Doctor</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @foreach($historiesList as $history)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $history->date->format('d/m/Y') }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <div class="font-bold">{{ $history->patient->name }}</div>
                            <div class="text-xs text-gray-500">{{ $history->patient->dni }}</div>
                        </td>
                        <td class="px-6 py-4 text-sm text-gray-500 max-w-xs">
                            <div class="truncate">{{ Str::limit($history->diagnosis, 50) }}</div>
                            <div class="flex flex-wrap gap-1 mt-1">
                                @if($history->internal_items_count + $history->external_items_count)
                                    <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-green-50 text-green-700 border border-green-200">℞ {{ $history->internal_items_count + $history->external_items_count }}</span>
                                @endif
                                @if($history->attachments_count)
                                    <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-blue-50 text-blue-700 border border-blue-200">{{ $history->attachments_count }} examen(es)</span>
                                @endif
                                @if($history->hasAttendanceCertificate())
                                    <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-amber-50 text-amber-700 border border-amber-200">Constancia</span>
                                @endif
                                @if($history->hasRestCertificate())
                                    <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded bg-amber-50 text-amber-700 border border-amber-200">Reposo</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $history->doctor->name }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            @if($history->canBePrintedBy(Auth::user()))
                                <button wire:click="showPrint({{ $history->id }})" title="Imprimir documentos"
                                    class="text-gray-600 hover:text-gray-900 mr-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                </button>
                            @endif
                            @if($history->canBeEditedBy(Auth::user()))
                                <button wire:click="edit({{ $history->id }})" title="Editar"
                                    class="text-indigo-600 hover:text-indigo-900 mr-2">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </button>
                                <button wire:click="delete({{ $history->id }})" wire:confirm="¿Estás seguro?" title="Eliminar"
                                    class="text-red-600 hover:text-red-900">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6" />
                                    </svg>
                                </button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Modal de historia -->
    @if($isModalOpen)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeModal"></div>
                <div
                    class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-3xl sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg leading-6 font-medium text-gray-900">
                            {{ $isEditMode ? 'Editar Historia' : 'Nueva Historia Médica' }}
                        </h3>
                        <div class="mt-4 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Paciente</label>
                                    @unless($patient_id_filter)
                                        <input type="search" wire:model.live.debounce.300ms="formPatientSearch" placeholder="Buscar por nombre o cédula..."
                                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        @if(trim($formPatientSearch) !== '' && $patients->isEmpty())
                                            <p class="mt-1 text-xs text-red-600">Ningún paciente coincide con "{{ $formPatientSearch }}".</p>
                                        @endif
                                    @endunless
                                    <select wire:model="patient_id"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 {{ $patient_id_filter ? 'bg-gray-100 cursor-not-allowed pointer-events-none' : '' }}"
                                        {{ $patient_id_filter ? 'tabindex=-1' : '' }}>
                                        <option value="">Seleccione Paciente</option>
                                        @foreach($patients as $patient)
                                            <option value="{{ $patient->id }}">{{ $patient->name }} ({{ $patient->dni }})</option>
                                        @endforeach
                                    </select>
                                    @if($patient_id_filter)
                                        <p class="mt-1 text-xs text-indigo-600 font-medium">Paciente pre-seleccionado desde la cita.</p>
                                    @endif
                                    @error('patient_id') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Fecha</label>
                                    <input type="date" wire:model="date"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    @error('date') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Informe Médico</label>
                                <textarea wire:model="diagnosis" rows="4"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                                @error('diagnosis') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Indicaciones Médicas</label>
                                <textarea wire:model="treatment" rows="3"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                                @error('treatment') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            {{-- Medicamentos --}}
                            <div class="border border-gray-200 rounded-lg p-3">
                                <div class="flex flex-wrap justify-between items-center gap-2 mb-2">
                                    <div>
                                        <p class="text-sm font-semibold text-gray-700">Medicamentos (récipe)</p>
                                        <p class="text-xs text-gray-500">Los del inventario salen en el récipe de la farmacia de la fundación; los demás, en el récipe para farmacia externa.</p>
                                    </div>
                                    <div class="flex gap-2">
                                        <button type="button" wire:click="addItem(true)"
                                            class="text-xs font-semibold px-2.5 py-1.5 rounded-md bg-green-50 text-green-700 border border-green-200 hover:bg-green-100">+ Del inventario</button>
                                        <button type="button" wire:click="addItem(false)"
                                            class="text-xs font-semibold px-2.5 py-1.5 rounded-md bg-gray-50 text-gray-700 border border-gray-200 hover:bg-gray-100">+ Farmacia externa</button>
                                    </div>
                                </div>

                                @forelse($items as $i => $item)
                                    <div wire:key="item-{{ $i }}" class="grid grid-cols-12 gap-2 items-start py-2 border-t border-gray-100">
                                        <div class="col-span-12 sm:col-span-5">
                                            <span class="text-[10px] font-bold uppercase {{ $item['internal'] ? 'text-green-700' : 'text-gray-500' }}">
                                                {{ $item['internal'] ? 'Farmacia fundación' : 'Farmacia externa' }}
                                            </span>
                                            @if($item['delivered'])
                                                <div class="text-sm font-medium text-gray-800">{{ $item['name'] }}</div>
                                            @elseif($item['internal'])
                                                <select wire:model.live="items.{{ $i }}.supply_id"
                                                    class="block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                    <option value="">Seleccione medicamento</option>
                                                    @foreach($supplies as $supply)
                                                        <option value="{{ $supply->id }}" @disabled($supply->usable_quantity < 1 && $supply->id != $item['supply_id'])>
                                                            {{ $supply->name }} (stock: {{ (int) $supply->usable_quantity }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <input type="text" wire:model="items.{{ $i }}.name" placeholder="Nombre y presentación"
                                                    class="block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @endif
                                            @error("items.$i.supply_id") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                            @unless($item['internal'])
                                                @error("items.$i.name") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                            @endunless
                                        </div>
                                        <div class="col-span-8 sm:col-span-4">
                                            <span class="text-[10px] font-bold uppercase text-gray-500">Indicaciones</span>
                                            <input type="text" wire:model="items.{{ $i }}.indications" placeholder="Ej. 1 tab c/8h por 5 días"
                                                @disabled($item['delivered'])
                                                class="block w-full rounded-md border-gray-300 shadow-sm text-sm disabled:bg-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        </div>
                                        <div class="col-span-3 sm:col-span-2">
                                            <span class="text-[10px] font-bold uppercase text-gray-500">Cant.</span>
                                            <input type="number" min="1" wire:model="items.{{ $i }}.quantity" @disabled($item['delivered'])
                                                class="block w-full rounded-md border-gray-300 shadow-sm text-sm disabled:bg-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error("items.$i.quantity") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                        <div class="col-span-1 pt-5 text-right">
                                            @if($item['delivered'])
                                                <span title="Entregado por farmacia" class="text-green-600 text-xs font-bold">✓</span>
                                            @else
                                                <button type="button" wire:click="removeItem({{ $i }})" title="Quitar"
                                                    class="text-red-500 hover:text-red-700 font-bold">&times;</button>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-xs text-gray-400 italic">Sin medicamentos.</p>
                                @endforelse
                            </div>

                            {{-- Exámenes adicionales --}}
                            <div class="border border-gray-200 rounded-lg p-3">
                                <p class="text-sm font-semibold text-gray-700">Exámenes adicionales</p>
                                <p class="text-xs text-gray-500 mb-2">RX, laboratorios, ecos, TAC, etc. PDF, imagen o Word, hasta 10 MB cada uno.</p>

                                <div class="flex flex-wrap gap-2 items-center">
                                    <select wire:model="uploadType"
                                        class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        @foreach($attachmentTypes as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input type="file" wire:model="upload" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.bmp,.dcm,.doc,.docx"
                                        class="text-sm text-gray-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                    <span wire:loading wire:target="upload" class="text-xs text-indigo-600">Subiendo…</span>
                                </div>
                                @error('upload') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                @error('pendingFiles.*') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror

                                <ul class="mt-2 space-y-1">
                                    @foreach($existingAttachments as $attachment)
                                        <li wire:key="att-{{ $attachment->id }}" class="flex items-center justify-between gap-2 text-sm bg-gray-50 rounded px-2 py-1">
                                            <a href="{{ route('medical-attachments.show', $attachment) }}" target="_blank" class="text-indigo-600 hover:underline truncate">
                                                <span class="font-semibold text-gray-600">{{ $attachment->typeLabel() }}:</span> {{ $attachment->original_name }}
                                            </a>
                                            <button type="button" wire:click="deleteAttachment({{ $attachment->id }})" wire:confirm="¿Eliminar este examen?"
                                                class="text-red-500 hover:text-red-700 font-bold">&times;</button>
                                        </li>
                                    @endforeach
                                    @foreach($pendingFiles as $i => $file)
                                        <li wire:key="pending-{{ $i }}" class="flex items-center justify-between gap-2 text-sm bg-indigo-50 rounded px-2 py-1">
                                            <span class="truncate">
                                                <span class="font-semibold text-gray-600">{{ $attachmentTypes[$pendingTypes[$i]] ?? 'Otro' }}:</span>
                                                {{ $file->getClientOriginalName() }} <span class="text-xs text-indigo-500">(se guardará al confirmar)</span>
                                            </span>
                                            <button type="button" wire:click="removePending({{ $i }})" class="text-red-500 hover:text-red-700 font-bold">&times;</button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>

                            {{-- Constancia / reposo --}}
                            <div class="border border-gray-200 rounded-lg p-3">
                                <fieldset>
                                    <legend class="block text-sm font-semibold text-gray-700">Constancia o reposo médico (opcional)</legend>
                                    <p class="text-xs text-gray-500">Marque ninguna, una o ambas. Cada una se imprime como un documento aparte.</p>
                                    <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2">
                                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                                            <input type="checkbox" wire:model.live="certificate_attendance"
                                                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                            Constancia de asistencia
                                        </label>
                                        <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                                            <input type="checkbox" wire:model.live="certificate_rest"
                                                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                            Reposo médico
                                        </label>
                                    </div>
                                </fieldset>
                                @if($certificate_rest)
                                    <div class="grid grid-cols-2 gap-3 mt-2">
                                        <div>
                                            <label for="rest-from" class="block text-xs font-medium text-gray-600">Reposo desde</label>
                                            <input id="rest-from" type="date" wire:model="rest_from"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error('rest_from') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                        <div>
                                            <label for="rest-to" class="block text-xs font-medium text-gray-600">Reposo hasta</label>
                                            <input id="rest-to" type="date" wire:model="rest_to"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error('rest_to') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                    </div>
                                @endif
                                @if($certificate_attendance || $certificate_rest)
                                    <label for="certificate-notes" class="block text-xs font-medium text-gray-600 mt-2">Observaciones (salen en la constancia y en el reposo)</label>
                                    <textarea id="certificate-notes" wire:model="certificate_notes" rows="2"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                                @endif
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Notas Adicionales</label>
                                <textarea wire:model="notes" rows="2"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button wire:click="save" type="button" wire:loading.attr="disabled" wire:target="save,upload"
                            class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 disabled:opacity-50 sm:ml-3 sm:w-auto sm:text-sm">
                            Guardar
                        </button>
                        <button wire:click="closeModal" type="button"
                            class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancelar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Modal de impresión: una hoja carta en 4 cuadrantes -->
    @if($printHistory)
        @php
            $docs = [
                ['informe', 'Informe Médico', true, 'Siempre disponible'],
                ['recipe-farmacia', 'Récipe Fundación', $printHistory->internal_items_count > 0, 'Sin medicamentos del inventario'],
                ['recipe-externo', 'Récipe Externo', $printHistory->external_items_count > 0, 'Sin medicamentos externos'],
                ['constancia', 'Constancia Médica', $printHistory->hasAttendanceCertificate(), 'No se indicó constancia ni reposo'],
                ['reposo', 'Reposo Médico', $printHistory->hasRestCertificate(), 'No se indicó constancia ni reposo'],
            ];
            $availableKeys = collect($docs)->where(2, true)->pluck(0)->values();
            $printBase = route('medical-histories.print', [$printHistory, '__DOCS__']);
        @endphp
        <div class="fixed inset-0 z-50 overflow-y-auto" wire:key="print-{{ $printHistory->id }}"
            x-data="{ selected: @js($availableKeys), base: @js($printBase),
                      toggle(k) { this.selected.includes(k) ? this.selected = this.selected.filter(x => x !== k) : this.selected.push(k) },
                      get url() { return this.base.replace('__DOCS__', this.selected.join(',')) } }">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="closePrint"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-md p-6">
                    <h3 class="text-lg font-semibold text-gray-900">Imprimir documentos</h3>
                    <p class="text-sm text-gray-500 mb-4">Historia N° {{ str_pad($printHistory->id, 6, '0', STR_PAD_LEFT) }}. Se imprimen en una sola hoja carta dividida en 4; marca los que quieras incluir.</p>

                    {{-- La cuadrícula refleja la posición de cada documento en la hoja --}}
                    <div class="grid grid-cols-2 border-2 border-gray-300 rounded-md overflow-hidden aspect-[8.5/11] max-h-80 mx-auto">
                        {{-- La constancia y el reposo comparten el 4.º cuadrante --}}
                        @foreach([[$docs[0]], [$docs[1]], [$docs[2]], [$docs[3], $docs[4]]] as $n => $cell)
                            @php $inCell = array_values(array_filter($cell, fn ($d) => $d[2])); @endphp
                            <div class="flex flex-col min-h-0 {{ $n % 2 === 0 ? 'border-r' : '' }} {{ $n < 2 ? 'border-b' : '' }} border-dashed border-gray-300">
                                @forelse($inCell as $i => [$key, $label])
                                    <button type="button" @click="toggle('{{ $key }}')"
                                        :aria-pressed="selected.includes('{{ $key }}').toString()"
                                        :class="selected.includes('{{ $key }}') ? 'bg-indigo-50 text-indigo-800' : 'bg-white text-gray-400'"
                                        class="relative flex-1 flex flex-col items-center justify-center gap-1 p-2 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500 {{ $i > 0 ? 'border-t border-dashed border-gray-300' : '' }}">
                                        <span class="absolute top-1.5 left-1.5 w-4 h-4 rounded border flex items-center justify-center text-[10px] font-bold"
                                            :class="selected.includes('{{ $key }}') ? 'bg-indigo-600 border-indigo-600 text-white' : 'border-gray-300'">
                                            <span x-show="selected.includes('{{ $key }}')">✓</span>
                                        </span>
                                        <span class="text-sm font-semibold">{{ $label }}</span>
                                        <span class="text-[11px]" x-text="selected.includes('{{ $key }}') ? 'Se imprime' : 'En blanco'"></span>
                                    </button>
                                @empty
                                    <div class="flex-1 flex flex-col items-center justify-center gap-1 p-2 text-center bg-gray-50 text-gray-300">
                                        <span class="text-sm font-semibold">{{ count($cell) > 1 ? 'Constancia / Reposo' : $cell[0][1] }}</span>
                                        <span class="text-[11px]">{{ $cell[0][3] }}</span>
                                    </div>
                                @endforelse
                            </div>
                        @endforeach
                    </div>

                    <p x-show="selected.includes('constancia') && selected.includes('reposo')" x-cloak class="mt-2 text-xs text-gray-500 text-center">
                        La constancia y el reposo comparten el último cuadrante: el reposo sale en una segunda hoja.
                    </p>

                    <div class="mt-5 flex justify-end gap-2">
                        <button wire:click="closePrint" class="px-4 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cerrar</button>
                        <a :href="selected.length ? url : null" target="_blank"
                            :class="selected.length ? 'bg-indigo-600 hover:bg-indigo-700' : 'bg-gray-300 pointer-events-none'"
                            class="px-4 py-2 text-sm font-semibold rounded-md text-white">
                            Imprimir (<span x-text="selected.length"></span>)
                        </a>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
