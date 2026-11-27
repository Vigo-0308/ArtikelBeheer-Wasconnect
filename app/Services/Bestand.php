<?php

// MAX – Epic 1 (US-1.1, US-1.2) en Epic 3: Excel en CSV lezen en schrijven.

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class Bestand
{
    /**
     * MAX – Epic 1 (US-1.1): leest het eerste werkblad. De kopregel is de
     * eerste regel met alle $verplicht (Exact zet soms een titel erboven).
     *
     * @return array{
     *     kolommen: array<int, string>,
     *     rijen: array<int, array<string, mixed>>,
     * }
     */
    public static function lees(string $pad, array $verplicht = []): array
    {
        // Grote exports hebben opmaak tot ver onder de data; lees alleen
        // het deel met echte waarden.
        ini_set('memory_limit', '512M');
        $blad = IOFactory::load($pad)->getActiveSheet();
        $bereik = 'A1:'.$blad->getHighestDataColumn()
            .$blad->getHighestDataRow();
        $raster = $blad->rangeToArray($bereik, null, true, false, false);

        $kopIndex = 0;
        foreach (array_slice($raster, 0, 15) as $i => $regel) {
            if ($verplicht && ! array_diff($verplicht, self::cellen($regel))) {
                $kopIndex = $i;
                break;
            }
        }

        $kop = self::cellen($raster[$kopIndex] ?? []);
        $rijen = [];
        foreach (array_slice($raster, $kopIndex + 1) as $regel) {
            if (! self::isLeeg($regel)) {
                $rijen[] = self::rij($kop, $regel, trim: false);
            }
        }

        return ['kolommen' => self::namen($kop), 'rijen' => $rijen];
    }


    /**
     * MAX – Epic 3: leest een groot Excel- of CSV-bestand regel voor regel.
     * Roept $perRij aan met [kolom => waarde] per gevulde regel en geeft de
     * kolomnamen terug. De kopregel is de regel met de meeste gevulde
     * cellen binnen de eerste 15 (soms staat er een titel boven de tabel).
     *
     * @param  callable(array<string, mixed>): void  $perRij
     * @return array<int, string>
     */
    public static function doorloop(
        string $pad,
        string $extensie,
        callable $perRij,
    ): array {
        @set_time_limit(0);
        ini_set('memory_limit', '2G');

        $kop = null;
        $buffer = [];
        $geef = function (array $regel) use (&$kop, &$buffer, $perRij) {
            if (self::isLeeg($regel)) {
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

        $extensie = strtolower($extensie);
        if (in_array($extensie, ['csv', 'txt'], true)) {
            self::doorloopCsv($pad, $geef);
        } elseif ($extensie !== 'xlsx' || ! self::doorloopXlsx($pad, $geef)) {
            // Oud .xls, of een xlsx die we niet zelf kunnen openen.
            self::doorloopExcel($pad, $geef);
        }
        $kop ??= self::kiesKop($buffer, $perRij);

        return self::namen($kop);
    }


    // MAX – Epic 3: CSV per regel; scheidingsteken en tekenset herkennen.
    private static function doorloopCsv(string $pad, callable $geef): void
    {
        $h = fopen($pad, 'rb');
        $bom = "\xEF\xBB\xBF";
        $eerste = (string) fgets($h);
        $tellingen = [];
        foreach ([';', ',', "\t", '|'] as $teken) {
            $tellingen[$teken] = substr_count($eerste, $teken);
        }
        arsort($tellingen);
        $scheiding = array_key_first($tellingen);

        rewind($h);
        if (fread($h, 3) !== $bom) {
            rewind($h);
        }
        while (($regel = fgetcsv($h, null, $scheiding, '"', '')) !== false) {
            if ($regel === [null]) {
                continue;
            }
            if (! mb_check_encoding(implode('', $regel), 'UTF-8')) {
                $regel = array_map(
                    fn ($c) => mb_convert_encoding(
                        (string) $c, 'UTF-8', 'Windows-1252'
                    ),
                    $regel
                );
            }
            $geef($regel);
        }
        fclose($h);
    }


    // MAX – Epic 3: een .xlsx is een zip met XML. Het eerste werkblad wordt
    // van voor naar achter gelezen (XMLReader), dus ook een miljoen regels
    // kost weinig geheugen. False als het bestand zo niet te openen is.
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
        $teksten = self::gedeeldeTeksten($zip);

        // Werkblad naar een tijdelijk bestand, zodat XMLReader kan streamen.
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
                            $regel = $r->isEmptyElement ? null : [];
                            $kolom = -1;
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
                        case 't':   // inline tekst, soms in meerdere stukjes
                            $waarde = ($waarde ?? '').$r->readString();
                            break;
                    }
                } elseif ($r->nodeType === \XMLReader::END_ELEMENT
                    && $regel !== null) {
                    if ($r->localName === 'c' && $waarde !== null) {
                        $regel[$kolom] = self::celWaarde(
                            $type, $waarde, $teksten
                        );
                    } elseif ($r->localName === 'row') {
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


    // MAX – Epic 3: Excel bewaart elke tekst één keer (sharedStrings.xml)
    // en de cellen verwijzen ernaar.
    private static function gedeeldeTeksten(\ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $teksten = [];
        $r = new \XMLReader();
        $r->XML($xml, null, LIBXML_PARSEHUGE | LIBXML_NONET);
        $huidig = null;
        $inUitspraak = false;   // fonetische hulptekst (rPh) overslaan
        while ($r->read()) {
            $naam = $r->localName;
            if ($r->nodeType === \XMLReader::ELEMENT) {
                if ($naam === 'si') {
                    $huidig = '';
                } elseif ($naam === 'rPh') {
                    $inUitspraak = true;
                } elseif ($naam === 't' && $huidig !== null && ! $inUitspraak) {
                    $huidig .= $r->readString();
                }
            } elseif ($r->nodeType === \XMLReader::END_ELEMENT) {
                if ($naam === 'si') {
                    $teksten[] = $huidig;
                    $huidig = null;
                } elseif ($naam === 'rPh') {
                    $inUitspraak = false;
                }
            }
        }
        $r->close();

        return $teksten;
    }


    // MAX – Epic 3: pad van het eerste werkblad, via workbook.xml.
    private static function eersteBlad(\ZipArchive $zip): ?string
    {
        $lees = fn ($naam) => @simplexml_load_string(
            (string) $zip->getFromName($naam)
        );
        $werkmap = $lees('xl/workbook.xml');
        $relaties = $lees('xl/_rels/workbook.xml.rels');
        if (! $werkmap || ! $relaties || ! isset($werkmap->sheets->sheet[0])) {
            return null;
        }
        $blad = $werkmap->sheets->sheet[0];
        $id = (string) ($blad->attributes('r', true)['id'] ?? '');
        foreach ($relaties->Relationship as $relatie) {
            if ((string) $relatie['Id'] === $id) {
                $doel = (string) $relatie['Target'];

                return str_starts_with($doel, '/')
                    ? ltrim($doel, '/')
                    : 'xl/'.$doel;
            }
        }

        return null;
    }


    // MAX – Epic 3: "AB12" → 27 (kolomnummer vanaf 0).
    private static function kolomIndex(string $ref): int
    {
        $letters = strtoupper((string) preg_replace('/\d+$/', '', $ref));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }


    // MAX – Epic 3: waarde van één xlsx-cel.
    private static function celWaarde(
        string $type,
        string $waarde,
        array $teksten,
    ): mixed {
        if ($type === 's') {
            return $teksten[(int) $waarde] ?? '';
        }
        if ($type !== 'n' || ! is_numeric($waarde)) {
            return $waarde;   // inlineStr, str (formule), b, e, d
        }
        $geheel = preg_match('/^-?\d+$/', $waarde) && strlen($waarde) < 19;

        return $geheel ? (int) $waarde : (float) $waarde;
    }


    // MAX – Epic 3: Excel in blokken van 50.000 regels lezen, alleen
    // waarden (geen opmaak) en alleen het eerste werkblad.
    private static function doorloopExcel(string $pad, callable $geef): void
    {
        $lezer = IOFactory::createReaderForFile($pad);
        $lezer->setReadDataOnly(true);
        $lezer->setReadEmptyCells(false);
        $info = $lezer->listWorksheetInfo($pad)[0];
        $lezer->setLoadSheetsOnly([$info['worksheetName']]);

        $filter = new class implements IReadFilter
        {
            public int $van = 1;

            public int $tot = 1;

            public function readCell(
                string $columnAddress,
                int $row,
                string $worksheetName = '',
            ): bool {
                return $row >= $this->van && $row <= $this->tot;
            }
        };
        $lezer->setReadFilter($filter);

        $blok = 50000;
        $totaal = (int) $info['totalRows'];
        for ($van = 1; $van <= max(1, $totaal); $van += $blok) {
            $filter->van = $van;
            $filter->tot = min($van + $blok - 1, $totaal);
            $werkmap = $lezer->load($pad);
            $blad = $werkmap->getActiveSheet();
            $hoogste = min($filter->tot, $blad->getHighestDataRow());
            $gevuld = false;
            if ($hoogste >= $van) {
                $bereik = "A{$van}:{$info['lastColumnLetter']}{$hoogste}";
                $regels = $blad->rangeToArray(
                    $bereik, null, true, false, false
                );
                foreach ($regels as $regel) {
                    $gevuld = true;
                    $geef($regel);
                }
            }
            $werkmap->disconnectWorksheets();
            unset($werkmap, $blad);
            // Een leeg blok betekent alleen nog opmaak onder de data.
            if (! $gevuld && $van > 1) {
                break;
            }
        }
    }


    // MAX – Epic 3: kiest de kopregel uit de eerste regels en geeft de
    // regels daaronder alsnog door.
    private static function kiesKop(array &$buffer, callable $perRij): array
    {
        $gevuld = fn ($regel) => count(
            array_filter(self::cellen($regel), fn ($c) => $c !== '')
        );
        $beste = 0;
        foreach ($buffer as $i => $regel) {
            if ($gevuld($regel) > $gevuld($buffer[$beste])) {
                $beste = $i;
            }
        }
        $kop = self::cellen($buffer[$beste] ?? []);
        foreach (array_slice($buffer, $beste + 1) as $regel) {
            $perRij(self::rij($kop, $regel));
        }
        $buffer = [];

        return $kop;
    }


    /**
     * MAX – Epic 1 (US-1.2): schrijft een werkmap met één of meer tabbladen.
     * We schrijven de xlsx zelf, regel voor regel naar schijf. Met
     * PhpSpreadsheet raakte het geheugen op bij duizenden artikelen.
     *
     * @param  array<string, array<int, array<int, mixed>>>  $tabbladen
     *     [naam => regels], de eerste regel is de kop
     */
    public static function schrijf(array $tabbladen, string $pad): void
    {
        $zip = new \ZipArchive();
        $zip->open($pad, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $tijdelijk = [];
        $bladen = $relaties = $types = '';
        $nr = 0;
        foreach ($tabbladen as $naam => $regels) {
            $nr++;
            $tijdelijk[] = $bestand = self::schrijfBlad($regels);
            $zip->addFile($bestand, "xl/worksheets/sheet$nr.xml");
            $bladen .= '<sheet name="'.self::xml((string) $naam).'"'
                ." sheetId=\"$nr\" r:id=\"rId$nr\"/>";
            $relaties .= "<Relationship Id=\"rId$nr\" Target="
                ."\"worksheets/sheet$nr.xml\" Type=\"".self::REL
                .'/worksheet"/>';
            $types .= "<Override PartName=\"/xl/worksheets/sheet$nr.xml\""
                .' ContentType="'.self::TYPE.'.worksheet+xml"/>';
        }
        $stijl = $nr + 1;

        $kop = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $pakket = 'http://schemas.openxmlformats.org/package/2006';
        $zip->addFromString('[Content_Types].xml', $kop
            ."<Types xmlns=\"$pakket/content-types\">"
            .'<Default Extension="rels" ContentType="application/'
            .'vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="'
            .self::TYPE.'.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="'
            .self::TYPE.'.styles+xml"/>'
            .$types.'</Types>');
        $zip->addFromString('_rels/.rels', $kop
            ."<Relationships xmlns=\"$pakket/relationships\">"
            .'<Relationship Id="rId1" Target="xl/workbook.xml" Type="'
            .self::REL.'/officeDocument"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $kop
            .'<workbook xmlns="'.self::MAIN.'" xmlns:r="'
            .'http://schemas.openxmlformats.org/officeDocument/2006/'
            .'relationships"><sheets>'.$bladen.'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $kop
            ."<Relationships xmlns=\"$pakket/relationships\">".$relaties
            ."<Relationship Id=\"rId$stijl\" Target=\"styles.xml\" Type=\""
            .self::REL.'/styles"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $kop
            .'<styleSheet xmlns="'.self::MAIN.'">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/>'
            .'</font></fonts><fills count="1"><fill><patternFill '
            .'patternType="none"/></fill></fills><borders count="1">'
            .'<border/></borders><cellStyleXfs count="1"><xf/>'
            .'</cellStyleXfs><cellXfs count="1"><xf/></cellXfs>'
            .'</styleSheet>');
        $zip->close();

        foreach ($tijdelijk as $bestand) {
            @unlink($bestand);
        }
    }


    // MAX – Epic 1 (US-1.2): vaste namen uit het xlsx-formaat.
    private const MAIN =
        'http://schemas.openxmlformats.org/spreadsheetml/2006/main';


    private const REL =
        'http://schemas.openxmlformats.org/officeDocument/2006/relationships';


    private const TYPE =
        'application/vnd.openxmlformats-officedocument.spreadsheetml';


    // MAX – Epic 1 (US-1.2): één tabblad als xml-bestand, regel voor regel.
    private static function schrijfBlad(array $regels): string
    {
        $bestand = tempnam(sys_get_temp_dir(), 'blad');
        $h = fopen($bestand, 'wb');
        fwrite($h, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="'.self::MAIN.'"><sheetData>');
        $letters = [];
        foreach (array_values($regels) as $r => $regel) {
            $nr = $r + 1;
            $xml = "<row r=\"$nr\">";
            foreach (array_values($regel) as $k => $waarde) {
                $ref = ($letters[$k] ??= self::kolomLetters($k)).$nr;
                $xml .= self::cel($ref, $waarde);
            }
            fwrite($h, $xml.'</row>');
        }
        fwrite($h, '</sheetData></worksheet>');
        fclose($h);

        return $bestand;
    }


    // MAX – Epic 1 (US-1.2): één cel. Tekst blijft tekst, anders vallen
    // voorloopnullen weg (00123 wordt dan 123).
    private static function cel(string $ref, mixed $waarde): string
    {
        if ($waarde === null || $waarde === '') {
            return '';
        }
        if (is_bool($waarde)) {
            return "<c r=\"$ref\" t=\"b\"><v>".(int) $waarde.'</v></c>';
        }
        if (is_int($waarde) || (is_float($waarde) && is_finite($waarde))) {
            return "<c r=\"$ref\"><v>".var_export($waarde, true).'</v></c>';
        }

        return "<c r=\"$ref\" t=\"inlineStr\"><is><t xml:space=\"preserve\">"
            .self::xml((string) $waarde).'</t></is></c>';
    }


    // MAX – Epic 1 (US-1.2): 0 → "A", 27 → "AB".
    private static function kolomLetters(int $index): string
    {
        $letters = '';
        for ($i = $index + 1; $i > 0; $i = intdiv($i - 1, 26)) {
            $letters = chr(65 + ($i - 1) % 26).$letters;
        }

        return $letters;
    }


    // MAX – Epic 1 (US-1.2): tekst veilig in xml (ook stuurtekens eruit).
    private static function xml(string $tekst): string
    {
        if (! mb_check_encoding($tekst, 'UTF-8')) {
            $tekst = mb_convert_encoding($tekst, 'UTF-8', 'Windows-1252');
        }
        $tekst = (string) preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}'
            .'\x{10000}-\x{10FFFF}]/u', '', $tekst
        );

        return htmlspecialchars($tekst, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }


    // MAX – Epic 1: één regel als [kolomnaam => waarde].
    private static function rij(
        array $kop,
        array $regel,
        bool $trim = true,
    ): array {
        $rij = [];
        foreach ($kop as $i => $naam) {
            if ($naam !== '') {
                $waarde = $regel[$i] ?? '';
                $rij[$naam] = self::waarde(
                    $trim && is_string($waarde) ? trim($waarde) : $waarde
                );
            }
        }

        return $rij;
    }


    // MAX – Epic 1: alle cellen van een regel als getrimde tekst.
    private static function cellen(array $regel): array
    {
        return array_map(fn ($c) => trim((string) $c), $regel);
    }


    // MAX – Epic 1: regel zonder enige waarde.
    private static function isLeeg(array $regel): bool
    {
        return implode('', self::cellen($regel)) === '';
    }


    // MAX – Epic 1: kolomnamen zonder lege kolommen.
    private static function namen(array $kop): array
    {
        return array_values(array_filter($kop, fn ($k) => $k !== ''));
    }


    // MAX – Epic 1: barcodes komen als 8.7E+12 uit Excel; maak er weer
    // hele cijfers van.
    private static function waarde(mixed $waarde): mixed
    {
        if (is_float($waarde) && floor($waarde) === $waarde
            && abs($waarde) >= 1e9) {
            return number_format($waarde, 0, '', '');
        }

        return $waarde ?? '';
    }
}
