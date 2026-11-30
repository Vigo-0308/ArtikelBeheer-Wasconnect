<?php

// MAX – Epic 3: overzicht van onbekende leverancierscodes.

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnbekendeLeveranciersTest extends TestCase
{
    use RefreshDatabase;


    // MAX – Epic 3: 2 bekend, 3 + 2 onbekend (één als getal, zoals Excel
    // het soms geeft) en 1 zonder code.
    protected function setUp(): void
    {
        parent::setUp();
        config(['wasconnect.leveranciers' => ['436' => 'Tricorp']]);

        $import = Import::create([
            'bestandsnaam' => 'exact.xlsx',
            'kolommen' => ['Code', 'Leveranciercode'],
        ]);
        $artikelen = [
            'A1' => '436', 'A2' => '436',
            'B1' => '2136', 'B2' => '2136', 'B3' => 2136,
            'C1' => '777', 'C2' => '777',
            'D1' => '',
        ];
        foreach ($artikelen as $code => $lev) {
            $rij = ['Code' => $code, 'Leveranciercode' => $lev];
            Artikel::create([
                'import_id' => $import->id,
                'code' => $code,
                'origineel' => $rij,
                'huidig' => $rij,
            ]);
        }
    }


    // MAX – Epic 3: de pagina toont alleen de onbekende codes, zonder
    // verwijderknop.
    public function test_pagina_toont_onbekende_codes(): void
    {
        $this->get('/artikelen/onbekende-leveranciers')
            ->assertOk()
            ->assertSee('2136')
            ->assertSee('777')
            ->assertDontSee('>436<', false)
            ->assertDontSee('Verwijderen');
    }


    // MAX – Epic 3: verwijderen kan niet meer; alles blijft staan.
    public function test_verwijderen_bestaat_niet_meer(): void
    {
        $this->delete('/artikelen/onbekende-leveranciers')
            ->assertStatus(405);

        $this->assertSame(8, Artikel::count());
    }
}
