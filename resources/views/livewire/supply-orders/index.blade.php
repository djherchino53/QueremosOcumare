<?php
use Livewire\Volt\Component;
use App\Actions\RegisterSupplyOrder;
use App\Models\Supply;
use App\Models\SupplyBatch;
use App\Models\SupplyOrder;
use Illuminate\Support\Facades\Auth;

new class extends Component {
    public string $filterType = '';
    public string $search = '';

    // Formulario de nueva orden
    public bool $isFormOpen = false;
    public string $type = SupplyOrder::TYPE_IN;
    public string $reason = '';
    public $counterpart, $reference, $notes, $date;
    // Monto de la orden: en una compra es obligatorio, lleva pago y se registra como egreso en Caja;
    // en las demás (donación, ajuste, vencimiento...) es un valor de referencia opcional.
    public $total_amount;
    public string $payment_method = 'Efectivo';
    public $payment_reference;
    /** @var array<int, array{supply_id: mixed, quantity: mixed, lot_number: ?string, expiration_date: ?string, supply_batch_id: mixed}> */
    public array $lines = [];

    public ?int $savedOrderId = null;

    // Alta rápida de un insumo que aún no está en el catálogo (solo en órdenes de entrada).
    public bool $showNewSupply = false;
    public ?int $newSupplyLine = null;
    public array $newSupply = [];
    public ?string $newSupplyNotice = null;

    // Filtro por tipo de la lista de insumos de las líneas ('' = todos, 'none' = sin clasificar).
    public string $lineTypeFilter = '';

    /** Inventario es solo de administración (también al llamar acciones sin pasar por la ruta). */
    public function boot()
    {
        abort_unless(in_array(Auth::user()?->role, ['super_admin', 'admin'], true), 403);
    }

    public function mount()
    {
        $new = request()->query('nueva');
        if (in_array($new, [SupplyOrder::TYPE_IN, SupplyOrder::TYPE_OUT], true)) {
            $this->openForm($new);
        }
    }

    public function with()
    {
        $orders = SupplyOrder::with('user')
            ->withCount('items')->withSum('items', 'quantity')
            ->when($this->filterType, fn ($q) => $q->where('type', $this->filterType))
            ->when($this->search, fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('counterpart', '%' . $this->search . '%')
                ->orWhereLike('reference', '%' . $this->search . '%')
                ->orWhereLike('payment_reference', '%' . $this->search . '%')
                ->orWhereLike('notes', '%' . $this->search . '%')))
            ->latest('date')->latest('id')
            ->limit(100)
            ->get();

        $supplyIds = collect($this->lines)->pluck('supply_id')->filter()->unique();

        return [
            'orders' => $orders,
            // Los ya elegidos en alguna línea se mantienen en la lista aunque no sean del tipo filtrado.
            'supplies' => $this->isFormOpen
                ? Supply::when($this->lineTypeFilter !== '', fn ($q) => $q->where(fn ($q) => $q
                        ->where(fn ($q) => $this->lineTypeFilter === 'none' ? $q->whereNull('type') : $q->where('type', $this->lineTypeFilter))
                        ->orWhereIn('id', $supplyIds)))
                    ->orderBy('name')->get(['id', 'name', 'type', 'strength', 'strength_unit', 'quantity'])
                : collect(),
            // Lotes con existencia de los insumos elegidos, para escoger de cuál sale (opcional).
            'batchesBySupply' => $this->isFormOpen && $this->type === SupplyOrder::TYPE_OUT
                ? SupplyBatch::whereIn('supply_id', $supplyIds)->where('quantity', '>', 0)
                    ->orderByRaw('expiration_date is null')->orderBy('expiration_date')->get()->groupBy('supply_id')
                : collect(),
            'savedOrder' => $this->savedOrderId ? SupplyOrder::find($this->savedOrderId) : null,
        ];
    }

    private function authorizeManage(): void
    {
        abort_unless(in_array(Auth::user()->role, ['super_admin', 'admin']), 403);
    }

    public function openForm(string $type)
    {
        $this->authorizeManage();
        abort_unless(in_array($type, [SupplyOrder::TYPE_IN, SupplyOrder::TYPE_OUT], true), 404);

        $this->reset(['reason', 'counterpart', 'reference', 'notes', 'lines', 'savedOrderId', 'total_amount', 'payment_method', 'payment_reference',
            'showNewSupply', 'newSupplyLine', 'newSupply', 'newSupplyNotice', 'lineTypeFilter']);
        $this->resetValidation();
        $this->type = $type;
        $this->date = today(config('app.local_timezone'))->format('Y-m-d');
        $this->addLine();
        $this->isFormOpen = true;
    }

    public function closeForm()
    {
        $this->isFormOpen = false;
    }

    public function addLine()
    {
        $this->lines[] = ['supply_id' => '', 'quantity' => 1, 'lot_number' => '', 'expiration_date' => '', 'supply_batch_id' => ''];
    }

    public function removeLine(int $index)
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        $this->newSupplyLine = null; // las líneas se renumeran: el insumo nuevo irá a la primera vacía
    }

    /** Abre el alta de insumo; $line es la línea donde quedará elegido (si no, la primera vacía). */
    public function openNewSupply(?int $line = null): void
    {
        $this->authorizeManage();
        abort_unless($this->type === SupplyOrder::TYPE_IN, 404);

        // Si hay un tipo filtrado, el insumo nuevo empieza con ese tipo.
        $presetType = array_key_exists($this->lineTypeFilter, Supply::TYPES) ? $this->lineTypeFilter : '';
        $this->newSupply = ['name' => '', 'type' => $presetType, 'active_ingredient' => '', 'strength' => '', 'strength_unit' => 'mg', 'min_stock' => 10, 'description' => ''];
        $this->newSupplyLine = $line !== null && isset($this->lines[$line]) ? $line : null;
        $this->newSupplyNotice = null;
        $this->resetErrorBag(array_map(fn ($f) => "newSupply.$f", array_keys($this->newSupply)));
        $this->showNewSupply = true;
    }

    public function cancelNewSupply(): void
    {
        $this->showNewSupply = false;
        $this->resetErrorBag(array_map(fn ($f) => "newSupply.$f", array_keys($this->newSupply)));
    }

    public function updatedNewSupplyType(): void
    {
        $this->resetErrorBag(['newSupply.active_ingredient', 'newSupply.strength', 'newSupply.strength_unit']);
    }

    /** Crea el insumo (sin existencia; la trae esta orden) y lo deja elegido en la línea. */
    public function createSupply(): void
    {
        $this->authorizeManage();
        abort_unless($this->type === SupplyOrder::TYPE_IN && $this->showNewSupply, 404);
        $this->resetErrorBag(array_map(fn ($f) => "newSupply.$f", array_keys($this->newSupply)));

        $this->validate(
            Supply::validationRules($this->newSupply['type'] ?? null, 'newSupply.'),
            Supply::validationMessages('newSupply.'),
        );

        if ($existing = Supply::sameName($this->newSupply['name'])) {
            $this->addError('newSupply.name', "Ya existe \"{$existing->name}\" en el catálogo: elíjalo en la lista en vez de crearlo de nuevo.");
            return;
        }

        $supply = Supply::create(Supply::attributesFromForm($this->newSupply) + ['quantity' => 0]);

        $line = $this->newSupplyLine
            ?? collect($this->lines)->search(fn ($l) => blank($l['supply_id']));
        if ($line === false || !isset($this->lines[$line])) {
            $this->addLine();
            $line = array_key_last($this->lines);
        }
        $this->lines[$line]['supply_id'] = $supply->id;
        $this->lines[$line]['supply_batch_id'] = '';
        $this->resetErrorBag("lines.$line.supply_id");

        $this->showNewSupply = false;
        $this->newSupplyLine = null;
        $this->newSupplyNotice = "Insumo \"{$supply->name}\" ({$supply->typeLabel()}) creado y agregado a la orden.";
    }

    private function isPurchase(): bool
    {
        return $this->type === SupplyOrder::TYPE_IN && $this->reason === 'compra';
    }

    /** Al cambiar de motivo cambian las reglas del monto y del pago: se quitan sus avisos viejos. */
    public function updatedReason(): void
    {
        $this->resetErrorBag(['total_amount', 'payment_method', 'payment_reference']);
    }

    public function updatedPaymentMethod(): void
    {
        $this->resetErrorBag(['payment_method', 'payment_reference']);
        if (!in_array($this->payment_method, SupplyOrder::METHODS_WITH_REFERENCE, true)) {
            $this->payment_reference = null;
        }
    }

    public function updatedLines($value, $key)
    {
        // Al cambiar de insumo se olvida el lote elegido del anterior.
        [$index, $field] = array_pad(explode('.', $key), 2, null);
        if ($field === 'supply_id') {
            $this->lines[$index]['supply_batch_id'] = '';
        }
    }

    protected function rules()
    {
        $isEntry = $this->type === SupplyOrder::TYPE_IN;

        return [
            'type' => 'required|in:in,out',
            'reason' => 'required|in:' . implode(',', array_keys(SupplyOrder::REASONS[$this->type] ?? [])),
            'counterpart' => (in_array($this->reason, ['compra', 'donacion', 'traslado']) ? 'required' : 'nullable') . '|string|max:255',
            'reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
            'date' => 'required|date|before_or_equal:' . today(config('app.local_timezone'))->format('Y-m-d'),
            'lines' => 'required|array|min:1',
            'lines.*.supply_id' => 'required|exists:supplies,id',
            'lines.*.quantity' => 'required|integer|min:1',
            'lines.*.lot_number' => 'nullable|string|max:100',
            'lines.*.expiration_date' => $isEntry ? 'nullable|date' : 'nullable',
            'lines.*.supply_batch_id' => 'nullable|exists:supply_batches,id',
            'total_amount' => ($this->isPurchase() ? 'required' : 'nullable') . '|numeric|min:0.01|max:99999999.99',
        ] + ($this->isPurchase() ? [
            'payment_method' => 'required|in:' . implode(',', SupplyOrder::PAYMENT_METHODS),
            'payment_reference' => (in_array($this->payment_method, SupplyOrder::METHODS_WITH_REFERENCE, true) ? 'required' : 'nullable') . '|string|max:100',
        ] : []);
    }

    protected function messages()
    {
        return [
            'total_amount.required' => 'Indique el monto total de la compra.',
            'total_amount.numeric' => 'El monto debe ser un número (ej. 150.50).',
            'total_amount.min' => 'El monto debe ser mayor que cero.',
            'total_amount.max' => 'El monto es demasiado grande.',
            'payment_method.required' => 'Indique el método de pago.',
            'payment_method.in' => 'Elija Efectivo, Pago Móvil o Transferencia.',
            'payment_reference.required' => "Indique el número de referencia del {$this->payment_method}.",
            'payment_reference.max' => 'El número de referencia no puede pasar de 100 caracteres.',
        ];
    }

    protected function validationAttributes()
    {
        return [
            'reason' => 'motivo',
            'counterpart' => SupplyOrder::COUNTERPART_LABELS[$this->reason] ?? 'contraparte',
            'date' => 'fecha',
            'lines' => 'medicamentos',
            'lines.*.supply_id' => 'insumo',
            'lines.*.quantity' => 'cantidad',
            'lines.*.expiration_date' => 'vencimiento',
        ];
    }

    public function save(RegisterSupplyOrder $register)
    {
        $this->authorizeManage();
        $this->resetErrorBag();
        $this->validate();

        // Los medicamentos entran siempre con su fecha de vencimiento.
        if ($this->type === SupplyOrder::TYPE_IN) {
            $medications = Supply::whereIn('id', collect($this->lines)->pluck('supply_id')->filter())
                ->where('type', Supply::TYPE_MEDICATION)->pluck('name', 'id');
            foreach ($this->lines as $i => $line) {
                if (isset($medications[$line['supply_id']]) && blank($line['expiration_date'])) {
                    $this->addError("lines.$i.expiration_date", "Indique el vencimiento: {$medications[$line['supply_id']]} es un medicamento.");
                }
            }
            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }
        }

        try {
            $order = $register([
                'type' => $this->type,
                'reason' => $this->reason,
                'counterpart' => $this->counterpart,
                'reference' => $this->reference,
                'notes' => $this->notes,
                'date' => $this->date,
                'total_amount' => $this->total_amount,
                'payment_method' => $this->isPurchase() ? $this->payment_method : null,
                'payment_reference' => $this->isPurchase() ? $this->payment_reference : null,
            ], $this->lines, Auth::user());
        } catch (\DomainException $e) {
            $this->addError('lines', $e->getMessage());
            return;
        }

        $this->isFormOpen = false;
        $this->savedOrderId = $order->id;
    }

    public function closeSaved()
    {
        $this->savedOrderId = null;
    }
};
?>

