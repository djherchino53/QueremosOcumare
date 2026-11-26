<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplyBatch extends Model
{
    protected $fillable = ['supply_id', 'lot_number', 'expiration_date', 'quantity'];

    protected $casts = [
        'expiration_date' => 'date',
    ];

    public function supply()
    {
        return $this->belongsTo(Supply::class);
    }

    public function isExpired(): bool
    {
        return $this->expiration_date !== null
            && $this->expiration_date->lt(today(config('app.local_timezone'))->startOfDay());
    }

    /** Ej.: "Lote A123 · vence 31/12/2026" */
    public function label(): string
    {
        $parts = [$this->lot_number ? 'Lote ' . $this->lot_number : 'Sin lote'];
        $parts[] = $this->expiration_date ? 'vence ' . $this->expiration_date->format('d/m/Y') : 'sin vencimiento';

        return implode(' · ', $parts);
    }
}
