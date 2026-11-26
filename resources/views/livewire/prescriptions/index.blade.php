<?php
use Livewire\Volt\Component;
use App\Models\MedicalHistory;
use App\Models\User;
use App\Actions\DeliverPrescription;
use Illuminate\Support\Facades\Auth;

new class extends Component {
    public string $search = '';
    public string $status = 'pending'; // pending | delivered

    public function with()
    {
        $query = MedicalHistory::with(['patient', 'doctor', 'internalItems.supply' => fn ($q) => $q->withUsableQuantity(), 'internalItems.deliveredBy'])
            ->whereHas('internalItems', function ($q) {
                $this->status === 'pending' ? $q->whereNull('delivered_at') : $q->whereNotNull('delivered_at');
            })
            ->orderBy('date', $this->status === 'pending' ? 'asc' : 'desc')
            ->orderBy('id', $this->status === 'pending' ? 'asc' : 'desc');

        if ($this->search) {
            $query->whereHas('patient', fn ($q) => $q->whereLike('name', '%' . $this->search . '%')
                ->orWhereLike('dni', '%' . $this->search . '%'));
        }

        return [
            'recipes' => $query->limit(100)->get(),
            // Los administradores pueden sacar el reporte de cualquier farmacéutico.
            'pharmacists' => in_array(Auth::user()->role, ['super_admin', 'admin'])
                ? User::whereIn('role', ['pharmacist', 'admin', 'super_admin'])->orderBy('name')->get(['id', 'name'])
                : collect(),
        ];
    }

    public function deliver(int $historyId)
    {
        $error = (new DeliverPrescription)($historyId, Auth::user());

        $error
            ? session()->flash('error', $error)
            : session()->flash('message', 'Medicamentos entregados y descontados del inventario.');
    }
};
?>

<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <div>
            <h1 class="text-xl md:text-3xl font-bold text-gray-800">Entrega de Medicamentos a Pacientes</h1>
            <p class="text-sm text-gray-500">Medicamentos indicados por los médicos. El paciente presenta el récipe impreso por su médico.</p>
        </div>
        <div class="flex gap-2 items-center">
            <select wire:model.live="status"
                class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                <option value="pending">Por entregar</option>
                <option value="delivered">Entregados</option>
            </select>
            <input wire:model.live="search" type="text" placeholder="Buscar paciente..."
                class="rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
        </div>
    </div>

    {{-- Reporte imprimible de lo entregado --}}
    <form method="GET" action="{{ route('prescriptions.report') }}" target="_blank"
        x-data="{ periodo: 'hoy' }"
        class="mb-6 bg-white rounded-lg shadow border border-gray-200 p-4 flex flex-wrap items-end gap-3">
        <div>
            <p class="text-sm font-semibold text-gray-700">Reporte de medicamentos entregados</p>
            <p class="text-xs text-gray-500">
                {{ in_array(auth()->user()->role, ['super_admin', 'admin']) ? 'Entregas de todos o de un farmacéutico.' : 'Lo que entregaste en el período.' }}
            </p>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600">Período</label>
            <select name="periodo" x-model="periodo"
                class="mt-1 rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                @foreach(\App\Http\Controllers\DeliveryReportController::PERIODS as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <template x-if="periodo === 'rango'">
            <div class="flex gap-2">
                <div>
                    <label class="block text-xs font-medium text-gray-600">Desde</label>
                    <input type="date" name="desde" required max="{{ today(config('app.local_timezone'))->format('Y-m-d') }}"
                        value="{{ today(config('app.local_timezone'))->format('Y-m-d') }}"
                        class="mt-1 rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600">Hasta</label>
                    <input type="date" name="hasta" required max="{{ today(config('app.local_timezone'))->format('Y-m-d') }}"
                        value="{{ today(config('app.local_timezone'))->format('Y-m-d') }}"
                        class="mt-1 rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                </div>
            </div>
        </template>
        @if($pharmacists->isNotEmpty())
            <div>
                <label class="block text-xs font-medium text-gray-600">Farmacéutico</label>
                <select name="farmaceutico"
                    class="mt-1 rounded-md border-gray-300 shadow-sm text-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                    <option value="">Todos</option>
                    @foreach($pharmacists as $pharmacist)
                        <option value="{{ $pharmacist->id }}">{{ $pharmacist->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <button type="submit"
            class="px-4 py-2 text-sm font-semibold rounded-md bg-indigo-600 text-white hover:bg-indigo-700">
            Imprimir reporte
        </button>
    </form>

    @if(session('message'))
        <div class="mb-4 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg px-4 py-3">{{ session('message') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-4 py-3">{{ session('error') }}</div>
    @endif

    <div class="space-y-4">
        @forelse($recipes as $history)
            @php
                $items = $history->internalItems->filter(fn ($i) => $status === 'pending' ? !$i->delivered_at : $i->delivered_at);
                $lastDelivered = $history->internalItems->whereNotNull('delivered_at')->sortByDesc('delivered_at')->first();
            @endphp
            <div wire:key="recipe-{{ $history->id }}" class="bg-white rounded-lg shadow border border-gray-200 p-4">
                <div class="flex flex-wrap justify-between gap-3">
                    <div>
                        <p class="text-xs text-gray-500">Récipe N° {{ str_pad($history->id, 6, '0', STR_PAD_LEFT) }} · {{ $history->date->format('d/m/Y') }}</p>
                        <p class="font-bold text-gray-800">{{ $history->patient->name }} <span class="text-sm font-normal text-gray-500">{{ $history->patient->dni }}</span></p>
                        <p class="text-sm text-gray-600">Dr(a). {{ $history->doctor->name }}</p>
                    </div>
                    <div class="flex gap-2 items-start">
                        @if($status === 'pending')
                            <button wire:click="deliver({{ $history->id }})" wire:loading.attr="disabled"
                                wire:confirm="¿Confirmas la entrega de estos medicamentos al paciente? Se descontarán del inventario."
                                class="px-3 py-2 text-sm font-semibold rounded-md bg-green-600 text-white hover:bg-green-700 disabled:opacity-50">Marcar entregado</button>
                        @endif
                    </div>
                </div>
                <div class="overflow-x-auto mt-3">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase text-gray-500 border-b">
                                <th class="py-1 pr-3">Medicamento</th>
                                <th class="py-1 pr-3">Indicaciones</th>
                                <th class="py-1 pr-3 text-center">Cant.</th>
                                <th class="py-1 text-center">{{ $status === 'pending' ? 'Stock' : 'Entregado' }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $item)
                                <tr class="border-b border-gray-100">
                                    <td class="py-1.5 pr-3 font-medium">{{ $item->name }}</td>
                                    <td class="py-1.5 pr-3 text-gray-600">{{ $item->indications }}</td>
                                    <td class="py-1.5 pr-3 text-center font-semibold">{{ $item->quantity }}</td>
                                    <td class="py-1.5 text-center">
                                        @if($status === 'pending')
                                            @php $stock = (int) ($item->supply?->usable_quantity ?? 0); @endphp
                                            <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $stock >= $item->quantity ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $stock }}</span>
                                        @else
                                            <span class="text-xs text-gray-600">{{ $item->delivered_at->timezone(config('app.local_timezone'))->format('d/m/Y h:i A') }}<br>{{ $item->deliveredBy?->name }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-lg border border-dashed border-gray-300 p-8 text-center text-gray-500 text-sm">
                {{ $status === 'pending' ? 'No hay récipes por entregar.' : 'No hay récipes entregados.' }}
            </div>
        @endforelse
    </div>
</div>
