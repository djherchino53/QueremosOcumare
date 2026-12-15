<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorProfile extends Model
{
    /** Días que se pueden configurar en el horario, en orden de la semana. */
    public const DAYS = [
        'monday' => 'Lunes',
        'tuesday' => 'Martes',
        'wednesday' => 'Miércoles',
        'thursday' => 'Jueves',
        'friday' => 'Viernes',
        'saturday' => 'Sábado',
    ];

    public const DEFAULT_START = '08:00';
    public const DEFAULT_END = '16:00';

    protected $fillable = ['user_id', 'bio', 'professional_id', 'secondary_phone', 'working_days', 'working_hours'];

    protected $casts = [
        'working_days' => 'array',
        'working_hours' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Horario por día de los días de atención: ['monday' => ['start' => '08:00', 'end' => '12:00'], ...].
     *
     * Acepta el formato anterior, en el que working_hours era un único
     * rango {'start','end'} compartido por todos los días.
     */
    public function schedule(): array
    {
        $days = is_array($this->working_days) ? $this->working_days : [];
        $hours = is_array($this->working_hours) ? $this->working_hours : [];
        $legacy = array_key_exists('start', $hours) || array_key_exists('end', $hours);

        $schedule = [];
        foreach (array_keys(self::DAYS) as $day) {
            if (!in_array($day, $days, true)) {
                continue;
            }
            $range = $legacy ? $hours : ($hours[$day] ?? []);
            $schedule[$day] = [
                'start' => $range['start'] ?? self::DEFAULT_START,
                'end' => $range['end'] ?? self::DEFAULT_END,
            ];
        }

        return $schedule;
    }

    /** Rango de atención de un día, o null si el médico no atiende ese día. */
    public function hoursFor(string $day): ?array
    {
        return $this->schedule()[$day] ?? null;
    }

    /**
     * Guarda el horario a partir de ['monday' => ['active' => bool, 'start' => 'HH:MM', 'end' => 'HH:MM'], ...].
     * Los días inactivos no se guardan; los días desconocidos se ignoran.
     */
    public static function scheduleAttributes(array $form): array
    {
        $days = [];
        $hours = [];
        foreach (array_keys(self::DAYS) as $day) {
            if (empty($form[$day]['active'])) {
                continue;
            }
            $days[] = $day;
            $hours[$day] = [
                'start' => $form[$day]['start'],
                'end' => $form[$day]['end'],
            ];
        }

        return ['working_days' => $days, 'working_hours' => $hours];
    }
}
