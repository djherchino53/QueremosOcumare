<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrescriptionItem extends Model
{
    protected $fillable = [
        'medical_history_id', 'supply_id', 'name', 'indications', 'quantity', 'delivered_at', 'delivered_by',
    ];

    protected $casts = [
        'delivered_at' => 'datetime',
    ];

    public function medicalHistory()
    {
        return $this->belongsTo(MedicalHistory::class);
    }

    public function supply()
    {
        return $this->belongsTo(Supply::class);
    }

    public function deliveredBy()
    {
        return $this->belongsTo(User::class, 'delivered_by');
    }

    public function isInternal(): bool
    {
        return $this->supply_id !== null;
    }
}
