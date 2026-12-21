<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    public const SOCIAL_PENDING = 'pending';
    public const SOCIAL_APPROVED = 'approved';
    public const SOCIAL_REJECTED = 'rejected';

    /** Casos sociales aceptados que puede tener cada médico en un mes (según la fecha de la cita). */
    public const SOCIAL_MONTHLY_LIMIT = 3;

    protected $fillable = [
        'patient_id', 'doctor_id', 'date', 'time', 'status', 'specialty', 'notes', 'price', 'payment_status', 'payment_method',
        'social_case', 'social_case_reason', 'social_case_status', 'social_case_decided_by', 'social_case_decided_at',
        'social_case_original_price',
    ];

    protected $casts = [
        'date' => 'date',
        'social_case' => 'boolean',
        'social_case_decided_at' => 'datetime',
    ];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function socialCaseDecider()
    {
        return $this->belongsTo(User::class, 'social_case_decided_by');
    }

    /** Caso social que el médico todavía no acepta ni rechaza: no se puede cobrar hasta que decida. */
    public function socialCasePending(): bool
    {
        return $this->social_case && $this->social_case_status === self::SOCIAL_PENDING;
    }

    /** Caso social aceptado por el médico: la cita queda exonerada de pago. */
    public function isExonerated(): bool
    {
        return $this->social_case && $this->social_case_status === self::SOCIAL_APPROVED;
    }

    /** Se puede cobrar: no está pagada, ni exonerada, ni esperando la decisión del médico. */
    public function isChargeable(): bool
    {
        return $this->payment_status !== 'paid' && !$this->socialCasePending() && !$this->isExonerated();
    }

    /**
     * Lista para atenderse: pagada, o caso social aceptado por el médico. Hasta entonces no entra
     * a la cola de pacientes ni se habilita "Atender".
     */
    public function isReadyForCare(): bool
    {
        return $this->payment_status === 'paid' || $this->isExonerated();
    }

    public function scopeReadyForCare($query)
    {
        return $query->where(fn ($q) => $q->where('payment_status', 'paid')
            ->orWhere(fn ($q) => $q->where('social_case', true)->where('social_case_status', self::SOCIAL_APPROVED)));
    }

    /** Por qué todavía no se puede atender (null si ya se puede). */
    public function careBlockedReason(): ?string
    {
        if ($this->isReadyForCare()) {
            return null;
        }

        return $this->socialCasePending() ? 'Caso social por aprobar' : 'Por pagar';
    }

    /** Citas que se pueden cobrar (para la lista de Caja). */
    public function scopeChargeable($query)
    {
        return $query->where('payment_status', 'unpaid')
            ->where(fn ($q) => $q->where('social_case', false)
                ->orWhere('social_case_status', self::SOCIAL_REJECTED));
    }

    /** Monto real del servicio: el original si la cita quedó exonerada (su monto es 0), si no el monto actual. */
    public function servicePrice(): float
    {
        return (float) ($this->isExonerated() && $this->social_case_original_price !== null
            ? $this->social_case_original_price
            : $this->price);
    }

    /** Casos sociales aceptados de un médico en el mes de la fecha dada; las citas canceladas no cuentan. */
    public static function approvedSocialCasesInMonth($doctorId, $date, $exceptId = null): int
    {
        $date = \Carbon\Carbon::parse($date);

        return static::where('doctor_id', $doctorId)
            ->where('social_case', true)
            ->where('social_case_status', self::SOCIAL_APPROVED)
            ->where('status', '!=', 'cancelled')
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->count();
    }

    public static function socialQuotaFullFor($doctorId, $date, $exceptId = null): bool
    {
        return static::approvedSocialCasesInMonth($doctorId, $date, $exceptId) >= self::SOCIAL_MONTHLY_LIMIT;
    }

    /** El médico ya llegó al máximo de casos sociales aceptados en el mes de esta cita. */
    public function socialQuotaFull(): bool
    {
        return static::socialQuotaFullFor($this->doctor_id, $this->date, $this->id);
    }

    /** "diciembre 2026", para los mensajes del límite mensual. */
    public static function monthLabel($date): string
    {
        return \Carbon\Carbon::parse($date)->locale('es')->isoFormat('MMMM YYYY');
    }

    /**
     * Se mantiene la decisión ya tomada si la cita sigue siendo caso social del mismo médico y en el mismo mes.
     * Si cambia de médico o de mes, el caso vuelve a decidirse (cuenta en el cupo de otro médico o de otro mes).
     */
    public static function keepsSocialDecision(?self $current, $doctorId, $date): bool
    {
        return $current && $current->social_case
            && (int) $current->doctor_id === (int) $doctorId
            && $current->date && $current->date->format('Y-m') === \Carbon\Carbon::parse($date)->format('Y-m');
    }

    /**
     * Datos del caso social que se guardan con la cita, según lo marcado en el formulario.
     * - Al marcarlo queda por aprobar, salvo que lo registre el propio médico asignado: eso ya es su aceptación.
     * - Si ya era caso social (mismo médico y mismo mes), se conserva la decisión tomada; solo se actualiza el motivo.
     * - Al desmarcarlo se borra todo rastro del caso.
     * El monto ($price, el del formulario: siempre el valor real del servicio) queda en 0 mientras el caso
     * esté aceptado, guardando el original; en cualquier otro caso se guarda tal cual.
     * El límite mensual se valida antes, con socialCaseLimitError().
     */
    public static function socialCaseAttributes(?self $current, bool $socialCase, ?string $reason, User $by, $doctorId, $date = null, $price = null): array
    {
        $price = $price === null ? (float) ($current?->servicePrice() ?? 0) : (float) $price;

        if (!$socialCase) {
            return [
                'price' => $price,
                'social_case' => false,
                'social_case_reason' => null,
                'social_case_status' => null,
                'social_case_decided_by' => null,
                'social_case_decided_at' => null,
                'social_case_original_price' => null,
            ];
        }

        $reason = trim((string) $reason);

        if (static::keepsSocialDecision($current, $doctorId, $date ?? $current?->date)) {
            $approved = $current->social_case_status === self::SOCIAL_APPROVED;

            return [
                'social_case' => true,
                'social_case_reason' => $reason,
            ] + static::priceAttributes($approved, $price);
        }

        // Nuevo caso social, o la cita pasó a otro médico u otro mes: decide el médico que la va a atender.
        $selfApproved = $by->role === 'doctor' && (int) $by->id === (int) $doctorId;

        return [
            'social_case' => true,
            'social_case_reason' => $reason,
            'social_case_status' => $selfApproved ? self::SOCIAL_APPROVED : self::SOCIAL_PENDING,
            'social_case_decided_by' => $selfApproved ? $by->id : null,
            'social_case_decided_at' => $selfApproved ? now() : null,
        ] + static::priceAttributes($selfApproved, $price);
    }

    /** Exonerada: monto 0 y se guarda el original. Si no: el monto real y sin original. */
    private static function priceAttributes(bool $exonerated, float $price): array
    {
        return $exonerated
            ? ['price' => 0, 'social_case_original_price' => $price]
            : ['price' => $price, 'social_case_original_price' => null];
    }

    /**
     * Error a mostrar si no se puede marcar la cita como caso social porque el médico ya tiene
     * el máximo de casos aceptados ese mes; null si se puede.
     */
    public static function socialCaseLimitError(?self $current, bool $socialCase, $doctorId, $date): ?string
    {
        if (!$socialCase || !$doctorId || !$date || static::keepsSocialDecision($current, $doctorId, $date)) {
            return null;
        }

        if (!static::socialQuotaFullFor($doctorId, $date, $current?->id)) {
            return null;
        }

        $doctor = User::find($doctorId)?->name ?? 'El médico';

        return "{$doctor} ya tiene ".self::SOCIAL_MONTHLY_LIMIT.' casos sociales aceptados en '.static::monthLabel($date)
            .' (máximo '.self::SOCIAL_MONTHLY_LIMIT.' por mes).';
    }

    /** Solo el médico asignado decide, y solo mientras el caso está por aprobar y la cita no se ha cobrado. */
    public function canDecideSocialCase(User $user): bool
    {
        return $user->role === 'doctor'
            && (int) $this->doctor_id === (int) $user->id
            && $this->socialCasePending()
            && $this->status !== 'cancelled'
            && $this->payment_status !== 'paid';
    }

    /** Al aceptarlo, el monto de la cita pasa a 0 (se guarda el original); al rechazarlo, queda igual. */
    public function decideSocialCase(User $user, bool $approve): void
    {
        $this->update([
            'social_case_status' => $approve ? self::SOCIAL_APPROVED : self::SOCIAL_REJECTED,
            'social_case_decided_by' => $user->id,
            'social_case_decided_at' => now(),
        ] + static::priceAttributes($approve, (float) $this->price));
    }

    public function socialCaseLabel(): ?string
    {
        if (!$this->social_case) {
            return null;
        }

        return match ($this->social_case_status) {
            self::SOCIAL_APPROVED => 'Caso social: exonerado',
            self::SOCIAL_REJECTED => 'Caso social: rechazado',
            default => 'Caso social: por aprobar',
        };
    }
}
