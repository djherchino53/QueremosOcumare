<?php
use Livewire\Volt\Component;
use App\Models\User;
use App\Models\DoctorProfile;
use App\Models\MedicalSpecialty;
use App\Models\StaffMember;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

new class extends Component {
    public $users;
    public $name, $email, $password, $role = '', $phone, $dni;
    public $userId;
    public $specialtyIds = [];
    // Primero el tipo de personal; ese habilita el cargo, y el cargo fija el rol (acceso al sistema).
    public $staffCategory = '';
    public $staffPosition = '';
    public $isModalOpen = false;
    public $isEditMode = false;

    public function with()
    {
        return [
            'usersList' => User::with('staffMember')->get(),
            'allSpecialties' => MedicalSpecialty::orderBy('name')->get(),
        ];
    }

    public function rules()
    {
        return [
            'name' => 'required|min:3',
            'email' => ['required', 'email', Rule::unique('users')->ignore($this->userId)],
            'role' => 'required',
            'staffPosition' => ['required', Rule::in(array_keys(StaffMember::positionsFor($this->staffCategory)))],
            'password' => $this->isEditMode ? 'nullable|min:6' : 'required|min:6',
            'specialtyIds' => $this->role === 'doctor' ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'specialtyIds.*' => ['integer', 'exists:medical_specialties,id'],
            'phone' => \App\Support\Phone::rules(),
            'staffCategory' => ['required', Rule::in(array_keys(StaffMember::userTypes($this->canChooseSuperAdmin())))],
        ];
    }

    public function messages()
    {
        return [
            'specialtyIds.required' => 'Seleccione al menos una especialidad para el médico.',
            'specialtyIds.min' => 'Seleccione al menos una especialidad para el médico.',
            'specialtyIds.*.exists' => 'Una de las especialidades seleccionadas ya no existe; recargue la página.',
            'staffCategory.required' => 'Elija el tipo de personal: Personal médico, Colaborador o Directivo.',
            'staffCategory.in' => 'Elija el tipo de personal: Personal médico, Colaborador o Directivo.',
            'staffPosition.required' => 'Elija el cargo.',
            'staffPosition.in' => 'Ese cargo no corresponde al tipo de personal elegido.',
            'role.required' => 'Elija el cargo: de él depende el acceso al sistema.',
        ] + \App\Support\Phone::messages('phone');
    }

    /**
     * Solo un super administrador puede dar ese perfil. Al editar a quien ya lo tiene, se conserva.
     */
    public function canChooseSuperAdmin(): bool
    {
        return auth()->user()?->role === 'super_admin'
            || ($this->isEditMode && User::whereKey($this->userId)->value('role') === 'super_admin');
    }

    /** Al cambiar el tipo se vacía el cargo (si el tipo tiene un solo cargo, como Médico, se elige solo). */
    public function updatedStaffCategory()
    {
        $this->resetErrorBag(['staffCategory', 'staffPosition', 'role', 'specialtyIds']);
        $positions = array_keys(StaffMember::positionsFor($this->staffCategory));
        $this->staffPosition = count($positions) === 1 ? $positions[0] : '';
        $this->role = StaffMember::roleFor($this->staffCategory, $this->staffPosition) ?? '';
    }

    public function updatedStaffPosition()
    {
        $this->resetErrorBag(['staffPosition', 'role', 'specialtyIds']);
        $this->role = StaffMember::roleFor($this->staffCategory, $this->staffPosition) ?? '';
    }

    public function openModal()
    {
        $this->resetErrorBag();
        $this->reset(['name', 'email', 'password', 'role', 'phone', 'dni', 'userId', 'isEditMode', 'specialtyIds', 'staffCategory', 'staffPosition']);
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
        $this->staffCategory = $user->role === 'super_admin'
            ? StaffMember::SUPER_ADMIN
            : ($user->staffMember?->category ?? StaffMember::categoryForRole($user->role));
        // Si su cargo actual no está en la lista (o no da su rol), se propone el cargo del tipo que da su rol.
        $position = $user->staffMember?->position;
        $this->staffPosition = StaffMember::roleFor($this->staffCategory, $position) === $user->role
            ? $position
            : (StaffMember::positionForRole($this->staffCategory, $user->role) ?? '');
        $this->resetErrorBag();
        $this->isEditMode = true;
        $this->isModalOpen = true;
    }

    public function save()
    {
        // El rol nunca se toma del navegador: siempre sale del tipo y el cargo elegidos.
        $this->role = StaffMember::roleFor($this->staffCategory, $this->staffPosition) ?? '';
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
            $previousRole = null;
            if ($this->isEditMode) {
                $user = User::findOrFail($this->userId);
                $previousRole = $user->role;
                $user->update($data);
            } else {
                $user = User::create($data);
            }

            // Ficha de Pagos al Personal con su tipo (y con él, cada cuánto cobra); el super administrador no tiene.
            StaffMember::syncUser($user, $user->role === 'super_admin' ? null : $this->staffCategory, $previousRole, $this->staffPosition);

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
            'pagos al personal' => DB::table('staff_payments')->where('user_id', $user->id)->count(),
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
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cargo</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tipo de personal</th>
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
                                        {{ $user->role === 'super_admin' ? 'Super Administrador' : ($user->staffMember?->position ?? (\App\Models\StaffMember::ROLE_POSITIONS[$user->role] ?? $user->role)) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">{{ $user->role === 'super_admin' ? 'Super administrador (fuera de nómina)' : ($user->staffMember?->categoryLabel() ?? 'Sin clasificar') }}</td>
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
                                <label for="user-staff-category" class="block text-sm font-medium text-gray-700">Tipo de personal</label>
                                <select id="user-staff-category" wire:model.live="staffCategory" aria-describedby="user-staff-category-help"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                    <option value="">Seleccione el tipo…</option>
                                    @php $userTypes = \App\Models\StaffMember::userTypes($this->canChooseSuperAdmin()); @endphp
                                    @foreach($userTypes as $key => $type)
                                        <option value="{{ $key }}">{{ $type['label'] }}</option>
                                    @endforeach
                                </select>
                                <p id="user-staff-category-help" class="text-xs text-gray-500 mt-1">{{ $userTypes[$staffCategory]['hint'] ?? 'Primero elija el tipo: así se habilita el cargo.' }}</p>
                                @error('staffCategory') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label for="user-staff-position" class="block text-sm font-medium {{ $staffCategory ? 'text-gray-700' : 'text-gray-400' }}">Cargo</label>
                                <select id="user-staff-position" wire:model.live="staffPosition" @disabled(!$staffCategory) aria-describedby="user-staff-position-help"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 disabled:bg-gray-100 disabled:text-gray-400 disabled:cursor-not-allowed">
                                    <option value="">{{ $staffCategory ? 'Seleccione el cargo…' : 'Primero elija el tipo de personal' }}</option>
                                    @foreach(array_keys(\App\Models\StaffMember::positionsFor($staffCategory)) as $position)
                                        <option value="{{ $position }}">{{ $position }}</option>
                                    @endforeach
                                </select>
                                @if($role)
                                    <p id="user-staff-position-help" class="text-xs text-gray-500 mt-1">Acceso al sistema: {{ \App\Models\StaffMember::ROLE_LABELS[$role] ?? $role }}</p>
                                @endif
                                @error('staffPosition') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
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