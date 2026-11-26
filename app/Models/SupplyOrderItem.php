<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplyOrderItem extends Model
{
    protected $fillable = ['supply_order_id', 'supply_id', 'supply_batch_id', 'lot_number', 'expiration_date', 'quantity'];

    protected $casts = [
        'expiration_date' => 'date',
    ];

    public function order()
    {
        return $this->belongsTo(SupplyOrder::class, 'supply_order_id');
    }

    public function supply()
    {
        return $this->belongsTo(Supply::class);
    }

    public function batch()
    {
        return $this->belongsTo(SupplyBatch::class, 'supply_batch_id');
    }
}
