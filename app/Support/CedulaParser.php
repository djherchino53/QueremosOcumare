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
        $raw = self::rawLines($text);
        $lines = array_map(fn ($l) => mb_strtoupper($l, 'UTF-8'), $raw);
        [$lastNames, $firstNames] = self::names($raw, $lines);

        return [
            'dni' => self::number($lines),
            'first_names' => $firstNames,
            'last_names' => $lastNames,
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

    /** Líneas tal como las leyó el OCR (sin pasar a mayúsculas) y sin espacios sobrantes. */
    private static function rawLines(string $text): array
    {
        return array_values(array_filter(array_map(
            fn ($l) => trim(preg_replace('/[ \t]+/', ' ', $l)),
            preg_split('/\R/u', $text)
        ), fn ($l) => $l !== ''));
    }

    /** Índice de la línea donde está el número de cédula, o null. */
    private static function numberLine(array $lines): ?int
    {
        foreach ($lines as $i => $line) {
            if (self::number([$line]) !== null) {
                return $i;
            }
        }

        return null;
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

    /**
     * Apellidos y nombres.
     *
     * Las etiquetas impresas ("APELLIDOS", "NOMBRES") son muy pequeñas y el OCR casi nunca
     * las lee bien, así que si no aparecen se usa la posición: en la cédula los apellidos y
     * los nombres son las dos primeras líneas en MAYÚSCULAS después del número, antes de las
     * fechas. Se descartan las palabras en minúsculas (ruido del OCR, etiquetas mal leídas o
     * la firma "Hendrick Perdomo") y las palabras impresas de la cédula.
     *
     * @return array{0: ?string, 1: ?string} [apellidos, nombres]
     */
    private static function names(array $raw, array $upper): array
    {
        $byLabel = ['APELLIDO' => null, 'NOMBRE' => null];
        foreach ($raw as $i => $line) {
            $label = self::labelOf($upper[$i]);
            if ($label === null || $byLabel[$label] !== null) {
                continue;
            }
            $byLabel[$label] = self::nameRun(self::afterLabel($line)) ?? self::nameRun($raw[$i + 1] ?? '');
        }

        // Candidatos por posición: líneas con un nombre entre el número y la primera fecha.
        $from = self::numberLine($upper);
        $from = $from === null ? 0 : $from + 1;
        $byPosition = [];
        for ($i = $from; $i < count($raw); $i++) {
            if (self::firstDate($upper[$i]) !== null || preg_match('/\d{1,2}\s*\/\s*\d{1,2}\s*\/?\s*\d{4}/', $upper[$i])) {
                break;
            }
            if (($name = self::nameRun($raw[$i])) !== null) {
                $byPosition[] = $name;
            }
        }

        $lastNames = $byLabel['APELLIDO'] ?? $byPosition[0] ?? null;
        $firstNames = $byLabel['NOMBRE'];
        if ($firstNames === null) {
            $rest = array_values(array_filter($byPosition, fn ($n) => $n !== $lastNames));
            $at = array_search($lastNames, $byPosition, true);
            $firstNames = $at === false ? ($rest[0] ?? null) : ($byPosition[$at + 1] ?? null);
        }

        return [$lastNames, $firstNames];
    }

    /** 'APELLIDO' o 'NOMBRE' si la línea empieza con esa etiqueta (aunque el OCR la lea con 1–2 errores). */
    private static function labelOf(string $upperLine): ?string
    {
        if (preg_match('/\bAPELLIDOS?\b/u', $upperLine)) {
            return 'APELLIDO';
        }
        if (preg_match('/\bNOMBRES?\b/u', $upperLine)) {
            return 'NOMBRE';
        }

        $first = self::withoutAccents(preg_split('/[^A-ZÁÉÍÓÚÜÑ]+/u', $upperLine, -1, PREG_SPLIT_NO_EMPTY)[0] ?? '');
        if ($first === '') {
            return null;
        }
        if (min(levenshtein($first, 'APELLIDOS'), levenshtein($first, 'APELLIDO')) <= 2) {
            return 'APELLIDO';
        }
        if (min(levenshtein($first, 'NOMBRES'), levenshtein($first, 'NOMBRE')) <= 1) {
            return 'NOMBRE';
        }

        return null;
    }

    /** Lo que sigue a la primera palabra (la etiqueta) de la línea. */
    private static function afterLabel(string $line): string
    {
        return preg_replace('/^[^\p{L}]*\p{L}+[:.]?/u', '', $line);
    }

    /**
     * La secuencia más larga de palabras en MAYÚSCULAS de la línea (tal como la leyó el OCR),
     * en formato "Título". Null si no hay un nombre creíble.
     */
    private static function nameRun(string $line): ?string
    {
        $tokens = preg_split('/[^\p{L}]+/u', $line, -1, PREG_SPLIT_NO_EMPTY);
        $best = [];
        $run = [];
        foreach ($tokens as $token) {
            $isName = mb_strlen($token) >= 2
                && preg_match('/^[A-ZÁÉÍÓÚÜÑ]+$/u', $token)
                && !in_array(self::withoutAccents($token), self::PRINTED_WORDS, true);
            if ($isName) {
                $run[] = $token;
                if (mb_strlen(implode('', $run)) > mb_strlen(implode('', $best))) {
                    $best = $run;
                }
            } else {
                $run = [];
            }
        }

        if (mb_strlen(implode('', $best)) < 3) {
            return null;
        }

        return mb_convert_case(implode(' ', $best), MB_CASE_TITLE, 'UTF-8');
    }

    /** Palabras impresas en la cédula que nunca son parte del nombre. */
    private const PRINTED_WORDS = ['APELLIDOS', 'APELLIDO', 'NOMBRES', 'NOMBRE', 'CEDULA', 'IDENTIDAD', 'REPUBLICA', 'BOLIVARIANA', 'VENEZUELA', 'NACIMIENTO', 'EDO', 'CIVIL', 'EXPEDICION', 'VENCIMIENTO', 'FIRMA', 'TITULAR', 'DIRECTOR', 'SOLTERO', 'SOLTERA', 'CASADO', 'CASADA', 'DIVORCIADO', 'DIVORCIADA', 'VIUDO', 'VIUDA', 'VENEZOLANO', 'VENEZOLANA', 'EXTRANJERO', 'EXTRANJERA'];

    private static function withoutAccents(string $value): string
    {
        return strtr($value, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    }

    private static function birthDate(array $lines): ?string
    {
        // Primero, la fecha junto a "F. NACIMIENTO": en la misma línea, encima (así está impreso en
        // la cédula actual) o debajo. El OCR suele leer mal la etiqueta: "MACIMENTO", "NACMMENTO".
        foreach ($lines as $i => $line) {
            if (preg_match('/[NM]A[CG][MI]/u', self::withoutAccents($line))) {
                foreach ([$line, $lines[$i - 1] ?? '', $lines[$i + 1] ?? ''] as $candidate) {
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
