<?php

// MAX – Epic 3: de matchregels van TricorpMatching, één regel per test.

namespace Tests\Unit;

use App\Services\TricorpMatching;
use Tests\TestCase;

class TricorpMatchingTest extends TestCase
{
    // MAX – Epic 3: kleine Tricorp-lijst. Model 102002 heeft BlackGrey én
    // GreyBlack, model 301008 heeft Greymel, Yellow en Army.
    private function lijst(): array
    {
        $regel = fn ($model, $kleur, $maat) => [
            'Artikel' => $model.$kleur.$maat, 'Kleur' => $kleur,
            'Maat' => $maat, 'Artikelnaam' => "Model $model",
            'EAN' => 'EAN871832615'.$model, 'Verkoopadviesprijs' => '11,22',
            'Nettoprijs' => '5,61',
        ];

        return [
            $regel('101001', 'Navy', '3XL'),
            $regel('101001', 'Navy', 'L'),
            $regel('101001', 'Black', '3XL'),
            $regel('101001', 'Black', 'XXL'),
            $regel('102002', 'BlackGrey', 'L'),
            $regel('102002', 'GreyBlack', 'L'),
            $regel('301008', 'Greymel', 'M'),
            $regel('301008', 'Yellow', 'M'),
            $regel('301008', 'Army', 'M'),
            $regel('502001', 'Denimblue', '29-30'),
        ];
    }


    // MAX – Epic 3: één Exact-artikel van Tricorp.
    private function artikel(
        string $code,
        string $omschrijving,
        string $artikelcode = '',
    ): array {
        return [
            'Code' => $code, 'Omschrijving' => $omschrijving,
            'Artikelcode leverancier' => $artikelcode,
            'Leveranciercode' => '436',
        ];
    }


    // MAX – Epic 3: koppel één artikel en geef zijn uitkomst.
    private function koppel(array $artikel, array $config = []): array
    {
        $matching = new TricorpMatching(
            $config + (array) config('tricorp')
        );
        $uit = $matching->koppel($this->lijst(), [1 => $artikel], '');

        return $uit['resultaten'][1];
    }


    // MAX – Epic 3: model, kleur en maat precies gelijk.
    public function test_precies_gelijk_is_match_exact(): void
    {
        $r = $this->koppel(
            $this->artikel('33-101001n.3XL', 'T145 T-shirt navy maat 3XL')
        );

        $this->assertSame('MATCH_EXACT', $r['status']);
        $this->assertSame('101001Navy3XL', $r['artikel']);
        $this->assertSame('101001', $r['model']);
        $this->assertSame('n', $r['kleur_code']);
    }


    // MAX – Epic 3: zwart → Black en XXXL → 3XL via de vertaaltabellen.
    public function test_vertaalde_kleur_en_maat_is_match_normalized(): void
    {
        $r = $this->koppel(
            $this->artikel('TRI-101001z.XXXL', 'T-shirt zwart maat XXXL')
        );

        $this->assertSame('MATCH_NORMALIZED', $r['status']);
        $this->assertSame('101001Black3XL', $r['artikel']);
        $this->assertSame('3XL', $r['maat']);
    }


    // MAX – Epic 3: samengestelde kleur, volgorde telt.
    public function test_volgorde_van_samengestelde_kleur_telt(): void
    {
        $zg = $this->koppel(
            $this->artikel('33-102002zg.L', 'T-shirt zwart-grijs maat L')
        );
        $gz = $this->koppel(
            $this->artikel('33-102002gz.L', 'T-shirt grijs-zwart maat L')
        );

        $this->assertSame('102002BlackGreyL', $zg['artikel']);
        $this->assertSame('102002GreyBlackL', $gz['artikel']);
    }


    // MAX – Epic 3: maat in code en omschrijving spreken elkaar tegen.
    public function test_tegenstrijdige_maat_gaat_naar_controle(): void
    {
        $r = $this->koppel(
            $this->artikel('33-101001n.L', 'T-shirt navy maat 3XL')
        );

        $this->assertSame('REVIEW_CONFLICT', $r['status']);
        $this->assertSame('', $r['artikel']);
    }


    // MAX – Epic 3: een onvolledige maat ("X") wordt aangevuld.
    public function test_onvolledige_maat_aangevuld_uit_omschrijving(): void
    {
        $r = $this->koppel(
            $this->artikel('33-101001z.X', 'T-shirt zwart maat XXL')
        );

        $this->assertSame('MATCH_NORMALIZED', $r['status']);
        $this->assertSame('101001BlackXXL', $r['artikel']);
    }


    // MAX – Epic 3: twee modelnummers worden nooit zelf gekoppeld, behalve
    // via de goedgekeurde vertaaltabel.
    public function test_verschillende_modellen_gaan_naar_controle(): void
    {
        $artikel = $this->artikel(
            '20>33-101002n.L', 'T-shirt navy maat L (101001)'
        );

        $r = $this->koppel($artikel);
        $this->assertSame('REVIEW_CONFLICT', $r['status']);

        $vertaald = $this->koppel(
            $artikel, ['model_vertaling' => ['101002' => '101001']]
        );
        $this->assertSame('101001NavyL', $vertaald['artikel']);
    }


