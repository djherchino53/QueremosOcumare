<?php
use Livewire\Volt\Component;
use App\Models\Supply;
use App\Models\SupplyMovement;
use Illuminate\Support\Facades\Auth;

new class extends Component {
    // Catálogo: nombre y descripción. La existencia solo cambia con órdenes de entrada/salida y entregas a pacientes.
    public $name, $description;
    public $type = '', $active_ingredient = '', $strength = '', $strength_unit = 'mg';
    public $min_stock = 10;
    public $supplyId;
    public $filterType = '';
    public ?string $nextExpiration = null;
    public $isModalOpen = false;
    public $isEditMode = false;
    public $search = '';

    // Lotes del insumo seleccionado
    public ?int $batchesSupplyId = null;

    public function with()
    {
        return [
            'suppliesList' => Supply::withUsableQuantity()
                ->where(fn ($q) => $q->whereLike('name', '%' . $this->search . '%')
                    ->orWhereLike('description', '%' . $this->search . '%')
                    ->orWhereLike('active_ingredient', '%' . $this->search . '%'))
                ->when($this->filterType === 'none', fn ($q) => $q->whereNull('type'))
                ->when($this->filterType && $this->filterType !== 'none', fn ($q) => $q->where('type', $this->filterType))
                ->orderBy('name')
                ->get(),
            'recentMovements' => SupplyMovement::with(['supply', 'patient', 'user', 'order', 'batch'])
                ->orderBy('date', 'desc')->latest()->take(10)->get(),
            'batchesSupply' => $this->batchesSupplyId
                ? Supply::with('stockedBatches')->find($this->batchesSupplyId)
                : null,
            'canManage' => in_array(Auth::user()->role, ['super_admin', 'admin', 'pharmacist']),
        ];
    }

    public function rules()
    {
        $isMedication = $this->type === Supply::TYPE_MEDICATION;

        return [
            'name' => 'required|min:3|max:255',
            'type' => ['required', \Illuminate\Validation\Rule::in(array_keys(Supply::TYPES))],
            'active_ingredient' => $isMedication ? ['required', 'string', 'min:2', 'max:255'] : ['nullable'],
            'strength' => $isMedication ? ['required', 'numeric', 'gt:0', 'max:99999999'] : ['nullable'],
            'strength_unit' => $isMedication ? ['required', \Illuminate\Validation\Rule::in(Supply::STRENGTH_UNITS)] : ['nullable'],
            'min_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'description' => 'nullable|string',
        ];
    }

    public function messages()
    {
        return [
            'name.required' => 'Indique el nombre del insumo.',
            'name.min' => 'El nombre debe tener al menos 3 caracteres.',
            'type.required' => 'Seleccione el tipo de insumo.',
            'type.in' => 'Seleccione un tipo de insumo válido.',
            'active_ingredient.required' => 'Indique el principio activo del medicamento.',
            'active_ingredient.min' => 'El principio activo debe tener al menos 2 caracteres.',
            'active_ingredient.max' => 'El principio activo no puede pasar de 255 caracteres.',
            'strength.required' => 'Indique la concentración del medicamento (por ejemplo 500).',
            'strength.numeric' => 'La concentración debe ser un número (use punto para decimales, p. ej. 2.5).',
            'strength.gt' => 'La concentración debe ser mayor que 0.',
            'strength.max' => 'La concentración es demasiado grande.',
            'strength_unit.required' => 'Seleccione la unidad (mg, ml...).',
            'strength_unit.in' => 'Seleccione una unidad válida.',
            'min_stock.required' => 'Indique el stock mínimo para reposición (0 si no aplica).',
            'min_stock.integer' => 'El stock mínimo debe ser un número entero.',
            'min_stock.min' => 'El stock mínimo no puede ser negativo.',
            'min_stock.max' => 'El stock mínimo es demasiado grande.',
        ];
    }

    public function updatedType()
    {
        $this->resetErrorBag(['active_ingredient', 'strength', 'strength_unit']);
    }

    // Crear insumos: admins y farmacia. Editar y eliminar: solo admins.
    private function authorizeRoles(array $roles): void
    {
        abort_unless(in_array(Auth::user()->role, $roles), 403);
    }

    public function openModal()
    {
        $this->authorizeRoles(['super_admin', 'admin', 'pharmacist']);
        $this->reset(['name', 'description', 'supplyId', 'isEditMode', 'type', 'active_ingredient', 'strength', 'strength_unit', 'min_stock', 'nextExpiration']);
        $this->resetValidation();
        $this->isModalOpen = true;
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
    }

    public function edit($id)
    {
        $this->authorizeRoles(['super_admin', 'admin']);
        $supply = Supply::findOrFail($id);
        $this->supplyId = $supply->id;
        $this->name = $supply->name;
        $this->description = $supply->description;
        $this->type = $supply->type ?? '';
        $this->active_ingredient = $supply->active_ingredient ?? '';
        $this->strength = $supply->strength !== null ? rtrim(rtrim((string) $supply->strength, '0'), '.') : '';
        $this->strength_unit = $supply->strength_unit ?: 'mg';
        $this->min_stock = $supply->min_stock;
        $this->nextExpiration = $supply->expiration_date?->format('d/m/Y');
        $this->resetValidation();
        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save()
    {
        $this->authorizeRoles($this->isEditMode ? ['super_admin', 'admin'] : ['super_admin', 'admin', 'pharmacist']);
        $this->validate();

        $isMedication = $this->type === Supply::TYPE_MEDICATION;
        $data = [
            'name' => trim($this->name),
            'type' => $this->type,
            'active_ingredient' => $isMedication ? trim($this->active_ingredient) : null,
            'strength' => $isMedication ? $this->strength : null,
            'strength_unit' => $isMedication ? $this->strength_unit : null,
            'min_stock' => (int) $this->min_stock,
            'description' => $this->description,
        ];

        if ($this->isEditMode) {
            Supply::findOrFail($this->supplyId)->update($data);
            session()->flash('message', 'Insumo actualizado.');
        } else {
            // Se crea sin existencia: el stock se incorpora con una orden de entrada.
            $supply = Supply::create($data + ['quantity' => 0]);
            session()->flash('message', "Insumo \"{$supply->name}\" creado. Registra su existencia con una orden de entrada.");
        }

        $this->closeModal();
    }

    public function showBatches(int $id)
    {
        $this->batchesSupplyId = $id;
    }

    public function closeBatches()
    {
        $this->batchesSupplyId = null;
    }

    // Propiedades para ver detalles de movimiento
    public $isViewMovementModalOpen = false;
    public $selectedMovement;

    public function viewMovement($id)
    {
        $this->selectedMovement = SupplyMovement::with(['supply', 'patient', 'user', 'order', 'batch'])->find($id);
        $this->isViewMovementModalOpen = true;
    }

    public function delete($id)
    {
        $this->authorizeRoles(['super_admin', 'admin']);
        $supply = Supply::findOrFail($id);

        // Un insumo con historial no se borra: se perdería la trazabilidad de entradas y salidas.
        if ($supply->movements()->exists() || $supply->quantity > 0) {
            session()->flash('error', "No se puede eliminar \"{$supply->name}\": tiene existencia o movimientos registrados.");
            return;
        }

        $supply->delete();
    }
};
?>

<div>
    @if (session()->has('message'))
        <div class="mb-4 p-4 bg-green-100 border-l-4 border-green-500 text-green-700">
            {{ session('message') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="mb-4 p-4 bg-red-100 border-l-4 border-red-500 text-red-700">
            {{ session('error') }}
        </div>
    @endif

    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-xl md:text-3xl font-bold text-gray-800">Control de Insumos - Farmacia</h1>
        <div class="flex flex-wrap gap-2">
            <label for="supply-search" class="sr-only">Buscar insumo</label>
            <input id="supply-search" wire:model.live="search" type="text" placeholder="Buscar insumo o principio activo"
                class="rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
            <label for="supply-type-filter" class="sr-only">Filtrar por tipo</label>
            <select id="supply-type-filter" wire:model.live="filterType"
                class="rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                <option value="">Todos los tipos</option>
                @foreach(\App\Models\Supply::TYPES as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
                <option value="none">Sin clasificar</option>
            </select>
            @if($canManage)
                <a href="{{ route('supply-orders.index', ['nueva' => 'in']) }}" wire:navigate
                    class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition font-semibold">
                    + Orden de entrada
                </a>
                <a href="{{ route('supply-orders.index', ['nueva' => 'out']) }}" wire:navigate
                    class="bg-orange-600 text-white px-4 py-2 rounded-md hover:bg-orange-700 transition font-semibold">
                    − Orden de salida
                </a>
                <button wire:click="openModal"
                    class="bg-white border border-gray-300 text-gray-700 px-4 py-2 rounded-md hover:bg-gray-50 transition">
                    Nuevo insumo
                </button>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-lg shadow overflow-x-auto border border-gray-200">
        <table class="w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Descripcion del Insumo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Existencia</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Próximo vencimiento</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @foreach($suppliesList as $supply)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                            <div class="font-bold">{{ $supply->name }}</div>
                            @php
                                $typeColors = ['medication' => 'bg-indigo-100 text-indigo-800', 'medical_supply' => 'bg-teal-100 text-teal-800', 'surgical_material' => 'bg-purple-100 text-purple-800', 'consumable' => 'bg-gray-100 text-gray-700'];
                            @endphp
                            <span class="inline-block mt-0.5 text-[10px] font-bold uppercase px-2 py-0.5 rounded-full {{ $typeColors[$supply->type] ?? 'bg-amber-100 text-amber-800' }}">{{ $supply->typeLabel() }}</span>
                            @if($supply->isMedication())
                                <div class="text-xs text-gray-600 mt-0.5">{{ $supply->active_ingredient }}@if($supply->strengthLabel()) · <span class="font-semibold">{{ $supply->strengthLabel() }}</span>@endif</div>
                            @endif
                            <div class="text-xs text-gray-500">{{ Str::limit($supply->description, 30) }}</div>
                        </td>
                        @php $usable = (int) $supply->usable_quantity; $expired = $supply->quantity - $usable; $restock = $supply->needsRestock($usable); @endphp
                        <td class="px-6 py-4 whitespace-nowrap text-sm {{ $restock ? 'text-red-600 font-bold' : 'text-gray-900' }}">
                            <button wire:click="showBatches({{ $supply->id }})" class="hover:underline" title="Ver lotes">
                                {{ $usable }}
                            </button>
                            @if($supply->quantity == 0)
                                <span class="bg-red-100 text-red-800 text-xs px-2 rounded-full ml-2">Sin Existencia</span>
                            @elseif($restock)
                                <span class="bg-red-100 text-red-800 text-xs px-2 rounded-full ml-2">Reponer</span>
                            @endif
                            <div class="text-[11px] font-normal text-gray-400">Mínimo: {{ $supply->min_stock }}</div>
                            @if($expired > 0)
                                <div class="text-xs font-semibold text-red-700">+ {{ $expired }} vencido(s) por desincorporar</div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            @if($supply->expiration_date)
                                <div class="{{ $supply->expiration_date->isPast() ? 'text-red-600 font-bold' : ($supply->expiration_date->diffInDays(now()) < 30 ? 'text-orange-600' : 'text-green-600') }}">
                                    {{ $supply->expiration_date->format('d/m/Y') }}
                                </div>

                                @if($supply->expiration_date->isPast())
                                    <span class="bg-red-100 text-red-800 text-xs px-2 rounded-full absolute ml-2">Vencido</span>
                                @endif

                            @else
                            -
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium space-x-2">
                            {{-- La entrega a pacientes se hace desde "Entrega de Medicamentos a Pacientes", con el récipe del médico. --}}
                            <button wire:click="showBatches({{ $supply->id }})"
                                class="text-xs font-semibold px-2 py-1 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Lotes</button>
                            @if(in_array(auth()->user()->role, ['super_admin', 'admin']))
                                <button wire:click="edit({{ $supply->id }})" class="inline-flex items-center gap-1 text-indigo-600 hover:text-indigo-900">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                    </svg>
                                </button>
                                <button wire:click="delete({{ $supply->id }})"
                                        wire:confirm="¿Estás seguro?"
                                        class="inline-flex items-center gap-1 text-red-600 hover:text-red-900 p-2 -m-2 rounded-lg hover:bg-red-50"
                                        title="Eliminar">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6"></path>
                                    </svg>
                                </button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Historial de Movimientos -->
    <div class="mt-12 bg-white rounded-lg shadow overflow-x-auto border border-gray-200">
        <div class="px-6 py-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
            <h2 class="text-base md:text-xl font-bold text-gray-800">Recientes Movimientos de Farmacia</h2>
            <span class="text-xs text-gray-500 uppercase tracking-widest font-bold">Registro de Controles</span>
        </div>
        <table class="w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fecha</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Descripcion del Insumo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cantidad</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Paciente/Motivo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Usuario</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Acción</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200 text-sm">
                @foreach($recentMovements as $movement)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap text-gray-500">{{ $movement->date->format('d/m/Y') }}</td>
                        <td class="px-6 py-4 whitespace-nowrap font-medium text-gray-900">{{ $movement->supply->name }}</td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-2 py-1 rounded-full text-xs font-bold {{ $movement->type == 'in' ? 'bg-blue-100 text-blue-800' : 'bg-orange-100 text-orange-800' }}">
                                {{ $movement->type == 'in' ? 'ENTRADA' : 'SALIDA' }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-gray-900 font-bold">{{ $movement->quantity }}</td>
                        <td class="px-6 py-4 max-w-xs truncate">
                            @if($movement->patient)
                                <div class="text-indigo-600 font-bold">Paciente: {{ $movement->patient->name }}</div>
                                <div class="text-xs text-gray-500">{{ $movement->description }}</div>
                            @else
                                <div class="text-gray-600 font-medium">{{ $movement->reason }}</div>
                                @if($movement->order)
                                    <a href="{{ route('supply-orders.print', $movement->order) }}" target="_blank" class="text-xs text-indigo-600 hover:underline">{{ $movement->order->folio() }}</a>
                                @endif
                            @endif
                            @if($movement->batch)
                                <div class="text-[11px] text-gray-400">{{ $movement->batch->label() }}</div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-gray-500">{{ $movement->user->name }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm">
                            <button wire:click="viewMovement({{ $movement->id }})" class="p-1 text-gray-400 hover:text-indigo-600 transition">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                            </button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Modal Detalle de Movimiento / Constancia -->
    @if($isViewMovementModalOpen && $selectedMovement)
    <div class="fixed inset-0 z-50 overflow-y-auto">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="$set('isViewMovementModalOpen', false)"></div>
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <div class="p-8" id="printable-constancia">
                    <div class="text-center mb-8">
                        <h2 class="text-lg md:text-2xl font-bold text-gray-900">CONSTANCIA DE MOVIMIENTO</h2>
                        <p class="text-gray-500">Queremos Ocumare - Gestión Médica</p>
                    </div>

                    <div class="grid grid-cols-2 gap-6 mb-8 text-sm">
                        <div>
                            <p class="text-gray-400 uppercase tracking-widest font-bold text-xs">Fecha</p>
                            <p class="font-bold text-gray-800">{{ $selectedMovement->date->format('d/m/Y') }}</p>
                        </div>
                        <div>
                            <p class="text-gray-400 uppercase tracking-widest font-bold text-xs">Tipo de Movimiento</p>
                            <p class="font-bold text-{{ $selectedMovement->type == 'in' ? 'blue' : 'orange' }}-600 uppercase">
                                {{ $selectedMovement->type == 'in' ? 'Entrada / Adquisición' : 'Salida / Entrega' }}
                            </p>
                        </div>
                        <div class="col-span-2 border-t pt-4">
                            <p class="text-gray-400 uppercase tracking-widest font-bold text-xs">Insumo</p>
                            <p class="font-bold text-gray-800 text-lg">{{ $selectedMovement->supply->name }}</p>
                        </div>
                        <div>
                            <p class="text-gray-400 uppercase tracking-widest font-bold text-xs">Cantidad</p>
                            <p class="font-bold text-gray-800 text-lg">{{ $selectedMovement->quantity }} unidades</p>
                        </div>
                        <div>
                            <p class="text-gray-400 uppercase tracking-widest font-bold text-xs">Registrado por</p>
                            <p class="font-bold text-gray-800">{{ $selectedMovement->user->name }}</p>
                        </div>
                    </div>

                    @if($selectedMovement->patient)
                    <div class="bg-indigo-50 p-4 rounded-lg mb-8">
                        <p class="text-indigo-400 uppercase tracking-widest font-bold text-xs mb-2">Información del Paciente</p>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs text-gray-500">Nombre Completo</p>
                                <p class="font-bold text-gray-800">{{ $selectedMovement->patient->name }}</p>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500">Cédula</p>
                                <p class="font-bold text-gray-800">{{ $selectedMovement->patient->dni }}</p>
                            </div>
                        </div>
                        @if($selectedMovement->description)
                        <div class="mt-4">
                            <p class="text-xs text-gray-500">Observaciones/Descripción</p>
                            <p class="italic text-gray-700">"{{ $selectedMovement->description }}"</p>
                        </div>
                        @endif
                    </div>
                    @else
                    <div class="bg-gray-50 p-4 rounded-lg mb-8">
                        <p class="text-gray-400 uppercase tracking-widest font-bold text-xs">Motivo / Razón</p>
                        <p class="text-gray-800">{{ $selectedMovement->reason }}</p>
                        @if($selectedMovement->description)
                            <p class="text-sm text-gray-600 mt-1">{{ $selectedMovement->description }}</p>
                        @endif
                    </div>
                    @endif
                    @if($selectedMovement->batch)
                        <p class="text-sm text-gray-600 -mt-6 mb-8">{{ $selectedMovement->batch->label() }}</p>
                    @endif

                    <div class="mt-12 flex justify-between gap-4 print:hidden">
                        <button onclick="window.print()" class="flex-1 bg-gray-800 text-white px-4 py-2 rounded-md hover:bg-gray-900 transition flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 00-2 2h2m2 4h10a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h8z"></path></svg>
                            Imprimir Constancia
                        </button>
                        <button wire:click="$set('isViewMovementModalOpen', false)" class="px-6 py-2 bg-white border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50 transition">
                            Cerrar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <style>
        @media print {
            body * { visibility: hidden; }
            #printable-constancia, #printable-constancia * { visibility: visible; }
            #printable-constancia { position: absolute; left: 0; top: 0; width: 100%; border: none; box-shadow: none; }
            .print\:hidden { display: none !important; }
        }
    </style>
    @endif


    <!-- Modal Lotes -->
    @if($batchesSupply)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-center justify-center min-h-screen px-4">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75" wire:click="closeBatches"></div>
                <div class="relative bg-white rounded-lg shadow-xl w-full max-w-lg p-6">
                    <h3 class="text-lg font-semibold text-gray-900">Lotes de {{ $batchesSupply->name }}</h3>
                    <p class="text-sm text-gray-500 mb-4">Las entregas y salidas descuentan primero el lote que vence antes. Los vencidos no se entregan a pacientes.</p>
                    @if($batchesSupply->stockedBatches->isEmpty())
                        <p class="text-sm text-gray-400 italic">Sin existencia.</p>
                    @else
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs uppercase text-gray-500 border-b">
                                    <th class="py-1 pr-2">Lote</th>
                                    <th class="py-1 pr-2">Vencimiento</th>
                                    <th class="py-1 pr-2 text-center">Cantidad</th>
                                    <th class="py-1">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($batchesSupply->stockedBatches as $batch)
                                    @php $soon = $batch->expiration_date && !$batch->isExpired() && $batch->expiration_date->lte(today(config('app.local_timezone'))->addDays(30)); @endphp
                                    <tr class="border-b border-gray-100">
                                        <td class="py-1.5 pr-2">{{ $batch->lot_number ?: '—' }}</td>
                                        <td class="py-1.5 pr-2">{{ $batch->expiration_date?->format('d/m/Y') ?? 'Sin vencimiento' }}</td>
                                        <td class="py-1.5 pr-2 text-center font-semibold">{{ $batch->quantity }}</td>
                                        <td class="py-1.5">
                                            @if($batch->isExpired())
                                                <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-red-100 text-red-800">Vencido</span>
                                            @elseif($soon)
                                                <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-orange-100 text-orange-800">Vence pronto</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full text-xs font-bold bg-green-100 text-green-800">Vigente</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    <div class="mt-5 text-right">
                        <button wire:click="closeBatches" class="px-4 py-2 text-sm font-medium rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Modal Nuevo / Editar insumo (solo catálogo) -->
    @if($isModalOpen)
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" wire:click="closeModal"></div>
                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg leading-6 font-medium text-gray-900">
                            {{ $isEditMode ? 'Editar Insumo' : 'Nuevo Insumo' }}
                        </h3>
                        <p class="text-sm text-gray-500 mt-1">
                            {{ $isEditMode ? 'La existencia no se edita aquí: cambia con órdenes de entrada/salida.' : 'Se crea sin existencia; luego registra una orden de entrada con su lote y vencimiento.' }}
                        </p>
                        <div class="mt-4 space-y-4">
                            <div>
                                <label for="supply-name" class="block text-sm font-medium text-gray-700">Nombre</label>
                                <input id="supply-name" type="text" wire:model="name" placeholder="Ej: Amoxicilina 500 mg cápsulas" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                @error('name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="supply-type" class="block text-sm font-medium text-gray-700">Tipo</label>
                                <select id="supply-type" wire:model.live="type" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    <option value="">Seleccione…</option>
                                    @foreach(\App\Models\Supply::TYPES as $key => $label)
                                        <option value="{{ $key }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('type') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            @if($type === \App\Models\Supply::TYPE_MEDICATION)
                                <div class="p-3 rounded-md bg-indigo-50 border border-indigo-100 space-y-3">
                                    <div>
                                        <label for="supply-ingredient" class="block text-sm font-medium text-gray-700">Principio activo</label>
                                        <input id="supply-ingredient" type="text" wire:model="active_ingredient" placeholder="Ej: Amoxicilina" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        @error('active_ingredient') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="grid grid-cols-3 gap-3">
                                        <div class="col-span-2">
                                            <label for="supply-strength" class="block text-sm font-medium text-gray-700">Concentración</label>
                                            <input id="supply-strength" type="number" step="0.01" min="0" inputmode="decimal" wire:model="strength" placeholder="Ej: 500" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                        </div>
                                        <div>
                                            <label for="supply-unit" class="block text-sm font-medium text-gray-700">Unidad</label>
                                            <select id="supply-unit" wire:model="strength_unit" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                                @foreach(\App\Models\Supply::STRENGTH_UNITS as $unit)
                                                    <option value="{{ $unit }}">{{ $unit }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    @error('strength') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    @error('strength_unit') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    <p class="text-xs text-indigo-700">Para medicamentos, la fecha de vencimiento es obligatoria en cada orden de entrada (por lote).</p>
                                </div>
                            @endif
                            <div>
                                <label for="supply-min" class="block text-sm font-medium text-gray-700">Stock mínimo para reposición</label>
                                <input id="supply-min" type="number" min="0" step="1" wire:model="min_stock" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                <p class="text-xs text-gray-500 mt-1">Cuando la existencia útil llegue a esta cantidad, el insumo se marca "Reponer".</p>
                                @error('min_stock') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            @if($isEditMode)
                                <div class="text-sm text-gray-600">
                                    <span class="font-medium text-gray-700">Próximo vencimiento:</span>
                                    {{ $nextExpiration ?? 'Sin lotes con vencimiento' }}
                                    <span class="block text-xs text-gray-400">El vencimiento se registra por lote en cada orden de entrada.</span>
                                </div>
                            @endif
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Descripción</label>
                                <textarea wire:model="description" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button wire:click="save" type="button" class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 sm:ml-3 sm:w-auto sm:text-sm">Guardar</button>
                        <button wire:click="closeModal" type="button" class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">Cancelar</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
