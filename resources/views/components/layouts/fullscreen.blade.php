{{-- Pantalla completa sin menú lateral ni encabezado (p. ej. la Cola de Pacientes). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Queremos Ocumare' }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
</head>

<body class="bg-slate-50 text-slate-900 antialiased">
    <main class="w-full min-h-screen p-4 md:p-6">
        {{ $slot }}
    </main>
</body>

</html>
