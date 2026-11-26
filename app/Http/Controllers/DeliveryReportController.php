<?php

namespace App\Http\Controllers;

use App\Models\PrescriptionItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Reporte imprimible de medicamentos entregados por récipe en un período.
 * El farmacéutico solo ve sus propias entregas; los administradores pueden ver todas o filtrar por farmacéutico.
 */
class DeliveryReportController extends Controller
{
    public const PERIODS = [
        'hoy' => 'Hoy',
        'semana' => 'Esta semana',
        'mes' => 'Este mes',
        'rango' => 'Rango de fechas',
    ];

    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'periodo' => 'nullable|in:' . implode(',', array_keys(self::PERIODS)),
            'desde' => 'nullable|required_if:periodo,rango|date',
            'hasta' => 'nullable|required_if:periodo,rango|date|after_or_equal:desde',
            'farmaceutico' => 'nullable|integer|exists:users,id',
        ]);

        $user = $request->user();
        $isAdmin = in_array($user->role, ['super_admin', 'admin']);

        // Un farmacéutico siempre ve solo lo que entregó él.
        $deliveredBy = $isAdmin ? ($validated['farmaceutico'] ?? null) : $user->id;

        [$from, $to] = $this->range($validated['periodo'] ?? 'hoy', $validated['desde'] ?? null, $validated['hasta'] ?? null);

        // delivered_at se guarda en UTC; el período se define en la hora local de la clínica.
        $items = PrescriptionItem::with(['medicalHistory.patient', 'medicalHistory.doctor', 'deliveredBy'])
            ->whereNotNull('delivered_at')
            ->whereBetween('delivered_at', [$from->utc(), $to->utc()])
            ->when($deliveredBy, fn ($q) => $q->where('delivered_by', $deliveredBy))
            ->orderBy('delivered_at')
            ->get();

        $summary = $items->groupBy('supply_id')->map(fn ($group) => [
            'name' => $group->first()->name,
            'quantity' => $group->sum('quantity'),
            'patients' => $group->pluck('medicalHistory.patient_id')->unique()->count(),
        ])->sortBy('name')->values();

        return view('print.delivery-report', [
            'items' => $items,
            'summary' => $summary,
            'from' => $from,
            'to' => $to,
            'periodLabel' => self::PERIODS[$validated['periodo'] ?? 'hoy'],
            'pharmacist' => $deliveredBy ? User::find($deliveredBy) : null,
            'printedBy' => $user,
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} inicio y fin del período en la hora local
     */
    private function range(string $period, ?string $desde, ?string $hasta): array
    {
        $tz = config('app.local_timezone');
        $now = CarbonImmutable::now($tz);

        return match ($period) {
            'semana' => [$now->startOfWeek(), $now->endOfWeek()],
            'mes' => [$now->startOfMonth(), $now->endOfMonth()],
            'rango' => [CarbonImmutable::parse($desde, $tz)->startOfDay(), CarbonImmutable::parse($hasta, $tz)->endOfDay()],
            default => [$now->startOfDay(), $now->endOfDay()],
        };
    }
}
