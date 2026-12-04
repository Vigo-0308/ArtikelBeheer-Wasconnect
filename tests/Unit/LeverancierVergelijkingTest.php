<?php

// MAX – Epic 3: de regels van LeverancierVergelijking (MTS ↔ Exact).

namespace Tests\Unit;

use App\Services\LeverancierVergelijking;
use Tests\TestCase;

class LeverancierVergelijkingTest extends TestCase
{
    // MAX – Epic 3: kleine MTS-lijst.
    private function lijst(): array
    {
        $regel = fn ($nr, $oms, $oms2, $prijs) => [
            'Artnr' => $nr, 'Omschrijving' => $oms,
            'Omschrijving2' => $oms2, 'NettoPrijs' => $prijs,
        ];

        return [
            $regel('120214', 'Handdoekrol Euro motion verl. CEL 2L',
                '140 mtr x 23 cm - 6 rol p/pak (45)', '40,66'),
            $regel('119015', 'Mini poetspapier zk CEL 1L',
                '115 mtr - 12 rol p/ds (44)', '15'),
            $regel('P25510', 'WTRW - witte tricot', 'Doos a 10 kg (50)',
                '1,90'),
            $regel('497740', 'Microvezeldoek blauw',
                '40x40 cm - 8x10 st p/ds (40)', '39,50'),
            $regel('441007', 'Euro White Quartz mini duo jumbo',
                'toiletrolhouder (120)', '39,99'),
            $regel('456120', '*BA* Afvalzak HDPE, groen',
                '70 x 110 cm T30, 15 rol a 20 stuks p/ds', '32,91'),
            $regel('206027', 'Handdoekpapier Z-Fold CEL 2L',
                '27x21,5 cm - 18 x 170 st p/ds (40)', '27,50'),
            $regel('120065', 'Handdoekrol Euro mini matic CEL 2L',
                '165 mtr - 6 rol p/pak (66)', '38,33'),
            $regel('259210', '*BA* Toiletpapier met dop RW 2L',
                '100 mtr - 36 rol p/ds', '37,80'),
            // Palletprijs: zelfde nummer, telt niet.
            $regel('120214', 'Handdoekrol Euro motion verl. CEL 2L',
                'Palletprijs', '30,00'),
        ];
    }


    // MAX – Epic 3: Exact-artikelen van MTS (132) en één van een ander.
    private function artikelen(): array
    {
        $rij = fn ($code, $oms, $alc, $prijs, $lev = '132') => [
            'Code' => $code, 'Omschrijving' => $oms,
            'Artikelcode leverancier' => $alc, 'Inkoopprijs' => $prijs,
            'Inkoopeenheid' => 'pc', 'Leveranciercode' => $lev,
        ];

        return [
            1 => $rij('34-120214',
                'Handdoekrol Euro Motion, Cellulose, 2 laags', '', 35.85),
            2 => $rij('119015', 'Mini poetspapier coreless Cellulose 1laags',
                '119015', 15.0),
            3 => $rij('34-P25510', 'WTRW witte tricot 10 kg', '', 16.0),
            4 => $rij('FP1014-10',
                'Microvezeldoek 40 x 40 CM (1 x 10 PCS) | Blauw', '497740',
                5.0),
            5 => $rij('WCNQ1003', 'Duo Toiletrolhouder Mat Wit', '441007',
                29.51),
            6 => $rij('AZ-456120', 'Afvalzak HDPE groen', 'AZ-456120', 0.0),
            7 => $rij('HA60165', 'Handdoekrol Mini Matic XL CEL 2 laags',
                'HA60165', 38.33),
            8 => $rij('H-WCNQ1009', 'Huur Handdoekdispenser Mat Wit',
                'H-WCNQ1009', 3.5),
            9 => $rij('SOL4LTR', 'DEB Stoko Solopol', 'SOL4LTR', 70.92),
            10 => $rij('206027', 'Ander product', '', 1.0, '999'),
        ];
    }


    // MAX – Epic 3: vergelijk en geef de uitkomst per Code (nieuwe regels
    // op hun nummer).
    private function uitkomst(): array
    {
        $uit = (new LeverancierVergelijking([
            'sleutel' => 'Artnr', 'inkoop' => 'NettoPrijs',
        ]))->vergelijk($this->lijst(), $this->artikelen(), '132');
        $per = [];
        foreach ($uit['regels'] as $r) {
            $sleutel = $r['rij']['Code'] !== ''
                ? $r['rij']['Code'] : 'lijst:'.$r['nummer'];
            $per[$sleutel] = $r;
        }

        return [$per, $uit];
    }


