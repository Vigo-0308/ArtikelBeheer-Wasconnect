<?php

// MAX – Epic 3: meerdere (grote) prijslijsten tegelijk uploaden, koppelen en overnemen.

namespace Tests\Feature;

use App\Models\Artikel;
use App\Models\Import;
use App\Services\PrijslijstKoppeling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PrijslijstTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['wasconnect.leveranciers' => ['436' => 'Tricorp', '132' => 'MTS']]);

        $import = Import::create(['bestandsnaam' => 'exact.xlsx', 'kolommen' => ['Code', 'Omschrijving', 'Artikelcode leverancier', 'Leveranciercode', 'Inkoopprijs', 'Verkoopprijs']]);
        $rijen = [];
        // 1000 Tricorp-artikelen zoals in Exact: 33-<model><kleurletter>.<maat>, kleur staat in de omschrijving.
        for ($i = 1; $i <= 1000; $i++) {
            $rijen[] = ['Code' => '33-'.(100000 + $i).'n.L', 'Omschrijving' => 'T-shirt navy maat L', 'Artikelcode leverancier' => '', 'Leveranciercode' => '436', 'Inkoopprijs' => 10.0, 'Verkoopprijs' => 20.0];
        }
        // 500 MTS-artikelen: artikelcode leverancier = Artnr uit de lijst.
        for ($i = 1; $i <= 500; $i++) {
            $rijen[] = ['Code' => "PP$i", 'Omschrijving' => "Poetspapier $i", 'Artikelcode leverancier' => (string) (200000 + $i), 'Leveranciercode' => '132', 'Inkoopprijs' => 10.0, 'Verkoopprijs' => 20.0];
        }
        // Zelfde code, maar van een andere leverancier: mag niet gekoppeld worden.
        $rijen[] = ['Code' => '33-100002n.L', 'Omschrijving' => 'T-shirt navy maat L', 'Artikelcode leverancier' => '', 'Leveranciercode' => '999', 'Inkoopprijs' => 10.0, 'Verkoopprijs' => 20.0];

        $nu = now();
        foreach (array_chunk($rijen, 250) as $blok) {
            Artikel::insert(array_map(fn ($rij) => ['import_id' => $import->id, 'code' => $rij['Code'], 'origineel' => json_encode($rij), 'huidig' => json_encode($rij), 'created_at' => $nu, 'updated_at' => $nu], $blok));
        }
    }

    /** Tricorp-CSV: titelregel erboven, puntkomma's, bedragen met komma. Bij de even modellen wijkt de inkoop af. */
    private function tricorpCsv(int $regels): UploadedFile
    {
        $pad = tempnam(sys_get_temp_dir(), 'pl').'.csv';
        $h = fopen($pad, 'w');
        fwrite($h, "Prijslijst Tricorp 2027;;;;\n");
        fwrite($h, "Artikel;Kleur;Maat;Nettoprijs;Verkoopadviesprijs\n");
        $n = 0;
        for ($i = 1; $i <= 1000; $i++) {
            $model = 100000 + $i;
            $prijs = $i % 2 === 0 ? '12,50' : '10,00';
            fwrite($h, "{$model}NavyL;Navy;L;$prijs;20,00\n");      // past
            fwrite($h, "{$model}BlackL;Black;L;10,00;20,00\n");     // kleur die we niet hebben
            $n += 2;
        }
        for (; $n < $regels; $n++) {
            fwrite($h, (900000 + $n)."NavyL;Navy;L;10,00;20,00\n"); // modellen die we niet voeren
        }
        fclose($h);

        return new UploadedFile($pad, 'Tricorp prijslijst.csv', 'text/csv', null, true);
    }

    /** MTS-lijst in Excel (Artnr / EANnummer), met één dubbele regel. Alle adviesprijzen wijken af. */
    private function mtsXlsx(int $regels): UploadedFile
    {
        $werkmap = new Spreadsheet();
        $blad = $werkmap->getActiveSheet();
        $blad->fromArray(['Artnr', 'EANnummer', 'NettoPrijs', 'BrutoPrijs'], null, 'A1');
        $data = [];
        for ($i = 1; $i <= $regels; $i++) {
            $data[] = [(string) (200000 + $i), '', 10.0, 25.0];
        }
        $data[] = ['200001', '', 10.0, 25.0];
        $blad->fromArray($data, null, 'A2');
        $pad = tempnam(sys_get_temp_dir(), 'pl').'.xlsx';
        (new Xlsx($werkmap))->save($pad);

        return new UploadedFile($pad, 'MTS prijslijst.xlsx', null, null, true);
    }

    public function test_meerdere_grote_prijslijsten_tegelijk_uploaden_en_overnemen(): void
    {
        $this->post('/prijslijst', ['bestanden' => [$this->tricorpCsv(60000), $this->mtsXlsx(12000)]])
            ->assertRedirect('/prijslijst')
            ->assertSessionHas('melding', '2 prijslijsten ingelezen.');

        $lijsten = array_values(session('prijslijsten'));
        $this->assertCount(2, $lijsten);
        [$tricorp, $mts] = $lijsten;

        $this->assertSame('tricorp', $tricorp['profiel']);
        $this->assertSame('436', $tricorp['instelling']['leverancier']);
        $this->assertSame(['regels' => 60000, 'gekoppeld' => 1000, 'verschillen' => 500, 'niet_gevonden' => 59000, 'al_gekoppeld' => 0], $tricorp['cijfers']);
        $this->assertSame('mts', $mts['profiel']);
        $this->assertSame(['regels' => 12001, 'gekoppeld' => 500, 'verschillen' => 500, 'niet_gevonden' => 11500, 'al_gekoppeld' => 1], $mts['cijfers']);

        // Pagina toont 100 regels per keer.
        $this->get('/prijslijst?lijst='.$tricorp['id'].'&toon=alle')
            ->assertOk()
            ->assertSee('pagina 1 van 600')
            ->assertSee('Tricorp prijslijst.csv')
            ->assertSee('MTS prijslijst.xlsx');

        // Alle prijsverschillen van Tricorp overnemen; het artikel van de andere leverancier blijft staan.
        $this->post('/prijslijst/overnemen', ['lijst' => $tricorp['id'], 'alles' => 1])
            ->assertSessionHas('melding', 'Prijzen overgenomen bij 500 artikelen.');
        $artikel = fn ($code, $lev) => Artikel::where('code', $code)->get()->first(fn ($a) => $a->huidig['Leveranciercode'] === $lev);
        $this->assertEquals(12.5, $artikel('33-100002n.L', '436')->huidig['Inkoopprijs']);
        $this->assertEquals(10.0, $artikel('33-100001n.L', '436')->huidig['Inkoopprijs']);
        $this->assertEquals(10.0, $artikel('33-100002n.L', '999')->huidig['Inkoopprijs'], 'artikel van een andere leverancier mag niet mee');
        $this->assertSame(0, session('prijslijsten')[$tricorp['id']]['cijfers']['verschillen']);

        // Alleen aangevinkte artikelen uit de MTS-lijst.
        $ids = Artikel::whereIn('code', ['PP3', 'PP4'])->pluck('id')->all();
        $this->post('/prijslijst/overnemen', ['lijst' => $mts['id'], 'artikelen' => $ids])
            ->assertSessionHas('melding', 'Prijzen overgenomen bij 2 artikelen.');
        $this->assertEquals(25.0, Artikel::where('code', 'PP3')->first()->huidig['Verkoopprijs']);
        $this->assertEquals(20.0, Artikel::where('code', 'PP5')->first()->huidig['Verkoopprijs']);

        // Eén lijst verwijderen laat de andere staan.
        $this->delete('/prijslijst', ['lijst' => $tricorp['id']]);
        $this->assertSame([$mts['id']], array_keys(session('prijslijsten')));
        Storage::assertMissing($tricorp['pad']);
    }

    public function test_onleesbaar_bestand_geeft_melding_en_de_rest_gaat_door(): void
    {
        $kapot = UploadedFile::fake()->createWithContent('kapot.xlsx', 'dit is geen excel');

        $this->post('/prijslijst', ['bestanden' => [$kapot, $this->tricorpCsv(10)]])
            ->assertSessionHas('melding', '1 prijslijst ingelezen.')
            ->assertSessionHasErrors();

        $this->assertCount(1, session('prijslijsten'));
    }

    public function test_bestex_model_uit_kopje_en_kleur_uit_regel(): void
    {
        $kop = 'Overall 65%polyester/35%katoen, 260 g/m2 - OVPK6535';   // eerste kopje werd de kolomnaam
        $artikelen = [
            1 => ['Code' => '1116-OVK2KLz.46', 'Omschrijving' => 'Overall 100% katoen OVK2KL zwart/grijs maat 46', 'Inkoopprijs' => 0, 'Verkoopprijs' => 41.03],
            2 => ['Code' => 'BSX-6535.62', 'Omschrijving' => 'Overall polyester/ katoen grijs maat 62', 'Inkoopprijs' => 15.45, 'Verkoopprijs' => 30.9],
            3 => ['Code' => 'BSX-1003', 'Omschrijving' => 'Foodbroek pk wit', 'Inkoopprijs' => 10.95, 'Verkoopprijs' => 21.09],
        ];
        $lijst = [
            [$kop => 'Overall zwart', 'Maten' => '44 - 70', 'Prijs excl. BTW' => 15.45],
            [$kop => 'Overall grijs', 'Maten' => '44 - 70', 'Prijs excl. BTW' => 15.45],
            [$kop => 'Overall 65%polyester/35%katoen met stretch rugpand - OVS6535', 'Maten' => 'Maten', 'Prijs excl. BTW' => 'Prijs excl. BTW'],
            [$kop => 'Overall zwart/grijs', 'Maten' => '44 - 66', 'Prijs excl. BTW' => 29.95],   // ander model, mag niet bij BSX-6535
            [$kop => 'Overall 100% katoen 2-kleurig, 300 g/m2 - OVK2KL', 'Maten' => 'Maten', 'Prijs excl. BTW' => 'Prijs excl. BTW'],
            [$kop => 'Overall grijs', 'Maten' => '44 - 66', 'Prijs excl. BTW' => 19.95],
            [$kop => 'Overall zwart-grijs', 'Maten' => '44 - 66', 'Prijs excl. BTW' => 20.95],
        ];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'kopje', 'leverancier' => '', 'sleutel' => $kop, 'veld' => 'Code',
            'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Prijs excl. BTW', 'advies' => '',
        ]);

        // Kopjes tellen niet als regel; 5 prijsregels.
        $this->assertCount(5, $uit);
        $gekoppeld = array_column(array_filter($uit, fn ($r) => $r['artikel_id'] !== null), 'sleutel', 'artikel_id');
        $this->assertSame([2 => 'OVPK6535 · Overall grijs', 1 => 'OVK2KL · Overall zwart-grijs'], $gekoppeld);
    }

    public function test_tricorp_kleur_koppelt_ook_na_vertalen_van_de_omschrijving(): void
    {
        $artikelen = [1 => ['Code' => '33-101001z.L', 'Omschrijving' => 'T145 T-shirt zwart maat L', 'Inkoopprijs' => 0, 'Verkoopprijs' => 8.57]];
        $lijst = [['Artikel' => '101001BlackL', 'Kleur' => 'Black', 'Maat' => 'L', 'Nettoprijs' => '4,16']];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'model', 'leverancier' => '', 'sleutel' => 'Artikel', 'veld' => 'Code', 'maat' => 'Maat', 'kleur' => 'Kleur',
            'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Nettoprijs', 'advies' => '',
        ]);

        $this->assertSame(1, $uit[0]['artikel_id']);
    }

    public function test_blaklader_cijfers_van_exact_code_zijn_begin_van_lijstcode(): void
    {
        $artikelen = [
            1 => ['Code' => 'BKL-175018329900b', 'Omschrijving' => 'Werkbroek zwart', 'Inkoopprijs' => 50.0, 'Verkoopprijs' => 90.0],
            2 => ['Code' => 'BL-14591845-9900', 'Omschrijving' => 'Service werkbroek', 'Inkoopprijs' => 46.44, 'Verkoopprijs' => 81.09],
            3 => ['Code' => 'ATE1016', 'Omschrijving' => 'Plaatsingskosten', 'Inkoopprijs' => 1.0, 'Verkoopprijs' => 1.09],
        ];
        $lijst = [
            ['OwnArticleNumber' => '175018329900D96', 'Inkoop' => '58,81', 'Adviesverkoop' => '101.40'],
            ['OwnArticleNumber' => '175018329900D92', 'Inkoop' => '58,81', 'Adviesverkoop' => '101.40'],  // andere maat, zelfde artikel
            ['OwnArticleNumber' => '175018328600D96', 'Inkoop' => '58,81', 'Adviesverkoop' => '101.40'],  // andere kleur
            ['OwnArticleNumber' => '145918459900XL', 'Inkoop' => '46,44', 'Adviesverkoop' => '81.09'],
            ['OwnArticleNumber' => '101600000000L', 'Inkoop' => '1,00', 'Adviesverkoop' => '1.09'],      // 1016 is te kort om op te koppelen
        ];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'begin', 'leverancier' => '', 'sleutel' => 'OwnArticleNumber', 'veld' => 'Code',
            'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Inkoop', 'advies' => 'Adviesverkoop',
        ]);

        $this->assertSame([1, null, null, 2, null], array_column($uit, 'artikel_id'));
        $this->assertSame([false, true, false, false, false], array_column($uit, 'dubbel'));
        $this->assertTrue($uit[0]['inkoop_wijkt_af']);
        $this->assertFalse($uit[3]['inkoop_wijkt_af']);
    }
}
