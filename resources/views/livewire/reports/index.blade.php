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

        // Doctor Performance
        $doctorStats = Appointment::select('users.name as doctor_name', DB::raw('count(*) as total'))
            ->join('users', 'appointments.doctor_id', '=', 'users.id')
            ->whereBetween('date', [$start, $end])
            ->where('status', 'completed')
            ->groupBy('users.name')
            ->orderBy('total', 'desc')
            ->get();

        // Patient Growth/Mobility
        $patientStats = Patient::select(DB::raw($month('created_at') . ' as month'),DB::raw('count(*) as total'))
            ->whereBetween('created_at', [$start . ' 00:00:00', $end . ' 23:59:59'])
            ->groupBy('month')
            ->orderBy('month')
            ->get();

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
                'labels' => $patientStats->pluck('month'),
                'totals' => $patientStats->pluck('total'),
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
                'newPatients' => Patient::whereBetween('created_at', [$start . ' 00:00:00', $end . ' 23:59:59'])->count(),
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
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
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
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100">
            <p class="text-xs font-bold text-gray-400 uppercase tracking-widest mb-1">Nuevos Pacientes</p>
            <p class="text-2xl font-black text-amber-600">{{ $summary['newPatients'] }}</p>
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
            <h3 class="text-lg font-bold text-gray-800 mb-4">Atenciones por Médico (Citas Completadas)</h3>
            <div style="height: 300px;" wire:ignore>
                <canvas id="doctorChart"></canvas>
            </div>
        </div>

        <!-- Patient Growth Chart -->
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-200 lg:col-span-2">
            <h3 class="text-lg font-bold text-gray-800 mb-4">Crecimiento de Pacientes (Nuevos Registros)</h3>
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

            charts.doctor = new Chart(canvas('doctorChart'), {
                type: 'doughnut',
                data: {
                    labels: data.doctor.labels,
                    datasets: [{ data: data.doctor.totals, backgroundColor: colors }],
                },
                options: { maintainAspectRatio: false },
            });

            charts.patient = new Chart(canvas('patientChart'), {
                type: 'line',
                data: {
                    labels: data.patient.labels,
                    datasets: [{
                        label: 'Nuevos Pacientes', data: data.patient.totals,
                        borderColor: '#f59e0b', backgroundColor: '#fef3c7', fill: true, tension: 0.4,
                    }],
                },
                options: { maintainAspectRatio: false },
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