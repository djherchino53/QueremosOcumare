@php
    $doctor = $history->doctor;
    $patient = $history->patient;
    $specialties = $doctor->specialties->pluck('name')->join(' · ');
    $professionalId = $doctor->doctorProfile?->professional_id;
    $folio = str_pad($history->id, 6, '0', STR_PAD_LEFT);
    // Posición fija de cada documento en la hoja: 1 arriba-izq, 2 arriba-der, 3 abajo-izq, 4 abajo-der.
    // La constancia y el reposo comparten el 4.º cuadrante; si van los dos, el reposo pasa a una segunda hoja.
    $both = isset($sheets['constancia'], $sheets['reposo']);
    $pages = [['informe', 'recipe-farmacia', 'recipe-externo', isset($sheets['constancia']) ? 'constancia' : 'reposo']];
    if ($both) {
        $pages[] = ['reposo', null, null, null];
    }
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $patient->name }} · {{ $history->date->format('d/m/Y') }}</title>
    @include('partials.favicon')
    <style>
        /* Una hoja carta dividida en 4 cuadrantes, para ahorrar papel. */
        @page { size: letter; margin: 0; }

        * { box-sizing: border-box; }
        body { margin: 0; color: #111827; background: #e5e7eb; font-family: "Segoe UI", Arial, sans-serif; }

        .page {
            width: 8.5in; height: 11in; margin: 16px auto; background: #fff;
            box-shadow: 0 2px 12px rgba(0,0,0,.15);
            display: grid; grid-template-columns: 1fr 1fr; grid-template-rows: 1fr 1fr;
        }
        /* Líneas de corte entre cuadrantes */
        .quadrant { position: relative; padding: 7mm; overflow: hidden; min-width: 0; min-height: 0; }
        .quadrant:nth-child(odd) { border-right: 1px dashed #9ca3af; }
        .quadrant:nth-child(-n+2) { border-bottom: 1px dashed #9ca3af; }

        .doc { height: 100%; display: flex; flex-direction: column; font-size: 9.5px; line-height: 1.35; }

        .toolbar { text-align: center; margin: 16px 0 0; }
        .toolbar button {
            font: 600 14px "Segoe UI", Arial, sans-serif; padding: 8px 20px; border: 0; border-radius: 6px;
            background: #4f46e5; color: #fff; cursor: pointer;
        }
        .toolbar button.secondary { background: #6b7280; }
        .overflow-warning { max-width: 8.5in; margin: 12px auto 0; padding: 8px 12px; border-radius: 6px;
                            background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; font-size: 13px; display: none; }

        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 6px;
                 border-bottom: 1.5px solid #312e81; padding-bottom: 3px; margin-bottom: 5px; }
        .org { font-size: 1.3em; font-weight: 700; color: #312e81; line-height: 1.15; }
        .brand { display: flex; align-items: center; gap: 8px; }
        .logo { height: 48px; width: auto; flex-shrink: 0; }
        .doctor { font-weight: 600; }
        .muted { color: #4b5563; font-size: .9em; }
        .doc-title { text-align: right; flex-shrink: 0; }
        .doc-title h1 { margin: 0; font-size: 1.15em; text-transform: uppercase; color: #312e81; white-space: nowrap; }
        .rx { font-family: Georgia, serif; font-size: 1.3em; }
        .badge { display: inline-block; margin-top: 2px; padding: 0 6px; border: 1px solid #312e81;
                 border-radius: 999px; font-size: .82em; font-weight: 600; white-space: nowrap; }

        .patient { display: grid; grid-template-columns: 1fr auto; gap: 0 10px;
                   background: #f3f4f6; border-radius: 4px; padding: 3px 6px; margin-bottom: 4px; }
        .label { font-size: .85em; text-transform: uppercase; color: #6b7280; font-weight: 600; }

        h2 { font-size: .9em; text-transform: uppercase; letter-spacing: .04em; color: #312e81;
             margin: 5px 0 1px; border-bottom: 1px solid #c7d2fe; }
        .text { white-space: pre-line; }

        table { width: 100%; border-collapse: collapse; margin-top: 2px; }
        th { text-align: left; font-size: .8em; text-transform: uppercase; color: #6b7280;
             border-bottom: 1px solid #9ca3af; padding: 1px 3px; }
        td { border-bottom: 1px dashed #d1d5db; padding: 2px 3px; vertical-align: top; }
        td.qty { text-align: center; white-space: nowrap; font-weight: 600; }

        .certificate { margin-top: 8px; line-height: 1.6; text-align: justify; }
        .note { margin-top: 5px; padding: 3px 5px; border: 1px solid #fcd34d; background: #fffbeb;
                border-radius: 3px; font-size: .88em; }
        p { margin: 6px 0; }

        .spacer { flex: 1; min-height: 4px; }
        .signatures { display: flex; justify-content: flex-end; gap: 10px; margin-top: 18px; }
        .signatures.two { justify-content: space-between; }
        .sign { width: 46%; text-align: center; border-top: 1px solid #111827; padding-top: 2px; font-size: .9em; }
        footer { margin-top: 4px; border-top: 1px solid #e5e7eb; padding-top: 1px; font-size: .8em;
                 color: #6b7280; display: flex; justify-content: space-between; }

        @media print {
            body { background: #fff; }
            .page { margin: 0; box-shadow: none; break-after: page; }
            .page:last-of-type { break-after: auto; }
            .toolbar, .overflow-warning { display: none !important; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button onclick="window.print()">Imprimir</button>
    <button class="secondary" onclick="window.close()">Cerrar</button>
</div>
<div class="overflow-warning" id="overflow-warning"></div>

@foreach($pages as $quadrants)
<div class="page">
    @foreach($quadrants as $document)
        <div class="quadrant">
            @if($document && isset($sheets[$document]))
                @include('print._sheet', ['document' => $document, 'items' => $sheets[$document]['items']])
            @endif
        </div>
    @endforeach
</div>
@endforeach

<script>
    // Reduce la letra de cada cuadrante hasta que su contenido quepa; avisa si ni así cabe.
    (function () {
        const MAX = 9.5, MIN = 6.5, STEP = 0.25;
        const names = { 'informe': 'Informe Médico', 'recipe-farmacia': 'Récipe de la fundación',
                        'recipe-externo': 'Récipe externo', 'constancia': 'Constancia', 'reposo': 'Reposo' };
        const tooLong = [];

        document.querySelectorAll('.quadrant .doc').forEach(function (doc) {
            const box = doc.parentElement;
            const pad = parseFloat(getComputedStyle(box).paddingTop) * 2;
            const fits = function () { return doc.scrollHeight <= box.clientHeight - pad; };
            let size = MAX;
            doc.style.height = 'auto';
            while (!fits() && size > MIN) {
                size -= STEP;
                doc.style.fontSize = size + 'px';
            }
            if (!fits()) tooLong.push(names[doc.dataset.doc]);
            doc.style.height = '';
        });

        if (tooLong.length) {
            const el = document.getElementById('overflow-warning');
            el.textContent = 'Atención: el contenido de ' + tooLong.join(', ') +
                ' no cabe completo en su cuadrante y se cortará al imprimir. Acorta el texto en la historia.';
            el.style.display = 'block';
        }
    })();
</script>
</body>
</html>
