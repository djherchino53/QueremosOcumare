<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplyOrder extends Model
{
    public const TYPE_IN = 'in';
    public const TYPE_OUT = 'out';

    /** Motivos por tipo de orden. */
    public const REASONS = [
        self::TYPE_IN => [
            'compra' => 'Compra',
            'donacion' => 'Donación',
            'devolucion' => 'Devolución',
            'ajuste' => 'Ajuste de inventario',
        ],
        self::TYPE_OUT => [
            'vencido' => 'Vencimiento',
            'danado' => 'Daño o deterioro',
            'traslado' => 'Traslado',
            'ajuste' => 'Ajuste de inventario',
        ],
    ];

    /** Cómo se llama la contraparte según el motivo (proveedor, donante...). */
    public const COUNTERPART_LABELS = [
        'compra' => 'Proveedor',
        'donacion' => 'Donante',
        'devolucion' => 'Devuelto por',
        'traslado' => 'Destino',
    ];

    /** Métodos de pago de una compra (los mismos de Caja). */
    public const PAYMENT_METHODS = ['Efectivo', 'Pago Móvil', 'Transferencia'];

    /** Con estos métodos hay que anotar el número de la operación. */
    public const METHODS_WITH_REFERENCE = ['Pago Móvil', 'Transferencia'];

    /** Categoría del egreso que se registra en Caja al guardar una compra. */
    public const CASH_CATEGORY = 'supply_purchase';

    protected $fillable = ['type', 'number', 'reason', 'counterpart', 'reference', 'total_amount', 'payment_method', 'payment_reference', 'cash_movement_id', 'notes', 'date', 'user_id'];

    protected $casts = [
        'date' => 'date',
        'total_amount' => 'decimal:2',
    ];

    public function items()
    {
        return $this->hasMany(SupplyOrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function cashMovement()
    {
        return $this->belongsTo(CashMovement::class);
    }

    /** Entrada por compra: la única orden que lleva monto y pago. */
    public function isPurchase(): bool
    {
        return $this->isEntry() && $this->reason === 'compra';
    }

    /** "Pago Móvil (Ref: 1234)", igual que en Caja. */
    public function paymentLabel(): ?string
    {
        if (!$this->payment_method) {
            return null;
        }

        return $this->payment_method . ($this->payment_reference ? " (Ref: {$this->payment_reference})" : '');
    }

    public function isEntry(): bool
    {
        return $this->type === self::TYPE_IN;
    }

    /** OE-000001 para entradas, OS-000001 para salidas. */
    public function folio(): string
    {
        return ($this->isEntry() ? 'OE-' : 'OS-') . str_pad($this->number, 6, '0', STR_PAD_LEFT);
    }

    public function typeLabel(): string
    {
        return $this->isEntry() ? 'Orden de Entrada' : 'Orden de Salida';
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->type][$this->reason] ?? $this->reason;
    }

    public function counterpartLabel(): ?string
    {
        return self::COUNTERPART_LABELS[$this->reason] ?? null;
    }
}
