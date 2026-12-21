@php
    $tz = config('app.local_timezone');
    $isEntry = $order->isEntry();
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $order->typeLabel() }} {{ $order->folio() }}</title>
    @include('partials.favicon')
    <style>
        @page { size: letter; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; background: #e5e7eb; font: 11.5px/1.45 "Segoe UI", Arial, sans-serif; }
        .sheet { width: 8.5in; min-height: 11in; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
        .toolbar { text-align: center; margin: 16px 0 0; }
        .toolbar button { font: 600 14px "Segoe UI", Arial, sans-serif; padding: 8px 20px; border: 0; border-radius: 6px; background: #4f46e5; color: #fff; cursor: pointer; }
        .toolbar button.secondary { background: #6b7280; }
        header { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px;
                 border-bottom: 2px solid {{ $isEntry ? '#1e40af' : '#c2410c' }}; padding-bottom: 6px; margin-bottom: 12px; }
        .org { font-size: 1.6em; font-weight: 700; color: #312e81; }
        .brand { display: flex; align-items: center; gap: 10px; }
        .logo { height: 64px; width: auto; }
        h1 { margin: 0; font-size: 1.3em; text-transform: uppercase; color: {{ $isEntry ? '#1e40af' : '#c2410c' }}; text-align: right; }
        .folio { text-align: right; font-weight: 700; font-size: 1.1em; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; background: #f3f4f6; border-radius: 6px; padding: 8px 12px; margin-bottom: 14px; }
        .label { font-size: .8em; text-transform: uppercase; color: #6b7280; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: .8em; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #9ca3af; padding: 4px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 5px 4px; vertical-align: top; }
        .num { text-align: center; white-space: nowrap; }
        tfoot td { font-weight: 700; border-top: 1.5px solid #111827; border-bottom: 0; }
        h2 { font-size: .95em; text-transform: uppercase; color: #312e81; margin: 14px 0 4px; }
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
            <h1>{{ $order->typeLabel() }}<br><span style="font-size:.75em">{{ $isEntry ? 'Incorporación de inventario' : 'Desincorporación de inventario' }}</span></h1>
            <div class="folio">N° {{ $order->folio() }}</div>
        </div>
    </header>

    <div class="meta">
        <div><span class="label">Fecha:</span> {{ $order->date->format('d/m/Y') }}</div>
        <div><span class="label">Motivo:</span> {{ $order->reasonLabel() }}</div>
        @if($order->counterpart)
            <div><span class="label">{{ $order->counterpartLabel() ?? 'Origen / Destino' }}:</span> {{ $order->counterpart }}</div>
        @endif
        @if($order->reference)
            <div><span class="label">{{ $order->isPurchase() ? 'N° de factura' : 'Factura / Acta / Guía' }}:</span> {{ $order->reference }}</div>
        @endif
        @if($order->total_amount !== null)
            <div><span class="label">{{ $order->isPurchase() ? 'Monto total' : 'Monto' }}:</span> ${{ number_format($order->total_amount, 2) }}</div>
        @endif
        @if($order->paymentLabel())
            <div><span class="label">Pago:</span> {{ $order->paymentLabel() }}</div>
        @endif
        <div><span class="label">Registrado por:</span> {{ $order->user->name }}</div>
        <div><span class="label">Registrado el:</span> {{ $order->created_at->timezone($tz)->format('d/m/Y h:i A') }}</div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:32px">#</th>
                <th>Medicamento / Insumo</th>
                <th>Lote</th>
                <th>Vencimiento</th>
                <th class="num">Cantidad</th>
            </tr>
        </thead>
        <tbody>
        @foreach($order->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $item->supply->name }}</td>
                <td>{{ $item->lot_number ?: '—' }}</td>
                <td>{{ $item->expiration_date?->format('d/m/Y') ?? '—' }}</td>
                <td class="num">{{ $item->quantity }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="4">Total de unidades</td><td class="num">{{ $order->items->sum('quantity') }}</td></tr></tfoot>
    </table>

    @if($order->notes)
        <h2>Observaciones</h2>
        <div style="white-space: pre-line">{{ $order->notes }}</div>
    @endif

    <div class="signatures">
        <div class="sign">{{ $isEntry ? 'Entregado por' : 'Despachado por' }}<br><span class="muted">Nombre, C.I. y firma</span></div>
        <div class="sign">{{ $isEntry ? 'Recibido por (Farmacia)' : 'Recibido por' }}<br><span class="muted">Nombre, C.I. y firma</span></div>
        <div class="sign">Autorizado por<br><span class="muted">Nombre, C.I. y firma</span></div>
    </div>

    <footer>
        <span>{{ config('app.name') }} · {{ $order->folio() }}</span>
        <span>Impreso el {{ now($tz)->format('d/m/Y h:i A') }}</span>
    </footer>
</div>
</body>
</html>
