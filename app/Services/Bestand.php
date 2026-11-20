<?php

// MAX – Epic 1 (US-1.1, US-1.2): Excel en CSV lezen en schrijven.

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Epic 1: Excel- en CSV-bestanden lezen en schrijven.
 */
class Bestand
{
    /**
     * Leest het eerste werkblad. De kopregel is de eerste regel waarin alle $verplicht staan
     * (Exact zet soms een titel boven de tabel).
     *
     * @return array{kolommen: array<int, string>, rijen: array<int, array<string, mixed>>}
     */
    public static function lees(string $pad, array $verplicht = []): array
    {
        // Grote Exact-exports hebben opmaak tot ver onder de data; lees alleen het deel met echte waarden.
        ini_set('memory_limit', '512M');
        $blad = IOFactory::load($pad)->getActiveSheet();
        $bereik = 'A1:' . $blad->getHighestDataColumn() . $blad->getHighestDataRow();
        $raster = $blad->rangeToArray($bereik, null, true, false, false);

        $kopIndex = 0;
        foreach (array_slice($raster, 0, 15) as $i => $regel) {
            $cellen = array_map(fn ($c) => trim((string) $c), $regel);
            if ($verplicht && ! array_diff($verplicht, $cellen)) {
                $kopIndex = $i;
                break;
            }
        }

        $kop = array_map(fn ($c) => trim((string) $c), $raster[$kopIndex] ?? []);
        $rijen = [];
        foreach (array_slice($raster, $kopIndex + 1) as $regel) {
            if (implode('', array_map(fn ($c) => trim((string) $c), $regel)) === '') {
                continue;
            }
            $rij = [];
            foreach ($kop as $i => $naam) {
                if ($naam !== '') {
                    $rij[$naam] = self::waarde($regel[$i] ?? '');
                }
            }
            $rijen[] = $rij;
        }

        return ['kolommen' => array_values(array_filter($kop, fn ($k) => $k !== '')), 'rijen' => $rijen];
    }

    /**
     * Schrijft een werkmap met één of meer tabbladen.
     *
     * @param  array<string, array<int, array<int, mixed>>>  $tabbladen  [naam => regels, eerste regel is de kop]
     */
    public static function schrijf(array $tabbladen, string $pad): void
    {
        $werkmap = new Spreadsheet();
        $werkmap->removeSheetByIndex(0);
        foreach ($tabbladen as $naam => $regels) {
            $blad = $werkmap->createSheet();
            $blad->setTitle($naam);
            foreach ($regels as $r => $regel) {
                foreach (array_values($regel) as $k => $waarde) {
                    $cel = [$k + 1, $r + 1];
                    // Codes en barcodes blijven tekst, anders maakt Excel er een getal van (voorloopnullen weg).
                    is_string($waarde) ? $blad->setCellValueExplicit($cel, $waarde, 's') : $blad->setCellValue($cel, $waarde);
                }
            }
        }
        (new Xlsx($werkmap))->save($pad);
    }

    /** Barcodes komen als 8.7E+12 uit Excel; daar maken we weer hele cijfers van. */
    private static function waarde(mixed $waarde): mixed
    {
        if (is_float($waarde) && floor($waarde) === $waarde && abs($waarde) >= 1e9) {
            return number_format($waarde, 0, '', '');
        }

        return $waarde ?? '';
    }
}
