<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultingRoom extends Model
{
    protected $fillable = ['name', 'location', 'notes', 'opens_at', 'closes_at', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function assignments()
    {
        return $this->hasMany(ConsultingRoomAssignment::class)->orderBy('start_time');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Asignaciones de un día, ordenadas por hora. Usa la relación cargada si existe. */
    public function assignmentsFor(string $day)
    {
        return $this->assignments
            ->where('day', $day)
            ->sortBy('start_time')
            ->values();
    }

    /**
     * Huecos libres de un día dentro del horario del consultorio:
     * [['start' => '07:00', 'end' => '08:00'], ...].
     */
    public function freeSlots(string $day): array
    {
        $slots = [];
        $cursor = $this->opens_at;

        foreach ($this->assignmentsFor($day) as $a) {
            if ($a->start_time > $cursor) {
                $slots[] = ['start' => $cursor, 'end' => min($a->start_time, $this->closes_at)];
            }
            $cursor = max($cursor, $a->end_time);
            if ($cursor >= $this->closes_at) {
                break;
            }
        }

        if ($cursor < $this->closes_at) {
            $slots[] = ['start' => $cursor, 'end' => $this->closes_at];
        }

        return array_values(array_filter($slots, fn ($s) => $s['start'] < $s['end']));
    }

    /** Asignaciones que quedarían fuera si el consultorio abriera de $opens a $closes. */
    public function assignmentsOutside(string $opens, string $closes)
    {
        return $this->assignments
            ->filter(fn ($a) => $a->start_time < $opens || $a->end_time > $closes)
            ->values();
    }
}
