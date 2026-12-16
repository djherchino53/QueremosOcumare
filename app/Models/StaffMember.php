<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Persona a la que se le paga desde Caja: un usuario del sistema (enlazado) o personal sin cuenta
 * (limpieza, vigilancia, mantenimiento...).
 */
class StaffMember extends Model
{
    public const FREQUENCIES = [
        'daily' => 'Diario',
        'biweekly' => 'Quincenal',
        'monthly' => 'Mensual',
    ];

    /** Tipos de personal: cada uno cobra con su propia frecuencia. */
    public const CATEGORIES = [
        'medical' => ['label' => 'Personal médico', 'frequency' => 'daily',
            'hint' => 'Cobra a diario, según los pacientes atendidos.'],
        'collaborator' => ['label' => 'Colaborador', 'frequency' => 'biweekly',
            'hint' => 'Cobra quincenal: enfermeras, secretarias, farmacéuticos, limpieza…'],
        'directive' => ['label' => 'Directivo', 'frequency' => 'monthly',
            'hint' => 'Cobra mensual: Presidente, Vicepresidente, Tesorero, Administrador, Asesor Jurídico…'],
    ];

    /**
     * Cargos de cada tipo y el acceso (rol) que reciben en el sistema al crear su usuario.
     * El rol decide qué pantallas ve la persona.
     */
    // Todos los directivos tienen perfil de administrador: los mismos privilegios que el Administrador.
    public const POSITIONS = [
        'medical' => [
            'Médico' => 'doctor',
        ],
        'collaborator' => [
            'Enfermera' => 'nurse',
            'Secretaria' => 'receptionist',
            'Recepcionista' => 'receptionist',
            'Farmacéutico' => 'pharmacist',
            'Personal de limpieza' => 'staff',
        ],
        'directive' => [
            'Presidente' => 'admin',
            'Vicepresidente' => 'admin',
            'Tesorero' => 'admin',
            'Administrador' => 'admin',
            'Asesor Jurídico' => 'admin',
        ],
    ];

    /**
     * Perfil único del super administrador: no es personal médico, colaborador ni directivo,
     * y no entra en la nómina (no tiene ficha en Pagos al Personal).
     */
    public const SUPER_ADMIN = 'super_admin';
    public const SUPER_ADMIN_PROFILE = ['label' => 'Super administrador',
        'hint' => 'Perfil único del sistema: acceso total. No entra en la nómina.'];

    /** Opciones del primer selector del formulario de usuarios. */
    public static function userTypes(bool $withSuperAdmin): array
    {
        $types = array_map(fn ($c) => ['label' => $c['label'], 'hint' => $c['hint']], self::CATEGORIES);

        return $withSuperAdmin ? $types + [self::SUPER_ADMIN => self::SUPER_ADMIN_PROFILE] : $types;
    }

    /** Cargos que se pueden elegir para un tipo del formulario de usuarios (cargo => rol). */
    public static function positionsFor(?string $type): array
    {
        return $type === self::SUPER_ADMIN ? ['Super Administrador' => 'super_admin'] : (self::POSITIONS[$type] ?? []);
    }

    /** Nombre del acceso que da cada rol, para mostrarlo en el formulario de usuarios. */
    public const ROLE_LABELS = [
        'doctor' => 'Médico: citas, historias médicas y su perfil',
        'nurse' => 'Enfermería: citas, pacientes e insumos',
        'receptionist' => 'Recepción: citas y pacientes',
        'pharmacist' => 'Farmacia: insumos y entrega de medicamentos',
        'staff' => 'Básico: solo el inicio',
        'admin' => 'Administración: todo el sistema',
        'super_admin' => 'Super administrador: todo el sistema',
    ];

    /** Cargo con el que entra cada usuario del sistema (se puede cambiar después). */
    public const ROLE_POSITIONS = [
        'super_admin' => 'Super Administrador',
        'admin' => 'Administrador',
        'doctor' => 'Médico',
        'nurse' => 'Enfermera',
        'receptionist' => 'Recepcionista',
        'pharmacist' => 'Farmacéutico',
        'staff' => 'Personal de limpieza',
    ];

    /** Rol que da un cargo dentro de su tipo, o null si el cargo no es de ese tipo. */
    public static function roleFor(?string $category, ?string $position): ?string
    {
        return self::positionsFor($category)[$position] ?? null;
    }

    /** Primer cargo del tipo que da ese rol (para usuarios creados antes de existir los cargos). */
    public static function positionForRole(?string $category, ?string $role): ?string
    {
        return array_search($role, self::positionsFor($category), true) ?: null;
    }

    protected $fillable = [
        'user_id', 'name', 'dni', 'phone', 'position', 'category', 'pay_frequency',
        'base_salary', 'consultation_percentage', 'is_active',
    ];

    protected $casts = [
        'base_salary' => 'decimal:2',
        'consultation_percentage' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payments()
    {
        return $this->hasMany(StaffPayment::class);
    }

    /** Tipo con el que entra cada usuario del sistema según su rol. */
    public static function categoryForRole(?string $role): string
    {
        return match ($role) {
            'doctor' => 'medical',
            'admin' => 'directive',
            'super_admin' => self::SUPER_ADMIN,
            default => 'collaborator',
        };
    }

    public static function frequencyFor(string $category): string
    {
        return self::CATEGORIES[$category]['frequency'] ?? 'biweekly';
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category]['label'] ?? $this->category;
    }

