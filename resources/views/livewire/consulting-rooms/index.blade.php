<?php
use Livewire\Volt\Component;
use App\Models\ConsultingRoom;
use App\Models\ConsultingRoomAssignment;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

new class extends Component {
    public $search = '';

    // Consultorio
    public $roomModal = false;
    public $roomId = null;
    public $name = '', $location = '', $notes = '';
    public $opens_at = '07:00', $closes_at = '19:00';
    public $is_active = true;

    // Asignación de médico
    public $assignModal = false;
    public $assignmentId = null;
    public $a_room_id = null, $a_day = 'monday', $a_doctor_id = '';
    public $a_start = '', $a_end = '';

    /** Solo administradores; se revisa en cada petición, no solo al entrar por la ruta. */
    public function boot()
    {
        if (!in_array(Auth::user()?->role, ['super_admin', 'admin'])) {
            abort(403);
        }
    }

    public function with()
    {
        $rooms = ConsultingRoom::with('assignments.doctor.doctorProfile')
            ->when($this->search, fn ($q) => $q->whereLike('name', '%' . $this->search . '%'))
            ->orderBy('name')
            ->get();

        $doctors = User::where('role', 'doctor')->active()->with('doctorProfile')->orderBy('name')->get();
        $assignmentsByDoctor = ConsultingRoomAssignment::with('room')->get()->groupBy('doctor_id');

        // Médicos con horas de su horario que todavía no tienen consultorio.
        $pendingDoctors = $doctors
            ->map(fn ($d) => [
                'doctor' => $d,
                'gaps' => ConsultingRoomAssignment::uncoveredSchedule($d, $assignmentsByDoctor->get($d->id, collect())),
                'hasAny' => $assignmentsByDoctor->has($d->id),
            ])
            ->filter(fn ($row) => $row['gaps'])
            ->values();

        return [
            'rooms' => $rooms,
            'pendingDoctors' => $pendingDoctors,
            'doctorsWithoutSchedule' => $doctors->filter(fn ($d) => !$d->doctorProfile?->schedule())->values(),
            'activeRooms' => ConsultingRoom::active()->orderBy('name')->get(['id', 'name']),
            'days' => DoctorProfile::DAYS,
            'doctorsForDay' => $doctors
                ->filter(fn ($d) => $d->doctorProfile?->hoursFor($this->a_day))
                ->values(),
            'doctorsOffDay' => $doctors
                ->reject(fn ($d) => $d->doctorProfile?->hoursFor($this->a_day))
                ->values(),
            'roomBusy' => $this->assignModal ? ConsultingRoomAssignment::roomClashes($this->assignmentData(), $this->assignmentId) : collect(),
            'moveFrom' => $this->assignModal ? ConsultingRoomAssignment::doctorClashes($this->assignmentData(), $this->assignmentId) : collect(),
            'assignRoom' => $this->a_room_id ? $rooms->firstWhere('id', (int) $this->a_room_id) ?? ConsultingRoom::find($this->a_room_id) : null,
        ];
    }

    // ---------- Consultorios ----------

    public function createRoom()
    {
        $this->resetErrorBag();
        $this->reset(['roomId', 'name', 'location', 'notes', 'opens_at', 'closes_at', 'is_active']);
        $this->roomModal = true;
    }

    public function editRoom($id)
    {
        $this->resetErrorBag();
        $room = ConsultingRoom::findOrFail($id);
        $this->roomId = $room->id;
        $this->name = $room->name;
        $this->location = $room->location;
        $this->notes = $room->notes;
        $this->opens_at = $room->opens_at;
        $this->closes_at = $room->closes_at;
        $this->is_active = $room->is_active;
        $this->roomModal = true;
    }

    public function saveRoom()
    {
        $this->resetErrorBag();
        $this->validate([
            'name' => ['required', 'min:2', 'max:100', Rule::unique('consulting_rooms', 'name')->ignore($this->roomId)],
            'location' => ['nullable', 'max:150'],
            'notes' => ['nullable', 'max:1000'],
            'opens_at' => ['required', 'date_format:H:i'],
            'closes_at' => ['required', 'date_format:H:i', 'after:opens_at'],
        ], [
            'name.required' => 'Indique el nombre del consultorio.',
            'name.min' => 'El nombre debe tener al menos 2 caracteres.',
            'name.max' => 'El nombre no puede pasar de 100 caracteres.',
            'name.unique' => 'Ya existe un consultorio con ese nombre.',
            'location.max' => 'La ubicación no puede pasar de 150 caracteres.',
            'notes.max' => 'Las observaciones no pueden pasar de 1000 caracteres.',
            'opens_at.required' => 'Indique la hora de apertura.',
            'opens_at.date_format' => 'La hora de apertura no es válida (use HH:MM).',
            'closes_at.required' => 'Indique la hora de cierre.',
            'closes_at.date_format' => 'La hora de cierre no es válida (use HH:MM).',
            'closes_at.after' => 'La hora de cierre debe ser posterior a la de apertura.',
        ]);

        $data = [
            'name' => trim($this->name),
            'location' => $this->location ?: null,
            'notes' => $this->notes ?: null,
            'opens_at' => $this->opens_at,
            'closes_at' => $this->closes_at,
            'is_active' => (bool) $this->is_active,
        ];

        if ($this->roomId) {
            $room = ConsultingRoom::with('assignments.doctor')->findOrFail($this->roomId);
            $outside = $room->assignmentsOutside($this->opens_at, $this->closes_at);
            if ($outside->isNotEmpty()) {
                $first = $outside->first();
                $this->addError('opens_at', 'Hay ' . $outside->count() . ' asignación(es) fuera de ese horario (p. ej. '
                    . $first->doctor?->name . ', ' . DoctorProfile::DAYS[$first->day] . ' ' . $first->start_time . '–' . $first->end_time
                    . '). Muévalas o quítelas antes de reducir el horario.');
                return;
            }
            $room->update($data);
            session()->flash('message', 'Consultorio actualizado correctamente.');
        } else {
            ConsultingRoom::create($data);
            session()->flash('message', 'Consultorio creado correctamente.');
        }

        $this->roomModal = false;
    }

    public function deleteRoom($id)
    {
        ConsultingRoom::findOrFail($id)->delete(); // las asignaciones se borran en cascada
        session()->flash('message', 'Consultorio eliminado correctamente.');
    }

    // ---------- Asignaciones ----------

    public function openAssign($roomId, $day = 'monday', $start = null, $end = null)
    {
        $this->resetErrorBag();
        $this->reset(['assignmentId', 'a_doctor_id', 'a_start', 'a_end']);
        $this->a_room_id = (int) $roomId;
        $this->a_day = array_key_exists($day, DoctorProfile::DAYS) ? $day : 'monday';
        $this->a_start = $start ?? '';
        $this->a_end = $end ?? '';
        $this->assignModal = true;
    }

    /**
     * Abre la asignación desde la alerta de médicos sin consultorio, con el médico,
     * el día y el tramo ya puestos, en el primer consultorio activo libre en ese tramo.
     */
    public function assignUncovered($doctorId, $day, $start, $end)
    {
        $rooms = ConsultingRoom::active()->with('assignments')->orderBy('name')->get();
        if ($rooms->isEmpty()) {
            session()->flash('error', 'No hay consultorios activos. Cree o active uno para poder asignar médicos.');
            return;
        }

        $fits = fn ($room) => collect($room->freeSlots($day))->contains(fn ($slot) => $slot['start'] <= $start && $slot['end'] >= $end);
        $room = $rooms->first($fits) ?? $rooms->first();

        $this->openAssign($room->id, $day, $start, $end);
        $this->a_doctor_id = (int) $doctorId;
    }

    public function updatedARoomId()
    {
        $this->resetErrorBag();
    }

    public function editAssignment($id)
    {
        $this->resetErrorBag();
        $a = ConsultingRoomAssignment::findOrFail($id);
        $this->assignmentId = $a->id;
        $this->a_room_id = $a->consulting_room_id;
        $this->a_day = $a->day;
        $this->a_doctor_id = $a->doctor_id;
        $this->a_start = $a->start_time;
        $this->a_end = $a->end_time;
        $this->assignModal = true;
    }

    public function updatedADay()
    {
        $this->resetErrorBag();
        $this->a_doctor_id = '';
    }

    /** Al elegir médico, propone el tramo libre del consultorio que cae dentro de su horario. */
    public function updatedADoctorId()
    {
        $this->resetErrorBag();
        $suggestion = $this->suggestRange();
        if ($suggestion) {
            [$this->a_start, $this->a_end] = $suggestion;
        }
    }

    private function suggestRange(): ?array
    {
        $doctor = User::with('doctorProfile')->find($this->a_doctor_id);
        $room = ConsultingRoom::with(['assignments' => fn ($q) => $q->when($this->assignmentId, fn ($q) => $q->where('id', '!=', $this->assignmentId))])
            ->find($this->a_room_id);
        $hours = $doctor?->doctorProfile?->hoursFor($this->a_day);
        if (!$room || !$hours) {
            return null;
        }

        foreach ($room->freeSlots($this->a_day) as $slot) {
            $start = max($slot['start'], $hours['start']);
            $end = min($slot['end'], $hours['end']);
            if ($start < $end) {
                return [$start, $end];
            }
        }

        return null;
    }

    public function saveAssignment()
    {
        $this->resetErrorBag();
        $this->validate([
            'a_room_id' => ['required', 'exists:consulting_rooms,id'],
            'a_day' => ['required', Rule::in(array_keys(DoctorProfile::DAYS))],
            'a_doctor_id' => ['required'],
            'a_start' => ['required', 'date_format:H:i'],
            'a_end' => ['required', 'date_format:H:i'],
        ], [
            'a_room_id.required' => 'Seleccione el consultorio.',
            'a_room_id.exists' => 'El consultorio ya no existe.',
            'a_day.required' => 'Seleccione el día.',
            'a_day.in' => 'Seleccione un día válido.',
            'a_doctor_id.required' => 'Seleccione el médico.',
            'a_start.required' => 'Indique la hora de inicio.',
            'a_start.date_format' => 'La hora de inicio no es válida (use HH:MM).',
            'a_end.required' => 'Indique la hora de cierre.',
            'a_end.date_format' => 'La hora de cierre no es válida (use HH:MM).',
        ]);

        $data = $this->assignmentData();

        $conflicts = ConsultingRoomAssignment::conflicts($data, $this->assignmentId);
        if ($conflicts) {
            $map = ['consulting_room_id' => 'a_room_id', 'doctor_id' => 'a_doctor_id', 'day' => 'a_day', 'start_time' => 'a_start', 'end_time' => 'a_end'];
            foreach ($conflicts as $field => $message) {
                $this->addError($map[$field], $message);
            }
            return;
        }

        // Si el médico estaba en otro consultorio a esa hora, se le libera de allí.
        $moved = ConsultingRoomAssignment::doctorClashes($data, $this->assignmentId)
            ->filter(fn ($a) => $a->consulting_room_id !== $data['consulting_room_id'])
            ->map(fn ($a) => $a->room?->name)
            ->unique()
            ->implode(', ');

        try {
            ConsultingRoomAssignment::saveMoving($data, $this->assignmentId);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Alguien guardó otro médico en ese horario mientras se llenaba el formulario.
            $map = ['consulting_room_id' => 'a_room_id', 'doctor_id' => 'a_doctor_id', 'day' => 'a_day', 'start_time' => 'a_start', 'end_time' => 'a_end'];
            foreach ($e->errors() as $field => $messages) {
                $this->addError($map[$field] ?? $field, $messages[0]);
            }
            return;
        }

        $message = $this->assignmentId ? 'Asignación actualizada correctamente.' : 'Médico asignado correctamente.';
        if ($moved !== '') {
            $message .= " Se liberó su horario en {$moved}.";
        }
        session()->flash('message', $message);

        $this->assignModal = false;
    }

    private function assignmentData(): array
    {
        return [
            'consulting_room_id' => (int) $this->a_room_id,
            'doctor_id' => (int) $this->a_doctor_id,
            'day' => $this->a_day,
            'start_time' => (string) $this->a_start,
            'end_time' => (string) $this->a_end,
        ];
    }

    public function deleteAssignment($id)
    {
        ConsultingRoomAssignment::findOrFail($id)->delete();
        $this->assignModal = false;
        session()->flash('message', 'Asignación eliminada.');
    }
};
?>

