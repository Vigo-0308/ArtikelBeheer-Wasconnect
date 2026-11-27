<?php

// MAX – Epic 1 (US-1.2): test voor het schrijven van de export.
// Draaien met: php artisan test

namespace Tests\Unit;

use App\Services\Bestand;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class BestandSchrijfTest extends TestCase
{
    // MAX – Epic 1 (US-1.2): Excel kan het bestand openen, met de juiste
    // tabbladen, tekst blijft tekst en getallen blijven getallen.
    public function test_export_is_een_geldig_excel_bestand(): void
    {
        $pad = tempnam(sys_get_temp_dir(), 'test');
        Bestand::schrijf([
            'Artikelen' => [
                ['Code', 'Omschrijving', 'Prijs'],
                ['00123', 'Zeep & <spons>', 12.5],
                ['456', '', 3],
            ],
            'Wijzigingen' => [['Code', 'Veld', 'Oud', 'Nieuw']],
        ], $pad);

        $werkmap = IOFactory::load($pad);
        unlink($pad);

        $this->assertSame(
            ['Artikelen', 'Wijzigingen'], $werkmap->getSheetNames()
        );
        $blad = $werkmap->getSheet(0);
        $tekst = fn ($cel) => (string) $blad->getCell($cel)->getValue();
        $this->assertSame('inlineStr', $blad->getCell('A2')->getDataType());
        $this->assertSame('00123', $tekst('A2'));
        $this->assertSame('Zeep & <spons>', $tekst('B2'));
        $this->assertSame(12.5, $blad->getCell('C2')->getValue());
        $this->assertEquals(3, $blad->getCell('C3')->getValue());
        $this->assertSame(
            'Nieuw', (string) $werkmap->getSheet(1)->getCell('D1')->getValue()
        );
    }
}
