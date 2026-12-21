<?php
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Monitor de la sala de espera: la cola de pacientes del día, en tiempo real (se refresca sola).
 * Por especialidad y por médico, quién está en consulta y quién sigue, con el nombre en grande.
 */
new #[Layout('components.layouts.fullscreen')] class extends Component {
    public const WAITING = ['pending', 'confirmed'];
    public const ATTENDING = 'attending';

    /** Segundos que la tarjeta queda resaltada después de llamar a un paciente a consulta. */
    public const HIGHLIGHT_SECONDS = 15;

    /** Nombre corto para la pantalla pública: primer nombre y primer apellido. */
    public static function screenName(?Patient $patient): string
    {
        if (!$patient) {
            return 'Paciente';
        }
        $first = strtok(trim((string) $patient->first_names), ' ');
        $last = strtok(trim((string) $patient->last_names), ' ');
        if ($first && $last) {
            return "$first $last";
        }
        $words = preg_split('/\s+/', trim((string) $patient->name)) ?: [];

        return count($words) > 2 ? $words[0] . ' ' . $words[count($words) - 2] : (trim((string) $patient->name) ?: 'Paciente');
    }

    public function with()
    {
        $now = now(config('app.local_timezone'));

        $appointments = Appointment::with('patient:id,name,first_names,last_names')
            ->whereDate('date', $now->toDateString())
            ->whereIn('status', [...self::WAITING, self::ATTENDING])
            // En espera solo entran las citas pagadas o los casos sociales aceptados.
            ->where(fn ($q) => $q->where('status', self::ATTENDING)->orWhere(fn ($q) => $q->readyForCare()))
            // Si quien mira es un médico, solo su cola (en Citas también solo ve a sus pacientes).
            ->when(Auth::user()->role === 'doctor', fn ($q) => $q->where('doctor_id', Auth::id()))
            ->orderBy('time')
            ->get()
            ->groupBy('doctor_id');

        $doctors = User::with('specialties:id,name')
            ->whereIn('id', $appointments->keys())
            ->orderBy('name')
            ->get();

        // Una tarjeta por médico, todas en la misma cuadrícula de tres columnas.
        // Primero, del más reciente al más antiguo, los médicos según cuándo llamaron a su paciente a consulta
        // (la cita pasa a "Atendiendo" y se guarda su hora en updated_at): el último llamado queda arriba a la
        // izquierda y resaltado unos segundos. Después, los que no tienen a nadie en consulta, por especialidad y nombre.
        $highlightSince = now()->subSeconds(self::HIGHLIGHT_SECONDS);
        $cards = $doctors->map(function ($doctor) use ($appointments, $highlightSince) {
            $list = $appointments[$doctor->id];
            $attending = $list->where('status', self::ATTENDING);
            $calledAt = $attending->max('updated_at');
            $specialties = $doctor->specialties->pluck('name')->sort()->values();

            return [
                'doctor' => $doctor,
                'specialty' => $specialties->isEmpty() ? 'Medicina general' : $specialties->join(' · '),
                'attending' => $attending->map(fn ($a) => self::screenName($a->patient))->values(),
                'waiting' => $list->whereIn('status', self::WAITING)->map(fn ($a) => ['id' => $a->id, 'name' => self::screenName($a->patient)])->values(),
                'calledAt' => $calledAt,
                'justCalled' => $calledAt !== null && $calledAt->greaterThanOrEqualTo($highlightSince),
            ];
        })->sort(function ($a, $b) {
            if ($a['calledAt'] && $b['calledAt']) {
                return $b['calledAt'] <=> $a['calledAt'] ?: strcmp($a['doctor']->name, $b['doctor']->name);
            }
            if ($a['calledAt'] || $b['calledAt']) {
                return $a['calledAt'] ? -1 : 1;
            }

            return strcmp($a['specialty'], $b['specialty']) ?: strcmp($a['doctor']->name, $b['doctor']->name);
        })->values();

        return [
            'cards' => $cards,
            'clock' => $now->format('h:i A'),
            'todayLabel' => ucfirst($now->locale('es')->isoFormat('dddd D [de] MMMM')),
        ];
    }
};
?>

