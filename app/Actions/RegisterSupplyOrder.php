<?php

namespace App\Actions;

use App\Models\CashMovement;
use App\Models\Supply;
use App\Models\SupplyMovement;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\Inventory;
use Illuminate\Support\Facades\DB;

/**
 * Registra una orden de entrada o salida y actualiza el inventario por lote, todo o nada.
 * Si es una entrada por compra, también registra el egreso en Caja por el monto total.
 *
 * @throws \DomainException si una salida no tiene existencia suficiente (no se guarda nada)
 */
class RegisterSupplyOrder
{
    public function __construct(private Inventory $inventory = new Inventory)
    {
    }

    /**
     * @param  array{type: string, reason: string, counterpart?: ?string, reference?: ?string, notes?: ?string, date: string, total_amount?: mixed, payment_method?: ?string, payment_reference?: ?string}  $data
     * @param  array<int, array{supply_id: int, quantity: int, lot_number?: ?string, expiration_date?: ?string, supply_batch_id?: ?int}>  $lines
     */
    public function __invoke(array $data, array $lines, User $by): SupplyOrder
    {
        abort_unless(in_array($by->role, ['super_admin', 'admin']), 403); // Inventario: solo administración

        return DB::transaction(function () use ($data, $lines, $by) {
            // Consecutivo por tipo; el índice único (type, number) evita duplicados si dos órdenes se guardan a la vez.
            // (PostgreSQL no permite FOR UPDATE con agregados, por eso se bloquea la última fila en vez de usar max()).
            $last = SupplyOrder::where('type', $data['type'])->orderByDesc('number')->lockForUpdate()->value('number');

            $order = SupplyOrder::create([
                'type' => $data['type'],
                'number' => ($last ?? 0) + 1,
                'reason' => $data['reason'],
                'counterpart' => $data['counterpart'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                // Valor de referencia de la orden; en una compra lo fija registerPayment().
                'total_amount' => filled($data['total_amount'] ?? null) ? round((float) $data['total_amount'], 2) : null,
                'date' => $data['date'],
                'user_id' => $by->id,
            ]);

            if ($order->isPurchase()) {
                $this->registerPayment($order, $data, $by);
            }

            $reason = $order->reasonLabel();
            $description = $order->folio()
                . ($order->counterpart ? ' · ' . $order->counterpartLabel() . ': ' . $order->counterpart : '')
                . ($order->reference ? ' · Ref. ' . $order->reference : '');

            foreach ($lines as $line) {
                $supply = Supply::whereKey($line['supply_id'])->lockForUpdate()->firstOrFail();
                $quantity = (int) $line['quantity'];

                if ($order->isEntry()) {
                    $batch = $this->inventory->receive($supply, $quantity, $line['lot_number'] ?? null, $line['expiration_date'] ?? null);
                    $allocations = [['batch' => $batch, 'quantity' => $quantity]];
                } else {
                    // Un traslado no debe enviar medicamento vencido; las bajas por vencimiento, daño o ajuste sí pueden.
                    $allocations = $this->inventory->consume(
                        $supply,
                        $quantity,
                        ($line['supply_batch_id'] ?? null) ?: null,
                        allowExpired: $order->reason !== 'traslado',
                    );
                }

                // Una línea por lote afectado, para que la orden impresa muestre de qué lote salió.
                foreach ($allocations as ['batch' => $batch, 'quantity' => $qty]) {
                    $order->items()->create([
                        'supply_id' => $supply->id,
                        'supply_batch_id' => $batch->id,
                        'lot_number' => $batch->lot_number,
                        'expiration_date' => $batch->expiration_date,
                        'quantity' => $qty,
                    ]);

                    SupplyMovement::create([
                        'supply_id' => $supply->id,
                        'supply_order_id' => $order->id,
                        'supply_batch_id' => $batch->id,
                        'type' => $order->type,
                        'quantity' => $qty,
                        'reason' => $reason,
                        'description' => $description,
                        'user_id' => $by->id,
                        'date' => $order->date,
                    ]);
                }
            }

            return $order;
        });
    }

    /** Monto y pago de la compra, y su egreso en Caja. */
    private function registerPayment(SupplyOrder $order, array $data, User $by): void
    {
        $amount = round((float) ($data['total_amount'] ?? 0), 2);
        $method = $data['payment_method'] ?? null;
        if ($amount <= 0 || !in_array($method, SupplyOrder::PAYMENT_METHODS, true)) {
            throw new \DomainException('Indique el monto total y el método de pago de la compra.');
        }
        $reference = in_array($method, SupplyOrder::METHODS_WITH_REFERENCE, true)
            ? (trim((string) ($data['payment_reference'] ?? '')) ?: null)
            : null;
        if (in_array($method, SupplyOrder::METHODS_WITH_REFERENCE, true) && $reference === null) {
            throw new \DomainException("Indique el número de referencia del {$method}.");
        }

        $order->fill(['total_amount' => $amount, 'payment_method' => $method, 'payment_reference' => $reference]);

        $movement = CashMovement::create([
            'amount' => $amount,
            'type' => 'out',
            'category' => SupplyOrder::CASH_CATEGORY,
            'payment_method' => $order->paymentLabel(),
            'description' => 'Compra de insumos ' . $order->folio()
                . ($order->counterpart ? ' · Proveedor: ' . $order->counterpart : '')
                . ($order->reference ? ' · Factura ' . $order->reference : ''),
            'user_id' => $by->id,
            'date' => $order->date,
        ]);

        $order->cash_movement_id = $movement->id;
        $order->save();
    }
}