<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <div>
            <h1 class="text-xl md:text-3xl font-bold text-gray-800">Órdenes de Entrada y Salida</h1>
            <p class="text-sm text-gray-500">Incorporación y desincorporación de medicamentos e insumos, por lote.</p>
        </div>
        <div class="flex flex-wrap gap-2 items-center">
            <select wire:model.live="filterType"
                class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                <option value="">Todas</option>
                <option value="in">Entradas</option>
                <option value="out">Salidas</option>
            </select>
            <input wire:model.live="search" type="text" placeholder="Proveedor, referencia..."
                class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
            <button wire:click="openForm('in')" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition font-semibold">+ Orden de entrada</button>
            <button wire:click="openForm('out')" class="bg-orange-600 text-white px-4 py-2 rounded-md hover:bg-orange-700 transition font-semibold">− Orden de salida</button>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow overflow-x-auto border border-gray-200">
        <table class="w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Orden</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Motivo</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Origen / Destino</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase tracking-wider">Unidades</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Registró</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse($orders as $order)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $order->isEntry() ? 'bg-blue-100 text-blue-800' : 'bg-orange-100 text-orange-800' }}">
                                {{ $order->isEntry() ? 'ENTRADA' : 'SALIDA' }}
                            </span>
                            <div class="font-semibold text-gray-800 mt-1">{{ $order->folio() }}</div>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-700">{{ $order->date->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-gray-700">{{ $order->reasonLabel() }}</td>
                        <td class="px-4 py-3 text-gray-700">
                            {{ $order->counterpart ?: '—' }}
                            @if($order->reference)<div class="text-xs text-gray-500">{{ $order->isPurchase() ? 'Factura' : 'Ref.' }} {{ $order->reference }}</div>@endif
                            @if($order->total_amount !== null)
                                <div class="text-xs font-semibold text-gray-700">{{ '$' . number_format($order->total_amount, 2) . ($order->paymentLabel() ? ' · ' . $order->paymentLabel() : '') }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center font-semibold">{{ (int) $order->items_sum_quantity }}</td>
                        <td class="px-4 py-3 whitespace-nowrap text-gray-600">{{ $order->user->name }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('supply-orders.print', $order) }}" target="_blank"
                                class="text-xs font-semibold px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Ver / Imprimir</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">No hay órdenes registradas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Confirmación tras guardar --}}
    @if($savedOrder)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="closeSaved"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-sm p-6 text-center">
                    <h3 class="text-lg font-semibold text-gray-900">{{ $savedOrder->typeLabel() }} {{ $savedOrder->folio() }} registrada</h3>
                    <p class="text-sm text-gray-500 mt-1">El inventario ya fue actualizado.</p>
                    @if($savedOrder->cash_movement_id)
                        <p class="text-sm text-gray-700 mt-1">
                            Egreso registrado en Caja: <strong>${{ number_format($savedOrder->total_amount, 2) }}</strong> · {{ $savedOrder->paymentLabel() }}
                        </p>
                    @endif
                    <div class="mt-5 flex justify-center gap-2">
                        <button wire:click="closeSaved" class="px-4 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cerrar</button>
                        <a href="{{ route('supply-orders.print', $savedOrder) }}" target="_blank"
                            class="px-4 py-2 text-sm font-semibold rounded-md bg-indigo-600 text-white hover:bg-indigo-700">Imprimir orden</a>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Formulario de nueva orden --}}
    @if($isFormOpen)
        @php
            $isEntry = $type === 'in';
            $counterpartLabel = \App\Models\SupplyOrder::COUNTERPART_LABELS[$reason] ?? null;
        @endphp
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeForm"></div>
                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-3xl sm:w-full">
                    <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg font-semibold {{ $isEntry ? 'text-blue-800' : 'text-orange-800' }}">
                            {{ $isEntry ? 'Nueva orden de entrada (incorporación)' : 'Nueva orden de salida (desincorporación)' }}
                        </h3>

                        <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Motivo</label>
                                <select wire:model.live="reason"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    <option value="">Seleccione</option>
                                    @foreach(\App\Models\SupplyOrder::REASONS[$type] as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('reason') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Fecha</label>
                                <input type="date" wire:model="date" max="{{ today(config('app.local_timezone'))->format('Y-m-d') }}"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                @error('date') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="order-reference" class="block text-sm font-medium text-gray-700">{{ $reason === 'compra' ? 'N° de factura' : 'N° de factura / acta / guía' }}</label>
                                <input id="order-reference" type="text" wire:model="reference" placeholder="Opcional"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            </div>
                            @if($counterpartLabel)
                                <div class="sm:col-span-3">
                                    <label class="block text-sm font-medium text-gray-700">{{ $counterpartLabel }}</label>
                                    <input type="text" wire:model="counterpart"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    @error('counterpart') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                            @endif
                            @unless($isEntry && $reason === 'compra')
                                <div>
                                    <label for="order-total" class="block text-sm font-medium text-gray-700">Monto ($) <span class="font-normal text-gray-500">(opcional)</span></label>
                                    <input id="order-total" type="number" step="0.01" min="0.01" inputmode="decimal" wire:model="total_amount" placeholder="0.00"
                                        aria-describedby="order-total-help"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    <p id="order-total-help" class="text-xs text-gray-500 mt-1">Valor de referencia de la orden; no se registra en Caja.</p>
                                    @error('total_amount') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                            @endunless
                        </div>

                        {{-- Pago de la compra: se registra también como egreso en Caja --}}
                        @if($isEntry && $reason === 'compra')
                            <fieldset class="mt-4 border border-blue-200 bg-blue-50/40 rounded-lg p-3">
                                <legend class="px-1 text-sm font-semibold text-gray-700">Pago de la compra</legend>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                    <div>
                                        <label for="order-total" class="block text-sm font-medium text-gray-700">Monto total ($)</label>
                                        <input id="order-total" type="number" step="0.01" min="0.01" inputmode="decimal" wire:model="total_amount" placeholder="0.00"
                                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        @error('total_amount') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    <div>
                                        <label for="order-payment-method" class="block text-sm font-medium text-gray-700">Método de pago</label>
                                        <select id="order-payment-method" wire:model.live="payment_method"
                                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @foreach(\App\Models\SupplyOrder::PAYMENT_METHODS as $method)
                                                <option value="{{ $method }}">{{ $method }}</option>
                                            @endforeach
                                        </select>
                                        @error('payment_method') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    @if(in_array($payment_method, \App\Models\SupplyOrder::METHODS_WITH_REFERENCE, true))
                                        <div>
                                            <label for="order-payment-reference" class="block text-sm font-medium text-gray-700">N° de {{ $payment_method === 'Pago Móvil' ? 'pago móvil' : 'transferencia' }}</label>
                                            <input id="order-payment-reference" type="text" wire:model="payment_reference" placeholder="Referencia de la operación"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error('payment_reference') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                    @endif
                                </div>
                                <p class="mt-2 text-xs text-gray-500">Al registrar la orden, este pago se anota como egreso en Caja ("Compra de Insumos").</p>
                            </fieldset>
                        @endif

                        {{-- Líneas --}}
                        <div class="mt-4 border border-gray-200 rounded-lg p-3">
                            <div class="flex justify-between items-center mb-2">
                                <p class="text-sm font-semibold text-gray-700">Medicamentos e insumos</p>
                                <div class="flex flex-wrap items-center gap-2">
                                    <label for="line-type-filter" class="text-xs font-medium text-gray-600">Tipo</label>
                                    <select id="line-type-filter" wire:model.live="lineTypeFilter"
                                        class="rounded-md border-gray-300 shadow-sm text-xs py-1.5 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        <option value="">Todos</option>
                                        @foreach(\App\Models\Supply::TYPES as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                        <option value="none">Sin clasificar</option>
                                    </select>
                                    @if($isEntry)
                                        <button type="button" wire:click="openNewSupply"
                                            class="text-xs font-semibold px-2.5 py-1.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">+ Nuevo insumo</button>
                                    @endif
                                    <button type="button" wire:click="addLine"
                                        class="text-xs font-semibold px-2.5 py-1.5 rounded-md bg-gray-50 text-gray-700 border border-gray-200 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">+ Agregar línea</button>
                                </div>
                            </div>
                            @if($newSupplyNotice)
                                <p class="text-xs px-2 py-1.5 mb-2 rounded bg-green-50 text-green-800 border border-green-200" role="status">{{ $newSupplyNotice }}</p>
                            @endif

                            @if($isEntry && $showNewSupply)
                                @php $nsMedication = ($newSupply['type'] ?? '') === \App\Models\Supply::TYPE_MEDICATION; @endphp
                                <div class="mb-3 p-3 rounded-lg border border-blue-200 bg-blue-50/50 space-y-3" role="group" aria-labelledby="ns-title">
                                    <div>
                                        <p id="ns-title" class="text-sm font-semibold text-blue-900">Nuevo insumo</p>
                                        <p class="text-xs text-gray-600">Se agrega al catálogo de Control de Insumos sin existencia; su stock entra con esta orden.</p>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label for="ns-name" class="block text-xs font-medium text-gray-700">Nombre</label>
                                            <input id="ns-name" type="text" wire:model="newSupply.name" placeholder="Ej: Amoxicilina 500 mg cápsulas"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error('newSupply.name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                        <div>
                                            <label for="ns-type" class="block text-xs font-medium text-gray-700">Tipo</label>
                                            <select id="ns-type" wire:model.live="newSupply.type"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                <option value="">Seleccione…</option>
                                                @foreach(\App\Models\Supply::TYPES as $key => $label)
                                                    <option value="{{ $key }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            @error('newSupply.type') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                        @if($nsMedication)
                                            <div>
                                                <label for="ns-ingredient" class="block text-xs font-medium text-gray-700">Principio activo</label>
                                                <input id="ns-ingredient" type="text" wire:model="newSupply.active_ingredient" placeholder="Ej: Amoxicilina"
                                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                @error('newSupply.active_ingredient') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                            </div>
                                            <div class="grid grid-cols-3 gap-2">
                                                <div class="col-span-2">
                                                    <label for="ns-strength" class="block text-xs font-medium text-gray-700">Concentración</label>
                                                    <input id="ns-strength" type="number" step="0.01" min="0" inputmode="decimal" wire:model="newSupply.strength" placeholder="Ej: 500"
                                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                </div>
                                                <div>
                                                    <label for="ns-unit" class="block text-xs font-medium text-gray-700">Unidad</label>
                                                    <select id="ns-unit" wire:model="newSupply.strength_unit"
                                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                        @foreach(\App\Models\Supply::STRENGTH_UNITS as $unit)
                                                            <option value="{{ $unit }}">{{ $unit }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-span-3">
                                                    @error('newSupply.strength') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                                    @error('newSupply.strength_unit') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                                </div>
                                            </div>
                                            <p class="sm:col-span-2 text-xs text-blue-800">Es medicamento: en esta orden deberá indicar la fecha de vencimiento de su lote.</p>
                                        @endif
                                        <div>
                                            <label for="ns-min" class="block text-xs font-medium text-gray-700">Stock mínimo para reposición</label>
                                            <input id="ns-min" type="number" min="0" step="1" wire:model="newSupply.min_stock"
                                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error('newSupply.min_stock') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" wire:click="cancelNewSupply"
                                            class="px-3 py-1.5 text-xs font-medium rounded-md border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">Cancelar</button>
                                        <button type="button" wire:click="createSupply"
                                            class="px-3 py-1.5 text-xs font-semibold rounded-md bg-blue-600 text-white hover:bg-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">Crear y agregar a la orden</button>
                                    </div>
                                </div>
                            @endif
                            @if(!$isEntry)
                                <p class="text-xs text-gray-500 mb-2">Si no eliges lote, se descuenta primero el que vence antes.</p>
                            @endif

                            @foreach($lines as $i => $line)
                                <div wire:key="line-{{ $i }}" class="grid grid-cols-12 gap-2 items-start py-2 border-t border-gray-100">
                                    <div class="col-span-12 sm:col-span-5">
                                        <span class="text-[10px] font-bold uppercase text-gray-500">Insumo</span>
                                        <select wire:model.live="lines.{{ $i }}.supply_id"
                                            class="block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            <option value="">Seleccione</option>
                                            @foreach($supplies as $supply)
                                                <option value="{{ $supply->id }}">{{ $supply->name }}{{ $supply->isMedication() && $supply->strengthLabel() && !str_contains(mb_strtolower($supply->name), mb_strtolower($supply->strengthLabel())) ? ' ' . $supply->strengthLabel() : '' }}{{ $isEntry ? '' : ' (existencia: ' . $supply->quantity . ')' }}</option>
                                            @endforeach
                                        </select>
                                        @if($isEntry && !$line['supply_id'])
                                            <button type="button" wire:click="openNewSupply({{ $i }})"
                                                class="mt-0.5 text-[11px] font-semibold text-blue-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 rounded">¿No está en la lista? Crear insumo</button>
                                        @endif
                                        @error("lines.$i.supply_id") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-span-4 sm:col-span-2">
                                        <span class="text-[10px] font-bold uppercase text-gray-500">Cantidad</span>
                                        <input type="number" min="1" wire:model="lines.{{ $i }}.quantity"
                                            class="block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        @error("lines.$i.quantity") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    @if($isEntry)
                                        <div class="col-span-4 sm:col-span-2">
                                            <span class="text-[10px] font-bold uppercase text-gray-500">Lote</span>
                                            <input type="text" wire:model="lines.{{ $i }}.lot_number" placeholder="Opcional"
                                                class="block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        </div>
                                        <div class="col-span-3 sm:col-span-2">
                                            <span class="text-[10px] font-bold uppercase text-gray-500">Vence</span>
                                            <input type="date" wire:model="lines.{{ $i }}.expiration_date"
                                                class="block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                            @error("lines.$i.expiration_date") <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                        </div>
                                    @else
                                        <div class="col-span-7 sm:col-span-4">
                                            <span class="text-[10px] font-bold uppercase text-gray-500">Lote</span>
                                            <select wire:model="lines.{{ $i }}.supply_batch_id" @disabled(!$line['supply_id'])
                                                class="block w-full rounded-md border-gray-300 shadow-sm text-sm disabled:bg-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                <option value="">Automático (vence primero)</option>
                                                @foreach($batchesBySupply[$line['supply_id']] ?? [] as $batch)
                                                    <option value="{{ $batch->id }}">{{ $batch->label() }} · {{ $batch->quantity }} u.{{ $batch->isExpired() ? ' · VENCIDO' : '' }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                    <div class="col-span-1 pt-5 text-right">
                                        @if(count($lines) > 1)
                                            <button type="button" wire:click="removeLine({{ $i }})" title="Quitar" class="text-red-500 hover:text-red-700 font-bold">&times;</button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                            @error('lines') <div class="mt-2 text-sm text-red-600 font-medium">{{ $message }}</div> @enderror
                        </div>

                        <div class="mt-4">
                            <label class="block text-sm font-medium text-gray-700">Observaciones</label>
                            <textarea wire:model="notes" rows="2"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button wire:click="save" type="button" wire:loading.attr="disabled"
                            wire:confirm="{{ $isEntry ? '¿Registrar la entrada? Se sumará al inventario.' : '¿Registrar la salida? Se descontará del inventario.' }}"
                            class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 text-base font-medium text-white sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50 {{ $isEntry ? 'bg-blue-600 hover:bg-blue-700' : 'bg-orange-600 hover:bg-orange-700' }}">
                            Registrar {{ $isEntry ? 'entrada' : 'salida' }}
                        </button>
                        <button wire:click="closeForm" type="button"
                            class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancelar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