    /**
     * Todo usuario del sistema tiene su ficha de personal. Crea las que faltan y mantiene
     * al día el nombre y la cédula de las enlazadas (cargo, sueldo y frecuencia no se tocan).
     */
    public static function syncUsers(): void
    {
        foreach (User::with('staffMember')->get() as $user) {
            static::syncUser($user);
        }
    }

    /** Solo el personal que cobra: quien no tiene cuenta, o cuyo usuario no es super administrador. */
    public function scopeOnPayroll($query)
    {
        return $query->where(fn ($q) => $q->whereNull('user_id')
            ->orWhereHas('user', fn ($q) => $q->where('role', '!=', 'super_admin')));
    }

    /**
     * Crea o actualiza la ficha de un usuario. Con $category (al crear o editar el usuario) se fija su tipo
     * y con él su frecuencia de cobro; sin ella, una ficha nueva toma el tipo según el rol.
     * Si el cargo era el del rol anterior, sigue al rol nuevo; un cargo escrito a mano se respeta.
     */
    public static function syncUser(User $user, ?string $category = null, ?string $previousRole = null, ?string $position = null): ?self
    {
        $staff = $user->staffMember()->first();

        // El super administrador no entra en la nómina: se le quita la ficha, o se desactiva si ya tiene pagos.
        if ($user->role === 'super_admin') {
            if ($staff) {
                $staff->payments()->exists() ? $staff->update(['is_active' => false]) : $staff->delete();
            }

            return null;
        }

        if (!$staff) {
            $category ??= self::categoryForRole($user->role);

            return static::create([
                'user_id' => $user->id,
                'name' => $user->name,
                'dni' => $user->dni,
                'phone' => $user->phone,
                'position' => $position ?? self::ROLE_POSITIONS[$user->role] ?? 'Personal',
                'category' => $category,
                'pay_frequency' => self::frequencyFor($category),
                'base_salary' => 0,
                'is_active' => (bool) ($user->is_active ?? true),
            ]);
        }

        $staff->fill(['name' => $user->name, 'dni' => $user->dni ?? $staff->dni]);
        if ($category) {
            $staff->fill(['category' => $category, 'pay_frequency' => self::frequencyFor($category)]);
        }
        if ($position) {
            $staff->position = $position;
        } elseif ($previousRole && $previousRole !== $user->role && $staff->position === (self::ROLE_POSITIONS[$previousRole] ?? 'Personal')) {
            $staff->position = self::ROLE_POSITIONS[$user->role] ?? 'Personal';
        }
        $staff->save();

        return $staff;
    }

    public function isDoctor(): bool
    {
        return $this->user?->role === 'doctor';
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->pay_frequency] ?? $this->pay_frequency;
    }

    public function lastPayroll(): ?StaffPayment
    {
        return $this->payments()->where('type', StaffPayment::TYPE_PAYROLL)->orderByDesc('period_end')->first();
    }

    public function pendingAdvances()
    {
        return $this->payments()->where('type', StaffPayment::TYPE_ADVANCE)->whereNull('settled_payment_id');
    }

    /**
     * Período que toca pagar: el que sigue al último pagado o, si nunca se le pagó,
     * el período de su frecuencia que contiene $today.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function nextPeriod(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today(config('app.local_timezone'));
        $last = $this->lastPayroll();

        $start = $last
            ? CarbonImmutable::parse($last->period_end)->addDay()
            : match ($this->pay_frequency) {
                'daily' => $today,
                'biweekly' => $today->day <= 15 ? $today->startOfMonth() : $today->setDay(16),
                default => $today->startOfMonth(),
            };

        return [$start, self::periodEnd($start, $this->pay_frequency)];
    }

    public static function periodEnd(CarbonImmutable $start, string $frequency): CarbonImmutable
    {
        return match ($frequency) {
            'daily' => $start,
            'biweekly' => $start->day <= 15 ? $start->setDay(15) : $start->endOfMonth()->startOfDay(),
            default => $start->day === 1 ? $start->endOfMonth()->startOfDay() : $start->addMonthNoOverflow()->subDay(),
        };
    }

    /**
     * Honorarios de un médico: su porcentaje sobre lo cobrado de los pacientes que atendió en el período
     * (citas atendidas o completadas y pagadas).
     *
     * @return array{count: int, total: float, percentage: ?float, amount: float}
     */
    public function commissionFor(string $from, string $to): array
    {
        $percentage = $this->consultation_percentage !== null ? (float) $this->consultation_percentage : null;
        if (!$this->user_id || !$this->isDoctor() || !$percentage) {
            return ['count' => 0, 'total' => 0.0, 'percentage' => $percentage, 'amount' => 0.0];
        }

        $paid = Appointment::where('doctor_id', $this->user_id)
            ->where('payment_status', 'paid')
            ->whereIn('status', ['attended', 'completed'])
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);
        $total = round((float) (clone $paid)->sum('price'), 2);

        return [
            'count' => (clone $paid)->count(),
            'total' => $total,
            'percentage' => $percentage,
            'amount' => round($total * $percentage / 100, 2),
        ];
    }
}
