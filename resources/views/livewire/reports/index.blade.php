<?php
use Livewire\Volt\Component;
use App\Models\CashMovement;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;

new class extends Component {
    public $startDate;
    public $endDate;

    public function mount()
    {
        $this->startDate = date('Y-m-01'); // First day of current month
        $this->endDate = date('Y-m-d');
    }

    /** Al cambiar las fechas, las gráficas se redibujan con los datos nuevos. */
    public function updated($property): void
    {
        if (in_array($property, ['startDate', 'endDate'], true)) {
            $this->dispatch('charts-updated', data: $this->chartData());
        }
    }

    /**
     * Rango del período en UTC (como se guardan las fechas) para filtrar por created_at:
     * los días se cuentan en hora de Venezuela.
     */
    private function createdAtRange(): array
    {
        $tz = config('app.local_timezone');

        return [
            \Carbon\Carbon::parse($this->startDate, $tz)->startOfDay()->utc()->format('Y-m-d H:i:s'),
            \Carbon\Carbon::parse($this->endDate, $tz)->endOfDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /** Datos de las tres gráficas para el período elegido. */
    public function chartData(): array
    {
        $start = $this->startDate;
        $end = $this->endDate;

        $month = fn (string $column) => match (DB::getDriverName()) {
            'pgsql' => "to_char($column, 'YYYY-MM')",
            'sqlite' => "strftime('%Y-%m', $column)",
            default => "DATE_FORMAT($column, '%Y-%m')",
        };
        // Fecha y hora de Venezuela de una columna guardada en UTC (para agrupar por día o mes local).
        $offset = (int) now(config('app.local_timezone'))->utcOffset(); // minutos, p. ej. -240
        $local = fn (string $column) => match (DB::getDriverName()) {
            'pgsql' => "($column + interval '$offset minutes')",
            'sqlite' => "datetime($column, '$offset minutes')",
            default => "DATE_ADD($column, INTERVAL $offset MINUTE)",
        };
        $day = fn (string $column) => match (DB::getDriverName()) {
            'pgsql' => "to_char({$local($column)}, 'YYYY-MM-DD')",
            'sqlite' => "strftime('%Y-%m-%d', {$local($column)})",
            default => "DATE_FORMAT({$local($column)}, '%Y-%m-%d')",
        };
        $localMonth = fn (string $column) => $month($local($column));

        // Financial Data
        $finances = CashMovement::select(
            DB::raw($month('date') . ' as month'),
            DB::raw("SUM(CASE WHEN type = 'in' THEN amount ELSE 0 END) as income"),
            DB::raw("SUM(CASE WHEN type = 'out' THEN amount ELSE 0 END) as expense")
        )
            ->whereBetween('date', [$start, $end])
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        // Atenciones por médico: citas atendidas (al guardar la historia médica) o completadas.
        $doctorStats = Appointment::select('users.name as doctor_name', DB::raw('count(*) as total'))
            ->join('users', 'appointments.doctor_id', '=', 'users.id')
            ->whereBetween('appointments.date', [$start, $end])
            ->whereIn('appointments.status', ['attended', 'completed'])
            ->groupBy('users.name')
            ->orderBy('total', 'desc')
            ->get();

        // Pacientes nuevos: por día si el período es corto (hasta 62 días), si no por mes; los días o
        // meses sin registros van en 0 para que la gráfica muestre el período completo.
        $from = \Carbon\Carbon::parse($start)->startOfDay();
        $to = \Carbon\Carbon::parse($end)->startOfDay();
        $byDay = $from->lte($to) && $from->diffInDays($to) <= 62;
        $period = $byDay ? $day('created_at') : $localMonth('created_at');
        $patientTotals = Patient::select(DB::raw($period . ' as period'), DB::raw('count(*) as total'))
            ->whereBetween('created_at', $this->createdAtRange())
            ->groupBy('period')
            ->orderBy('period')
            ->pluck('total', 'period');

        $patientLabels = [];
        $patientCounts = [];
        if ($from->lte($to)) {
            for ($d = $from->copy(); $d->lte($to); $byDay ? $d->addDay() : $d->addMonthNoOverflow()->startOfMonth()) {
                $key = $byDay ? $d->format('Y-m-d') : $d->format('Y-m');
                $patientLabels[] = $byDay ? $d->format('d/m') : $d->locale('es')->isoFormat('MMM YYYY');
                $patientCounts[] = (int) ($patientTotals[$key] ?? 0);
            }
        }

        return [
            'finance' => [
                'labels' => $finances->pluck('month'),
                'income' => $finances->pluck('income'),
                'expense' => $finances->pluck('expense'),
            ],
            'doctor' => [
                'labels' => $doctorStats->pluck('doctor_name'),
                'totals' => $doctorStats->pluck('total'),
            ],
            'patient' => [
                'labels' => $patientLabels,
                'totals' => $patientCounts,
                'byDay' => $byDay,
            ],
        ];
    }

    public function with()
    {
        $start = $this->startDate;
        $end = $this->endDate;

        return [
            'chartData' => $this->chartData(),
            'summary' => [
                'totalIncome' => CashMovement::where('type', 'in')->whereBetween('date', [$start, $end])->sum('amount'),
                'totalExpense' => CashMovement::where('type', 'out')->whereBetween('date', [$start, $end])->sum('amount'),
                'totalAppointments' => Appointment::whereBetween('date', [$start, $end])->count(),
                'newPatients' => Patient::whereBetween('created_at', $this->createdAtRange())->count(),
                'totalPatients' => Patient::count(),
                'attendedAppointments' => Appointment::whereBetween('date', [$start, $end])->whereIn('status', ['attended', 'completed'])->count(),
            ]
        ];
    }
};
?>

<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-xl md:text-3xl font-bold text-gray-800">Reportes y Estadísticas</h1>
        <div class="flex gap-4 bg-white p-2 rounded-lg shadow-sm border border-gray-100">
            <div class="flex items-center gap-2">
                <label class="text-xs font-bold text-gray-400 uppercase">Desde:</label>
                <input type="date" wire:model.live="startDate" class="text-sm border-gray-200 rounded-md py-1">
            </div>
            <div class="flex items-center gap-2">
                <label class="text-xs font-bold text-gray-400 uppercase">Hasta:</label>
                <input type="date" wire:model.live="endDate" class="text-sm border-gray-200 rounded-md py-1">
            </div>
            <button onclick="window.print()"
                class="px-3 bg-gray-100 hover:bg-gray-200 rounded-md transition text-gray-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v7" />
                </svg>
            </button>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-4 md:gap-6 mb-8">
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <p class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-1">Ingresos Totales</p>
            <p class="text-2xl font-black text-green-600">${{ number_format($summary['totalIncome'], 2) }}</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <p class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-1">Egresos Totales</p>
            <p class="text-2xl font-black text-red-600">${{ number_format($summary['totalExpense'], 2) }}</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <p class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-1">Citas en Periodo</p>
            <p class="text-2xl font-black text-indigo-600">{{ $summary['totalAppointments'] }}</p>
            <p class="text-xs text-gray-400 mt-1">{{ $summary['attendedAppointments'] }} atendidas</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <p class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-1">Nuevos Pacientes</p>
            <p class="text-2xl font-black text-amber-600">{{ $summary['newPatients'] }}</p>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <p class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-1">Pacientes Registrados</p>
            <p class="text-2xl font-black text-gray-800">{{ $summary['totalPatients'] }}</p>
            <p class="text-xs text-gray-400 mt-1">Total en el sistema</p>
        </div>
    </div>

    <!-- Charts Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <!-- Finance Chart -->
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-200">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Finanzas Mensuales (Ingresos vs Egresos)</h3>
            <div style="height: 300px;" wire:ignore>
                <canvas id="financeChart"></canvas>
            </div>
        </div>

        <!-- Doctor Chart -->
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-200">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Atenciones por Médico (Citas Atendidas)</h3>
            <div style="height: 300px;" class="relative" wire:ignore>
                <canvas id="doctorChart"></canvas>
                <p data-empty="doctor" class="hidden absolute inset-0 items-center justify-center text-sm text-gray-400">Sin citas atendidas en el período.</p>
            </div>
        </div>

        <!-- Patient Growth Chart -->
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-200 lg:col-span-2">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Crecimiento de Pacientes (Nuevos Registros por {{ $chartData['patient']['byDay'] ? 'Día' : 'Mes' }})</h3>
            <div style="height: 300px;" wire:ignore>
                <canvas id="patientChart"></canvas>
            </div>
        </div>
    </div>

    {{--
        Las gráficas se dibujan cada vez que se abre la pantalla, también al llegar desde el menú
        (wire:navigate, sin recargar), y se redibujan al cambiar las fechas. Los lienzos van en
        wire:ignore para que Livewire no los borre al actualizar la pantalla.
    --}}
    @script
    <script>
        const charts = {};
        const colors = ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899'];

        const draw = (data) => window.loadChartJs().then(({ default: Chart }) => {
            Object.values(charts).forEach((chart) => chart.destroy());
            const canvas = (id) => $wire.$el.querySelector('#' + id);
            if (!canvas('financeChart')) return; // se salió de la pantalla antes de cargar

            charts.finance = new Chart(canvas('financeChart'), {
                type: 'bar',
                data: {
                    labels: data.finance.labels,
                    datasets: [
                        { label: 'Ingresos', data: data.finance.income, backgroundColor: '#16a34a', borderRadius: 5 },
                        { label: 'Egresos', data: data.finance.expense, backgroundColor: '#dc2626', borderRadius: 5 },
                    ],
                },
                options: { maintainAspectRatio: false },
            });

            const doctorEmpty = $wire.$el.querySelector('[data-empty="doctor"]');
            doctorEmpty.classList.toggle('hidden', data.doctor.totals.length > 0);
            doctorEmpty.classList.toggle('flex', data.doctor.totals.length === 0);

            charts.doctor = new Chart(canvas('doctorChart'), {
                type: 'doughnut',
                data: {
                    labels: data.doctor.labels,
                    datasets: [{ data: data.doctor.totals, backgroundColor: colors }],
                },
                options: { maintainAspectRatio: false },
            });

            charts.patient = new Chart(canvas('patientChart'), {
                type: 'bar',
                data: {
                    labels: data.patient.labels,
                    datasets: [{
                        label: 'Nuevos Pacientes', data: data.patient.totals,
                        backgroundColor: '#f59e0b', borderRadius: 4,
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    // Cantidades enteras desde 0.
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                },
            });
        });

        draw(@js($chartData));
        $wire.on('charts-updated', ({ data }) => draw(data));

        // Al irse a otra pantalla se liberan las gráficas.
        document.addEventListener('livewire:navigating', () => {
            Object.values(charts).forEach((chart) => chart.destroy());
        }, { once: true });
    </script>
    @endscript
</div>