    // MAX – Epic 3: model niet in de lijst, of kleur/maat ontbreekt.
    public function test_geen_model_en_geen_variant(): void
    {
        $model = $this->koppel(
            $this->artikel('33-999999n.L', 'T-shirt navy maat L')
        );
        $variant = $this->koppel(
            $this->artikel('33-101001n.S', 'T-shirt navy maat S')
        );

        $this->assertSame('NO_MATCH_MODEL', $model['status']);
        $this->assertSame('NO_MATCH_VARIANT', $variant['status']);
    }


    // MAX – Epic 3: zonder maat is de variant niet uniek. Hebben alle
    // maten dezelfde prijs, dan maakt dat niet uit; anders handmatig.
    public function test_zonder_maat_alleen_bij_zelfde_prijs(): void
    {
        $zelfde = $this->koppel(
            $this->artikel('TRI-101001-NVY', 'T-shirt km kat navy')
        );
        $lijst = $this->lijst();
        $lijst[0]['Nettoprijs'] = '6,50';   // Navy 3XL is duurder
        $uit = (new TricorpMatching())->koppel(
            $lijst,
            [1 => $this->artikel('TRI-101001-NVY', 'T-shirt km kat navy')],
            ''
        );
        $verschil = $uit['resultaten'][1];

        $this->assertSame('MATCH_NORMALIZED', $zelfde['status']);
        $this->assertStringStartsWith('101001Navy', $zelfde['artikel']);
        $this->assertSame('REVIEW_INCOMPLETE', $verschil['status']);
        $this->assertSame(2, $verschil['kandidaten']);
    }


    // MAX – Epic 3: hulp uit de omschrijving. Een 0 te veel in het model
    // (1020020) mag alleen als de modelnaam in de omschrijving staat. De
    // lijst kent alleen boordmaten: "41/5 (maat L)" geeft 41/5. Geen kleur
    // en het model heeft er maar één: die kleur.
    public function test_hulp_uit_de_omschrijving(): void
    {
        $regel = fn ($model, $naam, $kleur, $maat) => [
            'Artikel' => $model.$kleur.$maat, 'Kleur' => $kleur,
            'Maat' => $maat, 'Artikelnaam' => $naam,
            'Nettoprijs' => '7,53',
        ];
        $lijst = [
            $regel('102002', 'T-shirt Bicolor Borstzak', 'WhiteDarkgrey', 'L'),
            $regel('705008', 'Overhemd Stretch', 'White', '39/5'),
            $regel('705008', 'Overhemd Stretch', 'White', '41/5'),
            $regel('502016', 'Schildersbroek', 'WhiteDarkgrey', '64'),
            $regel('502016', 'Schildersbroek', 'WhiteDarkgrey', '66'),
        ];
        $artikelen = [
            1 => $this->artikel(
                '33-1020020wg.L', 'T-shirt Bicolor borstzak white-darkgrey L'
            ),
            2 => $this->artikel('33-1020020wg.L', 'Sweater white-darkgrey L'),
            3 => $this->artikel(
                '33-705008w.L', 'Overhemd Stretch white 41/5 (maat L)'
            ),
            4 => $this->artikel('TRI-502016', 'Schildersbroek Cordura'),
        ];
        $uit = (new TricorpMatching())->koppel($lijst, $artikelen, '');
        $artikel = fn ($id) => $uit['resultaten'][$id]['artikel'];

        $this->assertSame('102002WhiteDarkgreyL', $artikel(1));
        $this->assertSame('', $artikel(2));
        $this->assertSame('705008White41/5', $artikel(3));
        $this->assertStringStartsWith('502016WhiteDarkgrey', $artikel(4));
    }


    // MAX – Epic 3: "g" kan greymel of geel zijn; de omschrijving beslist,
    // anders handmatig.
    public function test_afkorting_met_meer_betekenissen(): void
    {
        $geel = $this->koppel(
            $this->artikel('33-301008g.M', 'Sweater geel maat M')
        );
        $onbekend = $this->koppel(
            $this->artikel('33-301008g.M', 'Sweater maat M')
        );

        $this->assertSame('301008YellowM', $geel['artikel']);
        $this->assertSame('REVIEW_MULTIPLE', $onbekend['status']);
    }


    // MAX – Epic 3: de omschrijving noemt een kleur die het model niet heeft;
    // de afkorting "a" (army) mag dat niet overstemmen.
    public function test_andere_kleur_in_omschrijving_wint_niet(): void
    {
        $r = $this->koppel(
            $this->artikel('33-301008a.M', 'Sweater antraciet maat M')
        );

        $this->assertSame('REVIEW_CONFLICT', $r['status']);
    }


