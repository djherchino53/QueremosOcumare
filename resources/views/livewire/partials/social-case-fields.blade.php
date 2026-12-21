{{-- Caso social: exonera el pago de la cita si el médico asignado lo acepta. Requiere $socialCase y $socialCaseReason en el componente. --}}
<div class="rounded-lg border border-purple-200 bg-purple-50 p-3">
    <label class="flex items-start gap-2 cursor-pointer">
        <input type="checkbox" wire:model.live="socialCase" id="social-case-{{ $this->getId() }}"
            class="mt-0.5 rounded text-purple-600 focus:ring-purple-500"
            aria-describedby="social-case-hint-{{ $this->getId() }}">
        <span>
            <span class="block text-sm font-bold text-purple-900">Caso social (exonerar pago)</span>
            <span id="social-case-hint-{{ $this->getId() }}" class="block text-xs text-purple-700">
                El médico asignado debe aceptarlo (máximo {{ \App\Models\Appointment::SOCIAL_MONTHLY_LIMIT }} por médico al mes). Mientras no decida, la cita no se puede cobrar.
            </span>
        </span>
    </label>
    @error('socialCase') <span class="block mt-1 text-red-600 text-xs">{{ $message }}</span> @enderror

    @if($socialCase)
        @if($this->doctor_id && $this->date)
            @php
                $socialUsed = \App\Models\Appointment::approvedSocialCasesInMonth($this->doctor_id, $this->date, property_exists($this, 'appointmentId') ? $this->appointmentId : null);
            @endphp
            <p class="mt-2 text-xs font-semibold {{ $socialUsed >= \App\Models\Appointment::SOCIAL_MONTHLY_LIMIT ? 'text-red-700' : 'text-purple-800' }}">
                Casos sociales aceptados de este médico en {{ \App\Models\Appointment::monthLabel($this->date) }}:
                {{ $socialUsed }} de {{ \App\Models\Appointment::SOCIAL_MONTHLY_LIMIT }}
            </p>
        @endif
        <div class="mt-3">
            <label for="social-case-reason-{{ $this->getId() }}" class="block text-sm font-medium text-gray-700">Motivo del caso social</label>
            <textarea wire:model="socialCaseReason" id="social-case-reason-{{ $this->getId() }}" rows="2" maxlength="500"
                placeholder="Ej.: paciente sin recursos, referido por la comunidad…"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-purple-400 focus:ring focus:ring-purple-200 focus:ring-opacity-50"></textarea>
            @error('socialCaseReason') <span class="text-red-600 text-xs">{{ $message }}</span> @enderror
        </div>
    @endif
</div>
