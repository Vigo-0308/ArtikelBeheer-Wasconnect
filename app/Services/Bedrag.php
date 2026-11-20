<?php

// MAX – Epic 1: bedragen lezen en tonen ("12,50"). Wordt door iedereen gebruikt.

namespace App\Services;

class Bedrag
{
    /** Leest "12,50", "€ 1.234,56" of 12.5. Geeft null als er geen bedrag staat. */
    public static function lees(mixed $waarde): ?float
    {
        if (is_int($waarde) || is_float($waarde)) {
            return (float) $waarde;
        }
        $tekst = preg_replace('/[€\s]/u', '', trim((string) $waarde));
        if ($tekst === '') {
            return null;
        }
        if (str_contains($tekst, ',')) {
            $tekst = str_replace(',', '.', str_replace('.', '', $tekst));
        }

        return is_numeric($tekst) ? (float) $tekst : null;
    }

    public static function toon(mixed $waarde): string
    {
        $bedrag = self::lees($waarde);

        return $bedrag === null ? '' : number_format($bedrag, 2, ',', '.');
    }

    public static function gelijk(mixed $a, mixed $b): bool
    {
        return abs((self::lees($a) ?? 0.0) - (self::lees($b) ?? 0.0)) < 0.005;
    }
}
