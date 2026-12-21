@php
    $isRecipe = str_starts_with($document, 'recipe');
@endphp
<div class="doc" data-doc="{{ $document }}">
    <header>
        <div class="brand">
            <img class="logo" src="{{ asset('images/logo.png') }}" alt="Logo de la Fundación Queremos a Ocumare">
            <div>
                <div class="org">{{ config('app.name') }}</div>
                <div class="doctor">Dr(a). {{ $doctor->name }}</div>
                <div class="muted">
                    {{ $specialties }}
                    @if($specialties && ($professionalId || $doctor->dni)) · @endif
                    @if($professionalId)Reg. {{ $professionalId }}@endif
                    @if($professionalId && $doctor->dni) · @endif
                    @if($doctor->dni)C.I. {{ $doctor->dni }}@endif
                </div>
            </div>
        </div>
        <div class="doc-title">
            <h1>@if($isRecipe)<span class="rx">℞</span> @endif{{ $isRecipe ? 'Récipe' : match ($document) { 'constancia' => 'Constancia Médica', 'reposo' => 'Reposo Médico', default => 'Informe Médico' } }}</h1>
            @if($document === 'recipe-farmacia')
                <span class="badge">Farmacia de la Fundación</span>
            @elseif($document === 'recipe-externo')
                <span class="badge">Farmacia Externa</span>
            @endif
            <div class="muted">N° {{ $folio }}</div>
        </div>
    </header>

    <div class="patient">
        <div><span class="label">Paciente:</span> <strong>{{ $patient->name }}</strong></div>
        <div><span class="label">Fecha:</span> {{ $history->date->format('d/m/Y') }}</div>
        <div><span class="label">C.I.:</span> {{ $patient->dni ?: '—' }}</div>
        @if($patient->phone)<div><span class="label">Tel.:</span> {{ $patient->phone }}</div>@endif
    </div>

    @if($document === 'informe')
        <h2>Informe Médico</h2>
        <div class="text">{{ $history->diagnosis }}</div>

        <h2>Indicaciones Médicas</h2>
        <div class="text">{{ $history->treatment }}</div>

        @if($history->prescriptionItems->isNotEmpty())
            <h2>Medicamentos indicados</h2>
            <table>
                <thead><tr><th>Medicamento</th><th>Indicaciones</th><th style="text-align:center">Cant.</th></tr></thead>
                <tbody>
                @foreach($history->prescriptionItems as $item)
                    <tr><td>{{ $item->name }}</td><td>{{ $item->indications }}</td><td class="qty">{{ $item->quantity }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @endif

        @if($history->notes)
            <h2>Observaciones</h2>
            <div class="text">{{ $history->notes }}</div>
        @endif

    @elseif($isRecipe)
        <table>
            <thead><tr><th>Medicamento</th><th>Indicaciones</th><th style="text-align:center">Cant.</th></tr></thead>
            <tbody>
            @foreach($items as $item)
                <tr>
                    <td><strong>{{ $item->name }}</strong></td>
                    <td>{{ $item->indications }}</td>
                    <td class="qty">{{ $item->quantity }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        @if($history->treatment)
            <h2>Indicaciones</h2>
            <div class="text">{{ $history->treatment }}</div>
        @endif

        @if($document === 'recipe-farmacia')
            <div class="note">
                Comprobante de retiro de medicamentos en la farmacia de la fundación, por orden del médico tratante.
                @php $delivered = $items->whereNotNull('delivered_at')->sortByDesc('delivered_at')->first(); @endphp
                @if($delivered)
                    <br><strong>Entregado</strong> el {{ $delivered->delivered_at->timezone(config('app.local_timezone'))->format('d/m/Y h:i A') }}
                    @if($delivered->deliveredBy) por {{ $delivered->deliveredBy->name }}@endif.
                @endif
            </div>
        @endif

    @else {{-- constancia de asistencia / reposo médico --}}
        <div class="certificate">
            Quien suscribe, Dr(a). <strong>{{ $doctor->name }}</strong>@if($professionalId), Reg. Prof. {{ $professionalId }}@endif,
            hace constar que el(la) paciente <strong>{{ $patient->name }}</strong>@if($patient->dni), titular de la cédula de identidad
            <strong>{{ $patient->dni }}</strong>@endif, fue atendido(a) en consulta médica en {{ config('app.name') }}
            el día <strong>{{ $history->date->format('d/m/Y') }}</strong>.
            @if($document === 'reposo' && $history->rest_from && $history->rest_to)
                Por su condición de salud, amerita <strong>reposo médico por {{ $history->restDays() }} día(s)</strong>,
                desde el <strong>{{ $history->rest_from->format('d/m/Y') }}</strong>
                hasta el <strong>{{ $history->rest_to->format('d/m/Y') }}</strong>, ambos inclusive.
            @endif
        </div>
        @if($history->certificate_notes)
            <h2>Observaciones</h2>
            <div class="text">{{ $history->certificate_notes }}</div>
        @endif
        <p>Constancia que se expide a solicitud de la parte interesada.</p>
    @endif

    <div class="spacer"></div>

    <div class="signatures {{ $document === 'recipe-farmacia' ? 'two' : '' }}">
        @if($document === 'recipe-farmacia')
            <div class="sign">Recibido por (paciente)<br><span class="muted">Nombre, C.I. y firma</span></div>
        @endif
        <div class="sign">Dr(a). {{ $doctor->name }}<br><span class="muted">Firma y sello</span></div>
    </div>

    <footer>
        <span>Historia N° {{ $folio }}</span>
        <span>Impreso {{ now(config('app.local_timezone'))->format('d/m/Y h:i A') }}</span>
    </footer>
</div>
