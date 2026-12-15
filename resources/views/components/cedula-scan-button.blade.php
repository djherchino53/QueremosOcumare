@props(['action' => 'applyScan', 'id' => 'cedula-photo'])
{{--
    Botón "Escanear cédula": abre la cámara (en celular) o el selector de archivos,
    lee el texto en el navegador y llama al método Livewire $action con ese texto.
    La foto no sale del equipo ni se guarda.
--}}
<div x-data="{
        busy: false,
        progress: 0,
        error: '',
        async scan(event) {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file) return;
            this.busy = true; this.progress = 0; this.error = '';
            try {
                const text = await window.readCedula(file, (p) => this.progress = p);
                await $wire.{{ $action }}(text);
            } catch (e) {
                console.error(e);
                this.error = 'No se pudo leer la foto. Intente de nuevo con buena luz, o escriba los datos.';
            } finally {
                this.busy = false;
            }
        }
    }" {{ $attributes->merge(['class' => 'inline-block']) }}>
    <input id="{{ $id }}" type="file" accept="image/*" capture="environment" class="sr-only"
        x-on:change="scan($event)" x-bind:disabled="busy">
    <label for="{{ $id }}" tabindex="0" role="button"
        x-on:keydown.enter.prevent="$el.click()" x-on:keydown.space.prevent="$el.click()"
        class="inline-flex items-center gap-2 px-3 py-2 rounded-md border border-indigo-300 bg-indigo-50 text-indigo-700 text-sm font-bold cursor-pointer hover:bg-indigo-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
        x-bind:class="busy && 'opacity-60 pointer-events-none'">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path>
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path>
        </svg>
        <span x-show="!busy">Escanear cédula</span>
        <span x-show="busy" x-cloak>Leyendo… <span x-text="progress + '%'"></span></span>
    </label>
    <p x-show="error" x-cloak x-text="error" class="mt-1 text-xs text-red-600" role="alert"></p>
</div>
