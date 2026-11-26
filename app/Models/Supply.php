<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supply extends Model
{
    /**
     * quantity y expiration_date son totales calculados desde los lotes (ver refreshTotals);
     * no se editan a mano: el stock cambia solo con órdenes de entrada/salida y entregas.
     */
    protected $fillable = ['name', 'description', 'quantity', 'expiration_date'];

    protected $casts = [
        'expiration_date' => 'date',
    ];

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
