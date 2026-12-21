@php
    $tz = config('app.local_timezone');
    $staff = $payment->staffMember;
    $money = fn ($v) => '$' . number_format((float) $v, 2);
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $payment->typeLabel() }} {{ $payment->folio() }}</title>
    @include('partials.favicon')
    <style>
        @page { size: letter; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; background: #e5e7eb; font: 11.5px/1.45 "Segoe UI", Arial, sans-serif; }
        .sheet { width: 8.5in; min-height: 5.5in; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
        .toolbar { text-align: center; margin: 16px 0 0; }
        .toolbar button { font: 600 14px "Segoe UI", Arial, sans-serif; padding: 8px 20px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; }
        .toolbar button.secondary { background: #6b7280; }
        header { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; border-bottom: 2px solid #312e81; padding-bottom: 6px; margin-bottom: 12px; }
        .org { font-size: 1.6em; font-weight: 700; color: #312e81; }
        .brand { display: flex; align-items: center; gap: 10px; }
        .logo { height: 64px; width: auto; }
        h1 { margin: 0; font-size: 1.3em; text-transform: uppercase; color: #312e81; text-align: right; }
        .folio { text-align: right; font-weight: 700; font-size: 1.1em; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; background: #f3f4f6; border-radius: 6px; padding: 8px 12px; margin-bottom: 14px; }
        .label { font-size: .8em; text-transform: uppercase; color: #6b7280; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: .8em; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #9ca3af; padding: 4px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 5px 4px; vertical-align: top; }
        td.amount { text-align: right; white-space: nowrap; width: 120px; }
        tr.minus td { color: #b91c1c; }
        tr.total td { font-weight: 700; font-size: 1.15em; border-top: 1.5px solid #111827; border-bottom: 0; }
        .signatures { display: flex; justify-content: space-between; gap: 24px; margin-top: 60px; }
        .sign { flex: 1; text-align: center; border-top: 1px solid #111827; padding-top: 4px; }
        .muted { color: #6b7280; font-size: .9em; }
        footer { margin-top: 16px; font-size: .85em; color: #6b7280; display: flex; justify-content: space-between; }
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
        <div>
            <h1>Comprobante de {{ $payment->isAdvance() ? 'adelanto' : 'pago' }}</h1>
            <div class="folio">N° {{ $payment->folio() }}</div>
        </div>
    </header>

    <div class="meta">
        <div><span class="label">Beneficiario:</span> {{ $staff->name }}</div>
        <div><span class="label">Cédula:</span> {{ $staff->dni ?: '—' }}</div>
        <div><span class="label">Cargo:</span> {{ $staff->position }} · {{ $staff->categoryLabel() }}</div>
        <div><span class="label">Fecha del pago:</span> {{ $payment->date->format('d/m/Y') }}</div>
        @if($payment->periodLabel())
            <div><span class="label">Período:</span> {{ $payment->periodLabel() }}</div>
        @endif
        <div><span class="label">Forma de pago:</span> {{ $payment->paymentLabel() ?? 'Sin salida de Caja (cubierto por adelantos)' }}</div>
    </div>

    <table>
        <thead><tr><th>Concepto</th><th style="text-align:right">Monto</th></tr></thead>
        <tbody>
            @if($payment->isAdvance())
                <tr><td>Adelanto a cuenta del próximo pago{{ $payment->notes ? ' · ' . $payment->notes : '' }}</td><td class="amount">{{ $money($payment->net_amount) }}</td></tr>
            @else
                <tr><td>Sueldo base</td><td class="amount">{{ $money($payment->base_amount) }}</td></tr>
                @if($payment->commission_amount > 0)
                    <tr><td>Honorarios: {{ rtrim(rtrim(number_format($payment->consultation_percentage, 2), '0'), '.') }}% de {{ $payment->consultation_count }} paciente(s) atendido(s) ({{ $money($payment->consultation_total) }} cobrado)</td><td class="amount">{{ $money($payment->commission_amount) }}</td></tr>
                @endif
                @foreach($payment->items->where('kind', 'bonus') as $item)
                    <tr><td>Bono: {{ $item->description }}</td><td class="amount">{{ $money($item->amount) }}</td></tr>
                @endforeach
                @foreach($payment->items->where('kind', 'deduction') as $item)
                    <tr class="minus"><td>Deducción: {{ $item->description }}</td><td class="amount">− {{ $money($item->amount) }}</td></tr>
                @endforeach
                @foreach($payment->advancesDeducted as $adv)
                    <tr class="minus"><td>Adelanto {{ $adv->folio() }} del {{ $adv->date->format('d/m/Y') }}</td><td class="amount">− {{ $money($adv->net_amount) }}</td></tr>
                @endforeach
            @endif
            <tr class="total"><td>Neto pagado</td><td class="amount">{{ $money($payment->net_amount) }}</td></tr>
        </tbody>
    </table>

    @if($payment->isAdvance())
        <p class="muted">{{ $payment->settledIn ? 'Descontado en el pago ' . $payment->settledIn->folio() . '.' : 'Se descontará en el próximo pago de nómina.' }}</p>
    @elseif($payment->notes)
        <p class="muted"><strong>Observaciones:</strong> {{ $payment->notes }}</p>
    @endif

    <div class="signatures">
        <div class="sign">Entregado por<br><span class="muted">{{ $payment->user->name }}</span></div>
        <div class="sign">Recibido conforme<br><span class="muted">{{ $staff->name }}{{ $staff->dni ? ' · C.I. ' . $staff->dni : '' }}</span></div>
    </div>

    <footer>
        <span>Registrado el {{ $payment->created_at->timezone($tz)->format('d/m/Y h:i A') }}</span>
        <span>{{ $payment->folio() }}</span>
    </footer>
</div>
</body>
</html>
