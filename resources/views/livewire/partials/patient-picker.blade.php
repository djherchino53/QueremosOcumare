{{-- Selector de paciente por cédula / nombre / escaneo. Requiere el trait PicksPatientByCedula. --}}
@php $selectedPatient = $patient_id ? \App\Models\Patient::find($patient_id) : null; @endphp
<div class="space-y-2">
    <div class="flex items-center justify-between gap-2">
        <label for="patient-query" class="block text-sm font-bold text-gray-700">Paciente</label>
        <x-cedula-scan-button id="cedula-photo-{{ $this->getId() }}" />
    </div>

    @if($scanNotice)
        <p class="text-xs px-2 py-1.5 rounded bg-indigo-50 text-indigo-800" role="status">{{ $scanNotice }}</p>
    @endif

    @if($selectedPatient)
        <div class="flex items-center justify-between gap-2 p-3 rounded-md bg-green-50 border border-green-200">
            <div class="text-sm">
                <p class="font-bold text-gray-900">{{ $selectedPatient->name }}</p>
                <p class="text-gray-600">
                    C.I. {{ $selectedPatient->dni }}
                    @if($selectedPatient->birth_date) · {{ $selectedPatient->age() }} años @endif
                    @if($selectedPatient->phone) · {{ $selectedPatient->phone }} @endif
                </p>
            </div>
            <button type="button" wire:click="clearPatient"
                class="text-xs font-bold text-indigo-600 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded">Cambiar</button>
        </div>
    @else
        <div class="flex gap-2">
            <input id="patient-query" type="text" wire:model="patientQuery" wire:keydown.enter.prevent="findPatient"
                placeholder="Cédula (ej. 12345678) o nombre"
                class="flex-1 rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            <button type="button" wire:click="findPatient"
                class="px-3 py-2 rounded-md bg-gray-800 text-white text-sm font-bold hover:bg-gray-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Buscar</button>
        </div>
        @error('patientQuery') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
        @error('patient_id') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
        <p id="patient-required-hint-{{ $this->getId() }}" class="text-xs text-gray-500">
            Para guardar la cita, busque al paciente por su cédula o nombre, o regístrelo si es nuevo.
        </p>

        @if($patientMatches)
            <ul class="border border-gray-200 rounded-md divide-y divide-gray-100">
                @foreach(\App\Models\Patient::whereIn('id', $patientMatches)->orderBy('name')->get() as $match)
                    <li>
                        <button type="button" wire:click="selectPatient({{ $match->id }})"
                            class="w-full text-left px-3 py-2 text-sm hover:bg-indigo-50 focus:outline-none focus-visible:bg-indigo-50">
                            <span class="font-semibold">{{ $match->name }}</span>
                            <span class="text-gray-500">· C.I. {{ $match->dni }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @endif

        @if($showNewPatient)
            <div class="p-3 rounded-md border border-amber-300 bg-amber-50 space-y-3">
                <p class="text-sm font-bold text-amber-900">Paciente no registrado. Complete sus datos para registrarlo:</p>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="np-dni" class="block text-xs font-bold text-gray-700">Cédula</label>
                        <input id="np-dni" type="text" wire:model.live.debounce.500ms="newPatient.dni" placeholder="V-12345678"
                            class="mt-1 w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('newPatient.dni') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="np-birth" class="block text-xs font-bold text-gray-700">Fecha de nacimiento</label>
                        <input id="np-birth" type="date" wire:model="newPatient.birth_date" max="{{ now()->toDateString() }}"
                            class="mt-1 w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('newPatient.birth_date') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="np-first" class="block text-xs font-bold text-gray-700">Nombres</label>
                        <input id="np-first" type="text" wire:model="newPatient.first_names"
                            class="mt-1 w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('newPatient.first_names') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="np-last" class="block text-xs font-bold text-gray-700">Apellidos</label>
                        <input id="np-last" type="text" wire:model="newPatient.last_names"
                            class="mt-1 w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('newPatient.last_names') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                    </div>
                    <div class="col-span-2">
                        <label for="np-phone" class="block text-xs font-bold text-gray-700">Teléfono <span class="font-normal text-gray-500">(opcional, pregúntelo al paciente)</span></label>
                        <x-phone-input id="np-phone" wire:model="newPatient.phone"
                            class="mt-1 w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                        @error('newPatient.phone') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                    </div>
                </div>
                @php $duplicate = \App\Models\Patient::duplicateOf($newPatient['dni'] ?? null); @endphp
                @if($duplicate)
                    <div id="np-duplicate-{{ $this->getId() }}" role="alert" class="flex flex-wrap items-center justify-between gap-2 p-2 rounded-md bg-red-50 border border-red-300">
                        <p class="text-xs text-red-800">
                            <span class="font-bold">Este paciente ya está registrado:</span> {{ $duplicate->name }} (C.I. {{ $duplicate->dni }}).
                        </p>
                        <button type="button" wire:click="selectPatient({{ $duplicate->id }})"
                            class="text-xs font-bold text-red-700 underline hover:text-red-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 rounded">Usar este paciente</button>
                    </div>
                @endif
                <button type="button" wire:click="registerPatient" @disabled($duplicate)
                    @if($duplicate) aria-describedby="np-duplicate-{{ $this->getId() }}" @endif
                    class="w-full px-3 py-2 rounded-md bg-amber-600 text-white text-sm font-bold hover:bg-amber-700 disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:bg-amber-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500">
                    Registrar paciente y continuar
                </button>
            </div>
        @endif
    @endif
</div>
