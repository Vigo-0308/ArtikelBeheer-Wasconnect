<?php

// MAX – Epic 3: meerdere (grote) prijslijsten uploaden, koppelen en
// overnemen.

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


    // MAX – Epic 3: 1000 Tricorp-, 500 MTS-artikelen en één artikel met
    // dezelfde code van een andere leverancier.
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['wasconnect.leveranciers' => [
            '436' => 'Tricorp', '132' => 'MTS',
        ]]);

        $import = Import::create([
            'bestandsnaam' => 'exact.xlsx',
            'kolommen' => [
                'Code', 'Omschrijving', 'Artikelcode leverancier',
                'Leveranciercode', 'Inkoopprijs', 'Verkoopprijs',
            ],
        ]);
        $rij = fn ($code, $omschrijving, $artikelcode, $lev) => [
            'Code' => $code,
            'Omschrijving' => $omschrijving,
            'Artikelcode leverancier' => $artikelcode,
            'Leveranciercode' => $lev,
            'Inkoopprijs' => 10.0,
            'Verkoopprijs' => 20.0,
        ];
        $rijen = [];
        // Tricorp zoals in Exact: 33-<model><kleurletter>.<maat>; de kleur
        // staat in de omschrijving.
        for ($i = 1; $i <= 1000; $i++) {
            $code = '33-'.(100000 + $i).'n.L';
            $rijen[] = $rij($code, 'T-shirt navy maat L', '', '436');
        }
        // MTS: artikelcode leverancier = Artnr uit de lijst.
        for ($i = 1; $i <= 500; $i++) {
            $artnr = (string) (200000 + $i);
            $rijen[] = $rij("PP$i", "Poetspapier $i", $artnr, '132');
        }
        // Zelfde code, andere leverancier: mag niet gekoppeld worden.
        $rijen[] = $rij('33-100002n.L', 'T-shirt navy maat L', '', '999');

        $nu = now();
        foreach (array_chunk($rijen, 250) as $blok) {
            Artikel::insert(array_map(fn ($r) => [
                'import_id' => $import->id,
                'code' => $r['Code'],
                'origineel' => json_encode($r),
                'huidig' => json_encode($r),
                'created_at' => $nu,
                'updated_at' => $nu,
            ], $blok));
        }
    }


    // MAX – Epic 3: Tricorp-CSV met titelregel, puntkomma's en bedragen met
    // komma. Bij de even modellen wijkt de inkoop af.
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
            // Past, en een kleur die we niet hebben.
            fwrite($h, "{$model}NavyL;Navy;L;$prijs;20,00\n");
            fwrite($h, "{$model}BlackL;Black;L;10,00;20,00\n");
            $n += 2;
        }
        // Modellen die we niet voeren.
        for (; $n < $regels; $n++) {
            fwrite($h, (900000 + $n)."NavyL;Navy;L;10,00;20,00\n");
        }
        fclose($h);

        return new UploadedFile(
            $pad, 'Tricorp prijslijst.csv', 'text/csv', null, true
        );
    }


    // MAX – Epic 3: MTS-lijst in Excel (Artnr / EANnummer) met één dubbele
    // regel. Alle adviesprijzen wijken af.
    private function mtsXlsx(int $regels): UploadedFile
    {
        $werkmap = new Spreadsheet();
        $blad = $werkmap->getActiveSheet();
        $blad->fromArray(
            ['Artnr', 'EANnummer', 'NettoPrijs', 'BrutoPrijs'], null, 'A1'
        );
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


    // MAX – Epic 3: twee grote lijsten tegelijk, overnemen en verwijderen.
    public function test_meerdere_grote_prijslijsten_uploaden_en_overnemen()
    {
        $bestanden = [$this->tricorpCsv(60000), $this->mtsXlsx(12000)];
        $this->post('/prijslijst', ['bestanden' => $bestanden])
            ->assertRedirect('/prijslijst')
            ->assertSessionHas('melding', '2 prijslijsten ingelezen.');

        $lijsten = array_values(session('prijslijsten'));
        $this->assertCount(2, $lijsten);
        [$tricorp, $mts] = $lijsten;

        $this->assertSame('tricorp', $tricorp['profiel']);
        $this->assertSame('436', $tricorp['instelling']['leverancier']);
        $this->assertSame([
            'regels' => 60000, 'gekoppeld' => 1000, 'verschillen' => 500,
            'niet_gevonden' => 59000, 'al_gekoppeld' => 0,
            'eenheid_afwijkingen' => 0, 'ontbreekt_in_lijst' => 0,
        ], $tricorp['cijfers']);
        $this->assertSame('mts', $mts['profiel']);
        $this->assertSame([
            'regels' => 12001, 'gekoppeld' => 500, 'verschillen' => 500,
            'niet_gevonden' => 11500, 'al_gekoppeld' => 1,
            'eenheid_afwijkingen' => 0, 'ontbreekt_in_lijst' => 0,
        ], $mts['cijfers']);

        // Pagina toont 100 regels per keer.
        $this->get('/prijslijst?lijst='.$tricorp['id'].'&toon=alle')
            ->assertOk()
            ->assertSee('pagina 1 van 600')
            ->assertSee('Tricorp prijslijst.csv')
            ->assertSee('MTS prijslijst.xlsx');

        // Alle verschillen van Tricorp overnemen; het artikel van de andere
        // leverancier blijft staan.
        $this->post('/prijslijst/overnemen', [
            'lijst' => $tricorp['id'], 'alles' => 1,
        ])->assertSessionHas(
            'melding', 'Prijzen overgenomen bij 500 artikelen.'
        );
        $inkoop = fn ($code, $lev) => Artikel::where('code', $code)->get()
            ->first(fn ($a) => $a->huidig['Leveranciercode'] === $lev)
            ->huidig['Inkoopprijs'];
        $this->assertEquals(12.5, $inkoop('33-100002n.L', '436'));
        $this->assertEquals(10.0, $inkoop('33-100001n.L', '436'));
        $this->assertEquals(
            10.0,
            $inkoop('33-100002n.L', '999'),
            'artikel van een andere leverancier mag niet mee'
        );
        $cijfers = session('prijslijsten')[$tricorp['id']]['cijfers'];
        $this->assertSame(0, $cijfers['verschillen']);

        // Alleen aangevinkte artikelen uit de MTS-lijst.
        $ids = Artikel::whereIn('code', ['PP3', 'PP4'])->pluck('id')->all();
        $this->post('/prijslijst/overnemen', [
            'lijst' => $mts['id'], 'artikelen' => $ids,
        ])->assertSessionHas('melding', 'Prijzen overgenomen bij 2 artikelen.');
        $verkoop = fn ($code) => Artikel::where('code', $code)->first()
            ->huidig['Verkoopprijs'];
        $this->assertEquals(25.0, $verkoop('PP3'));
        $this->assertEquals(20.0, $verkoop('PP5'));

        // Eén lijst verwijderen laat de andere staan.
        $this->delete('/prijslijst', ['lijst' => $tricorp['id']]);
        $this->assertSame([$mts['id']], array_keys(session('prijslijsten')));
        Storage::assertMissing($tricorp['pad']);
    }


    // TIM – Epic 3: maak een artikel met de eenheden uit de leverancierslijst.
    public function test_nieuw_artikel_neemt_eenheid_en_factor_over(): void
    {
        config(['wasconnect.leveranciers' => []]);
        $import = Import::huidige();
        $import->kolommen = array_merge($import->kolommen, [
            'Inkoopeenheid', 'Inkoopeenheidsfactor', 'Eenheid',
        ]);
        $import->save();

        $id = 'eenheden-test';
        $pad = "prijslijsten/$id.jsonl";
        Storage::put($pad, json_encode([
            'Artikelnr' => 'NIEUW-001',
            'Product' => 'Nieuwe schoonmaakdoek',
            'Inkoop' => 'Doos',
            'Factor' => '12',
            'Verkoop' => 'Stuk',
            'Nettoprijs' => '24,00',
        ])."\n");
        $lijst = [
            'id' => $id,
            'pad' => $pad,
            'instelling' => [
                'methode' => 'gelijk', 'leverancier' => '',
                'sleutel' => 'Artikelnr', 'veld' => 'Artikelcode leverancier',
                'product' => 'Product', 'eenheid' => 'Inkoop',
                'factor' => 'Factor', 'verkoopeenheid' => 'Verkoop',
                'inkoop' => 'Nettoprijs', 'advies' => '',
                'voorvoegsel' => '', 'eerste_tekens' => 0,
            ],
        ];

        $this->withSession(['prijslijsten' => [$id => $lijst]])
            ->post('/prijslijst/aanmaken', [
                'lijst' => $id, 'bron' => 0, 'leverancier' => '999',
            ])
            ->assertRedirect();

        $artikel = Artikel::where('code', 'LEV-999-NIEUW-001')->firstOrFail();
        $this->assertSame('999', $artikel->huidig['Leveranciercode']);
        $this->assertSame('Doos', $artikel->huidig['Inkoopeenheid']);
        $this->assertEquals(12, $artikel->huidig['Inkoopeenheidsfactor']);
        $this->assertSame('Stuk', $artikel->huidig['Eenheid']);
        $this->assertEquals(24, $artikel->huidig['Inkoopprijs']);
        $this->get('/prijslijst/nieuw')
            ->assertOk()
            ->assertSee('Nieuwe aangemaakte producten')
            ->assertSee('Nieuwe schoonmaakdoek')
            ->assertSee('Doos');
    }


    // MAX – Epic 3: een kapot bestand houdt de andere lijsten niet tegen.
    public function test_onleesbaar_bestand_geeft_melding_en_de_rest_gaat_door()
    {
        $kapot = UploadedFile::fake()
            ->createWithContent('kapot.xlsx', 'dit is geen excel');

        $this->post('/prijslijst', [
            'bestanden' => [$kapot, $this->tricorpCsv(10)],
        ])
            ->assertSessionHas('melding', '1 prijslijst ingelezen.')
            ->assertSessionHasErrors();

        $this->assertCount(1, session('prijslijsten'));
    }


    // MAX – Epic 3: Bestex, model uit het kopje en kleur uit de regel.
    public function test_bestex_model_uit_kopje_en_kleur_uit_regel(): void
    {
        // Het eerste kopje werd de kolomnaam.
        $kop = 'Overall 65%polyester/35%katoen, 260 g/m2 - OVPK6535';
        $artikelen = [
            1 => [
                'Code' => '1116-OVK2KLz.46',
                'Omschrijving' => 'Overall 100% katoen OVK2KL zwart/grijs '
                    .'maat 46',
                'Inkoopprijs' => 0, 'Verkoopprijs' => 41.03,
            ],
            2 => [
                'Code' => 'BSX-6535.62',
                'Omschrijving' => 'Overall polyester/ katoen grijs maat 62',
                'Inkoopprijs' => 15.45, 'Verkoopprijs' => 30.9,
            ],
            3 => [
                'Code' => 'BSX-1003',
                'Omschrijving' => 'Foodbroek pk wit',
                'Inkoopprijs' => 10.95, 'Verkoopprijs' => 21.09,
            ],
        ];
        $regel = fn ($tekst, $maten, $prijs) => [
            $kop => $tekst, 'Maten' => $maten, 'Prijs excl. BTW' => $prijs,
        ];
        $kopje = fn ($tekst) => $regel($tekst, 'Maten', 'Prijs excl. BTW');
        $lijst = [
            $regel('Overall zwart', '44 - 70', 15.45),
            $regel('Overall grijs', '44 - 70', 15.45),
            $kopje('Overall 65%polyester/35%katoen met stretch rugpand '
                .'- OVS6535'),
            // Ander model, mag niet bij BSX-6535.
            $regel('Overall zwart/grijs', '44 - 66', 29.95),
            $kopje('Overall 100% katoen 2-kleurig, 300 g/m2 - OVK2KL'),
            $regel('Overall grijs', '44 - 66', 19.95),
            $regel('Overall zwart-grijs', '44 - 66', 20.95),
        ];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'kopje', 'leverancier' => '', 'sleutel' => $kop,
            'veld' => 'Code', 'voorvoegsel' => '', 'eerste_tekens' => 0,
            'inkoop' => 'Prijs excl. BTW', 'advies' => '',
        ]);

        // Kopjes tellen niet als regel; 5 prijsregels.
        $this->assertCount(5, $uit);
        $gekoppeld = array_column(
            array_filter($uit, fn ($r) => $r['artikel_id'] !== null),
            'sleutel',
            'artikel_id'
        );
        $this->assertSame([
            2 => 'OVPK6535 · Overall grijs',
            1 => 'OVK2KL · Overall zwart-grijs',
        ], $gekoppeld);
    }


    // MAX – Epic 3: Tricorp-kleur koppelt ook na "omschrijvingen
    // verbeteren" (Black ↔ zwart).
    public function test_tricorp_kleur_koppelt_ook_na_vertalen(): void
    {
        $artikelen = [1 => [
            'Code' => '33-101001z.L',
            'Omschrijving' => 'T145 T-shirt zwart maat L',
            'Inkoopprijs' => 0, 'Verkoopprijs' => 8.57,
        ]];
        $lijst = [[
            'Artikel' => '101001BlackL', 'Kleur' => 'Black', 'Maat' => 'L',
            'Nettoprijs' => '4,16',
        ]];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'model', 'leverancier' => '', 'sleutel' => 'Artikel',
            'veld' => 'Code', 'maat' => 'Maat', 'kleur' => 'Kleur',
            'voorvoegsel' => '', 'eerste_tekens' => 0,
            'inkoop' => 'Nettoprijs', 'advies' => '',
        ]);

        $this->assertSame(1, $uit[0]['artikel_id']);
    }


    // MAX – Epic 3: Blåkläder, cijfers van de Exact-code zijn het begin van
    // de lijstcode.
    public function test_blaklader_cijfers_zijn_begin_van_lijstcode(): void
    {
        $artikel = fn ($code, $omschrijving, $inkoop, $verkoop) => [
            'Code' => $code, 'Omschrijving' => $omschrijving,
            'Inkoopprijs' => $inkoop, 'Verkoopprijs' => $verkoop,
        ];
        $artikelen = [
            1 => $artikel('BKL-175018329900b', 'Werkbroek zwart', 50.0, 90.0),
            2 => $artikel(
                'BL-14591845-9900', 'Service werkbroek', 46.44, 81.09
            ),
            3 => $artikel('ATE1016', 'Plaatsingskosten', 1.0, 1.09),
        ];
        $regel = fn ($nummer, $inkoop, $advies) => [
            'OwnArticleNumber' => $nummer,
            'Inkoop' => $inkoop,
            'Adviesverkoop' => $advies,
        ];
        $lijst = [
            $regel('175018329900D96', '58,81', '101.40'),
            // Andere maat, zelfde artikel.
            $regel('175018329900D92', '58,81', '101.40'),
            // Andere kleur.
            $regel('175018328600D96', '58,81', '101.40'),
            $regel('145918459900XL', '46,44', '81.09'),
            // 1016 is te kort om op te koppelen.
            $regel('101600000000L', '1,00', '1.09'),
        ];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'begin', 'leverancier' => '',
            'sleutel' => 'OwnArticleNumber', 'veld' => 'Code',
            'voorvoegsel' => '', 'eerste_tekens' => 0,
            'inkoop' => 'Inkoop', 'advies' => 'Adviesverkoop',
        ]);

        $this->assertSame(
            [1, null, null, 2, null], array_column($uit, 'artikel_id')
        );
        $this->assertSame(
            [false, true, false, false, false], array_column($uit, 'dubbel')
        );
        $this->assertTrue($uit[0]['inkoop_wijkt_af']);
        $this->assertFalse($uit[3]['inkoop_wijkt_af']);
    }


    // MAX – Epic 3: Ballyclare/Haen, één artikelnr in meerdere kleuren.
    // Elk artikel kiest de regel met de juiste kleur, ook als het Exact-veld
    // een verkeerd model noemt (Milo heeft 74155 i.p.v. 74160).
    public function test_ballyclare_kiest_regel_met_juiste_kleur(): void
    {
        $artikel = fn ($code, $veld, $omschrijving) => [
            'Code' => $code, 'Artikelcode leverancier' => $veld,
            'Omschrijving' => $omschrijving,
            'Inkoopprijs' => 0, 'Verkoopprijs' => 0,
        ];
        $artikelen = [
            1 => $artikel('HAE-74155-6106', '74155', 'Mila jasje Wit met Navy'),
            2 => $artikel('HAE-74160-6106', '74155', 'Milo jas Wit met Navy'),
            3 => $artikel('HAE-74033-NAVY', '74033/270', 'Kara jasje PK KBL'),
            4 => $artikel('BLY-12708-WIT', '12708/230', 'Foodoverall Wit'),
        ];
        $regel = fn ($nr, $kleurnr, $kleur, $naam) => [
            'Artikelnr' => $nr, 'Kleurnr' => $kleurnr, 'Kleur' => $kleur,
            'Product naam' => $naam, 'Adviesprijs' => 40,
            'HAEN A (50%)' => 20,
        ];
        $lijst = [
            $regel(74155, 6104, 'Wit met magic azur', 'Mila damesjasje'),
            $regel(74155, 6106, 'Wit met navy', 'Mila damesjasje'),
            $regel(74160, 6106, 'Wit met navy', 'Milo herenjas'),
            $regel(74033, 6100, 'Wit', 'Kara damesjasje'),
            $regel(74033, '0600', 'Navy', 'Kara damesjasje'),
        ];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'begin', 'leverancier' => '',
            'sleutel' => 'Artikelnr', 'veld' => 'Artikelcode leverancier',
            'kleur' => 'Kleur', 'kleurnr' => 'Kleurnr',
            'product' => 'Product naam',
            'inkoop' => 'HAEN A (50%)', 'advies' => 'Adviesprijs',
        ]);

        $this->assertSame(
            [null, 1, 2, null, 3], array_column($uit, 'artikel_id')
        );
        $this->assertSame('74155 · Wit met navy', $uit[1]['sleutel']);
    }


    // MAX – Epic 3: Ballyclare-werkkleding (Engelse lijst). Kleuren staan
    // in Exact als afkortingen (DBL-KBL = Navy / Royal Blue, volgorde
    // telt) en kopjes in de lijst tellen niet mee.
    public function test_ballyclare_werkkleding_kleur_als_afkorting(): void
    {
        $artikel = fn ($code, $veld, $omschrijving) => [
            'Code' => $code, 'Artikelcode leverancier' => $veld,
            'Omschrijving' => $omschrijving,
            'Inkoopprijs' => 0, 'Verkoopprijs' => 0,
        ];
        $artikelen = [
            1 => $artikel('BLY-18006-DBL-KBL', '18006/480', 'Patrick DBL/KBL'),
            2 => $artikel('BLY-18006-KBL-DBL', '18006/480', 'Patrick KBL/DBL'),
            3 => $artikel('BLY-58000-ZW', '58000/230', 'Werkbroek Daniel ZW'),
            // Verkeerd nummer in Exact; de Code wint.
            4 => $artikel('BLY-33400-ZW-GR', '32400/801', 'T-Shirt Vincent'),
        ];
        $regel = fn ($nr, $kleurcode, $kleur, $naam) => [
            'Product code' => $nr, 'Colour code' => $kleurcode,
            'Colour' => $kleur, 'Product name' => $naam,
            'RRP' => 40, 'AA-4640' => 20,
        ];
        $lijst = [
            $regel('THE CAPTURE COLLECTION', '', '', ''),
            $regel('Product code', 'Colour code', 'Colour', 'Product name'),
            $regel('18006/480', 'A002', 'Royal Blue / Navy', 'Patrick'),
            $regel('18006/480', 'B002', 'Navy / Royal Blue', 'Patrick'),
            $regel('32400/801', 'G001', 'Black / Grey', 'Polo shirt Aaron'),
            $regel('33400/821', 'G001', 'Black / Grey', 'T-shirt Vincent'),
            $regel('58000/230', '0600', 'Navy', 'Trouser Daniel'),
            $regel('58000/230', '6200', 'Black', 'Trouser Daniel'),
        ];
        $uit = (new PrijslijstKoppeling())->vergelijk($lijst, $artikelen, [
            'methode' => 'begin', 'leverancier' => '',
            'sleutel' => 'Product code', 'veld' => 'Artikelcode leverancier',
            'kleur' => 'Colour', 'kleurnr' => 'Colour code',
            'product' => 'Product name',
            'inkoop' => 'AA-4640', 'advies' => 'RRP',
        ]);

        // De twee kopregels vallen weg; er blijven 6 regels over.
        $this->assertSame(
            [2, 1, null, 4, null, 3], array_column($uit, 'artikel_id')
        );
    }
}
