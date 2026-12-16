<?php
use Livewire\Volt\Component;
use App\Actions\RegisterStaffPayment;
use App\Models\StaffMember;
use App\Models\StaffPayment;
use App\Models\SupplyOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

new class extends Component {
    public string $tab = 'staff'; // staff | history
    public string $search = '';
    public bool $showInactive = false;
    public string $filterCategory = ''; // '' | medical | collaborator | directive

    // Ficha de personal (crear personal sin cuenta o editar cualquiera)
    public bool $isStaffModalOpen = false;
    public ?int $staffId = null;
    public array $staffForm = [];

    // Pago del período
    public ?int $payStaffId = null;
    public array $pay = [];

    // Adelanto
    public ?int $advanceStaffId = null;
    public array $advance = [];

    public ?int $savedPaymentId = null;

    // Historial
    public string $filterStaffId = '';
    public string $filterMonth = '';

    /** Pagos al personal: solo administración. */
    public function boot()
    {
        abort_unless(in_array(Auth::user()?->role, ['super_admin', 'admin'], true), 403);
    }

    public function mount()
    {
        StaffMember::syncUsers();
        $this->filterMonth = today(config('app.local_timezone'))->format('Y-m');
    }

    private function today(): string
    {
        return today(config('app.local_timezone'))->format('Y-m-d');
    }

    public function with()
    {
        $staff = StaffMember::with('user')->onPayroll()
            ->withSum(['payments as pending_advances' => fn ($q) => $q->where('type', StaffPayment::TYPE_ADVANCE)->whereNull('settled_payment_id')], 'net_amount')
            ->withMax(['payments as last_period_end' => fn ($q) => $q->where('type', StaffPayment::TYPE_PAYROLL)], 'period_end')
            ->when(!$this->showInactive, fn ($q) => $q->where('is_active', true))
            ->when($this->filterCategory, fn ($q) => $q->where('category', $this->filterCategory))
            ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('name', '%' . $this->search . '%')
                ->orWhereLike('position', '%' . $this->search . '%')
                ->orWhereLike('dni', '%' . $this->search . '%')))
            ->orderBy('name')
            ->get();

        $history = $this->tab === 'history'
            ? StaffPayment::with('staffMember')
                ->when($this->filterStaffId, fn ($q) => $q->where('staff_member_id', $this->filterStaffId))
                ->when($this->filterCategory, fn ($q) => $q->whereHas('staffMember', fn ($q) => $q->where('category', $this->filterCategory)))
                ->when($this->filterMonth, fn ($q) => $q->whereYear('date', substr($this->filterMonth, 0, 4))->whereMonth('date', substr($this->filterMonth, 5, 2)))
                ->latest('date')->latest('id')->limit(200)->get()
            : collect();

        return [
            'staffList' => $staff,
            'allStaff' => $this->tab === 'history'
                ? StaffMember::onPayroll()->when($this->filterCategory, fn ($q) => $q->where('category', $this->filterCategory))->orderBy('name')->get(['id', 'name'])
                : collect(),
            'categoryCounts' => StaffMember::onPayroll()->where('is_active', true)->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category'),
            'history' => $history,
            'payStaff' => $this->payStaffId ? StaffMember::with('user')->find($this->payStaffId) : null,
            'preview' => $this->payStaffId ? $this->preview() : null,
            'advanceStaff' => $this->advanceStaffId ? StaffMember::find($this->advanceStaffId) : null,
            'savedPayment' => $this->savedPaymentId ? StaffPayment::with('staffMember')->find($this->savedPaymentId) : null,
        ];
    }

    // ---------- Ficha de personal ----------

    public function openStaff(?int $id = null): void
    {
        $this->resetErrorBag();
        $staff = $id ? StaffMember::findOrFail($id) : null;
        $this->staffId = $staff?->id;
        $this->staffForm = [
            'name' => $staff?->name ?? '',
            'dni' => $staff?->dni ?? '',
            'phone' => $staff?->phone ?? '',
            'position' => $staff?->position ?? '',
            'category' => $staff?->category ?? ($this->filterCategory ?: 'collaborator'),
            'base_salary' => $staff ? (string) (float) $staff->base_salary : '0',
            'consultation_percentage' => $staff?->consultation_percentage !== null ? (string) (float) $staff->consultation_percentage : '',
            'is_active' => $staff?->is_active ?? true,
        ];
        $this->isStaffModalOpen = true;
    }

    public function saveStaff(): void
    {
        $this->resetErrorBag();
        $staff = $this->staffId ? StaffMember::with('user')->findOrFail($this->staffId) : null;
        $linked = (bool) $staff?->user_id;

        $this->validate([
            'staffForm.name' => $linked ? 'nullable' : 'required|string|min:3|max:255',
            'staffForm.dni' => 'nullable|string|max:20',
            'staffForm.phone' => \App\Support\Phone::rules(),
            'staffForm.position' => 'required|string|min:2|max:100',
            'staffForm.category' => 'required|in:' . implode(',', array_keys(StaffMember::CATEGORIES)),
            'staffForm.base_salary' => 'required|numeric|min:0|max:99999999.99',
            'staffForm.consultation_percentage' => 'nullable|numeric|min:0|max:100',
            'staffForm.is_active' => 'boolean',
        ], [
            'staffForm.name.required' => 'Indique el nombre de la persona.',
            'staffForm.name.min' => 'El nombre debe tener al menos 3 caracteres.',
            'staffForm.position.required' => 'Indique el cargo (ej. Limpieza, Vigilancia).',
            'staffForm.position.min' => 'El cargo debe tener al menos 2 caracteres.',
            'staffForm.category.required' => 'Elija el tipo de personal.',
            'staffForm.category.in' => 'Elija Personal médico, Colaborador o Directivo.',
            'staffForm.base_salary.required' => 'Indique el sueldo base (0 si solo cobra honorarios).',
            'staffForm.base_salary.numeric' => 'El sueldo base debe ser un número (ej. 150.50).',
            'staffForm.base_salary.min' => 'El sueldo base no puede ser negativo.',
            'staffForm.base_salary.max' => 'El sueldo base es demasiado grande.',
            'staffForm.consultation_percentage.numeric' => 'El porcentaje debe ser un número (ej. 40).',
            'staffForm.consultation_percentage.min' => 'El porcentaje no puede ser negativo.',
            'staffForm.consultation_percentage.max' => 'El porcentaje no puede pasar de 100.',
        ] + \App\Support\Phone::messages('staffForm.phone'));

        $isDoctor = $staff?->isDoctor() ?? false;
        $data = [
            'position' => trim($this->staffForm['position']),
            'category' => $this->staffForm['category'],
            // La frecuencia la fija el tipo: médicos a diario, colaboradores quincenal, directivos mensual.
            'pay_frequency' => StaffMember::frequencyFor($this->staffForm['category']),
            'base_salary' => $this->staffForm['base_salary'],
            // Solo los médicos cobran porcentaje de sus consultas.
            'consultation_percentage' => $isDoctor && filled($this->staffForm['consultation_percentage']) ? $this->staffForm['consultation_percentage'] : null,
            'is_active' => (bool) $this->staffForm['is_active'],
        ];
        if (!$linked) {
            $data += [
                'name' => trim($this->staffForm['name']),
                'dni' => filled($this->staffForm['dni']) ? trim($this->staffForm['dni']) : null,
                'phone' => filled($this->staffForm['phone']) ? $this->staffForm['phone'] : null,
            ];
        }

        $staff ? $staff->update($data) : StaffMember::create($data);
        $this->isStaffModalOpen = false;
        session()->flash('message', $staff ? 'Ficha de personal actualizada.' : 'Personal agregado.');
    }

    // ---------- Pago del período ----------

    public function openPay(int $id): void
    {
        $this->resetErrorBag();
        $staff = StaffMember::findOrFail($id);
        [$start, $end] = $staff->nextPeriod();
        $this->payStaffId = $staff->id;
        $this->pay = [
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'base_amount' => (string) (float) $staff->base_salary,
            'bonuses' => [],
            'deductions' => [],
            'payment_method' => 'Efectivo',
            'payment_reference' => '',
            'date' => $this->today(),
            'notes' => '',
        ];
    }

    public function closePay(): void
    {
        $this->payStaffId = null;
    }

    /** Al cambiar el inicio del período, el fin se ajusta a la frecuencia de la persona. */
    public function updatedPayPeriodStart($value): void
    {
        $staff = StaffMember::find($this->payStaffId);
        if ($staff && strtotime((string) $value)) {
            $this->pay['period_end'] = StaffMember::periodEnd(CarbonImmutable::parse($value), $staff->pay_frequency)->toDateString();
        }
        $this->resetErrorBag(['pay.period_start', 'pay.period_end', 'pay']);
    }

    public function updatedPayPaymentMethod(): void
    {
        $this->resetErrorBag(['pay.payment_method', 'pay.payment_reference', 'pay']);
        if (!in_array($this->pay['payment_method'], SupplyOrder::METHODS_WITH_REFERENCE, true)) {
            $this->pay['payment_reference'] = '';
        }
    }

    public function addPayItem(string $kind): void
    {
        abort_unless(in_array($kind, ['bonuses', 'deductions'], true), 404);
        $this->pay[$kind][] = ['description' => '', 'amount' => ''];
    }

    public function removePayItem(string $kind, int $index): void
    {
        abort_unless(in_array($kind, ['bonuses', 'deductions'], true), 404);
        unset($this->pay[$kind][$index]);
        $this->pay[$kind] = array_values($this->pay[$kind]);
        $this->resetErrorBag();
    }

    /** Desglose que se muestra antes de confirmar (el definitivo lo recalcula la acción). */
    private function preview(): array
    {
        $staff = StaffMember::find($this->payStaffId);
        $valid = strtotime((string) ($this->pay['period_start'] ?? '')) && strtotime((string) ($this->pay['period_end'] ?? ''));
        $commission = $staff && $valid
            ? $staff->commissionFor($this->pay['period_start'], $this->pay['period_end'])
            : ['count' => 0, 'total' => 0.0, 'percentage' => null, 'amount' => 0.0];
        $sum = fn ($items) => round(collect($items)->sum(fn ($i) => is_numeric($i['amount'] ?? null) ? max(0, (float) $i['amount']) : 0), 2);
        $base = is_numeric($this->pay['base_amount'] ?? null) ? max(0, (float) $this->pay['base_amount']) : 0;
        $advances = $staff ? $staff->pendingAdvances()->orderBy('date')->get() : collect();
        $bonus = $sum($this->pay['bonuses'] ?? []);
        $deduction = $sum($this->pay['deductions'] ?? []);
        $advancesTotal = round((float) $advances->sum('net_amount'), 2);

        return [
            'commission' => $commission,
            'advances' => $advances,
            'base' => $base,
            'bonus' => $bonus,
            'deduction' => $deduction,
            'advancesTotal' => $advancesTotal,
            'net' => round($base + $commission['amount'] + $bonus - $deduction - $advancesTotal, 2),
        ];
    }

    public function savePay(RegisterStaffPayment $register): void
    {
        $this->resetErrorBag();
        $withReference = in_array($this->pay['payment_method'] ?? null, SupplyOrder::METHODS_WITH_REFERENCE, true);

        $this->validate([
            'pay.period_start' => 'required|date',
            'pay.period_end' => 'required|date|after_or_equal:pay.period_start',
            'pay.base_amount' => 'required|numeric|min:0|max:99999999.99',
            'pay.bonuses.*.description' => 'required|string|max:255',
            'pay.bonuses.*.amount' => 'required|numeric|min:0.01|max:99999999.99',
            'pay.deductions.*.description' => 'required|string|max:255',
            'pay.deductions.*.amount' => 'required|numeric|min:0.01|max:99999999.99',
            'pay.payment_method' => 'required|in:' . implode(',', SupplyOrder::PAYMENT_METHODS),
            'pay.payment_reference' => ($withReference ? 'required' : 'nullable') . '|string|max:100',
            'pay.date' => 'required|date|before_or_equal:' . $this->today(),
            'pay.notes' => 'nullable|string|max:1000',
        ], [
            'pay.period_start.required' => 'Indique desde qué día cubre el pago.',
            'pay.period_end.required' => 'Indique hasta qué día cubre el pago.',
            'pay.period_end.after_or_equal' => 'El fin del período no puede ser anterior a su inicio.',
            'pay.base_amount.required' => 'Indique el sueldo base (0 si solo cobra honorarios).',
            'pay.base_amount.numeric' => 'El sueldo base debe ser un número (ej. 150.50).',
            'pay.base_amount.min' => 'El sueldo base no puede ser negativo.',
            'pay.base_amount.max' => 'El sueldo base es demasiado grande.',
            'pay.bonuses.*.description.required' => 'Indique el concepto del bono (ej. Guardia nocturna).',
            'pay.bonuses.*.amount.required' => 'Indique el monto del bono.',
            'pay.bonuses.*.amount.numeric' => 'El monto del bono debe ser un número.',
            'pay.bonuses.*.amount.min' => 'El monto del bono debe ser mayor que cero.',
            'pay.deductions.*.description.required' => 'Indique el concepto de la deducción (ej. Falta del 03/12).',
            'pay.deductions.*.amount.required' => 'Indique el monto de la deducción.',
            'pay.deductions.*.amount.numeric' => 'El monto de la deducción debe ser un número.',
            'pay.deductions.*.amount.min' => 'El monto de la deducción debe ser mayor que cero.',
            'pay.payment_method.required' => 'Indique el método de pago.',
            'pay.payment_method.in' => 'Elija Efectivo, Pago Móvil o Transferencia.',
            'pay.payment_reference.required' => 'Indique el número de referencia del ' . ($this->pay['payment_method'] ?? '') . '.',
            'pay.date.required' => 'Indique la fecha del pago.',
            'pay.date.before_or_equal' => 'La fecha del pago no puede ser futura.',
        ]);

        try {
            $payment = $register->payroll(StaffMember::findOrFail($this->payStaffId), $this->pay, Auth::user());
        } catch (\DomainException $e) {
            $this->addError('pay', $e->getMessage());
            return;
        }

        $this->payStaffId = null;
        $this->savedPaymentId = $payment->id;
    }

    // ---------- Adelanto ----------

    public function openAdvance(int $id): void
    {
        $this->resetErrorBag();
        $this->advanceStaffId = StaffMember::findOrFail($id)->id;
        $this->advance = ['amount' => '', 'payment_method' => 'Efectivo', 'payment_reference' => '', 'date' => $this->today(), 'notes' => ''];
    }

    public function closeAdvance(): void
    {
        $this->advanceStaffId = null;
    }

    public function updatedAdvancePaymentMethod(): void
    {
        $this->resetErrorBag(['advance.payment_method', 'advance.payment_reference', 'advance']);
        if (!in_array($this->advance['payment_method'], SupplyOrder::METHODS_WITH_REFERENCE, true)) {
            $this->advance['payment_reference'] = '';
        }
    }

    public function saveAdvance(RegisterStaffPayment $register): void
    {
        $this->resetErrorBag();
        $withReference = in_array($this->advance['payment_method'] ?? null, SupplyOrder::METHODS_WITH_REFERENCE, true);

        $this->validate([
            'advance.amount' => 'required|numeric|min:0.01|max:99999999.99',
            'advance.payment_method' => 'required|in:' . implode(',', SupplyOrder::PAYMENT_METHODS),
            'advance.payment_reference' => ($withReference ? 'required' : 'nullable') . '|string|max:100',
            'advance.date' => 'required|date|before_or_equal:' . $this->today(),
            'advance.notes' => 'nullable|string|max:1000',
        ], [
            'advance.amount.required' => 'Indique el monto del adelanto.',
            'advance.amount.numeric' => 'El monto debe ser un número (ej. 50).',
            'advance.amount.min' => 'El monto del adelanto debe ser mayor que cero.',
            'advance.amount.max' => 'El monto es demasiado grande.',
            'advance.payment_method.required' => 'Indique el método de pago.',
            'advance.payment_method.in' => 'Elija Efectivo, Pago Móvil o Transferencia.',
            'advance.payment_reference.required' => 'Indique el número de referencia del ' . ($this->advance['payment_method'] ?? '') . '.',
            'advance.date.required' => 'Indique la fecha del adelanto.',
            'advance.date.before_or_equal' => 'La fecha del adelanto no puede ser futura.',
        ]);

        try {
            $payment = $register->advance(StaffMember::findOrFail($this->advanceStaffId), $this->advance, Auth::user());
        } catch (\DomainException $e) {
            $this->addError('advance', $e->getMessage());
            return;
        }

        $this->advanceStaffId = null;
        $this->savedPaymentId = $payment->id;
    }

    public function closeSaved(): void
    {
        $this->savedPaymentId = null;
    }
};
?>

