<?php

// MAX – Epic 1 (US-1.2): het Excel-bestand downloaden voor Exact.

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;


    // MAX – Epic 1 (US-1.2): een vinkje "V" wordt "ja", de rest blijft.
    public function test_vinkjes_worden_ja(): void
    {
        $import = Import::create([
            'bestandsnaam' => 'exact.xlsx',
            'kolommen' => ['Code', 'Inkoop', 'Btw-code: Verkoop'],
        ]);
        $rij = ['Code' => 'A1', 'Inkoop' => 'V', 'Btw-code: Verkoop' => 'VH'];
        Artikel::create([
            'import_id' => $import->id,
            'code' => 'A1',
            'origineel' => $rij,
            'huidig' => $rij,
        ]);

        $antwoord = $this->get('/exporteren/download')->assertOk();
        $blad = IOFactory::load($antwoord->getFile()->getPathname())
            ->getSheet(0);

        $this->assertSame('ja', (string) $blad->getCell('B2')->getValue());
        $this->assertSame('VH', (string) $blad->getCell('C2')->getValue());
    }
}
