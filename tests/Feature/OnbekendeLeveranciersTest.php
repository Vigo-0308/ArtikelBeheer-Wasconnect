<?php

// MAX – Epic 3: artikelen van onbekende leverancierscodes verwijderen (per code en allemaal).

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnbekendeLeveranciersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['wasconnect.leveranciers' => ['436' => 'Tricorp']]);

        $import = Import::create(['bestandsnaam' => 'exact.xlsx', 'kolommen' => ['Code', 'Leveranciercode']]);
        // 2 bekend, 3 + 2 onbekend (waarvan één als getal, zoals Excel het soms geeft), 1 zonder code.
        foreach ([['A1', '436'], ['A2', '436'], ['B1', '2136'], ['B2', '2136'], ['B3', 2136], ['C1', '777'], ['C2', '777'], ['D1', '']] as [$code, $lev]) {
            $rij = ['Code' => $code, 'Leveranciercode' => $lev];
            Artikel::create(['import_id' => $import->id, 'code' => $code, 'origineel' => $rij, 'huidig' => $rij]);
        }
    }

    private function codes(): array
    {
        return Artikel::orderBy('code')->pluck('code')->all();
    }

    public function test_pagina_toont_knoppen(): void
    {
        $this->get('/artikelen/onbekende-leveranciers')
            ->assertOk()
            ->assertSee('Alle 5 artikelen van onbekende leveranciers verwijderen')
            ->assertSee('De 3 artikelen met leveranciercode 2136 verwijderen?');
    }

    public function test_een_code_verwijderen(): void
    {
        $this->delete('/artikelen/onbekende-leveranciers', ['code' => '2136'])
            ->assertRedirect('/artikelen/onbekende-leveranciers')
            ->assertSessionHas('melding', '3 artikelen met leveranciercode 2136 verwijderd.');

        $this->assertSame(['A1', 'A2', 'C1', 'C2', 'D1'], $this->codes());
    }

    public function test_alle_onbekende_verwijderen_laat_bekende_en_lege_staan(): void
    {
        $this->delete('/artikelen/onbekende-leveranciers')
            ->assertSessionHas('melding', '5 artikelen van onbekende leveranciers verwijderd.');

        $this->assertSame(['A1', 'A2', 'D1'], $this->codes());
    }

    public function test_bekende_leverancier_wordt_niet_verwijderd(): void
    {
        $this->delete('/artikelen/onbekende-leveranciers', ['code' => '436'])->assertSessionHasErrors('code');

        $this->assertCount(8, $this->codes());
    }
}
