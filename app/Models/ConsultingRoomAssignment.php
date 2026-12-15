<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConsultingRoomAssignment extends Model
{
    protected $fillable = ['consulting_room_id', 'doctor_id', 'day', 'start_time', 'end_time'];

    public function room()
    {
        return $this->belongsTo(ConsultingRoom::class, 'consulting_room_id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    /** ¿El bloque sigue dentro del horario que el médico tiene en su perfil? */
    public function isWithinDoctorSchedule(): bool
    {
        $hours = $this->doctor?->doctorProfile?->hoursFor($this->day);

        return $hours !== null
            && $this->start_time >= $hours['start']
            && $this->end_time <= $hours['end'];
    }

    /**
     * Reglas de negocio de una asignación. Devuelve [campo => mensaje] con los
     * problemas encontrados, o [] si se puede guardar.
     *
     * $data: consulting_room_id, doctor_id, day, start_time, end_time (HH:MM).
     * $ignoreId: id de la asignación que se está editando, para no chocar consigo misma.
     */
    public static function conflicts(array $data, ?int $ignoreId = null): array
    {
        $dayLabel = DoctorProfile::DAYS[$data['day']] ?? null;
        if ($dayLabel === null) {
            return ['day' => 'Seleccione un día válido.'];
        }

        $start = $data['start_time'];
        $end = $data['end_time'];
        if ($end <= $start) {
            return ['end_time' => 'La hora de cierre debe ser posterior a la de inicio.'];
        }

        $room = ConsultingRoom::find($data['consulting_room_id']);
        if (!$room) {
            return ['consulting_room_id' => 'El consultorio ya no existe.'];
        }
        if (!$room->is_active) {
            return ['consulting_room_id' => "El consultorio {$room->name} está inactivo; actívelo antes de asignar médicos."];
        }
        if ($start < $room->opens_at || $end > $room->closes_at) {
            return ['start_time' => "El consultorio {$room->name} abre de {$room->opens_at} a {$room->closes_at}."];
        }

        $doctor = User::with('doctorProfile')->find($data['doctor_id']);
        if (!$doctor || $doctor->role !== 'doctor' || !$doctor->is_active) {
            return ['doctor_id' => 'Seleccione un médico activo.'];
        }
        $hours = $doctor->doctorProfile?->hoursFor($data['day']);
        if ($hours === null) {
            return ['doctor_id' => "{$doctor->name} no atiende el día {$dayLabel} según su perfil médico."];
        }
        if ($start < $hours['start'] || $end > $hours['end']) {
            return ['start_time' => "El horario de {$doctor->name} el {$dayLabel} es de {$hours['start']} a {$hours['end']}."];
        }

        // Otro médico en el mismo consultorio sí bloquea. Los bloques del propio
        // médico que se cruzan no bloquean: save() los libera (ver doctorClashes).
        $roomClash = static::roomClashes($data, $ignoreId)->first();
        if ($roomClash) {
            return ['start_time' => "El consultorio {$room->name} ya está ocupado por {$roomClash->doctor?->name} el {$dayLabel} de {$roomClash->start_time} a {$roomClash->end_time}. No se pueden asignar dos médicos en el mismo consultorio a la misma hora."];
        }

        return [];
    }

    /** Bloques de OTROS médicos en el mismo consultorio que se cruzan con el horario de $data. */
    public static function roomClashes(array $data, ?int $ignoreId = null)
    {
        if (empty($data['consulting_room_id']) || empty($data['start_time']) || empty($data['end_time'])
            || $data['end_time'] <= $data['start_time']) {
            return collect();
        }

        return static::overlapping($data, $ignoreId)
            ->with('doctor')
            ->where('consulting_room_id', $data['consulting_room_id'])
            ->when(!empty($data['doctor_id']), fn ($q) => $q->where('doctor_id', '!=', $data['doctor_id']))
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Tramos del horario del médico (según su perfil) que no tienen consultorio:
     * ['monday' => [['start' => '12:00', 'end' => '16:00']], ...]. Días sin hueco no aparecen.
     * $assignments: bloques del médico; solo cuentan los de consultorios activos.
     */
    public static function uncoveredSchedule(User $doctor, $assignments): array
    {
        $uncovered = [];
        foreach ($doctor->doctorProfile?->schedule() ?? [] as $day => $hours) {
            $gaps = [[$hours['start'], $hours['end']]];

            $covered = collect($assignments)
                ->filter(fn ($a) => $a->day === $day && $a->room?->is_active)
                ->sortBy('start_time');

            foreach ($covered as $a) {
                $next = [];
                foreach ($gaps as [$gs, $ge]) {
                    if ($a->end_time <= $gs || $a->start_time >= $ge) {
                        $next[] = [$gs, $ge];
                        continue;
                    }
                    if ($a->start_time > $gs) {
                        $next[] = [$gs, $a->start_time];
                    }
                    if ($a->end_time < $ge) {
                        $next[] = [$a->end_time, $ge];
                    }
                }
                $gaps = $next;
            }

            if ($gaps) {
                $uncovered[$day] = array_map(fn ($g) => ['start' => $g[0], 'end' => $g[1]], $gaps);
            }
        }

        return $uncovered;
    }

    /** Bloques del mismo día que se cruzan con el rango de $data. */
    private static function overlapping(array $data, ?int $ignoreId)
    {
        return static::query()
            ->where('day', $data['day'])
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId));
    }

    /** Bloques del mismo médico (en cualquier consultorio) que se cruzan con el nuevo horario. */
    public static function doctorClashes(array $data, ?int $ignoreId = null)
    {
        if (empty($data['doctor_id']) || empty($data['start_time']) || empty($data['end_time'])
            || $data['end_time'] <= $data['start_time']) {
            return collect();
        }

        return static::overlapping($data, $ignoreId)
            ->with('room')
            ->where('doctor_id', $data['doctor_id'])
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Guarda la asignación (crea, o actualiza $ignoreId) y libera al médico de sus
     * otros bloques en ese horario: el tramo que se cruza se quita y lo que queda
     * antes o después se conserva en el consultorio anterior.
     *
     * Bloquea la fila del consultorio y vuelve a revisar las reglas dentro de la
     * transacción, para que dos personas guardando a la vez no metan a dos médicos
     * en el mismo consultorio y horario. Si hay choque lanza ValidationException.
     */
    public static function saveMoving(array $data, ?int $ignoreId = null): self
    {
        return DB::transaction(function () use ($data, $ignoreId) {
            ConsultingRoom::whereKey($data['consulting_room_id'])->lockForUpdate()->first();

            $conflicts = static::conflicts($data, $ignoreId);
            if ($conflicts) {
                throw ValidationException::withMessages($conflicts);
            }

            foreach (static::doctorClashes($data, $ignoreId) as $old) {
                $before = $old->start_time < $data['start_time'] ? [$old->start_time, $data['start_time']] : null;
                $after = $old->end_time > $data['end_time'] ? [$data['end_time'], $old->end_time] : null;

                if (!$before && !$after) {
                    $old->delete();
                    continue;
                }

                [$keepStart, $keepEnd] = $before ?? $after;
                $old->update(['start_time' => $keepStart, 'end_time' => $keepEnd]);

                if ($before && $after) {
                    $old->replicate()->fill(['start_time' => $after[0], 'end_time' => $after[1]])->save();
                }
            }

            if ($ignoreId) {
                $assignment = static::findOrFail($ignoreId);
                $assignment->update($data);
            } else {
                $assignment = static::create($data);
            }

            return static::mergeContiguous($assignment);
        });
    }

    /**
     * Une en un solo bloque los bloques del mismo médico, consultorio y día que
     * se tocan o se cruzan con $assignment (08:00–12:00 + 12:00–16:00 = 08:00–16:00).
     * Repite hasta que no quede ninguno pegado, por si al crecer alcanza otro.
     */
    public static function mergeContiguous(self $assignment): self
    {
        do {
            $neighbours = static::query()
                ->where('id', '!=', $assignment->id)
                ->where('consulting_room_id', $assignment->consulting_room_id)
                ->where('doctor_id', $assignment->doctor_id)
                ->where('day', $assignment->day)
                ->where('start_time', '<=', $assignment->end_time)
                ->where('end_time', '>=', $assignment->start_time)
                ->get();

            if ($neighbours->isEmpty()) {
                break;
            }

            $assignment->update([
                'start_time' => $neighbours->pluck('start_time')->push($assignment->start_time)->min(),
                'end_time' => $neighbours->pluck('end_time')->push($assignment->end_time)->max(),
            ]);
            static::whereKey($neighbours->pluck('id'))->delete();
        } while (true);

        return $assignment;
    }
}
