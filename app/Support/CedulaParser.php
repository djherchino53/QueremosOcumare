<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Saca de un texto leído por OCR en el frente de la cédula venezolana:
 * número (con V/E), nombres, apellidos y fecha de nacimiento.
 *
 * El OCR se equivoca, así que cada campo es "mejor esfuerzo": si no se reconoce
 * con seguridad queda en null y la persona lo completa a mano. Nada se guarda aquí.
 */
class CedulaParser
{
    /** @return array{dni: ?string, first_names: ?string, last_names: ?string, birth_date: ?string} */
    public static function parse(string $text): array
    {
        $lines = self::lines($text);

        return [
            'dni' => self::number($lines),
            'first_names' => self::labelled($lines, 'NOMBRE'),
            'last_names' => self::labelled($lines, 'APELLIDO'),
            'birth_date' => self::birthDate($lines),
        ];
    }

    /** "v 12.345.678" -> "V-12345678"; null si no parece una cédula. */
    public static function normalizeDni(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));
        $letter = preg_match('/^\s*([VE])/', $value, $m) ? $m[1] : 'V';
        $digits = preg_replace('/\D/', '', $value);

        if (strlen($digits) < 5 || strlen($digits) > 9) {
            return null;
        }

        return $letter . '-' . $digits;
    }

    /** Líneas en mayúsculas (con sus tildes) y sin espacios sobrantes. */
    private static function lines(string $text): array
    {
        $text = mb_strtoupper($text, 'UTF-8');

        return array_values(array_filter(array_map(
            fn ($l) => trim(preg_replace('/[ \t]+/', ' ', $l)),
            preg_split('/\R/u', $text)
        ), fn ($l) => $l !== ''));
    }

    private static function number(array $lines): ?string
    {
        $all = implode("\n", $lines);

        // Con letra: "V 12.345.678", "V-12345678", "E 84.123.456". El OCR a veces lee la V como "Y" o "\/".
        if (preg_match('/(?<![A-Z0-9])(V|E|Y|\\\\\/)\s*[-.:]?\s*(\d{1,3}(?:[.,\s]?\d{3}){1,2})(?!\d)/', $all, $m)) {
            $letter = $m[1] === 'E' ? 'E' : 'V';

            return self::normalizeDni($letter . preg_replace('/\D/', '', $m[2]));
        }

        // Sin letra pero con el formato de puntos de la cédula: 12.345.678
        if (preg_match('/(?<![\d\/])(\d{1,2}\.\d{3}\.\d{3})(?![\d\/])/', $all, $m)) {
            return self::normalizeDni('V' . $m[1]);
        }

        return null;
    }

    /** Valor que acompaña a una etiqueta ("APELLIDOS ...") en la misma línea o en la siguiente. */
    private static function labelled(array $lines, string $label): ?string
    {
        foreach ($lines as $i => $line) {
            if (!preg_match('/\b' . $label . 'S?\b[:.]?(.*)$/', $line, $m)) {
                continue;
            }

            $candidates = [$m[1], $lines[$i + 1] ?? ''];
            foreach ($candidates as $candidate) {
                $name = self::cleanName($candidate);
                if ($name !== null) {
                    return $name;
                }
            }
        }

        return null;
    }

    private static function cleanName(string $value): ?string
    {
        // Solo letras y espacios; fuera números, signos y palabras de otras etiquetas.
        $value = preg_replace('/[^A-ZÁÉÍÓÚÜÑ ]/u', ' ', $value);
        $words = array_filter(explode(' ', $value), fn ($w) => mb_strlen($w) >= 2
            && !in_array(self::withoutAccents($w), ['APELLIDOS', 'APELLIDO', 'NOMBRES', 'NOMBRE', 'CEDULA', 'IDENTIDAD', 'REPUBLICA', 'BOLIVARIANA', 'VENEZUELA', 'NACIMIENTO', 'EDO', 'CIVIL', 'EXPEDICION', 'VENCIMIENTO', 'FIRMA', 'DIRECTOR', 'SOLTERO', 'SOLTERA', 'CASADO', 'CASADA'], true));

        if (!$words || mb_strlen(implode('', $words)) < 3) {
            return null;
        }

        return mb_convert_case(implode(' ', $words), MB_CASE_TITLE, 'UTF-8');
    }

    private static function withoutAccents(string $value): string
    {
        return strtr($value, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    }

    private static function birthDate(array $lines): ?string
    {
        // Primero, la fecha junto a "NACIMIENTO" (en esa línea o la siguiente).
        foreach ($lines as $i => $line) {
            if (str_contains($line, 'NACIM')) {
                foreach ([$line, $lines[$i + 1] ?? ''] as $candidate) {
                    if ($date = self::firstDate($candidate)) {
                        return $date;
                    }
                }
            }
        }

        // Si no hay etiqueta, la más antigua: la de nacimiento es anterior a expedición y vencimiento.
        $dates = [];
        foreach ($lines as $line) {
            preg_match_all('/\d{1,2}\s*[\/\-.]\s*\d{1,2}\s*[\/\-.]\s*\d{4}/', $line, $m);
            foreach ($m[0] as $raw) {
                if ($date = self::firstDate($raw)) {
                    $dates[] = $date;
                }
            }
        }
        sort($dates);

        return $dates[0] ?? null;
    }

    /** Primera fecha dd/mm/aaaa válida y posible como nacimiento, en formato Y-m-d. */
    private static function firstDate(string $text): ?string
    {
        preg_match_all('/(\d{1,2})\s*[\/\-.]\s*(\d{1,2})\s*[\/\-.]\s*(\d{4})/', $text, $all, PREG_SET_ORDER);
        foreach ($all as [, $d, $mo, $y]) {
            if (!checkdate((int) $mo, (int) $d, (int) $y)) {
                continue;
            }
            $date = Carbon::create((int) $y, (int) $mo, (int) $d);
            if ($date->year >= 1900 && $date->lte(today())) {
                return $date->toDateString();
            }
        }

        return null;
    }
}
