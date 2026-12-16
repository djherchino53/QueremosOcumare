<?php

namespace App\Actions;

use App\Models\CashMovement;
use App\Models\StaffMember;
use App\Models\StaffPayment;
use App\Models\StaffPaymentItem;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pagos al personal desde Caja: la nómina de un período y los adelantos.
 * Todo se calcula aquí (no se confía en los totales del formulario) y se guarda junto con su
 * egreso en Caja: o se registra todo, o nada.
 *
 * @throws \DomainException con un mensaje para mostrar si el pago no es válido (no se guarda nada)
 */
class RegisterStaffPayment
{
    /**
     * Pago del período: sueldo base + honorarios por consultas + bonos − deducciones − adelantos pendientes.
     *
     * @param  array{period_start: string, period_end: string, base_amount: mixed, bonuses?: array, deductions?: array,
     *               payment_method?: ?string, payment_reference?: ?string, date: string, notes?: ?string}  $data
     */
    public function payroll(StaffMember $staff, array $data, User $by): StaffPayment
    {
        $this->authorize($by);

        $this->ensureOnPayroll($staff);

        return DB::transaction(function () use ($staff, $data, $by) {
            $staff = StaffMember::whereKey($staff->id)->lockForUpdate()->firstOrFail();
            $start = $data['period_start'];
            $end = $data['period_end'];

            $overlap = $staff->payments()->where('type', StaffPayment::TYPE_PAYROLL)
                ->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)
                ->orderBy('period_start')->first();
            if ($overlap) {
                throw new \DomainException("Ya hay un pago de {$staff->name} que cubre del {$overlap->periodLabel()} ({$overlap->folio()}). Elija otro período.");
            }

            $base = $this->money($data['base_amount'] ?? 0);
            $commission = $staff->commissionFor($start, $end);
            $bonuses = $this->items($data['bonuses'] ?? []);
            $deductions = $this->items($data['deductions'] ?? []);
            $advances = $staff->pendingAdvances()->lockForUpdate()->get();

            $bonusTotal = round(array_sum(array_column($bonuses, 'amount')), 2);
            $deductionTotal = round(array_sum(array_column($deductions, 'amount')), 2);
            $advancesTotal = round((float) $advances->sum('net_amount'), 2);
            $gross = round($base + $commission['amount'] + $bonusTotal, 2);
            $net = round($gross - $deductionTotal - $advancesTotal, 2);

            if ($gross <= 0) {
                throw new \DomainException('El pago está en cero: indique el sueldo base, los honorarios o algún bono.');
            }
            if ($net < 0) {
                throw new \DomainException('Las deducciones y adelantos ($' . number_format($deductionTotal + $advancesTotal, 2)
                    . ') superan lo que se paga ($' . number_format($gross, 2) . ').');
            }
            [$method, $reference] = $net > 0 ? $this->payment($data) : [null, null];

            $payment = StaffPayment::create([
                'staff_member_id' => $staff->id,
                'type' => StaffPayment::TYPE_PAYROLL,
                'period_start' => $start,
                'period_end' => $end,
                'base_amount' => $base,
                'consultation_count' => $commission['count'],
                'consultation_total' => $commission['total'],
                'consultation_percentage' => $commission['amount'] > 0 ? $commission['percentage'] : null,
                'commission_amount' => $commission['amount'],
                'bonus_total' => $bonusTotal,
                'deduction_total' => $deductionTotal,
                'advances_total' => $advancesTotal,
                'net_amount' => $net,
                'payment_method' => $method,
                'payment_reference' => $reference,
                'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
                'date' => $data['date'],
                'user_id' => $by->id,
            ]);

            foreach ([StaffPaymentItem::KIND_BONUS => $bonuses, StaffPaymentItem::KIND_DEDUCTION => $deductions] as $kind => $items) {
                foreach ($items as $item) {
                    $payment->items()->create($item + ['kind' => $kind]);
                }
            }
            $advances->each->update(['settled_payment_id' => $payment->id]);

            // Si los adelantos cubren todo el pago, no sale dinero de Caja.
            if ($net > 0) {
                $this->cashOut($payment, $staff, StaffPayment::CASH_CATEGORY_PAYROLL,
                    "Pago de nómina {$payment->folio()} · {$staff->name} ({$staff->position}) · {$payment->periodLabel()}", $by);
            }

            return $payment;
        });
    }

    /** Adelanto: sale de Caja ahora y se descuenta solo en el siguiente pago de nómina. */
    public function advance(StaffMember $staff, array $data, User $by): StaffPayment
    {
        $this->authorize($by);
        $this->ensureOnPayroll($staff);

        return DB::transaction(function () use ($staff, $data, $by) {
            $amount = $this->money($data['amount'] ?? 0);
            if ($amount <= 0) {
                throw new \DomainException('El monto del adelanto debe ser mayor que cero.');
            }
            [$method, $reference] = $this->payment($data);

            $payment = StaffPayment::create([
                'staff_member_id' => $staff->id,
                'type' => StaffPayment::TYPE_ADVANCE,
                'net_amount' => $amount,
                'payment_method' => $method,
                'payment_reference' => $reference,
                'notes' => filled($data['notes'] ?? null) ? $data['notes'] : null,
                'date' => $data['date'],
                'user_id' => $by->id,
            ]);

            $this->cashOut($payment, $staff, StaffPayment::CASH_CATEGORY_ADVANCE,
                "Adelanto {$payment->folio()} · {$staff->name} ({$staff->position})", $by);

            return $payment;
        });
    }

    private function authorize(User $by): void
    {
        abort_unless(in_array($by->role, ['super_admin', 'admin'], true), 403);
    }

    private function ensureOnPayroll(StaffMember $staff): void
    {
        if ($staff->user?->role === 'super_admin') {
            throw new \DomainException('El super administrador no entra en la nómina.');
        }
    }

    private function money($value): float
    {
        return round(max(0, (float) $value), 2);
    }

    /** Bonos o deducciones con descripción y monto mayor que cero; los vacíos se ignoran. */
    private function items(array $items): array
    {
        return collect($items)
            ->map(fn ($i) => ['description' => trim((string) ($i['description'] ?? '')), 'amount' => $this->money($i['amount'] ?? 0)])
            ->filter(fn ($i) => $i['description'] !== '' && $i['amount'] > 0)
            ->values()->all();
    }

    /** @return array{0: string, 1: ?string} método y referencia validados */
    private function payment(array $data): array
    {
        $method = $data['payment_method'] ?? null;
        if (!in_array($method, SupplyOrder::PAYMENT_METHODS, true)) {
            throw new \DomainException('Indique el método de pago: Efectivo, Pago Móvil o Transferencia.');
        }
        $reference = trim((string) ($data['payment_reference'] ?? '')) ?: null;
        if (in_array($method, SupplyOrder::METHODS_WITH_REFERENCE, true) && $reference === null) {
            throw new \DomainException("Indique el número de referencia del {$method}.");
        }

        return [$method, in_array($method, SupplyOrder::METHODS_WITH_REFERENCE, true) ? $reference : null];
    }

    private function cashOut(StaffPayment $payment, StaffMember $staff, string $category, string $description, User $by): void
    {
        $movement = CashMovement::create([
            'amount' => $payment->net_amount,
            'type' => 'out',
            'category' => $category,
            'payment_method' => $payment->paymentLabel(),
            'description' => $description,
            'doctor_id' => $staff->isDoctor() ? $staff->user_id : null,
            'user_id' => $by->id,
            'date' => $payment->date,
        ]);
        $payment->update(['cash_movement_id' => $movement->id]);
    }
}
