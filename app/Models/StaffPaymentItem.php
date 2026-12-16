<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffPaymentItem extends Model
{
    public const KIND_BONUS = 'bonus';
    public const KIND_DEDUCTION = 'deduction';

    protected $fillable = ['staff_payment_id', 'kind', 'description', 'amount'];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function payment()
    {
        return $this->belongsTo(StaffPayment::class, 'staff_payment_id');
    }
}
