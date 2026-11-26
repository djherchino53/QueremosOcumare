<?php

namespace App\Actions;

use App\Models\MedicalHistory;
use App\Models\Supply;
use App\Models\SupplyMovement;
use App\Models\User;
use App\Services\Inventory;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Entrega al paciente los medicamentos pendientes del récipe interno y los descuenta del inventario,
 * del lote que vence antes y nunca de lotes vencidos.
 * Devuelve un mensaje de error, o null si la entrega se registró.
 */
class DeliverPrescription
{
    public function __construct(private Inventory $inventory = new Inventory)
    {
    }

    public function __invoke(int $historyId, User $by): ?string
    {
        abort_unless(in_array($by->role, ['super_admin', 'admin', 'pharmacist']), 403);

        try {
            return DB::transaction(function () use ($historyId, $by) {
                $history = MedicalHistory::with('doctor')->findOrFail($historyId);
                $items = $history->internalItems()->whereNull('delivered_at')->lockForUpdate()->get();

                if ($items->isEmpty()) {
                    return 'Este récipe ya fue entregado.';
                }

                $folio = str_pad($history->id, 6, '0', STR_PAD_LEFT);
                foreach ($items as $item) {
                    $supply = Supply::whereKey($item->supply_id)->lockForUpdate()->firstOrFail();

                    // Si falta stock de cualquier medicamento se revierte todo el récipe.
                    $allocations = $this->inventory->consume($supply, $item->quantity);

                    foreach ($allocations as ['batch' => $batch, 'quantity' => $qty]) {
                        SupplyMovement::create([
                            'supply_id' => $item->supply_id,
                            'supply_batch_id' => $batch->id,
                            'patient_id' => $history->patient_id,
                            'type' => 'out',
                            'quantity' => $qty,
                            'reason' => 'Entrega por récipe',
                            'description' => "Récipe N° {$folio} - Dr(a). {$history->doctor->name}",
                            'user_id' => $by->id,
                            'date' => now(),
                        ]);
                    }

                    $item->update(['delivered_at' => now(), 'delivered_by' => $by->id]);
                }

                return null;
            });
        } catch (DomainException $e) {
            return $e->getMessage();
        }
    }
}
