<?php

// VIGO – Epic 4: btw-code inkoop op herkomst en prijzen procentueel
// aanpassen.

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class BtwPrijsTest extends TestCase
{
    use RefreshDatabase;


    // VIGO – Epic 4: Tricorp (NL), Dassy (BE) en Ballyclare (GB, zonder
    // artikelen), plus één onbekende leverancier.
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'wasconnect.leveranciers' => [
                '436' => 'Tricorp', '500' => 'Dassy', '600' => 'Ballyclare',
            ],
            'wasconnect.landen' => [
                'Tricorp' => 'NL', 'Dassy' => 'BE', 'Ballyclare' => 'GB',
            ],
            'wasconnect.eu_landen' => ['BE' => 'België'],
            'wasconnect.btw_inkoop' => [
                'nl' => 'IH', 'eu' => 'ICP', 'buiten-eu' => 'IMP',
            ],
        ]);

        $import = Import::create([
            'bestandsnaam' => 'exact.xlsx',
            'kolommen' => [
                'Code', 'Leveranciercode', 'Artikelgroep', 'Btw-code inkoop',
                'Inkoopprijs', 'Verkoopprijs',
            ],
        ]);
        $artikelen = [
            ['A1', '436', 'PBM', 'IH', 10.0, 20.0],
            ['A2', '436', 'Werkschoenen', '', '12,50', ''],
            ['B1', '500', 'PBM', 'IH', 100.0, 150.0],
            ['C1', '999', 'PBM', 'XX', 1.0, 2.0],
        ];
        foreach ($artikelen as [$code, $lev, $groep, $btw, $in, $uit]) {
            $rij = [
                'Code' => $code, 'Leveranciercode' => $lev,
                'Artikelgroep' => $groep, 'Btw-code inkoop' => $btw,
                'Inkoopprijs' => $in, 'Verkoopprijs' => $uit,
            ];
            Artikel::create([
                'import_id' => $import->id, 'code' => $code,
                'origineel' => $rij, 'huidig' => $rij,
            ]);
        }
    }


    // VIGO – Epic 4: kort hulpje om één veld van een artikel te lezen.
    private function veld(string $code, string $veld): mixed
    {
        return Artikel::where('code', $code)->first()->huidig[$veld];
    }


    // VIGO – Epic 4 (US-4.1): per leverancier het land en de btw-code.
    public function test_overzicht_leveranciers_en_landen(): void
    {
        $this->get('/artikelen/leveranciers-landen')
            ->assertOk()
            ->assertSeeInOrder(['Tricorp', 'Nederland', 'IH'])
            ->assertSeeInOrder(['Dassy', 'België', 'EU', 'ICP'])
            ->assertSeeInOrder([
                'Ballyclare', 'Verenigd Koninkrijk', 'Buiten de EU', 'IMP',
            ]);
    }


    // VIGO – Epic 4 (US-4.2): foute btw-code inkoop geeft een melding.
    public function test_scherm_toont_foute_btw_inkoop(): void
    {
        $this->get('/artikelen')
            ->assertOk()
            ->assertSee('Btw-code inkoop is leeg, moet IH (NL)')
            ->assertSee('Btw-code inkoop is IH, moet ICP (BE)')
            ->assertSee('Btw-code inkoop op herkomst (2)');
    }


    // VIGO – Epic 4 (US-4.2): knop zet de code op basis van het land;
    // onbekende herkomst blijft zoals hij is.
    public function test_btw_inkoop_op_herkomst(): void
    {
        $this->post('/artikelen/btw-inkoop')
            ->assertSessionHas('melding',
                'Btw-code inkoop aangepast op herkomst bij 2 artikelen.');

        $this->assertSame('IH', $this->veld('A1', 'Btw-code inkoop'));
        $this->assertSame('IH', $this->veld('A2', 'Btw-code inkoop'));
        $this->assertSame('ICP', $this->veld('B1', 'Btw-code inkoop'));
        $this->assertSame('XX', $this->veld('C1', 'Btw-code inkoop'));
    }


    // VIGO – Epic 4 (US-4.2): btw-code inkoop met de hand aanpassen; kleine
    // letters worden hoofdletters.
    public function test_btw_inkoop_met_de_hand(): void
    {
        $c1 = Artikel::where('code', 'C1')->first();

        $this->put("/artikelen/{$c1->id}", ['btw_inkoop' => 'imp'])
            ->assertSessionHas('melding', 'Artikel C1 opgeslagen.');

        $this->assertSame('IMP', $this->veld('C1', 'Btw-code inkoop'));
    }


    // VIGO – Epic 4 (US-4.3): +10% voor één leverancier, beide prijzen.
    public function test_procent_per_leverancier(): void
    {
        $this->post('/artikelen/prijzen-procent', [
            'procent' => '10', 'prijs' => 'beide', 'leverancier' => '436',
        ])->assertSessionHas('melding',
            'Prijzen +10% aangepast bij 2 artikelen.');

        $this->assertEquals(11.0, $this->veld('A1', 'Inkoopprijs'));
        $this->assertEquals(22.0, $this->veld('A1', 'Verkoopprijs'));
        $this->assertEquals(13.75, $this->veld('A2', 'Inkoopprijs'));
        // Lege verkoopprijs blijft leeg.
        $this->assertSame('', $this->veld('A2', 'Verkoopprijs'));
        $this->assertEquals(100.0, $this->veld('B1', 'Inkoopprijs'));
    }


    // VIGO – Epic 4 (US-4.3): -2,5% op verkoop voor een artikelgroep.
    public function test_procent_per_artikelgroep(): void
    {
        $this->post('/artikelen/prijzen-procent', [
            'procent' => '-2,5', 'prijs' => 'verkoop',
            'artikelgroep' => 'PBM',
        ])->assertSessionHas('melding',
            'Prijzen -2,5% aangepast bij 3 artikelen.');

        $this->assertEquals(19.5, $this->veld('A1', 'Verkoopprijs'));
        $this->assertEquals(10.0, $this->veld('A1', 'Inkoopprijs'));
        $this->assertEquals(146.25, $this->veld('B1', 'Verkoopprijs'));
    }


    // VIGO – Epic 4 (US-4.3): alleen de aangevinkte artikelen.
    public function test_procent_voor_gekozen_artikelen(): void
    {
        $b1 = Artikel::where('code', 'B1')->first();

        $this->post('/artikelen/prijzen-procent', [
            'procent' => '5', 'prijs' => 'inkoop',
            'artikelen' => [$b1->id],
        ]);

        $this->assertEquals(105.0, $this->veld('B1', 'Inkoopprijs'));
        $this->assertEquals(10.0, $this->veld('A1', 'Inkoopprijs'));
    }


    // VIGO – Epic 4 (US-4.3): artikelgroep én leverancier samen: alleen
    // artikelen die bij allebei horen.
    public function test_procent_artikelgroep_en_leverancier(): void
    {
        $this->post('/artikelen/prijzen-procent', [
            'procent' => '10', 'prijs' => 'inkoop',
            'artikelgroep' => 'PBM', 'leverancier' => '436',
        ])->assertSessionHas('melding',
            'Prijzen +10% aangepast bij 1 artikelen.');

        $this->assertEquals(11.0, $this->veld('A1', 'Inkoopprijs'));
        $this->assertEquals(100.0, $this->veld('B1', 'Inkoopprijs'));
        $this->assertSame('12,50', $this->veld('A2', 'Inkoopprijs'));
    }


    // VIGO – Epic 4 (US-4.4): eerst oud en nieuw zien; er wordt dan nog
    // niets opgeslagen.
    public function test_voorbeeld_toont_oud_en_nieuw(): void
    {
        $this->post('/artikelen/prijzen-procent/voorbeeld', [
            'procent' => '10', 'prijs' => 'inkoop', 'leverancier' => '436',
        ])
            ->assertOk()
            ->assertSee('Prijzen +10%: oud en nieuw')
            ->assertSeeInOrder(['A1', '10,00', '11,00'])
            ->assertSeeInOrder(['A2', '12,50', '13,75'])
            ->assertDontSee('B1')
            ->assertSee('name="leverancier" value="436"', false);

        $this->assertEquals(10.0, $this->veld('A1', 'Inkoopprijs'));
    }


    // VIGO – Epic 4 (US-4.3, US-4.4): zonder keuze of percentage gebeurt er
    // niks.
    public function test_procent_zonder_keuze_doet_niks(): void
    {
        $this->post('/artikelen/prijzen-procent', [
            'procent' => '10', 'prijs' => 'beide',
        ])->assertSessionHasErrors('artikelen');

        $this->post('/artikelen/prijzen-procent/voorbeeld', [
            'procent' => '0', 'prijs' => 'beide', 'leverancier' => '436',
        ])->assertRedirect('/artikelen')->assertSessionHasErrors('procent');

        $this->post('/artikelen/prijzen-procent', [
            'procent' => 'abc', 'prijs' => 'beide', 'leverancier' => '436',
        ])->assertSessionHasErrors('procent');

        $this->assertEquals(10.0, $this->veld('A1', 'Inkoopprijs'));
    }


    // VIGO – Epic 4 (US-4.5): filteren op een leeg veld, of op een of meer
    // lege velden. A2 heeft geen btw-code inkoop en geen verkoopprijs.
    public function test_filter_op_lege_velden(): void
    {
        $this->get('/artikelen?leeg=Verkoopprijs')
            ->assertOk()
            ->assertSee('Kies A2')
            ->assertDontSee('Kies A1')
            ->assertSee('Leeg: Verkoopprijs, Btw-code inkoop');

        $this->get('/artikelen?leeg=*')
            ->assertSee('Kies A2')
            ->assertDontSee('Kies B1');

        // Eenheid staat niet in dit bestand, dus ook niet in het filter.
        $this->get('/artikelen')
            ->assertSee('<option value="Inkoopprijs"', false)
            ->assertDontSee('<option value="Eenheid"', false);
    }


    // VIGO – Epic 4 (US-4.6): de lijst met lege velden downloaden. Met
    // leeg=Verkoopprijs alleen A2; de kolom Leeg noemt alle lege velden.
    public function test_lege_velden_downloaden(): void
    {
        $antwoord = $this->get(
            '/artikelen/lege-velden/download?leeg=Verkoopprijs'
        )->assertOk();
        $blad = IOFactory::load($antwoord->getFile()->getPathname())
            ->getSheet(0)->toArray();

        $this->assertSame(['Code', 'Omschrijving', 'Leeg', 'Inkoopprijs'],
            array_slice($blad[0], 0, 4));
        $this->assertSame('A2', $blad[1][0]);
        $this->assertSame('Verkoopprijs, Btw-code inkoop', $blad[1][2]);
        $this->assertCount(2, $blad);
    }
}
