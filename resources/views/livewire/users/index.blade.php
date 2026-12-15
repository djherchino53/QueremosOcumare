<?php
use Livewire\Volt\Component;
use App\Models\User;
use App\Models\DoctorProfile;
use App\Models\MedicalSpecialty;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

new class extends Component {
    public $users;
    public $name, $email, $password, $role = 'staff', $phone, $dni;
    public $userId;
    public $specialtyIds = [];
    public $isModalOpen = false;
    public $isEditMode = false;

    public function with()
    {
        return [
            'usersList' => User::all(),
            'allSpecialties' => MedicalSpecialty::orderBy('name')->get(),
        ];
    }

    public function rules()
    {
        return [
            'name' => 'required|min:3',
            'email' => ['required', 'email', Rule::unique('users')->ignore($this->userId)],
            'role' => 'required',
            'password' => $this->isEditMode ? 'nullable|min:6' : 'required|min:6',
            'specialtyIds' => $this->role === 'doctor' ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'specialtyIds.*' => ['integer', 'exists:medical_specialties,id'],
            'phone' => \App\Support\Phone::rules(),
        ];
    }

    public function messages()
    {
        return [
            'specialtyIds.required' => 'Seleccione al menos una especialidad para el médico.',
            'specialtyIds.min' => 'Seleccione al menos una especialidad para el médico.',
            'specialtyIds.*.exists' => 'Una de las especialidades seleccionadas ya no existe; recargue la página.',
        ] + \App\Support\Phone::messages('phone');
    }

    public function updatedRole()
    {
        $this->resetErrorBag('specialtyIds');
    }

    public function openModal()
    {
        $this->resetErrorBag();
        $this->reset(['name', 'email', 'password', 'role', 'phone', 'dni', 'userId', 'isEditMode', 'specialtyIds']);
        $this->isModalOpen = true;
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
    }

    public function edit($id)
    {
        $user = User::find($id);
        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->phone = $user->phone;
        $this->dni = $user->dni;
        $this->specialtyIds = $user->specialties()->pluck('medical_specialties.id')->map(fn ($id) => (string) $id)->all();
        $this->resetErrorBag();
        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save()
    {
        $this->validate();

        $data = [
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'phone' => filled($this->phone) ? $this->phone : null,
            'dni' => $this->dni,
        ];

        if ($this->password) {
            $data['password'] = Hash::make($this->password);
        }

        DB::transaction(function () use ($data) {
            if ($this->isEditMode) {
                $user = User::findOrFail($this->userId);
                $user->update($data);
            } else {
                $user = User::create($data);
            }

            // Solo se tocan las especialidades si el usuario es médico; si deja de serlo se conservan.
            if ($user->role === 'doctor') {
                $user->specialties()->sync(array_map('intval', $this->specialtyIds));
                DoctorProfile::firstOrCreate(['user_id' => $user->id]);
            }
        });

        $this->closeModal();
    }

    public function delete($id)
    {
        $user = User::find($id);

        if (! $user) {
            return;
        }

        if ($user->id === auth()->id()) {
            session()->flash('error', 'No puedes eliminar tu propio usuario.');
            return;
        }

        // Registros que perderían a su responsable si se elimina el usuario.
        $related = array_filter([
            'citas' => DB::table('appointments')->where('doctor_id', $user->id)->count(),
            'historias médicas' => DB::table('medical_histories')->where('doctor_id', $user->id)->count(),
            'movimientos de caja' => DB::table('cash_movements')->where('user_id', $user->id)->count(),
            'movimientos de inventario' => DB::table('supply_movements')->where('user_id', $user->id)->count(),
        ]);

        if ($related) {
            $detail = collect($related)->map(fn ($count, $label) => "$count $label")->join(', ', ' y ');
            session()->flash('error', "No se puede eliminar a {$user->name} porque tiene $detail registrados a su nombre.");
            return;
        }

        $user->delete();
        session()->flash('message', "Usuario {$user->name} eliminado.");
    }
};
?>

<div>
    <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
        <h1 class="text-xl md:text-3xl font-bold text-gray-800">Usuarios</h1>
        <button wire:click="openModal"
            class="bg-indigo-600 text-white px-4 py-2 rounded-md hover:bg-indigo-700 transition">
            Crear Usuario
        </button>
    </div>

    @if (session()->has('message'))
        <div class="mb-4 p-4 bg-green-50 border-l-4 border-green-500 text-green-700">
            {{ session('message') }}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="mb-4 p-4 bg-red-50 border-l-4 border-red-500 text-red-700">
            {{ session('error') }}
        </div>
    @endif

    <div class="bg-white rounded-lg shadow overflow-x-auto border border-gray-200">
        <table class="w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nombre
                    </th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Email
                    </th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Rol</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">DNI</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Acciones
                    </th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
                @foreach($usersList as $user)
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $user->name }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $user->email }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <span
                                        class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                        {{ $user->role === 'super_admin' ? 'bg-purple-100 text-purple-800' : ($user->role === 'doctor' ? 'bg-green-100 text-green-800' : ($user->role === 'pharmacist' ? 'bg-blue-100 text-blue-800' : ($user->role === 'nurse' ? 'bg-pink-100 text-pink-800' : 'bg-gray-100 text-gray-800'))) }}">
                                        {{ $user->role }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $user->dni ?? '-' }}</td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <button wire:click="edit({{ $user->id }})" class="text-indigo-600 hover:text-indigo-900 mr-2">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                            </path>
                                        </svg>
                                    </button>
                                    <button wire:click="delete({{ $user->id }})" wire:confirm="¿Estás seguro?"
                                        class="text-red-600 hover:text-red-900">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            xmlns="http://www.w3.org/2000/svg">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6">
                                            </path>
                                        </svg>
                                    </button>
                                </td>
                            </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Modal -->
    @if($isModalOpen)
        <div class="fixed inset-0 z-50 overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" aria-hidden="true"
                    wire:click="closeModal"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                <div
                    class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg leading-6 font-medium text-gray-900" id="modal-title">
                            {{ $isEditMode ? 'Editar Usuario' : 'Crear Usuario' }}
                        </h3>
                        <div class="mt-4 space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Nombre</label>
                                <input type="text" wire:model="name"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                @error('name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Email</label>
                                <input type="email" wire:model="email"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                @error('email') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Contraseña</label>
                                <input type="password" wire:model="password"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                @error('password') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Rol</label>
                                <select wire:model.live="role"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    <option value="staff">Personal</option>
                                    <option value="doctor">Médico</option>
                                    <option value="receptionist">Recepcionista</option>
                                    <option value="pharmacist">Farmacéutico</option>
                                    <option value="nurse">Enfermera</option>
                                    <option value="admin">Admin</option>
                                    <option value="super_admin">Super Admin</option>
                                </select>
                                @error('role') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            @if($role === 'doctor')
                                <fieldset>
                                    <legend class="block text-sm font-medium text-gray-700">Especialidad(es)</legend>
                                    @if($allSpecialties->isEmpty())
                                        <p class="mt-1 text-xs text-amber-700">
                                            No hay especialidades registradas.
                                            <a href="{{ route('medical-specialties.index') }}" wire:navigate class="font-bold underline">Cree una primero</a>.
                                        </p>
                                    @else
                                        <div class="mt-1 grid grid-cols-2 gap-2 max-h-40 overflow-y-auto p-2 border border-gray-200 rounded-md">
                                            @foreach($allSpecialties as $sp)
                                                <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                                                    <input type="checkbox" wire:model="specialtyIds" value="{{ $sp->id }}"
                                                        class="rounded text-indigo-600 focus:ring-indigo-500">
                                                    {{ $sp->name }}
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                    @error('specialtyIds') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                    @if($errors->has('specialtyIds.*')) <span class="text-red-500 text-xs">{{ $errors->first('specialtyIds.*') }}</span> @endif
                                </fieldset>
                            @endif
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label for="user-phone" class="block text-sm font-medium text-gray-700">Teléfono</label>
                                    <x-phone-input id="user-phone" wire:model="phone"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" />
                                    @error('phone') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Cédula</label>
                                    <input type="text" wire:model="dni"
                                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button wire:click="save" type="button"
                            class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-base font-medium text-white hover:bg-indigo-700 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm">
                            Guardar
                        </button>
                        <button wire:click="closeModal" type="button"
                            class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancelar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>