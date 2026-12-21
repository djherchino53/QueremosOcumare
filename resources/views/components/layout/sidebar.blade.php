<?php
use Livewire\Volt\Component;
new class extends Component { };
?>

@php
    $role = auth()->user()->role;
    $clinical = ['super_admin', 'admin', 'doctor', 'receptionist', 'nurse'];
    $admins = ['super_admin', 'admin'];

    // Íconos (Heroicons, contorno). Cada entrada: trazo del ícono.
    $icons = [
        'home' => 'm2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
        'queue' => 'M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z',
        'profile' => 'M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        'users' => 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
        'doctors' => 'M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Zm1.294 6.336a6.721 6.721 0 0 1-3.17.789 6.721 6.721 0 0 1-3.168-.789 3.376 3.376 0 0 1 6.338 0Z',
        'rooms' => 'M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21',
        'patients' => 'M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z',
        'specialties' => 'M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.62 48.62 0 0 1 12 20.904a48.62 48.62 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 7.74-3.342M6.75 15a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Zm0 0v-3.675A55.378 55.378 0 0 1 12 8.443m-7.007 11.55A5.981 5.981 0 0 0 6.75 15.75v-1.5',
        'appointments' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
        'histories' => 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z',
        'supplies' => 'M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5m14.8.8 1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0 1 12 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5',
        'prescriptions' => 'M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z',
        'orders' => 'M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5',
        'cash' => 'M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z',
        'payroll' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z',
        'reports' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
    ];

    // Menú: secciones con sus enlaces. 'roles' = quién lo ve; 'active' = rutas que lo marcan como actual.
    $sections = [
        [null, [
            ['label' => 'Inicio', 'route' => 'dashboard', 'active' => 'dashboard', 'icon' => 'home'],
            // Se abre a pantalla completa, sin este menú.
            ['label' => 'Cola de Pacientes', 'route' => 'queue.index', 'active' => 'queue.*', 'icon' => 'queue', 'roles' => $clinical],
            ['label' => 'Mi Perfil', 'route' => 'medical-doctors.profile', 'active' => 'medical-doctors.profile', 'icon' => 'profile', 'roles' => ['doctor']],
        ]],
        ['Gestión', [
            ['label' => 'Usuarios', 'route' => 'users.index', 'active' => 'users.*', 'icon' => 'users', 'roles' => $admins],
            ['label' => 'Médicos', 'route' => 'medical-doctors.index', 'active' => 'medical-doctors.index', 'icon' => 'doctors', 'roles' => $admins],
            ['label' => 'Consultorios', 'route' => 'consulting-rooms.index', 'active' => 'consulting-rooms.*', 'icon' => 'rooms', 'roles' => $admins],
            ['label' => 'Pacientes', 'route' => 'patients.index', 'active' => 'patients.*', 'icon' => 'patients'],
            ['label' => 'Especialidades Médicas', 'route' => 'medical-specialties.index', 'active' => 'medical-specialties.*', 'icon' => 'specialties', 'roles' => $admins],
            // Mismos roles que la ruta de Citas.
            ['label' => 'Citas Médicas', 'route' => 'appointments.index', 'active' => 'appointments.*', 'icon' => 'appointments', 'roles' => $clinical],
            ['label' => 'Historias Médicas', 'route' => 'medical-histories.index', 'active' => 'medical-histories.*', 'icon' => 'histories', 'roles' => ['super_admin', 'admin', 'doctor', 'nurse']],
        ]],
        ['Farmacia', [
            ['label' => 'Control de Insumos', 'route' => 'supplies.index', 'active' => 'supplies.*', 'icon' => 'supplies', 'roles' => ['super_admin', 'admin', 'pharmacist', 'nurse']],
            ['label' => 'Entrega de Medicamentos a Pacientes', 'route' => 'prescriptions.index', 'active' => 'prescriptions.*', 'icon' => 'prescriptions', 'roles' => ['super_admin', 'admin', 'pharmacist']],
        ]],
        // Las órdenes mueven medicamentos, insumos médicos, limpieza, papelería... Solo administración.
        ['Inventario', [
            ['label' => 'Órdenes de Entrada y Salida', 'route' => 'supply-orders.index', 'active' => 'supply-orders.*', 'icon' => 'orders', 'roles' => $admins],
        ]],
        ['Caja', [
            ['label' => 'Caja y Finanzas', 'route' => 'cash.index', 'active' => 'cash.*', 'icon' => 'cash', 'roles' => $admins],
            ['label' => 'Pagos al Personal', 'route' => 'staff-payments.index', 'active' => 'staff-payments.*', 'icon' => 'payroll', 'roles' => $admins],
        ]],
        ['Reportes', [
            ['label' => 'Reportes y Estadísticas', 'route' => 'reports.index', 'active' => 'reports.*', 'icon' => 'reports', 'roles' => $admins],
        ]],
    ];
@endphp

<div class="flex flex-col h-full bg-white text-gray-700">
    <div class="px-3 py-2 collapsed:md:px-2">
        <nav class="space-y-1" aria-label="Menú principal">
            @foreach($sections as [$title, $links])
                @php $links = array_filter($links, fn ($l) => !isset($l['roles']) || in_array($role, $l['roles'], true)); @endphp
                @continue(empty($links))

                @if($title)
                    <div class="pt-4 pb-2">
                        <p class="px-4 text-xs font-semibold text-gray-400 uppercase tracking-wider collapsed:md:sr-only">{{ $title }}</p>
                        {{-- Contraído: una línea separa las secciones --}}
                        <div class="hidden collapsed:md:block mx-2 border-t border-gray-200" aria-hidden="true"></div>
                    </div>
                @endif

                @foreach($links as $link)
                    @php $active = request()->routeIs($link['active']); @endphp
                    <a href="{{ route($link['route']) }}" wire:navigate
                        @if($active) aria-current="page" @endif
                        x-bind:title="collapsed ? @js($link['label']) : null"
                        class="flex items-center gap-3 px-3 py-2 text-sm font-medium rounded-md hover:bg-indigo-50 hover:text-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 collapsed:md:justify-center collapsed:md:px-0 {{ $active ? 'bg-indigo-50 text-indigo-600' : '' }}">
                        <svg class="h-5 w-5 shrink-0 {{ $active ? 'text-indigo-600' : 'text-gray-400' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$link['icon']] }}" />
                        </svg>
                        <span class="collapsed:md:sr-only">{{ $link['label'] }}</span>
                    </a>
                @endforeach
            @endforeach
        </nav>
    </div>
</div>
