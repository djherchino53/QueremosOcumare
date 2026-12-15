{{-- Campo de teléfono: solo dígitos, máximo 11. Quita al escribir o pegar todo lo que no sea número. --}}
<input type="text" inputmode="numeric" autocomplete="tel" pattern="[0-9]{11}"
    title="11 números, sin espacios ni signos (ej. 04141234567)"
    placeholder="04141234567"
    x-data
    x-on:input="let v = $el.value.replace(/\D/g, '').slice(0, 11); if (v !== $el.value) { $el.value = v; $el.dispatchEvent(new Event('input')); }"
    {{ $attributes }}>
