<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicalHistory extends Model
{
    public const CERTIFICATE_ATTENDANCE = 'attendance';
    public const CERTIFICATE_REST = 'rest';
    /** Constancia de asistencia y reposo, como dos documentos separados. */
    public const CERTIFICATE_BOTH = 'both';

    protected $fillable = [
        'patient_id',
        'doctor_id',
        'diagnosis', // Informe médico
        'treatment', // Indicaciones médicas
        'prescriptions',
        'attachments_path',
        'notes',
        'date',
        'certificate_type',
        'rest_from',
        'rest_to',
        'certificate_notes',
    ];

    protected $casts = [
        'prescriptions' => 'array',
        'attachments_path' => 'array',
        'date' => 'date',
        'rest_from' => 'date',
        'rest_to' => 'date',
    ];

    protected static function booted(): void
    {
        // Borra uno a uno para que cada adjunto elimine su archivo del almacenamiento.
        static::deleting(fn (self $history) => $history->attachments()->get()->each->delete());
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function attachments()
    {
        return $this->hasMany(MedicalHistoryAttachment::class);
    }

    public function prescriptionItems()
    {
        return $this->hasMany(PrescriptionItem::class);
    }

    public function internalItems()
    {
        return $this->prescriptionItems()->whereNotNull('supply_id');
    }

    public function externalItems()
    {
        return $this->prescriptionItems()->whereNull('supply_id');
    }

    /**
     * Admins y enfermería ven todas las historias; un médico, solo las suyas.
     */
    public function canBeViewedBy(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin', 'nurse'])
            || $this->doctor_id === $user->id;
    }

    public function canBeEditedBy(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin'])
            || $this->doctor_id === $user->id;
    }

    /**
     * Los documentos (informe, récipes, constancia) los imprime el médico tratante;
     * los administradores pueden reimprimirlos.
     */
    public function canBePrintedBy(User $user): bool
    {
        return in_array($user->role, ['super_admin', 'admin'])
            || ($user->role === 'doctor' && $this->doctor_id === $user->id);
    }

    /** Valor de certificate_type según lo que marcó el médico (ninguna, una o ambas). */
    public static function certificateType(bool $attendance, bool $rest): ?string
    {
        return match (true) {
            $attendance && $rest => self::CERTIFICATE_BOTH,
            $attendance => self::CERTIFICATE_ATTENDANCE,
            $rest => self::CERTIFICATE_REST,
            default => null,
        };
    }

    public function hasAttendanceCertificate(): bool
    {
        return in_array($this->certificate_type, [self::CERTIFICATE_ATTENDANCE, self::CERTIFICATE_BOTH], true);
    }

    public function hasRestCertificate(): bool
    {
        return in_array($this->certificate_type, [self::CERTIFICATE_REST, self::CERTIFICATE_BOTH], true);
    }

    public function restDays(): ?int
    {
        if (! $this->rest_from || ! $this->rest_to) {
            return null;
        }

        return (int) $this->rest_from->diffInDays($this->rest_to) + 1;
    }
}
