<?php

// MAX – Epic 1: bedragen lezen en tonen ("12,50"). Gebruikt door iedereen.

namespace App\Services;

class Bedrag
{
    // MAX – Epic 1: leest "12,50", "€ 1.234,56" of 12.5; null zonder bedrag.
    public static function lees(mixed $waarde): ?float
    {
        if (is_int($waarde) || is_float($waarde)) {
            return (float) $waarde;
        }
        $tekst = preg_replace('/[€\s]/u', '', trim((string) $waarde));
        if (str_contains($tekst, ',')) {
            $tekst = str_replace(['.', ','], ['', '.'], $tekst);
        }

        return is_numeric($tekst) ? (float) $tekst : null;
    }


    // MAX – Epic 1: bedrag tonen als "1.234,56".
    public static function toon(mixed $waarde): string
    {
        $bedrag = self::lees($waarde);

        return $bedrag === null ? '' : number_format($bedrag, 2, ',', '.');
    }


    // MAX – Epic 1: twee bedragen zijn gelijk op de cent.
    public static function gelijk(mixed $a, mixed $b): bool
    {
        return abs((self::lees($a) ?? 0.0) - (self::lees($b) ?? 0.0)) < 0.005;
    }
}
