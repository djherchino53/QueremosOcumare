<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Queremos Ocumare' }}</title>
    @include('partials.favicon')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>[x-cloak] { display: none !important; }</style>
    {{-- Menú contraído: se aplica antes de pintar la página para que no "salte" al cargar --}}
    <script>
        try { if (localStorage.getItem('sidebarCollapsed') === '1') document.documentElement.classList.add('sb-collapsed'); } catch (e) {}
    </script>
</head>

<body class="bg-slate-50 text-slate-900 antialiased">
    <div class="flex h-screen overflow-hidden"
        x-data="{
            sidebarOpen: false,
            collapsed: document.documentElement.classList.contains('sb-collapsed'),
            toggleCollapsed() {
                this.collapsed = !this.collapsed;
                document.documentElement.classList.toggle('sb-collapsed', this.collapsed);
                try { localStorage.setItem('sidebarCollapsed', this.collapsed ? '1' : '0'); } catch (e) {}
            },
        }"
        @toggle-sidebar.window="sidebarOpen = !sidebarOpen" @keydown.escape.window="sidebarOpen = false">
        <!-- Fondo oscuro detrás del menú en móvil -->
        <div x-cloak x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"
            class="fixed inset-0 z-30 bg-gray-900/50 md:hidden" aria-hidden="true"></div>

        <!-- Sidebar: panel deslizable en móvil, fijo desde md -->
        <aside id="sidebar"
            class="fixed inset-y-0 left-0 z-40 w-64 collapsed:md:w-16 shrink-0 bg-white border-r border-gray-200 flex flex-col transform transition-[transform,width] duration-200 ease-in-out md:static md:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="h-16 flex items-center justify-between px-4 collapsed:md:justify-center collapsed:md:px-0 border-b border-gray-200">
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2 min-w-0 rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    <img src="{{ asset('images/logo-mark.png') }}" alt="" class="h-10 w-10 shrink-0">
                    <span class="text-lg font-bold text-indigo-600 truncate collapsed:md:sr-only">Queremos Ocumare</span>
                </a>
                <button type="button" @click="sidebarOpen = false"
                    class="md:hidden p-2 text-gray-500 hover:text-gray-700" aria-label="Cerrar menú">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <nav class="flex-1 overflow-y-auto overflow-x-hidden py-4">
                <x-layout.sidebar />
            </nav>
            {{-- Contraer / expandir el menú (desde tablet; en celular el menú se abre y cierra completo) --}}
            <button type="button" @click="toggleCollapsed()"
                :aria-expanded="(!collapsed).toString()" aria-controls="sidebar"
                :aria-label="collapsed ? 'Expandir menú' : 'Contraer menú'"
                :title="collapsed ? 'Expandir menú' : 'Contraer menú'"
                class="hidden md:flex items-center gap-3 px-6 py-3 collapsed:md:justify-center collapsed:md:px-0 border-t border-gray-200 text-sm font-medium text-gray-500 hover:bg-indigo-50 hover:text-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500">
                <svg class="h-5 w-5 shrink-0 transition-transform duration-200 collapsed:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m18.75 4.5-7.5 7.5 7.5 7.5m-6-15L5.25 12l7.5 7.5" />
                </svg>
                <span class="collapsed:md:sr-only">Contraer menú</span>
            </button>
        </aside>

        <!-- Content -->
        <div class="relative flex flex-col flex-1 overflow-y-auto overflow-x-hidden">
            <!-- Header -->
            <header class="bg-white border-b border-gray-200 h-16 flex items-center justify-between px-4 md:px-6">
                <x-layout.header />
            </header>

            <!-- Main -->
            <main class="w-full grow p-4 md:p-6">
                <x-layout.breadcrumbs />
                {{ $slot }}
            </main>
        </div>
    </div>
</body>

</html>