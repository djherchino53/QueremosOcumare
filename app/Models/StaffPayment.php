<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StaffPayment extends Model
{
    public const TYPE_PAYROLL = 'payroll';
    public const TYPE_ADVANCE = 'advance';

    /** Categorías del egreso en Caja. */
    public const CASH_CATEGORY_PAYROLL = 'staff_payment';
    public const CASH_CATEGORY_ADVANCE = 'staff_advance';

    protected $fillable = [
        'staff_member_id', 'type', 'period_start', 'period_end', 'base_amount',
        'consultation_count', 'consultation_total', 'consultation_percentage', 'commission_amount',
        'bonus_total', 'deduction_total', 'advances_total', 'net_amount',
        'payment_method', 'payment_reference', 'notes', 'date',
        'settled_payment_id', 'cash_movement_id', 'user_id',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'date' => 'date',
        'base_amount' => 'decimal:2',
        'consultation_total' => 'decimal:2',
        'consultation_percentage' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'bonus_total' => 'decimal:2',
        'deduction_total' => 'decimal:2',
        'advances_total' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'consultation_count' => 'integer',
    ];

    public function staffMember()
    {
        return $this->belongsTo(StaffMember::class);
    }

    public function items()
    {
        return $this->hasMany(StaffPaymentItem::class);
    }

    public function bonuses()
    {
        return $this->items()->where('kind', StaffPaymentItem::KIND_BONUS);
    }

    public function deductions()
    {
        return $this->items()->where('kind', StaffPaymentItem::KIND_DEDUCTION);
    }

    /** Adelantos descontados en este pago de nómina. */
    public function advancesDeducted()
    {
        return $this->hasMany(StaffPayment::class, 'settled_payment_id');
    }

    /** Pago de nómina en el que se descontó este adelanto. */
    public function settledIn()
    {
        return $this->belongsTo(StaffPayment::class, 'settled_payment_id');
    }

    public function cashMovement()
    {
        return $this->belongsTo(CashMovement::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isAdvance(): bool
    {
        return $this->type === self::TYPE_ADVANCE;
    }

    /** PN-000001 para nómina, AD-000001 para adelantos. */
    public function folio(): string
    {
        return ($this->isAdvance() ? 'AD-' : 'PN-') . str_pad($this->id, 6, '0', STR_PAD_LEFT);
    }

    public function typeLabel(): string
    {
        return $this->isAdvance() ? 'Adelanto' : 'Pago de nómina';
    }

    public function periodLabel(): ?string
    {
        return $this->period_start
            ? $this->period_start->format('d/m/Y') . ' al ' . $this->period_end->format('d/m/Y')
            : null;
    }

    /** "Pago Móvil (Ref: 1234)", igual que en Caja. */
    public function paymentLabel(): ?string
    {
        return $this->payment_method
            ? $this->payment_method . ($this->payment_reference ? " (Ref: {$this->payment_reference})" : '')
            : null;
    }
}
