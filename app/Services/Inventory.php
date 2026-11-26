<?php

namespace App\Services;

use App\Models\Supply;
use App\Models\SupplyBatch;
use DomainException;

/**
 * Movimientos de stock por lote. Debe llamarse dentro de una transacción.
 * Las salidas descuentan primero el lote que vence antes (FEFO).
 */
class Inventory
{
    /**
     * Ingresa stock al lote indicado (lo crea si no existe ese lote con ese vencimiento).
     */
    public function receive(Supply $supply, int $quantity, ?string $lotNumber, ?string $expirationDate): SupplyBatch
    {
        $lotNumber = trim((string) $lotNumber) ?: null;
        $expirationDate = $expirationDate ?: null;

        $batch = $supply->batches()
            ->where(fn ($q) => $lotNumber ? $q->where('lot_number', $lotNumber) : $q->whereNull('lot_number'))
            ->where(fn ($q) => $expirationDate ? $q->whereDate('expiration_date', $expirationDate) : $q->whereNull('expiration_date'))
            ->lockForUpdate()
            ->first();

        if ($batch) {
            $batch->increment('quantity', $quantity);
        } else {
            $batch = $supply->batches()->create([
                'lot_number' => $lotNumber,
                'expiration_date' => $expirationDate,
                'quantity' => $quantity,
            ]);
        }

        $supply->refreshTotals();

        return $batch;
    }

    /**
     * Descuenta stock. Sin $batchId reparte entre lotes del que vence antes al que vence después.
     * Los lotes vencidos solo se pueden sacar con $allowExpired (p. ej. desincorporación por vencimiento).
     *
     * @return array<int, array{batch: SupplyBatch, quantity: int}> cuánto salió de cada lote
     *
     * @throws DomainException si no hay existencia suficiente
     */
    public function consume(Supply $supply, int $quantity, ?int $batchId = null, bool $allowExpired = false): array
    {
        $query = $batchId
            ? $supply->stockedBatches()->whereKey($batchId)
            : ($allowExpired ? $supply->stockedBatches() : $supply->usableBatches());

        $batches = $query->lockForUpdate()->get();

        if ($batchId && $batches->isEmpty()) {
            throw new DomainException("El lote seleccionado de {$supply->name} no tiene existencia.");
        }
        if ($batchId && ! $allowExpired && $batches->first()->isExpired()) {
            throw new DomainException("El lote seleccionado de {$supply->name} está vencido.");
        }

        $available = (int) $batches->sum('quantity');
        if ($available < $quantity) {
            throw new DomainException("Stock insuficiente de {$supply->name}: se piden {$quantity}, hay {$available}"
                . ($allowExpired ? '' : ' disponibles (no vencidos)') . '.');
        }

        $taken = [];
        $remaining = $quantity;
        foreach ($batches as $batch) {
            if ($remaining === 0) {
                break;
            }
            $take = min($remaining, $batch->quantity);
            $batch->decrement('quantity', $take);
            $taken[] = ['batch' => $batch, 'quantity' => $take];
            $remaining -= $take;
        }

        $supply->refreshTotals();

        return $taken;
    }

    /** Existencia que se puede entregar a pacientes (lotes no vencidos). */
    public function usableQuantity(Supply $supply): int
    {
        return (int) $supply->usableBatches()->sum('quantity');
    }
}
