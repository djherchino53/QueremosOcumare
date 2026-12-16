<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supply extends Model
{
    public const TYPE_MEDICATION = 'medication';

    public const TYPES = [
        self::TYPE_MEDICATION => 'Medicamento',
        'medical_supply' => 'Insumo médico',
        'surgical_material' => 'Material quirúrgico',
        'consumable' => 'Consumible',
    ];

    /** Unidades de la concentración de un medicamento. */
    public const STRENGTH_UNITS = ['mg', 'ml', 'g', 'mcg', 'mg/ml', 'UI', '%'];

    /**
     * quantity y expiration_date son totales calculados desde los lotes (ver refreshTotals);
     * no se editan a mano: el stock cambia solo con órdenes de entrada/salida y entregas.
     */
    protected $fillable = [
        'name', 'type', 'active_ingredient', 'strength', 'strength_unit',
        'description', 'quantity', 'min_stock', 'expiration_date',
    ];

    protected $casts = [
        'expiration_date' => 'date',
        'strength' => 'decimal:2',
        'min_stock' => 'integer',
    ];

    /**
     * Reglas para crear o editar un insumo. Las usan Control de Insumos y el alta rápida
     * dentro de una orden de entrada; $prefix es la ruta del formulario (p. ej. "newSupply.").
     */
    public static function validationRules(?string $type, string $prefix = ''): array
    {
        $isMedication = $type === self::TYPE_MEDICATION;

        return [
            $prefix . 'name' => ['required', 'string', 'min:3', 'max:255'],
            $prefix . 'type' => ['required', \Illuminate\Validation\Rule::in(array_keys(self::TYPES))],
            $prefix . 'active_ingredient' => $isMedication ? ['required', 'string', 'min:2', 'max:255'] : ['nullable'],
            $prefix . 'strength' => $isMedication ? ['required', 'numeric', 'gt:0', 'max:99999999'] : ['nullable'],
            $prefix . 'strength_unit' => $isMedication ? ['required', \Illuminate\Validation\Rule::in(self::STRENGTH_UNITS)] : ['nullable'],
            $prefix . 'min_stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            $prefix . 'description' => ['nullable', 'string'],
        ];
    }

    public static function validationMessages(string $prefix = ''): array
    {
        $messages = [
            'name.required' => 'Indique el nombre del insumo.',
            'name.min' => 'El nombre debe tener al menos 3 caracteres.',
            'name.max' => 'El nombre no puede pasar de 255 caracteres.',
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

        return collect($messages)->mapWithKeys(fn ($text, $key) => [$prefix . $key => $text])->all();
    }

    /** Datos limpios para guardar: los campos de medicamento solo se guardan si es medicamento. */
    public static function attributesFromForm(array $form): array
    {
        $isMedication = ($form['type'] ?? null) === self::TYPE_MEDICATION;

        return [
            'name' => trim((string) $form['name']),
            'type' => $form['type'],
            'active_ingredient' => $isMedication ? trim((string) $form['active_ingredient']) : null,
            'strength' => $isMedication ? $form['strength'] : null,
            'strength_unit' => $isMedication ? $form['strength_unit'] : null,
            'min_stock' => (int) $form['min_stock'],
            'description' => filled($form['description'] ?? null) ? $form['description'] : null,
        ];
    }

    /** Insumo con el mismo nombre (sin distinguir mayúsculas ni espacios de más), si existe. */
    public static function sameName(?string $name, $ignoreId = null): ?self
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $name)));
        if ($name === '') {
            return null;
        }

        return static::whereRaw('LOWER(TRIM(name)) = ?', [$name])
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->first();
    }

    public function isMedication(): bool
    {
        return $this->type === self::TYPE_MEDICATION;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? 'Sin clasificar';
    }

    /** "500 mg", "2,5 ml"; vacío si no tiene concentración. */
    public function strengthLabel(): string
    {
        if ($this->strength === null || !$this->strength_unit) {
            return '';
        }
        $amount = rtrim(rtrim(number_format((float) $this->strength, 2, ',', '.'), '0'), ',');

        return "$amount {$this->strength_unit}";
    }

    /** ¿Hay que reponer? La existencia útil llegó al stock mínimo. */
    public function needsRestock(?int $usableQuantity = null): bool
    {
        return ($usableQuantity ?? $this->quantity) <= $this->min_stock;
    }

    public function movements()
    {
        return $this->hasMany(SupplyMovement::class);
    }

    public function batches()
    {
        return $this->hasMany(SupplyBatch::class);
    }

    /** Lotes con existencia, del que vence antes al que vence después (sin vencimiento al final). */
    public function stockedBatches()
    {
        return $this->batches()
            ->where('quantity', '>', 0)
            ->orderByRaw('expiration_date is null')
            ->orderBy('expiration_date')
            ->orderBy('id');
    }

    /** Lotes que todavía se pueden entregar (con existencia y no vencidos). */
    public function usableBatches()
    {
        return $this->stockedBatches()->where(fn ($q) => $q
            ->whereNull('expiration_date')
            ->orWhereDate('expiration_date', '>=', today(config('app.local_timezone'))->toDateString()));
    }

    /** Agrega usable_quantity: existencia en lotes no vencidos. */
    public function scopeWithUsableQuantity($query)
    {
        return $query->withSum(['batches as usable_quantity' => fn ($q) => $q
            ->where('quantity', '>', 0)
            ->where(fn ($q) => $q
                ->whereNull('expiration_date')
                ->orWhereDate('expiration_date', '>=', today(config('app.local_timezone'))->toDateString())),
        ], 'quantity');
    }

    /**
     * Recalcula la existencia total y el vencimiento más próximo a partir de los lotes.
     */
    public function refreshTotals(): void
    {
        $this->quantity = (int) $this->batches()->sum('quantity');
        $this->expiration_date = $this->batches()->where('quantity', '>', 0)->min('expiration_date');
        $this->save();
    }
}
