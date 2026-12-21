@php
    $tz = config('app.local_timezone');
    $sameDay = $from->isSameDay($to);
    $periodText = $sameDay
        ? $from->format('d/m/Y')
        : $from->format('d/m/Y') . ' al ' . $to->format('d/m/Y');
    $showPharmacist = ! $pharmacist; // Reporte de todos los farmacéuticos: se indica quién entregó cada línea.
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Medicamentos entregados · {{ $periodText }}</title>
    @include('partials.favicon')
    <style>
        @page { size: letter; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; background: #e5e7eb; font: 11px/1.4 "Segoe UI", Arial, sans-serif; }
        .sheet { width: 8.5in; min-height: 11in; margin: 16px auto; padding: 14mm; background: #fff;
                 box-shadow: 0 2px 12px rgba(0,0,0,.15); }
        .toolbar { text-align: center; margin: 16px 0 0; }
        .toolbar button { font: 600 14px "Segoe UI", Arial, sans-serif; padding: 8px 20px; border: 0; border-radius: 6px;
                          background: #4f46e5; color: #fff; cursor: pointer; }
        .toolbar button.secondary { background: #6b7280; }

        header { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px;
                 border-bottom: 2px solid #312e81; padding-bottom: 6px; margin-bottom: 10px; }
        .org { font-size: 1.6em; font-weight: 700; color: #312e81; }
        .brand { display: flex; align-items: center; gap: 10px; }
        .logo { height: 64px; width: auto; }
        h1 { margin: 0; font-size: 1.25em; text-transform: uppercase; color: #312e81; text-align: right; }
        .meta { display: grid; grid-template-columns: repeat(3, auto); justify-content: space-between; gap: 4px 16px;
                background: #f3f4f6; border-radius: 6px; padding: 6px 10px; margin-bottom: 12px; }
        .label { font-size: .8em; text-transform: uppercase; color: #6b7280; font-weight: 600; }
        h2 { font-size: .95em; text-transform: uppercase; letter-spacing: .04em; color: #312e81;
             margin: 14px 0 4px; border-bottom: 1px solid #c7d2fe; padding-bottom: 2px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: .8em; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #9ca3af; padding: 3px 4px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 3px 4px; vertical-align: top; }
        .num { text-align: center; white-space: nowrap; }
        tfoot td { font-weight: 700; border-top: 1.5px solid #111827; border-bottom: 0; }
        tr { break-inside: avoid; }
        .empty { padding: 24px; text-align: center; color: #6b7280; border: 1px dashed #d1d5db; border-radius: 6px; }
        .signatures { display: flex; justify-content: space-between; margin-top: 48px; break-inside: avoid; }
        .sign { width: 40%; text-align: center; border-top: 1px solid #111827; padding-top: 4px; }
        .muted { color: #6b7280; font-size: .9em; }
        footer { margin-top: 14px; font-size: .85em; color: #6b7280; display: flex; justify-content: space-between; }

        @media print {
            body { background: #fff; }
            .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button onclick="window.print()">Imprimir</button>
    <button class="secondary" onclick="window.close()">Cerrar</button>
</div>

<div class="sheet">
    <header>
        <div class="brand">
            <img class="logo" src="{{ asset('images/logo.png') }}" alt="Logo de la Fundación Queremos a Ocumare">
            <div class="org">{{ config('app.name') }}</div>
        </div>
        <h1>Reporte de medicamentos<br>entregados a pacientes</h1>
    </header>

    <div class="meta">
        <div><span class="label">Período:</span> {{ $periodLabel }} ({{ $periodText }})</div>
        <div><span class="label">Farmacéutico:</span> {{ $pharmacist?->name ?? 'Todos' }}</div>
        <div><span class="label">Entregas:</span> {{ $items->count() }} línea(s) · {{ $items->pluck('medical_history_id')->unique()->count() }} récipe(s)</div>
    </div>

    @if($items->isEmpty())
        <div class="empty">No hay medicamentos entregados en este período.</div>
    @else
        <h2>Resumen por medicamento</h2>
        <table>
            <thead><tr><th>Medicamento</th><th class="num">Pacientes</th><th class="num">Cantidad entregada</th></tr></thead>
            <tbody>
            @foreach($summary as $row)
                <tr><td>{{ $row['name'] }}</td><td class="num">{{ $row['patients'] }}</td><td class="num">{{ $row['quantity'] }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><td>Total</td><td></td><td class="num">{{ $summary->sum('quantity') }}</td></tr></tfoot>
        </table>

        <h2>Detalle de entregas</h2>
        <table>
            <thead>
                <tr>
                    <th>Fecha y hora</th>
                    <th>Récipe</th>
                    <th>Paciente</th>
                    <th>C.I.</th>
                    <th>Medicamento</th>
                    <th class="num">Cant.</th>
                    <th>Médico</th>
                    @if($showPharmacist)<th>Entregó</th>@endif
                </tr>
            </thead>
            <tbody>
            @foreach($items as $item)
                <tr>
                    <td style="white-space: nowrap">{{ $item->delivered_at->timezone($tz)->format('d/m/Y h:i A') }}</td>
                    <td>{{ str_pad($item->medical_history_id, 6, '0', STR_PAD_LEFT) }}</td>
                    <td>{{ $item->medicalHistory->patient->name }}</td>
                    <td style="white-space: nowrap">{{ $item->medicalHistory->patient->dni }}</td>
                    <td>{{ $item->name }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td>{{ $item->medicalHistory->doctor->name }}</td>
                    @if($showPharmacist)<td>{{ $item->deliveredBy?->name }}</td>@endif
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    <div class="signatures">
        <div class="sign">{{ $pharmacist?->name ?? 'Farmacéutico(a)' }}<br><span class="muted">Entrega · Firma</span></div>
        <div class="sign">&nbsp;<br><span class="muted">Revisado por · Firma</span></div>
    </div>

    <footer>
        <span>{{ config('app.name') }}</span>
        <span>Impreso por {{ $printedBy->name }} el {{ now($tz)->format('d/m/Y h:i A') }}</span>
    </footer>
</div>
</body>
</html>
