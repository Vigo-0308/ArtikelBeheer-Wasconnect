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

    // ===== MAX – Epic 3: grote bestanden (prijslijsten) regel voor regel lezen =====
    /**
     * Leest een groot Excel- of CSV-bestand zonder alles tegelijk in het geheugen te houden.
     * Roept $perRij aan met [kolomnaam => waarde] voor elke gevulde regel en geeft de kolomnamen terug.
     * De kopregel is de eerste regel met de meeste gevulde cellen binnen de eerste 15 regels
     * (leveranciers zetten soms een titel of datum boven de tabel).
     *
     * @param  callable(array<string, mixed>): void  $perRij
     * @return array<int, string>
     */
    public static function doorloop(string $pad, string $extensie, callable $perRij): array
    {
        @set_time_limit(0);
        ini_set('memory_limit', '2G');

        $kop = null;
        $buffer = [];
        $geef = function (array $regel) use (&$kop, &$buffer, $perRij): void {
            if (implode('', array_map(fn ($c) => trim((string) $c), $regel)) === '') {
                return;
            }
            if ($kop !== null) {
                $perRij(self::rij($kop, $regel));

                return;
            }
            $buffer[] = $regel;
            if (count($buffer) >= 15) {
                $kop = self::kiesKop($buffer, $perRij);
            }
        };

        if (in_array(strtolower($extensie), ['csv', 'txt'], true)) {
            self::doorloopCsv($pad, $geef);
        } elseif (strtolower($extensie) !== 'xlsx' || ! self::doorloopXlsx($pad, $geef)) {
            // Oud .xls-formaat, of een xlsx die we niet zelf kunnen openen: via PhpSpreadsheet in blokken.
            self::doorloopExcel($pad, $geef);
        }
        if ($kop === null) {
            $kop = self::kiesKop($buffer, $perRij);
        }

        return array_values(array_filter($kop, fn ($k) => $k !== ''));
    }

    /** CSV per regel lezen; scheidingsteken en tekenset (UTF-8 of Windows-1252) worden herkend. */
    private static function doorloopCsv(string $pad, callable $geef): void
    {
        $h = fopen($pad, 'rb');
        $eerste = preg_replace('/^\xEF\xBB\xBF/', '', (string) fgets($h));
        $tellingen = [';' => 0, ',' => 0, "\t" => 0, '|' => 0];
        foreach ($tellingen as $teken => $_) {
            $tellingen[$teken] = substr_count($eerste, $teken);
        }
        arsort($tellingen);
        $scheiding = array_key_first($tellingen);

        rewind($h);
        if (fread($h, 3) !== "\xEF\xBB\xBF") {
            rewind($h);
        }
        while (($regel = fgetcsv($h, null, $scheiding, '"', '')) !== false) {
            if ($regel === [null]) {
                continue;
            }
            if (! mb_check_encoding(implode('', $regel), 'UTF-8')) {
                $regel = array_map(fn ($c) => mb_convert_encoding((string) $c, 'UTF-8', 'Windows-1252'), $regel);
            }
            $geef($regel);
        }
        fclose($h);
    }

    /**
     * Een .xlsx is een zip met XML. We lezen het eerste werkblad in één keer van voor naar achter
     * (XMLReader), zodat ook een lijst met een miljoen regels weinig geheugen kost.
     * Geeft false terug (zonder iets door te geven) als het bestand niet zo te openen is.
     */
    private static function doorloopXlsx(string $pad, callable $geef): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($pad) !== true) {
            return false;
        }
        $blad = self::eersteBlad($zip);
        if ($blad === null || $zip->locateName($blad) === false) {
            $zip->close();

            return false;
        }

        // Gedeelde teksten: Excel bewaart elke tekst één keer en verwijst er vanuit de cellen naar.
        $teksten = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $r = new \XMLReader();
            $r->XML($xml, null, LIBXML_PARSEHUGE | LIBXML_NONET);
            $huidig = null;
            $inUitspraak = false;
            while ($r->read()) {
                if ($r->nodeType === \XMLReader::ELEMENT) {
                    if ($r->localName === 'si') {
                        $huidig = '';
                    } elseif ($r->localName === 'rPh') {
                        $inUitspraak = true;   // fonetische hulptekst (Japans) overslaan
                    } elseif ($r->localName === 't' && $huidig !== null && ! $inUitspraak) {
                        $huidig .= $r->readString();
                    }
                } elseif ($r->nodeType === \XMLReader::END_ELEMENT) {
                    if ($r->localName === 'si') {
                        $teksten[] = $huidig;
                        $huidig = null;
                    } elseif ($r->localName === 'rPh') {
                        $inUitspraak = false;
                    }
                }
            }
            $r->close();
            unset($xml);
        }

        // Werkblad naar een tijdelijk bestand, zodat XMLReader het kan streamen.
        $tijdelijk = tempnam(sys_get_temp_dir(), 'blad');
        $in = $zip->getStream($blad);
        $uit = fopen($tijdelijk, 'wb');
        stream_copy_to_stream($in, $uit);
        fclose($in);
        fclose($uit);
        $zip->close();

        try {
            $r = new \XMLReader();
            $r->open($tijdelijk, null, LIBXML_PARSEHUGE | LIBXML_NONET);
            $regel = null;
            $kolom = -1;
            $type = 'n';
            $waarde = null;
            while ($r->read()) {
                if ($r->nodeType === \XMLReader::ELEMENT) {
                    switch ($r->localName) {
                        case 'row':
                            $regel = [];
                            $kolom = -1;
                            if ($r->isEmptyElement) {
                                $regel = null;
                            }
                            break;
                        case 'c':
                            $ref = $r->getAttribute('r');
                            $kolom = $ref ? self::kolomIndex($ref) : $kolom + 1;
                            $type = $r->getAttribute('t') ?? 'n';
                            $waarde = null;
                            break;
                        case 'v':
                            $waarde = $r->readString();
                            break;
                        case 't':   // inline tekst (t="inlineStr"), eventueel in meerdere stukjes
                            $waarde = ($waarde ?? '').$r->readString();
                            break;
                    }
                } elseif ($r->nodeType === \XMLReader::END_ELEMENT) {
                    if ($r->localName === 'c' && $regel !== null && $waarde !== null) {
                        $regel[$kolom] = self::celWaarde($type, $waarde, $teksten);
                    } elseif ($r->localName === 'row' && $regel !== null) {
                        $geef($regel);
                        $regel = null;
                    }
                }
            }
            $r->close();
        } finally {
            @unlink($tijdelijk);
        }

        return true;
    }

    /** Pad van het eerste werkblad in de zip, via workbook.xml en de relaties. */
    private static function eersteBlad(\ZipArchive $zip): ?string
    {
        $werkmap = @simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $relaties = @simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
        if (! $werkmap || ! $relaties || ! isset($werkmap->sheets->sheet[0])) {
            return null;
        }
        $id = (string) ($werkmap->sheets->sheet[0]->attributes('r', true)['id'] ?? '');
        foreach ($relaties->Relationship as $relatie) {
            if ((string) $relatie['Id'] === $id) {
                $doel = (string) $relatie['Target'];

                return str_starts_with($doel, '/') ? ltrim($doel, '/') : 'xl/'.$doel;
            }
        }

        return null;
    }

    /** "AB12" → 27 (kolomnummer vanaf 0). */
    private static function kolomIndex(string $ref): int
    {
        $letters = strtoupper((string) preg_replace('/\d+$/', '', $ref));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private static function celWaarde(string $type, string $waarde, array $teksten): mixed
    {
        return match ($type) {
            's' => $teksten[(int) $waarde] ?? '',
            'n' => is_numeric($waarde) ? (preg_match('/^-?\d+$/', $waarde) && strlen($waarde) < 19 ? (int) $waarde : (float) $waarde) : $waarde,
            default => $waarde,   // inlineStr, str (formule-uitkomst), b, e, d
        };
    }

    /** Excel in blokken van 50.000 regels lezen, alleen waarden (geen opmaak), alleen het eerste werkblad. */
    private static function doorloopExcel(string $pad, callable $geef): void
    {
        $lezer = IOFactory::createReaderForFile($pad);
        $lezer->setReadDataOnly(true);
        $lezer->setReadEmptyCells(false);
        $info = $lezer->listWorksheetInfo($pad)[0];
        $lezer->setLoadSheetsOnly([$info['worksheetName']]);

        $filter = new class implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter
        {
            public int $van = 1;

            public int $tot = 1;

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->van && $row <= $this->tot;
            }
        };
        $lezer->setReadFilter($filter);

        $blok = 50000;
        for ($van = 1; $van <= max(1, (int) $info['totalRows']); $van += $blok) {
            $filter->van = $van;
            $filter->tot = min($van + $blok - 1, (int) $info['totalRows']);
            $werkmap = $lezer->load($pad);
            $blad = $werkmap->getActiveSheet();
            $hoogste = min($filter->tot, $blad->getHighestDataRow());
            $gevuld = false;
            if ($hoogste >= $van) {
                foreach ($blad->rangeToArray("A{$van}:{$info['lastColumnLetter']}{$hoogste}", null, true, false, false) as $regel) {
                    $gevuld = true;
                    $geef($regel);
                }
            }
            $werkmap->disconnectWorksheets();
            unset($werkmap, $blad);
            // Een leeg blok betekent alleen nog opmaak onder de data: stoppen.
            if (! $gevuld && $van > 1) {
                break;
            }
        }
    }

    /** Kiest de kopregel uit de eerste regels en geeft de regels daaronder alsnog door. */
    private static function kiesKop(array &$buffer, callable $perRij): array
    {
        $beste = 0;
        foreach ($buffer as $i => $regel) {
            $gevuld = count(array_filter($regel, fn ($c) => trim((string) $c) !== ''));
            if ($gevuld > count(array_filter($buffer[$beste], fn ($c) => trim((string) $c) !== ''))) {
                $beste = $i;
            }
        }
        $kop = array_map(fn ($c) => trim((string) $c), $buffer[$beste] ?? []);
        foreach (array_slice($buffer, $beste + 1) as $regel) {
            $perRij(self::rij($kop, $regel));
        }
        $buffer = [];

        return $kop;
    }

    private static function rij(array $kop, array $regel): array
    {
        $rij = [];
        foreach ($kop as $i => $naam) {
            if ($naam !== '') {
                $rij[$naam] = self::waarde(is_string($regel[$i] ?? null) ? trim($regel[$i]) : ($regel[$i] ?? ''));
            }
        }

        return $rij;
    }
    // ===== einde MAX =====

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