<div wire:poll.5s.visible class="min-h-screen flex flex-col">
    <header class="flex flex-wrap items-end justify-between gap-4 mb-6 border-b-4 border-indigo-600 pb-3">
        <div class="flex items-center gap-4">
            <img src="{{ asset('images/logo-mark.png') }}" alt="Logo de la Fundación Queremos a Ocumare" class="h-14 w-14 md:h-20 md:w-20 shrink-0">
            <div>
                <h1 class="text-3xl md:text-5xl font-extrabold text-indigo-900">Cola de Pacientes</h1>
                <p class="text-lg md:text-2xl text-gray-600">{{ $todayLabel }}</p>
            </div>
        </div>
        <div class="flex items-center gap-4 md:gap-6">
            <a href="{{ route('dashboard') }}" wire:navigate
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-indigo-600 text-white text-xs font-semibold shadow-sm hover:bg-indigo-700 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-300">
                <span aria-hidden="true">←</span> Volver al inicio
            </a>
            <p class="text-4xl md:text-6xl font-bold text-gray-800 tabular-nums" aria-label="Hora actual">{{ $clock }}</p>
        </div>
    </header>

    <div class="flex-1">
        @if($cards->isNotEmpty())
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5 items-start">
                    @foreach($cards as $card)
                        <article wire:key="doc-{{ $card['doctor']->id }}"
                            class="bg-white rounded-xl shadow-lg overflow-hidden {{ $card['justCalled'] ? 'ring-8 ring-amber-400 motion-safe:animate-pulse' : 'border border-gray-200' }}">
                            <header class="px-5 py-3 bg-indigo-600 text-white">
                                <p class="text-sm md:text-base font-bold uppercase tracking-wide text-indigo-100">{{ $card['specialty'] }}</p>
                                <h3 class="text-2xl md:text-3xl font-bold">{{ $card['doctor']->name }}</h3>
                            </header>

                            <div class="px-5 py-4 bg-orange-50 border-b-2 border-orange-200">
                                <p class="text-base md:text-lg font-bold text-orange-700 uppercase">
                                    En consulta
                                    @if($card['justCalled'])
                                        <span class="ml-2 px-2 py-0.5 rounded bg-amber-400 text-amber-950 normal-case">¡Pase a consulta!</span>
                                    @endif
                                </p>
                                @forelse($card['attending'] as $name)
                                    <p class="text-4xl md:text-5xl font-extrabold text-gray-900 leading-tight">{{ $name }}</p>
                                @empty
                                    <p class="text-2xl md:text-3xl text-gray-400">—</p>
                                @endforelse
                            </div>

                            <div class="px-5 py-4">
                                <p class="text-base md:text-lg font-bold text-gray-600 uppercase mb-2">Siguientes</p>
                                @if($card['waiting']->isEmpty())
                                    <p class="text-2xl md:text-3xl text-gray-400">—</p>
                                @else
                                    <ol class="space-y-2">
                                        @foreach($card['waiting'] as $i => $patient)
                                            <li wire:key="w-{{ $patient['id'] }}"
                                                class="flex items-center gap-3 {{ $i === 0 ? 'text-3xl md:text-4xl font-bold text-indigo-900' : 'text-2xl md:text-3xl font-semibold text-gray-800' }}">
                                                <span class="shrink-0 w-10 h-10 md:w-12 md:h-12 rounded-full {{ $i === 0 ? 'bg-indigo-600 text-white' : 'bg-gray-200 text-gray-700' }} text-xl md:text-2xl font-bold flex items-center justify-center" aria-label="Turno {{ $i + 1 }}">{{ $i + 1 }}</span>
                                                <span class="truncate">{{ $patient['name'] }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                            </div>
                        </article>
                    @endforeach
            </div>
        @else
            <div class="flex items-center justify-center h-full py-24">
                <p class="text-3xl md:text-5xl font-semibold text-gray-400 text-center">No hay pacientes en espera</p>
            </div>
        @endif
    </div>

    <footer class="mt-6 flex justify-end items-center text-xs text-gray-400">
        <span class="inline-flex items-center gap-1.5">
            <span class="inline-block w-2 h-2 rounded-full bg-green-500 animate-pulse" aria-hidden="true"></span>
            En vivo
        </span>
    </footer>
</div>