@php
    $input = 'mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50';
    $money = fn ($v) => '$' . number_format((float) $v, 2);
@endphp
<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <div>
            <h1 class="text-xl md:text-3xl font-bold text-gray-800">Pagos al Personal</h1>
            <p class="text-sm text-gray-500">Sueldos, honorarios, bonos, deducciones y adelantos. Cada pago se registra como egreso en Caja.</p>
        </div>
        <button wire:click="openStaff" class="bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700 transition font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
            + Personal sin cuenta
        </button>
    </div>

    @if (session()->has('message'))
        <div class="mb-4 p-3 rounded-md bg-green-50 text-green-800 border border-green-200 text-sm" role="status">{{ session('message') }}</div>
    @endif

    <div class="flex gap-2 mb-4 border-b border-gray-200" role="tablist">
        @foreach(['staff' => 'Personal', 'history' => 'Historial de pagos'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                class="px-4 py-2 -mb-px text-sm font-semibold border-b-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $tab === $key ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="flex flex-wrap gap-2 mb-4" role="group" aria-label="Tipo de personal">
        @foreach(['' => ['label' => 'Todos']] + \App\Models\StaffMember::CATEGORIES as $key => $cat)
            <button type="button" wire:click="$set('filterCategory', '{{ $key }}')" aria-pressed="{{ $filterCategory === $key ? 'true' : 'false' }}"
                class="px-3 py-1.5 rounded-full text-sm font-medium border focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 {{ $filterCategory === $key ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white border-gray-300 text-gray-700 hover:bg-gray-50' }}">
                {{ $cat['label'] }}
                @if($key !== '')
                    <span class="ml-1 text-xs {{ $filterCategory === $key ? 'text-indigo-100' : 'text-gray-400' }}">{{ $categoryCounts[$key] ?? 0 }} · {{ mb_strtolower(\App\Models\StaffMember::FREQUENCIES[$cat['frequency']]) }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @if($tab === 'staff')
        <div class="flex flex-wrap gap-3 items-center mb-4">
            <label for="staff-search" class="sr-only">Buscar personal</label>
            <input id="staff-search" wire:model.live.debounce.300ms="search" type="text" placeholder="Nombre, cargo o cédula..."
                class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
            <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                <input type="checkbox" wire:model.live="showInactive" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                Mostrar inactivos
            </label>
        </div>

        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Persona</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Cargo</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pago</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Pagado hasta</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Adelantos pendientes</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($staffList as $member)
                        <tr wire:key="staff-{{ $member->id }}" class="hover:bg-gray-50 {{ $member->is_active ? '' : 'opacity-60' }}">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-800">{{ $member->name }}</div>
                                <div class="text-xs text-gray-500">
                                    @if($member->dni)C.I. {{ $member->dni }} · @endif
                                    {{ $member->user_id ? 'Usuario del sistema' : 'Sin cuenta' }}
                                    @unless($member->is_active) · <span class="font-semibold">Inactivo</span>@endunless
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                <div>{{ $member->position }}</div>
                                <div class="text-xs text-gray-500">{{ $member->categoryLabel() }}</div>
                            </td>
                            <td class="px-4 py-3 text-gray-700">
                                <div>{{ $member->frequencyLabel() }} · {{ $money($member->base_salary) }}</div>
                                @if($member->consultation_percentage !== null)
                                    <div class="text-xs text-indigo-700">+ {{ rtrim(rtrim(number_format($member->consultation_percentage, 2), '0'), '.') }}% por paciente atendido</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-700 whitespace-nowrap">
                                {{ $member->last_period_end ? \Carbon\Carbon::parse($member->last_period_end)->format('d/m/Y') : 'Sin pagos' }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap {{ $member->pending_advances > 0 ? 'text-amber-700 font-semibold' : 'text-gray-400' }}">
                                {{ $member->pending_advances > 0 ? $money($member->pending_advances) : '—' }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                <button type="button" wire:click="openPay({{ $member->id }})" @disabled(!$member->is_active)
                                    class="text-xs font-semibold px-2.5 py-1.5 rounded-md bg-indigo-600 text-white hover:bg-indigo-700 disabled:opacity-40 disabled:cursor-not-allowed focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Pagar</button>
                                <button type="button" wire:click="openAdvance({{ $member->id }})" @disabled(!$member->is_active)
                                    class="text-xs font-semibold px-2.5 py-1.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 disabled:opacity-40 disabled:cursor-not-allowed focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500">Adelanto</button>
                                <button type="button" wire:click="openStaff({{ $member->id }})"
                                    class="text-xs font-semibold px-2.5 py-1.5 rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Editar</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No hay personal que coincida.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="flex flex-wrap gap-3 items-end mb-4">
            <div>
                <label for="history-staff" class="block text-xs font-bold text-gray-500 uppercase mb-1">Persona</label>
                <select id="history-staff" wire:model.live="filterStaffId" class="rounded-md border-gray-300 shadow-sm text-sm">
                    <option value="">Todas</option>
                    @foreach($allStaff as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="history-month" class="block text-xs font-bold text-gray-500 uppercase mb-1">Mes del pago</label>
                <input id="history-month" type="month" wire:model.live="filterMonth" class="rounded-md border-gray-300 shadow-sm text-sm">
            </div>
            <p class="text-sm text-gray-600 ml-auto">Total del filtro: <strong>{{ $money($history->sum('net_amount')) }}</strong></p>
        </div>

        <div class="bg-white shadow rounded-lg overflow-x-auto">
            <table class="w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Folio</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Fecha</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Persona</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Concepto</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Neto</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($history as $payment)
                        <tr wire:key="pay-{{ $payment->id }}" class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-semibold text-gray-800 whitespace-nowrap">{{ $payment->folio() }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">{{ $payment->date->format('d/m/Y') }}</td>
                            <td class="px-4 py-3">{{ $payment->staffMember->name }}</td>
                            <td class="px-4 py-3 text-gray-700">
                                {{ $payment->typeLabel() }}@if($payment->periodLabel()) · {{ $payment->periodLabel() }}@endif
                                @if($payment->isAdvance())
                                    <div class="text-xs {{ $payment->settled_payment_id ? 'text-gray-500' : 'text-amber-700 font-semibold' }}">{{ $payment->settled_payment_id ? 'Descontado' : 'Pendiente por descontar' }}</div>
                                @endif
                                @if($payment->paymentLabel())<div class="text-xs text-gray-500">{{ $payment->paymentLabel() }}</div>@endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ $money($payment->net_amount) }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('staff-payments.print', $payment) }}" target="_blank"
                                    class="text-xs font-semibold px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Comprobante</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No hay pagos con esos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- Ficha de personal --}}
    @if($isStaffModalOpen)
        @php $editing = $staffId ? \App\Models\StaffMember::with('user')->find($staffId) : null; @endphp
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4 py-8">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="$set('isStaffModalOpen', false)"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg p-6" role="dialog" aria-modal="true" aria-labelledby="staff-title">
                    <h3 id="staff-title" class="text-lg font-semibold text-gray-900">{{ $editing ? 'Ficha de ' . $editing->name : 'Personal sin cuenta en el sistema' }}</h3>
                    @if($editing?->user_id)
                        <p class="text-xs text-gray-500 mt-1">Usuario del sistema: el nombre y la cédula se cambian en Usuarios.</p>
                    @endif
                    <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @unless($editing?->user_id)
                            <div class="sm:col-span-2">
                                <label for="sf-name" class="block text-sm font-medium text-gray-700">Nombre completo</label>
                                <input id="sf-name" type="text" wire:model="staffForm.name" class="{{ $input }}">
                                @error('staffForm.name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="sf-dni" class="block text-sm font-medium text-gray-700">Cédula <span class="font-normal text-gray-500">(opcional)</span></label>
                                <input id="sf-dni" type="text" wire:model="staffForm.dni" placeholder="V-12345678" class="{{ $input }}">
                                @error('staffForm.dni') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="sf-phone" class="block text-sm font-medium text-gray-700">Teléfono <span class="font-normal text-gray-500">(opcional)</span></label>
                                <x-phone-input id="sf-phone" wire:model="staffForm.phone" class="{{ $input }}" />
                                @error('staffForm.phone') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                        @endunless
                        <div>
                            <label for="sf-position" class="block text-sm font-medium text-gray-700">Cargo</label>
                            <input id="sf-position" type="text" wire:model="staffForm.position" list="sf-position-options" placeholder="Ej: Secretaria, Tesorero" class="{{ $input }}">
                            <datalist id="sf-position-options">
                                @foreach(array_keys(\App\Models\StaffMember::POSITIONS[$staffForm['category']] ?? []) as $suggestion)
                                    <option value="{{ $suggestion }}">
                                @endforeach
                            </datalist>
                            @error('staffForm.position') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="sf-category" class="block text-sm font-medium text-gray-700">Tipo de personal</label>
                            <select id="sf-category" wire:model.live="staffForm.category" aria-describedby="sf-category-help" class="{{ $input }}">
                                @foreach(\App\Models\StaffMember::CATEGORIES as $key => $cat)
                                    <option value="{{ $key }}">{{ $cat['label'] }}</option>
                                @endforeach
                            </select>
                            <p id="sf-category-help" class="text-xs text-gray-500 mt-1">{{ \App\Models\StaffMember::CATEGORIES[$staffForm['category']]['hint'] ?? '' }}</p>
                            @error('staffForm.category') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="sf-salary" class="block text-sm font-medium text-gray-700">Sueldo base {{ ['daily' => 'por día', 'biweekly' => 'por quincena', 'monthly' => 'por mes'][\App\Models\StaffMember::frequencyFor($staffForm['category'])] }} ($)</label>
                            <input id="sf-salary" type="number" step="0.01" min="0" inputmode="decimal" wire:model="staffForm.base_salary" class="{{ $input }}">
                            @error('staffForm.base_salary') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        @if($editing?->isDoctor())
                            <div>
                                <label for="sf-percentage" class="block text-sm font-medium text-gray-700">% de lo cobrado por paciente atendido</label>
                                <input id="sf-percentage" type="number" step="0.01" min="0" max="100" inputmode="decimal" wire:model="staffForm.consultation_percentage" placeholder="Ej: 40" aria-describedby="sf-percentage-help" class="{{ $input }}">
                                <p id="sf-percentage-help" class="text-xs text-gray-500 mt-1">Vacío si no cobra porcentaje. Puede tener sueldo base, porcentaje o ambos.</p>
                                @error('staffForm.consultation_percentage') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                        @endif
                        <label class="sm:col-span-2 inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" wire:model="staffForm.is_active" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            Activo (aparece en la lista para pagar)
                        </label>
                    </div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" wire:click="$set('isStaffModalOpen', false)" class="px-4 py-2 text-sm rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="button" wire:click="saveStaff" class="px-4 py-2 text-sm font-semibold rounded-md bg-indigo-600 text-white hover:bg-indigo-700">Guardar</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Pago del período --}}
    @if($payStaff && $preview)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4 py-8">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="closePay"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-2xl p-6" role="dialog" aria-modal="true" aria-labelledby="pay-title">
                    <h3 id="pay-title" class="text-lg font-semibold text-gray-900">Pagar a {{ $payStaff->name }}</h3>
                    <p class="text-sm text-gray-500">{{ $payStaff->position }} · {{ $payStaff->categoryLabel() }} · pago {{ mb_strtolower($payStaff->frequencyLabel()) }}</p>

                    @error('pay') <div class="mt-3 p-3 rounded-md bg-red-50 border border-red-200 text-sm text-red-800" role="alert">{{ $message }}</div> @enderror

                    <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="pay-start" class="block text-sm font-medium text-gray-700">Período desde</label>
                            <input id="pay-start" type="date" wire:model.live="pay.period_start" class="{{ $input }}">
                            @error('pay.period_start') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="pay-end" class="block text-sm font-medium text-gray-700">Hasta</label>
                            <input id="pay-end" type="date" wire:model.live="pay.period_end" class="{{ $input }}">
                            @error('pay.period_end') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="pay-base" class="block text-sm font-medium text-gray-700">Sueldo base ($)</label>
                            <input id="pay-base" type="number" step="0.01" min="0" inputmode="decimal" wire:model.live.debounce.400ms="pay.base_amount" class="{{ $input }}">
                            @error('pay.base_amount') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if($payStaff->isDoctor() && $payStaff->consultation_percentage !== null)
                        <div class="mt-3 p-3 rounded-md bg-indigo-50 border border-indigo-100 text-sm text-indigo-900">
                            Honorarios: {{ rtrim(rtrim(number_format($preview['commission']['percentage'], 2), '0'), '.') }}% de
                            {{ $preview['commission']['count'] }} paciente(s) atendido(s) y cobrado(s) en el período ({{ $money($preview['commission']['total']) }})
                            = <strong>{{ $money($preview['commission']['amount']) }}</strong>
                        </div>
                    @endif

                    @foreach(['bonuses' => ['Bonos', 'Ej: Guardia nocturna, horas extra', '+ Bono'], 'deductions' => ['Deducciones', 'Ej: Falta del 03/12, préstamo', '+ Deducción']] as $kind => [$title, $placeholder, $addLabel])
                        <div class="mt-4">
                            <div class="flex justify-between items-center">
                                <p class="text-sm font-semibold text-gray-700">{{ $title }}</p>
                                <button type="button" wire:click="addPayItem('{{ $kind }}')" class="text-xs font-semibold px-2.5 py-1 rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">{{ $addLabel }}</button>
                            </div>
                            @foreach($pay[$kind] as $i => $item)
                                <div wire:key="{{ $kind }}-{{ $i }}" class="mt-2 grid grid-cols-12 gap-2 items-start">
                                    <div class="col-span-7">
                                        <label for="{{ $kind }}-{{ $i }}-desc" class="sr-only">Concepto</label>
                                        <input id="{{ $kind }}-{{ $i }}-desc" type="text" wire:model="pay.{{ $kind }}.{{ $i }}.description" placeholder="{{ $placeholder }}" class="block w-full rounded-md border-gray-300 shadow-sm text-sm">
                                        @error("pay.$kind.$i.description") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-span-4">
                                        <label for="{{ $kind }}-{{ $i }}-amount" class="sr-only">Monto</label>
                                        <input id="{{ $kind }}-{{ $i }}-amount" type="number" step="0.01" min="0.01" inputmode="decimal" wire:model.live.debounce.400ms="pay.{{ $kind }}.{{ $i }}.amount" placeholder="0.00" class="block w-full rounded-md border-gray-300 shadow-sm text-sm">
                                        @error("pay.$kind.$i.amount") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    <button type="button" wire:click="removePayItem('{{ $kind }}', {{ $i }})" class="col-span-1 py-2 text-gray-400 hover:text-red-600" aria-label="Quitar">✕</button>
                                </div>
                            @endforeach
                        </div>
                    @endforeach

                    @if($preview['advances']->isNotEmpty())
                        <div class="mt-4 p-3 rounded-md bg-amber-50 border border-amber-200 text-sm text-amber-900">
                            <p class="font-semibold">Adelantos que se descuentan en este pago:</p>
                            <ul class="mt-1 list-disc list-inside">
                                @foreach($preview['advances'] as $adv)
                                    <li>{{ $adv->folio() }} del {{ $adv->date->format('d/m/Y') }}: {{ $money($adv->net_amount) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <dl class="mt-4 rounded-md border border-gray-200 divide-y divide-gray-100 text-sm">
                        <div class="flex justify-between px-3 py-1.5"><dt>Sueldo base</dt><dd>{{ $money($preview['base']) }}</dd></div>
                        @if($preview['commission']['amount'] > 0)<div class="flex justify-between px-3 py-1.5"><dt>Honorarios por consultas</dt><dd>{{ $money($preview['commission']['amount']) }}</dd></div>@endif
                        @if($preview['bonus'] > 0)<div class="flex justify-between px-3 py-1.5"><dt>Bonos</dt><dd>+ {{ $money($preview['bonus']) }}</dd></div>@endif
                        @if($preview['deduction'] > 0)<div class="flex justify-between px-3 py-1.5 text-red-700"><dt>Deducciones</dt><dd>− {{ $money($preview['deduction']) }}</dd></div>@endif
                        @if($preview['advancesTotal'] > 0)<div class="flex justify-between px-3 py-1.5 text-amber-800"><dt>Adelantos</dt><dd>− {{ $money($preview['advancesTotal']) }}</dd></div>@endif
                        <div class="flex justify-between px-3 py-2 font-bold text-base {{ $preview['net'] < 0 ? 'text-red-700' : 'text-gray-900' }}"><dt>Neto a pagar</dt><dd>{{ $money($preview['net']) }}</dd></div>
                    </dl>

                    <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="pay-method" class="block text-sm font-medium text-gray-700">Método de pago</label>
                            <select id="pay-method" wire:model.live="pay.payment_method" class="{{ $input }}">
                                @foreach(\App\Models\SupplyOrder::PAYMENT_METHODS as $method)
                                    <option value="{{ $method }}">{{ $method }}</option>
                                @endforeach
                            </select>
                            @error('pay.payment_method') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        @if(in_array($pay['payment_method'], \App\Models\SupplyOrder::METHODS_WITH_REFERENCE, true))
                            <div>
                                <label for="pay-reference" class="block text-sm font-medium text-gray-700">N° de {{ $pay['payment_method'] === 'Pago Móvil' ? 'pago móvil' : 'transferencia' }}</label>
                                <input id="pay-reference" type="text" wire:model="pay.payment_reference" class="{{ $input }}">
                                @error('pay.payment_reference') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                        @endif
                        <div>
                            <label for="pay-date" class="block text-sm font-medium text-gray-700">Fecha del pago</label>
                            <input id="pay-date" type="date" wire:model="pay.date" max="{{ today(config('app.local_timezone'))->format('Y-m-d') }}" class="{{ $input }}">
                            @error('pay.date') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="pay-notes" class="block text-sm font-medium text-gray-700">Observaciones <span class="font-normal text-gray-500">(opcional)</span></label>
                        <textarea id="pay-notes" wire:model="pay.notes" rows="2" class="{{ $input }}"></textarea>
                    </div>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" wire:click="closePay" class="px-4 py-2 text-sm rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="button" wire:click="savePay" class="px-4 py-2 text-sm font-semibold rounded-md bg-indigo-600 text-white hover:bg-indigo-700">Registrar pago</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Adelanto --}}
    @if($advanceStaff)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4 py-8">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="closeAdvance"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-md p-6" role="dialog" aria-modal="true" aria-labelledby="advance-title">
                    <h3 id="advance-title" class="text-lg font-semibold text-gray-900">Adelanto a {{ $advanceStaff->name }}</h3>
                    <p class="text-sm text-gray-500">Sale de Caja hoy y se descuenta solo en su siguiente pago.</p>
                    @error('advance') <div class="mt-3 p-3 rounded-md bg-red-50 border border-red-200 text-sm text-red-800" role="alert">{{ $message }}</div> @enderror
                    <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="adv-amount" class="block text-sm font-medium text-gray-700">Monto ($)</label>
                            <input id="adv-amount" type="number" step="0.01" min="0.01" inputmode="decimal" wire:model="advance.amount" class="{{ $input }}">
                            @error('advance.amount') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="adv-date" class="block text-sm font-medium text-gray-700">Fecha</label>
                            <input id="adv-date" type="date" wire:model="advance.date" max="{{ today(config('app.local_timezone'))->format('Y-m-d') }}" class="{{ $input }}">
                            @error('advance.date') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label for="adv-method" class="block text-sm font-medium text-gray-700">Método de pago</label>
                            <select id="adv-method" wire:model.live="advance.payment_method" class="{{ $input }}">
                                @foreach(\App\Models\SupplyOrder::PAYMENT_METHODS as $method)
                                    <option value="{{ $method }}">{{ $method }}</option>
                                @endforeach
                            </select>
                            @error('advance.payment_method') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                        </div>
                        @if(in_array($advance['payment_method'], \App\Models\SupplyOrder::METHODS_WITH_REFERENCE, true))
                            <div>
                                <label for="adv-reference" class="block text-sm font-medium text-gray-700">N° de {{ $advance['payment_method'] === 'Pago Móvil' ? 'pago móvil' : 'transferencia' }}</label>
                                <input id="adv-reference" type="text" wire:model="advance.payment_reference" class="{{ $input }}">
                                @error('advance.payment_reference') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                        @endif
                        <div class="sm:col-span-2">
                            <label for="adv-notes" class="block text-sm font-medium text-gray-700">Motivo <span class="font-normal text-gray-500">(opcional)</span></label>
                            <input id="adv-notes" type="text" wire:model="advance.notes" class="{{ $input }}">
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" wire:click="closeAdvance" class="px-4 py-2 text-sm rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="button" wire:click="saveAdvance" class="px-4 py-2 text-sm font-semibold rounded-md bg-amber-600 text-white hover:bg-amber-700">Registrar adelanto</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Confirmación --}}
    @if($savedPayment)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="closeSaved"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-sm p-6 text-center" role="dialog" aria-modal="true">
                    <h3 class="text-lg font-semibold text-gray-900">{{ $savedPayment->typeLabel() }} {{ $savedPayment->folio() }} registrado</h3>
                    <p class="text-sm text-gray-600 mt-1">{{ $savedPayment->staffMember->name }}: <strong>{{ $money($savedPayment->net_amount) }}</strong></p>
                    <p class="text-sm text-gray-500 mt-1">
                        {{ $savedPayment->cash_movement_id ? 'Egreso registrado en Caja · ' . $savedPayment->paymentLabel() : 'Los adelantos cubrieron el pago: no sale dinero de Caja.' }}
                    </p>
                    <div class="mt-5 flex justify-center gap-2">
                        <button wire:click="closeSaved" class="px-4 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cerrar</button>
                        <a href="{{ route('staff-payments.print', $savedPayment) }}" target="_blank"
                            class="px-4 py-2 text-sm font-semibold rounded-md bg-indigo-600 text-white hover:bg-indigo-700">Imprimir comprobante</a>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
