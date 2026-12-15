<?php
use Livewire\Volt\Component;
use App\Models\Patient;
use App\Support\CedulaParser;
use App\Support\Phone;

new class extends Component {
    public $patients;
    public $first_names, $last_names, $birth_date, $dni, $phone, $address, $email;
    public ?string $scanNotice = null;
    public $patientId;
    public $isModalOpen = false;
    public $isEditMode = false;
    public $search = '';

    public function with()
    {
        return [
            'patientsList' => Patient::whereLike('name', '%' . $this->search . '%')
                ->orWhereLike('dni', '%' . $this->search . '%')
                ->get()
        ];
    }

    public function rules()
    {
        $letters = 'regex:/^[\pL\s\'.-]+$/u';

        return [
            'first_names' => ['required', 'string', 'min:2', 'max:100', $letters],
            'last_names' => ['required', 'string', 'min:2', 'max:100', $letters],
            'dni' => ['required', 'string', 'max:20'],
            'birth_date' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'email' => 'nullable|email',
            'phone' => Phone::rules(),
        ];
    }

    public function messages()
    {
        return [
            'first_names.required' => 'Indique los nombres.',
            'first_names.min' => 'Los nombres deben tener al menos 2 letras.',
            'first_names.regex' => 'Los nombres solo pueden tener letras.',
            'last_names.required' => 'Indique los apellidos.',
            'last_names.min' => 'Los apellidos deben tener al menos 2 letras.',
            'last_names.regex' => 'Los apellidos solo pueden tener letras.',
            'dni.required' => 'Indique el número de cédula.',
            'birth_date.required' => 'Indique la fecha de nacimiento.',
            'birth_date.date' => 'La fecha de nacimiento no es válida.',
            'birth_date.before_or_equal' => 'La fecha de nacimiento no puede ser futura.',
            'birth_date.after' => 'La fecha de nacimiento no es válida.',
            'email.email' => 'El correo no es válido.',
        ] + Phone::messages('phone');
    }

    /** Texto leído de la foto de la cédula (en el navegador). */
    public function applyScan(string $text)
    {
        $data = CedulaParser::parse(mb_substr($text, 0, 5000));

        foreach (['dni', 'first_names', 'last_names', 'birth_date'] as $field) {
            if ($data[$field]) {
                $this->{$field} = $data[$field];
            }
        }
        $this->resetErrorBag();

        // Si la cédula ya está registrada, la alerta del formulario lo indica y no deja guardar.
        if (Patient::duplicateOf($this->dni, $this->patientId)) {
            $this->scanNotice = null;
            return;
        }

        $missing = array_keys(array_filter([
            'número de cédula' => !$data['dni'],
            'nombres' => !$data['first_names'],
            'apellidos' => !$data['last_names'],
            'fecha de nacimiento' => !$data['birth_date'],
        ]));
        $this->scanNotice = $missing
            ? 'Revise los datos leídos. No se pudo leer: ' . implode(', ', $missing) . '; pídaselo al paciente.'
            : 'Revise que los datos leídos coincidan con la cédula antes de guardar.';
    }

    public function openModal()
    {
        $this->reset(['first_names', 'last_names', 'birth_date', 'dni', 'phone', 'address', 'email', 'patientId', 'isEditMode', 'scanNotice']);
        $this->resetErrorBag();
        $this->isModalOpen = true;
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
    }

    public function edit($id)
    {
        $patient = Patient::findOrFail($id);
        $this->resetErrorBag();
        $this->scanNotice = null;
        $this->patientId = $patient->id;
        // Pacientes anteriores solo tienen el nombre completo: queda en "Nombres" para separarlo.
        $this->first_names = $patient->first_names ?? ($patient->last_names ? '' : $patient->name);
        $this->last_names = $patient->last_names;
        $this->birth_date = $patient->birth_date?->toDateString();
        $this->dni = $patient->dni;
        $this->phone = $patient->phone;
        $this->address = $patient->address;
        $this->email = $patient->email;
        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save()
    {
        if (auth()->user()->role === 'pharmacist') {
            return;
        }

        $this->resetErrorBag();
        $this->validate();

        $dni = CedulaParser::normalizeDni($this->dni);
        if ($dni === null) {
            $this->addError('dni', 'La cédula debe tener entre 5 y 9 números, con V o E delante (ej. V-12345678).');
            return;
        }
        if ($existing = Patient::duplicateOf($dni, $this->patientId)) {
            $this->addError('dni', "Esa cédula ya está registrada a nombre de {$existing->name}.");
            return;
        }

        $clean = fn ($v) => mb_convert_case(trim(preg_replace('/\s+/', ' ', $v)), MB_CASE_TITLE, 'UTF-8');
        $data = [
            'first_names' => $clean($this->first_names),
            'last_names' => $clean($this->last_names),
            'birth_date' => $this->birth_date,
            'dni' => $dni,
            'phone' => filled($this->phone) ? $this->phone : null,
            'address' => $this->address,
            'email' => $this->email,
        ];

        if ($this->isEditMode) {
            Patient::find($this->patientId)->update($data);
        } else {
            Patient::create($data);
        }

        $this->closeModal();
    }

    public function delete($id)
    {
        if (auth()->user()->role === 'pharmacist') {
            return;
        }

        Patient::find($id)->delete();
    }
};
?>

<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-xl md:text-3xl font-bold text-gray-800">Pacientes</h1>
        <div class="flex gap-2">
            <input wire:model.live="search" type="text" placeholder="Buscar por nombre o cédula..."
                class="rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
            @if(auth()->user()->role !== 'pharmacist')
                <button wire:click="openModal"
                    class="bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700 transition">
                    Nuevo Paciente
                </button>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-lg shadow overflow-x-auto border border-gray-200">
        <table class="w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nombre
                    </th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                        Cédula</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Teléfono
                    </th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones
                    </th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @foreach($patientsList as $patient)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <div class="font-bold">{{ $patient->name }}</div>
                            <div class="text-xs text-gray-500">{{ $patient->email }}</div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 font-mono">{{ $patient->dni }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $patient->phone }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                            <div class="flex justify-end gap-2">
                                <a href="{{ route('patients.show', $patient->id) }}" wire:navigate
                                    class="text-green-600 hover:text-green-900" title="Ver Detalles">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </a>
                                @if(auth()->user()->role !== 'pharmacist')
                                    <button wire:click="edit({{ $patient->id }})" class="text-indigo-600 hover:text-indigo-900"
                                        title="Editar">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                            </path>
                                        </svg>
                                    </button>
                                    <button wire:click="delete({{ $patient->id }})" wire:confirm="¿Estás seguro?"
                                        class="text-red-600 hover:text-red-900" title="Eliminar">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6">
                                            </path>
                                        </svg>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Modal -->
    @if($isModalOpen)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeModal"></div>
                <div
                    class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg leading-6 font-medium text-gray-900">
                            {{ $isEditMode ? 'Editar Paciente' : 'Nuevo Paciente' }}
                        </h3>
                        <div class="mt-4 space-y-4">
                            @unless(auth()->user()->role === 'pharmacist')
                                <div class="flex flex-wrap items-center justify-between gap-2 p-2 rounded-md bg-indigo-50">
                                    <p class="text-xs text-indigo-800">Tome una foto del frente de la cédula para llenar los datos.</p>
                                    <x-cedula-scan-button id="patient-cedula-photo" />
                                </div>
                            @endunless
                            @php $duplicate = \App\Models\Patient::duplicateOf($dni, $patientId); @endphp
                            @if($duplicate)
                                <div id="patient-duplicate" role="alert" class="flex flex-wrap items-center justify-between gap-2 p-3 rounded-md bg-red-50 border border-red-300">
                                    <p class="text-sm text-red-800">
                                        <span class="font-bold">Este paciente ya está registrado:</span>
                                        {{ $duplicate->name }} (C.I. {{ $duplicate->dni }}). No se puede registrar de nuevo.
                                    </p>
                                    <button type="button" wire:click="edit({{ $duplicate->id }})"
                                        class="text-xs font-bold text-red-700 underline hover:text-red-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 rounded">Abrir su ficha</button>
                                </div>
                            @endif
                            @if($scanNotice)
                                <p class="text-xs px-2 py-1.5 rounded bg-amber-50 text-amber-900 border border-amber-200" role="status">{{ $scanNotice }}</p>
                            @endif
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label for="patient-first" class="block text-sm font-medium text-gray-700">Nombres</label>
                                    <input id="patient-first" type="text" wire:model="first_names"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    @error('first_names') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label for="patient-last" class="block text-sm font-medium text-gray-700">Apellidos</label>
                                    <input id="patient-last" type="text" wire:model="last_names"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    @error('last_names') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label for="patient-dni" class="block text-sm font-medium text-gray-700">Cédula</label>
                                    <input id="patient-dni" type="text" wire:model.live.debounce.500ms="dni" placeholder="V-12345678"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    @error('dni') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label for="patient-birth" class="block text-sm font-medium text-gray-700">Fecha de nacimiento</label>
                                    <input id="patient-birth" type="date" wire:model="birth_date" max="{{ now()->toDateString() }}"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    @error('birth_date') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label for="patient-phone" class="block text-sm font-medium text-gray-700">Teléfono</label>
                                    <x-phone-input id="patient-phone" wire:model="phone"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" />
                                    @error('phone') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Email (Opcional)</label>
                                <input type="email" wire:model="email"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Dirección</label>
                                <textarea wire:model="address"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button wire:click="save" type="button" @disabled($duplicate)
                            @if($duplicate) aria-describedby="patient-duplicate" title="Este paciente ya está registrado" @endif
                            class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-indigo-600 sm:ml-3 sm:w-auto sm:text-sm">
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
</div>