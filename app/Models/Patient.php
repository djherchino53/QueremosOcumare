<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    protected $fillable = ['name', 'first_names', 'last_names', 'dni', 'birth_date', 'phone', 'address', 'email'];

    protected $casts = [
        'birth_date' => 'date',
    ];

    protected static function booted(): void
    {
        // El nombre completo se arma con nombres y apellidos cuando están cargados.
        static::saving(function (Patient $patient) {
            $full = trim(preg_replace('/\s+/', ' ', "{$patient->first_names} {$patient->last_names}"));
            if ($full !== '') {
                $patient->name = $full;
            }
        });
    }

    /**
     * Paciente con esa cédula, comparando solo los dígitos: "V-12.345.678",
     * "12345678" y "v12345678" son la misma persona.
     */
    public static function findByDni(?string $dni): ?self
    {
        $digits = preg_replace('/\D/', '', (string) $dni);
        if ($digits === '') {
            return null;
        }

        return static::whereRaw(
            "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(UPPER(dni), '.', ''), '-', ''), ' ', ''), ',', ''), 'V', ''), 'E', '') = ?",
            [$digits]
        )->first();
    }

    /**
     * Paciente ya registrado con esa cédula (escrita en cualquier formato), sin contar
     * al que se está editando. Sirve para no registrar dos veces a la misma persona.
     */
    public static function duplicateOf(?string $dni, $ignoreId = null): ?self
    {
        $dni = \App\Support\CedulaParser::normalizeDni($dni);
        if ($dni === null) {
            return null;
        }
        $existing = static::findByDni($dni);

        return $existing && $existing->id != $ignoreId ? $existing : null;
    }

    public function age(): ?int
    {
        return $this->birth_date?->age;
    }

    /**
     * Busca por nombre o cédula. La cédula se compara también sin puntos, guiones
     * ni el prefijo V/E, para que "12345678" encuentre "V-12.345.678".
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $digits = preg_replace('/\D/', '', $term);

        return $query->where(function ($q) use ($term, $digits) {
            $q->whereLike('name', '%' . $term . '%')
                ->orWhereLike('dni', '%' . $term . '%');
            if ($digits !== '') {
                $q->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(UPPER(dni), '.', ''), '-', ''), 'V', ''), 'E', '') LIKE ?", ['%' . $digits . '%']);
            }
        });
    }

    public function medicalHistories()
    {
        return $this->hasMany(MedicalHistory::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class);
    }
}