    // MAX – Epic 3: code invullen en prijs overnemen; al goed = GEEN.
    public function test_code_en_prijs_bijwerken(): void
    {
        [$per] = $this->uitkomst();

        $this->assertSame('BIJGEWERKT', $per['34-120214']['wijziging']);
        $this->assertSame(
            '120214', $per['34-120214']['rij']['Artikelcode leverancier']
        );
        $this->assertSame(40.66, $per['34-120214']['rij']['Inkoopprijs']);
        $this->assertSame('GEEN', $per['119015']['wijziging']);
    }


    // MAX – Epic 3: twijfel = NAVRAGEN, en de prijs blijft dan staan.
    public function test_twijfel_is_navragen(): void
    {
        [$per] = $this->uitkomst();
        $reden = fn ($code) => $per[$code]['toelichting'];

        foreach (['34-P25510', 'FP1014-10', 'WCNQ1003', 'AZ-456120',
            'HA60165', 'SOL4LTR'] as $code) {
            $this->assertSame('NAVRAGEN', $per[$code]['wijziging'], $code);
        }
        $this->assertStringContainsString('per kg', $reden('34-P25510'));
        $this->assertSame(16.0, $per['34-P25510']['rij']['Inkoopprijs']);
        $this->assertSame(
            'P25510', $per['34-P25510']['rij']['Artikelcode leverancier']
        );
        $this->assertStringContainsString('verpakking', $reden('FP1014-10'));
        $this->assertStringContainsString('30%', $reden('WCNQ1003'));
        $this->assertStringContainsString('*BA*', $reden('AZ-456120'));
        $this->assertStringContainsString('120065', $reden('HA60165'));
        $this->assertSame('GEEN', $per['H-WCNQ1009']['wijziging']);
        $this->assertArrayNotHasKey('206027', array_filter(
            $per, fn ($r) => $r['rij']['Leveranciercode'] === '999'
        ));
    }


    // MAX – Epic 3: alleen in de lijst: NIEUW met uitgeschreven
    // omschrijving, behalve uit assortiment of als het al in Exact lijkt
    // te staan. Bestaat de code al (ander artikel), dan geen code.
    public function test_alleen_in_de_lijst(): void
    {
        [$per, $uit] = $this->uitkomst();

        $nieuw = $per['lijst:206027'];
        $this->assertSame('NIEUW', $nieuw['wijziging']);
        $this->assertSame('', $nieuw['rij']['Code']);
        $this->assertStringContainsString('bestaat al', $nieuw['toelichting']);
        $this->assertSame(
            'Handdoekpapier Z-Fold Cellulose 2-laags | 27x21,5 cm - 18 x 170'
                .' st p/ds',
            $nieuw['rij']['Omschrijving']
        );
        $this->assertSame('ds', $nieuw['rij']['Inkoopeenheid']);
        $this->assertSame('NAVRAGEN', $per['lijst:120065']['wijziging']);
        $this->assertSame('NAVRAGEN', $per['lijst:259210']['wijziging']);
        $this->assertCount(12, $uit['regels']);
        $this->assertSame(2, $uit['samenvatting']['Artikelcode leverancier'
            .' niet in de lijst']);
    }


    // MAX – Epic 3: tabbladen met dezelfde kolommen plus Wijziging en
    // Toelichting; codes blijven tekst.
    public function test_tabbladen(): void
    {
        [, $uit] = $this->uitkomst();
        $vergelijking = new LeverancierVergelijking([
            'sleutel' => 'Artnr', 'inkoop' => 'NettoPrijs',
        ]);
        $bladen = $vergelijking->tabbladen($uit, ['Code', 'Inkoopprijs']);

        $this->assertSame(
            ['Exact', 'Open vragen', 'Samenvatting'], array_keys($bladen)
        );
        $this->assertSame(
            ['Code', 'Inkoopprijs', 'Wijziging', 'Toelichting'],
            $bladen['Exact'][0]
        );
        $this->assertSame('119015', $bladen['Exact'][2][0]);
    }
}
