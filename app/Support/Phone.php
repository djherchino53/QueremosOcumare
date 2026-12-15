<?php

namespace App\Support;

/**
 * Regla única para los números de teléfono: exactamente 11 dígitos, sin
 * espacios ni signos, y puede empezar por 0 (p. ej. 04141234567).
 * Se guarda como texto para no perder el 0 inicial.
 */
class Phone
{
    public const PATTERN = '/^[0-9]{11}$/';

    public static function rules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'regex:' . self::PATTERN];
    }

    public static function messages(string $field, string $label = 'El teléfono'): array
    {
        return [
            "$field.required" => "$label es obligatorio.",
            "$field.string" => "$label debe tener exactamente 11 números, sin espacios ni signos (ej. 04141234567).",
            "$field.regex" => "$label debe tener exactamente 11 números, sin espacios ni signos (ej. 04141234567).",
        ];
    }
}
