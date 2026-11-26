<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplyMovement extends Model
{
    protected $fillable = [
        'supply_id', 'patient_id', 'type', 'quantity', 'reason', 'description', 'user_id', 'date',
        'supply_order_id', 'supply_batch_id',
    ];

    protected $casts = ['date' => 'date'];

    public function supply()
    {
        return $this->belongsTo(Supply::class);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(SupplyOrder::class, 'supply_order_id');
    }

    public function batch()
    {
        return $this->belongsTo(SupplyBatch::class, 'supply_batch_id');
    }
}
