<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    protected $fillable = ['name', 'dni', 'phone', 'address', 'email'];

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
