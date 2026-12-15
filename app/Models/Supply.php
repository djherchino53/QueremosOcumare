<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supply extends Model
{
    public const TYPE_MEDICATION = 'medication';

    public const TYPES = [
        self::TYPE_MEDICATION => 'Medicamento',
        'medical_supply' => 'Insumo médico',
        'surgical_material' => 'Material quirúrgico',
        'consumable' => 'Consumible',
    ];

    /** Unidades de la concentración de un medicamento. */
    public const STRENGTH_UNITS = ['mg', 'ml', 'g', 'mcg', 'mg/ml', 'UI', '%'];

    /**
     * quantity y expiration_date son totales calculados desde los lotes (ver refreshTotals);
     * no se editan a mano: el stock cambia solo con órdenes de entrada/salida y entregas.
     */
    protected $fillable = [
        'name', 'type', 'active_ingredient', 'strength', 'strength_unit',
        'description', 'quantity', 'min_stock', 'expiration_date',
    ];

    protected $casts = [
        'expiration_date' => 'date',
        'strength' => 'decimal:2',
        'min_stock' => 'integer',
    ];

    public function isMedication(): bool
    {
        return $this->type === self::TYPE_MEDICATION;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? 'Sin clasificar';
    }

    /** "500 mg", "2,5 ml"; vacío si no tiene concentración. */
    public function strengthLabel(): string
    {
        if ($this->strength === null || !$this->strength_unit) {
            return '';
        }
        $amount = rtrim(rtrim(number_format((float) $this->strength, 2, ',', '.'), '0'), ',');

        return "$amount {$this->strength_unit}";
    }

    /** ¿Hay que reponer? La existencia útil llegó al stock mínimo. */
    public function needsRestock(?int $usableQuantity = null): bool
    {
        return ($usableQuantity ?? $this->quantity) <= $this->min_stock;
    }

    public function movements()
    {
        return $this->hasMany(SupplyMovement::class);
    }

    public function batches()
    {
        return $this->hasMany(SupplyBatch::class);
    }

    /** Lotes con existencia, del que vence antes al que vence después (sin vencimiento al final). */
    public function stockedBatches()
    {
        return $this->batches()
            ->where('quantity', '>', 0)
            ->orderByRaw('expiration_date is null')
            ->orderBy('expiration_date')
            ->orderBy('id');
    }

    /** Lotes que todavía se pueden entregar (con existencia y no vencidos). */
    public function usableBatches()
    {
        return $this->stockedBatches()->where(fn ($q) => $q
            ->whereNull('expiration_date')
            ->orWhereDate('expiration_date', '>=', today(config('app.local_timezone'))->toDateString()));
    }

    /** Agrega usable_quantity: existencia en lotes no vencidos. */
    public function scopeWithUsableQuantity($query)
    {
        return $query->withSum(['batches as usable_quantity' => fn ($q) => $q
            ->where('quantity', '>', 0)
            ->where(fn ($q) => $q
                ->whereNull('expiration_date')
                ->orWhereDate('expiration_date', '>=', today(config('app.local_timezone'))->toDateString())),
        ], 'quantity');
    }

    /**
     * Recalcula la existencia total y el vencimiento más próximo a partir de los lotes.
     */
    public function refreshTotals(): void
    {
        $this->quantity = (int) $this->batches()->sum('quantity');
        $this->expiration_date = $this->batches()->where('quantity', '>', 0)->min('expiration_date');
        $this->save();
    }
}