    // MAX – Epic 3: Artikelcode leverancier met een andere maat. Zijn Code
    // en omschrijving het eens, dan is hij gekopieerd: wel koppelen.
    // Staat de maat alleen in de Code, dan is het een conflict.
    public function test_artikelcode_leverancier_met_andere_maat(): void
    {
        $eens = $this->koppel($this->artikel(
            '33-101001n.3XL', 'T-shirt navy maat 3XL', 'TRI-101001n.L'
        ));
        $alleenCode = $this->koppel($this->artikel(
            '33-101001n.3XL', 'T-shirt navy', 'TRI-101001n.L'
        ));

        $this->assertSame('101001Navy3XL', $eens['artikel']);
        $this->assertSame('REVIEW_CONFLICT', $alleenCode['status']);
    }


    // MAX – Epic 3: Exact 29/30 en de lijst 29-30 zijn dezelfde maat.
    public function test_maat_met_schuine_streep_of_streepje(): void
    {
        $r = $this->koppel(
            $this->artikel('33-502001.29/30', 'Jeans denimblue maat 29/30')
        );

        $this->assertSame('MATCH_NORMALIZED', $r['status']);
        $this->assertSame('502001Denimblue29-30', $r['artikel']);
    }


    // MAX – Epic 3: handmatig goedgekeurd gaat altijd voor.
    public function test_handmatig_goedgekeurd(): void
    {
        $r = $this->koppel(
            $this->artikel('33-3M-strip', 'Striping'),
            ['goedgekeurd' => ['33-3M-strip' => '101001NavyL']]
        );

        $this->assertSame('MATCH_NORMALIZED', $r['status']);
        $this->assertSame('101001NavyL', $r['artikel']);
    }


    // MAX – Epic 3: de leverancierscode komt alleen uit .env; zonder code
    // doet geen enkel artikel mee.
    public function test_zonder_leverancierscode_geen_artikelen(): void
    {
        $artikelen = [1 => $this->artikel('33-101001n.L', 'navy maat L')];
        $zonder = new TricorpMatching(
            ['leveranciercode' => ''] + (array) config('tricorp')
        );
        $met = new TricorpMatching(
            ['leveranciercode' => '436'] + (array) config('tricorp')
        );

        $this->assertSame([], $zonder->filter($artikelen));
        $this->assertCount(1, $met->filter($artikelen));
    }


    // MAX – Epic 3: maten gelijk schrijven.
    public function test_maat_normaliseren(): void
    {
        $this->assertSame('XXL', TricorpMatching::maat('2X'));
        $this->assertSame('XXL', TricorpMatching::maat('xx'));
        $this->assertSame('XXL', TricorpMatching::maat('2XL'));
        $this->assertSame('3XL', TricorpMatching::maat('XXXL'));
        $this->assertSame('3XL', TricorpMatching::maat('3x'));
        $this->assertSame('4XL', TricorpMatching::maat('XXXXL'));
        $this->assertSame('XL-XXL', TricorpMatching::maat('XL-2X'));
        $this->assertSame('30-32', TricorpMatching::maat('30-32'));
        $this->assertSame('37/5', TricorpMatching::maat('37/5'));
    }


    // MAX – Epic 3: filter op leverancier, elk artikel één keer, dubbele
    // koppelingen gemeld maar niet weggehaald, en de tabbladen.
    public function test_validatie_en_tabbladen(): void
    {
        $artikelen = [
            1 => $this->artikel('33-101001n.L', 'T-shirt navy maat L'),
            2 => $this->artikel('TRI-101001.NV.L', 'T-shirt navy maat L'),
            3 => $this->artikel('33-999999n.L', 'T-shirt navy maat L'),
            4 => ['Leveranciercode' => '132'] + $this->artikel(
                '33-101001n.3XL', 'T-shirt navy maat 3XL'
            ),
        ];
        $matching = new TricorpMatching();
        $uit = $matching->koppel($this->lijst(), $artikelen, '436');
        $s = $uit['samenvatting'];

        $this->assertSame([1, 2, 3], array_keys($uit['resultaten']));
        $this->assertTrue($s['elk_artikel_een_keer']);
        $this->assertSame(1, $s['dubbele_koppelingen']);
        $this->assertTrue($uit['resultaten'][1]['dubbel']);
        $this->assertSame(2, $s['automatisch']);
        $this->assertSame(66.7, $s['procent_automatisch']);

        $bladen = $matching->tabbladen($uit, ['Code', 'Omschrijving']);
        $this->assertSame([
            'Resultaat', 'Automatisch', 'Handmatige controle',
            'Niet gematcht', 'Ongebruikt Lijst 2', 'Vertaaltabellen',
            'Samenvatting',
        ], array_keys($bladen));
        $this->assertCount(4, $bladen['Resultaat']);
        $this->assertCount(10, $bladen['Ongebruikt Lijst 2']);
        $kop = $bladen['Resultaat'][0];
        $regel = array_combine($kop, $bladen['Resultaat'][1]);
        $this->assertSame('101001NavyL', $regel['Artikel Lijst 2']);
        $this->assertSame(5.61, $regel['Nettoprijs']);
        $this->assertSame('MATCH_EXACT', $regel['Matchstatus']);
    }
}
