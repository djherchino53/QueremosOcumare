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

    protected $fillable = ['type', 'number', 'reason', 'counterpart', 'reference', 'notes', 'date', 'user_id'];

    protected $casts = [
        'date' => 'date',
    ];

    public function items()
    {
        return $this->hasMany(SupplyOrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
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