<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-xl md:text-3xl font-bold text-gray-800">Consultorios</h1>
        <button type="button" wire:click="createRoom"
            class="bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700 transition font-bold shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
            + Nuevo Consultorio
        </button>
    </div>

    @if (session()->has('message'))
        <div class="mb-4 p-4 bg-green-50 border-l-4 border-green-500 text-green-700">
            {{ session('message') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-4 bg-red-50 border-l-4 border-red-500 text-red-700" role="alert">
            {{ session('error') }}
        </div>
    @endif

    @if($pendingDoctors->isNotEmpty())
        <div class="mb-6 p-4 rounded-lg bg-amber-50 border-l-4 border-amber-500" role="alert">
            <p class="font-bold text-amber-900 flex items-center gap-2">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"></path>
                </svg>
                {{ $pendingDoctors->count() === 1 ? '1 médico tiene' : $pendingDoctors->count() . ' médicos tienen' }} horas de atención sin consultorio asignado
            </p>
            <ul class="mt-3 space-y-2">
                @foreach($pendingDoctors as $row)
                    <li wire:key="pending-{{ $row['doctor']->id }}" class="text-sm text-amber-900">
                        <span class="font-bold">{{ $row['doctor']->name }}</span>
                        @unless($row['hasAny'])
                            <span class="ml-1 text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-amber-200 text-amber-900">Sin ningún consultorio</span>
                        @endunless
                        <div class="mt-1 flex flex-wrap gap-1.5">
                            @foreach($row['gaps'] as $day => $ranges)
                                @foreach($ranges as $range)
                                    <button type="button"
                                        wire:click="assignUncovered({{ $row['doctor']->id }}, '{{ $day }}', '{{ $range['start'] }}', '{{ $range['end'] }}')"
                                        aria-label="Asignar consultorio a {{ $row['doctor']->name }} el {{ $days[$day] }} de {{ $range['start'] }} a {{ $range['end'] }}"
                                        class="px-2 py-1 rounded-md border border-amber-400 bg-white text-xs text-amber-900 hover:bg-amber-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500">
                                        {{ $days[$day] }} {{ $range['start'] }} – {{ $range['end'] }} <span class="font-bold">· Asignar</span>
                                    </button>
                                @endforeach
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($doctorsWithoutSchedule->isNotEmpty())
        <p class="mb-6 -mt-3 text-xs text-gray-500">
            Sin horario de atención en su perfil (no se pueden asignar todavía):
            @foreach($doctorsWithoutSchedule as $d)
                <a href="{{ route('medical-doctors.profile', $d) }}" wire:navigate class="font-semibold text-indigo-600 hover:underline">{{ $d->name }}</a>@if(!$loop->last), @endif
            @endforeach
        </p>
    @endif

    <div class="mb-6 flex flex-wrap items-center gap-4 bg-white p-4 rounded-lg shadow-sm border border-gray-100">
        <label for="room-search" class="sr-only">Buscar consultorio</label>
        <input id="room-search" wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar consultorio..."
            class="w-full max-w-md rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 text-sm">
        <div class="flex items-center gap-4 text-xs text-gray-500">
            <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded bg-indigo-100 border border-indigo-300"></span> Ocupado</span>
            <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded bg-green-50 border border-green-300"></span> Libre (clic para asignar)</span>
            <span class="flex items-center gap-1"><span class="inline-block w-3 h-3 rounded bg-amber-50 border border-amber-400"></span> Fuera del horario del médico</span>
        </div>
    </div>

    <div class="space-y-6">
        @forelse($rooms as $room)
            <div wire:key="room-{{ $room->id }}" class="bg-white rounded-xl shadow-sm border {{ $room->is_active ? 'border-gray-200' : 'border-gray-200 opacity-70' }}">
                <div class="flex flex-wrap items-start justify-between gap-3 p-4 border-b border-gray-100">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-lg font-bold text-gray-900">{{ $room->name }}</h2>
                            @if($room->is_active)
                                <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-green-100 text-green-700">Activo</span>
                            @else
                                <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full bg-gray-200 text-gray-600">Inactivo</span>
                            @endif
                        </div>
                        <p class="text-sm text-gray-500">
                            {{ $room->location ?: 'Sin ubicación' }} · Abre {{ $room->opens_at }} – {{ $room->closes_at }}
                        </p>
                        @if($room->notes)
                            <p class="text-xs text-gray-400 mt-1">{{ $room->notes }}</p>
                        @endif
                    </div>
                    <div class="flex items-center gap-2">
                        @if($room->is_active)
                            <button type="button" wire:click="openAssign({{ $room->id }})"
                                class="text-sm bg-indigo-50 text-indigo-700 px-3 py-1.5 rounded-md font-bold hover:bg-indigo-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                + Asignar médico
                            </button>
                        @endif
                        <button type="button" wire:click="editRoom({{ $room->id }})" title="Editar consultorio"
                            aria-label="Editar consultorio {{ $room->name }}"
                            class="p-1.5 rounded text-indigo-600 hover:text-indigo-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                        </button>
                        <button type="button" wire:click="deleteRoom({{ $room->id }})"
                            wire:confirm="¿Eliminar el consultorio {{ $room->name }}?{{ $room->assignments->count() ? ' También se quitarán sus ' . $room->assignments->count() . ' asignación(es) de médicos.' : '' }}"
                            title="Eliminar consultorio" aria-label="Eliminar consultorio {{ $room->name }}"
                            class="p-1.5 rounded text-red-600 hover:text-red-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6"></path>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 divide-y sm:divide-y-0 sm:divide-x divide-gray-100">
                    @foreach($days as $dayKey => $dayLabel)
                        <div class="p-3 space-y-1.5">
                            <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider text-center mb-2">{{ $dayLabel }}</p>

                            @php
                                $blocks = collect($room->assignmentsFor($dayKey))->map(fn ($a) => ['type' => 'busy', 'start' => $a->start_time, 'a' => $a])
                                    ->concat(collect($room->freeSlots($dayKey))->map(fn ($s) => ['type' => 'free', 'start' => $s['start'], 's' => $s]))
                                    ->sortBy('start');
                            @endphp

                            @foreach($blocks as $block)
                                @if($block['type'] === 'busy')
                                    @php $a = $block['a']; $ok = $a->isWithinDoctorSchedule(); @endphp
                                    <button type="button" wire:key="a-{{ $a->id }}" wire:click="editAssignment({{ $a->id }})"
                                        title="{{ $ok ? 'Editar asignación' : 'Este bloque ya no coincide con el horario del perfil médico' }}"
                                        class="w-full text-left px-2 py-1.5 rounded-md border text-[11px] focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $ok ? 'bg-indigo-50 border-indigo-200 hover:bg-indigo-100' : 'bg-amber-50 border-amber-400 hover:bg-amber-100' }}">
                                        <span class="block font-bold text-indigo-900 truncate">{{ $a->doctor?->name }}</span>
                                        <span class="block text-gray-600">{{ $a->start_time }} – {{ $a->end_time }}</span>
                                        @unless($ok)
                                            <span class="block text-amber-700 font-semibold">Fuera de su horario</span>
                                        @endunless
                                    </button>
                                @elseif($room->is_active)
                                    <button type="button"
                                        wire:click="openAssign({{ $room->id }}, '{{ $dayKey }}', '{{ $block['s']['start'] }}', '{{ $block['s']['end'] }}')"
                                        aria-label="Asignar médico el {{ $dayLabel }} de {{ $block['s']['start'] }} a {{ $block['s']['end'] }}"
                                        class="w-full px-2 py-1 rounded-md border border-dashed border-green-300 bg-green-50 text-green-700 text-[11px] hover:bg-green-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-green-500">
                                        Libre {{ $block['s']['start'] }} – {{ $block['s']['end'] }}
                                    </button>
                                @else
                                    <p class="px-2 py-1 rounded-md bg-gray-50 text-gray-400 text-[11px] text-center">
                                        Libre {{ $block['s']['start'] }} – {{ $block['s']['end'] }}
                                    </p>
                                @endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="bg-white rounded-lg border border-gray-200 px-6 py-10 text-center text-gray-500">
                {{ $search ? 'No se encontraron consultorios con ese nombre.' : 'Aún no hay consultorios registrados.' }}
            </div>
        @endforelse
    </div>

    {{-- Modal: crear / editar consultorio --}}
    @if($roomModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="room-modal-title">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="$set('roomModal', false)"></div>
                <form wire:submit="saveRoom" class="relative bg-white rounded-lg shadow-xl w-full max-w-lg">
                    <div class="px-6 py-4 border-b">
                        <h3 id="room-modal-title" class="text-xl font-bold text-gray-900">
                            {{ $roomId ? 'Editar Consultorio' : 'Nuevo Consultorio' }}
                        </h3>
                    </div>
                    <div class="p-6 space-y-4">
                        <div>
                            <label for="room-name" class="block text-sm font-bold text-gray-700 mb-1">Nombre</label>
                            <input id="room-name" type="text" wire:model="name" placeholder="Ej: Consultorio 1"
                                class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                            @error('name') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="room-location" class="block text-sm font-bold text-gray-700 mb-1">Ubicación</label>
                            <input id="room-location" type="text" wire:model="location" placeholder="Ej: Planta baja, pasillo B"
                                class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                            @error('location') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="room-opens" class="block text-sm font-bold text-gray-700 mb-1">Abre</label>
                                <input id="room-opens" type="time" wire:model="opens_at"
                                    class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label for="room-closes" class="block text-sm font-bold text-gray-700 mb-1">Cierra</label>
                                <input id="room-closes" type="time" wire:model="closes_at"
                                    class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                        </div>
                        @error('opens_at') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                        @error('closes_at') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                        <div>
                            <label for="room-notes" class="block text-sm font-bold text-gray-700 mb-1">Observaciones</label>
                            <textarea id="room-notes" wire:model="notes" rows="3" placeholder="Equipamiento, uso preferente..."
                                class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500"></textarea>
                            @error('notes') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" wire:model="is_active" class="rounded text-indigo-600 focus:ring-indigo-500">
                            <span class="text-sm text-gray-700">Activo (se le pueden asignar médicos)</span>
                        </label>
                    </div>
                    <div class="bg-gray-50 px-6 py-3 flex justify-end gap-2 rounded-b-lg">
                        <button type="button" wire:click="$set('roomModal', false)"
                            class="px-4 py-2 rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="submit"
                            class="px-4 py-2 rounded-md bg-indigo-600 text-white font-bold hover:bg-indigo-700">
                            {{ $roomId ? 'Guardar cambios' : 'Crear consultorio' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Modal: asignar médico --}}
    @if($assignModal)
        <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="assign-modal-title">
            <div class="flex items-center justify-center min-h-screen p-4">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="$set('assignModal', false)"></div>
                <form wire:submit="saveAssignment" class="relative bg-white rounded-lg shadow-xl w-full max-w-lg">
                    <div class="px-6 py-4 border-b">
                        <h3 id="assign-modal-title" class="text-xl font-bold text-gray-900">
                            {{ $assignmentId ? 'Editar asignación' : 'Asignar médico' }}
                        </h3>
                        <p class="text-sm text-gray-500">
                            {{ $assignRoom?->name }} · abre {{ $assignRoom?->opens_at }} – {{ $assignRoom?->closes_at }}
                        </p>
                    </div>
                    <div class="p-6 space-y-4">
                        <div>
                            <label for="a-room" class="block text-sm font-bold text-gray-700 mb-1">Consultorio</label>
                            <select id="a-room" wire:model.live="a_room_id"
                                class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                @foreach($activeRooms as $ar)
                                    <option value="{{ $ar->id }}">{{ $ar->name }}</option>
                                @endforeach
                                @if($assignRoom && !$activeRooms->contains('id', $assignRoom->id))
                                    <option value="{{ $assignRoom->id }}">{{ $assignRoom->name }} (inactivo)</option>
                                @endif
                            </select>
                            @error('a_room_id') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="a-day" class="block text-sm font-bold text-gray-700 mb-1">Día</label>
                            <select id="a-day" wire:model.live="a_day"
                                class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                @foreach($days as $k => $label)
                                    <option value="{{ $k }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('a_day') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                            @if($assignRoom)
                                <p class="text-xs text-gray-500 mt-1">
                                    Libre ese día:
                                    @forelse($assignRoom->freeSlots($a_day) as $slot)
                                        <span class="font-semibold text-green-700">{{ $slot['start'] }}–{{ $slot['end'] }}</span>@if(!$loop->last), @endif
                                    @empty
                                        <span class="font-semibold text-red-600">sin horas libres</span>
                                    @endforelse
                                </p>
                            @endif
                        </div>
                        <div>
                            <label for="a-doctor" class="block text-sm font-bold text-gray-700 mb-1">Médico</label>
                            <select id="a-doctor" wire:model.live="a_doctor_id"
                                class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                                <option value="">Seleccione…</option>
                                @foreach($doctorsForDay as $doc)
                                    @php $h = $doc->doctorProfile->hoursFor($a_day); @endphp
                                    <option value="{{ $doc->id }}">{{ $doc->name }} ({{ $h['start'] }}–{{ $h['end'] }})</option>
                                @endforeach
                            </select>
                            @error('a_doctor_id') <p class="text-red-600 text-xs mt-1">{{ $message }}</p> @enderror
                            @if($doctorsForDay->isEmpty())
                                <p class="text-xs text-amber-700 mt-1">Ningún médico atiende el {{ $days[$a_day] }} según su perfil médico.</p>
                            @elseif($doctorsOffDay->isNotEmpty())
                                <p class="text-xs text-gray-400 mt-1">Solo aparecen los médicos que atienden ese día según su perfil.</p>
                            @endif
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label for="a-start" class="block text-sm font-bold text-gray-700 mb-1">Desde</label>
                                <input id="a-start" type="time" wire:model.live.debounce.500ms="a_start"
                                    class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label for="a-end" class="block text-sm font-bold text-gray-700 mb-1">Hasta</label>
                                <input id="a-end" type="time" wire:model.live.debounce.500ms="a_end"
                                    class="w-full rounded-md border-gray-300 shadow-sm focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                        </div>
                        @error('a_start') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror
                        @error('a_end') <p class="text-red-600 text-xs">{{ $message }}</p> @enderror

                        @if($roomBusy->isNotEmpty())
                            <div class="p-3 rounded-md bg-red-50 border-2 border-red-400 text-sm text-red-800" role="alert">
                                <p class="font-bold flex items-center gap-2">
                                    <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"></path>
                                    </svg>
                                    Consultorio ocupado
                                </p>
                                <ul class="mt-1 list-disc pl-6">
                                    @foreach($roomBusy as $busy)
                                        <li>{{ $busy->doctor?->name }} está asignado el {{ $days[$busy->day] }} de {{ $busy->start_time }} a {{ $busy->end_time }}.</li>
                                    @endforeach
                                </ul>
                                <p class="mt-1">No se pueden asignar dos médicos en el mismo consultorio a la misma hora. Elija otro horario u otro consultorio.</p>
                            </div>
                        @endif

                        @if($moveFrom->isNotEmpty())
                            <div class="p-3 rounded-md bg-amber-50 border border-amber-300 text-xs text-amber-800" role="status">
                                <p class="font-bold mb-1">Este médico ya tiene un bloque en ese horario:</p>
                                <ul class="list-disc pl-4">
                                    @foreach($moveFrom as $old)
                                        <li>{{ $old->room?->name }}, {{ $old->start_time }} – {{ $old->end_time }}</li>
                                    @endforeach
                                </ul>
                                <p class="mt-1">Al confirmar, se le libera de ahí en el tramo que se cruza y queda asignado en {{ $assignRoom?->name }}.</p>
                            </div>
                        @endif
                    </div>
                    <div class="bg-gray-50 px-6 py-3 flex flex-wrap justify-between gap-2 rounded-b-lg">
                        <div>
                            @if($assignmentId)
                                <button type="button" wire:click="deleteAssignment({{ $assignmentId }})"
                                    wire:confirm="¿Quitar a este médico del consultorio en ese horario?"
                                    class="px-4 py-2 rounded-md border border-red-200 bg-white text-red-600 hover:bg-red-50">Quitar asignación</button>
                            @endif
                        </div>
                        <div class="flex gap-2">
                            <button type="button" wire:click="$set('assignModal', false)"
                                class="px-4 py-2 rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cancelar</button>
                            <button type="submit" @disabled($roomBusy->isNotEmpty())
                                class="px-4 py-2 rounded-md bg-indigo-600 text-white font-bold hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed">
                                {{ $moveFrom->isNotEmpty() ? 'Mover aquí' : ($assignmentId ? 'Guardar cambios' : 'Asignar') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
