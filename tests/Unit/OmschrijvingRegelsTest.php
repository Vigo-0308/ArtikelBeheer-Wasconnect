<?php

// DENNIS – Epic 2 (US-2.1): unit tests voor de omschrijvingsregels.
// Draaien met: php artisan test

namespace Tests\Unit;

use App\Services\OmschrijvingRegels;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OmschrijvingRegelsTest extends TestCase
{
    // DENNIS – Epic 2: elk voorbeeld geeft het verwachte voorstel.
    #[DataProvider('voorbeelden')]
    public function test_voorstel_volgt_de_spelregels(
        string $invoer,
        string $verwacht,
    ): void {
        $regels = new OmschrijvingRegels(config('wasconnect'));

        $this->assertSame($verwacht, $regels->voorstel($invoer)['tekst']);
    }


    // DENNIS – Epic 2: invoer => verwacht voorstel.
    public static function voorbeelden(): array
    {
        return [
            'hoofdletters' => ['MIDA FLOW', 'Mida flow'],
            'merk met apostrof' => [
                "GREEN'R Handwash Almond",
                "Green'r handwash almond",
            ],
            'kleur niet aankondigen' => [
                'regenjas kleur navy',
                'Regenjas navy',
            ],
            'laags uitschrijven' => [
                'Toiletpapier 2-LGS',
                'Toiletpapier 2 laags',
            ],
            'liter uitschrijven' => ['Handzeep 5L', 'Handzeep 5 liter'],
            'cellulose voluit' => [
                'Toiletpapier CEL 40 rol',
                'Toiletpapier cellulose 40 rol',
            ],
            'dubbele spaties' => [
                'Allesreiniger   citroen',
                'Allesreiniger citroen',
            ],
            'twee kleuren met een schuine streep' => [
                'Tricorp T-Shirt BlackLime maat l',
                'Tricorp T-shirt zwart/limoengroen maat L',
            ],
        ];
    }


    // DENNIS – Epic 2: 1L kan laags of liter zijn en blijft dus staan.
    public function test_1l_is_dubbelzinnig_en_blijft_staan(): void
    {
        $regels = new OmschrijvingRegels(config('wasconnect'));
        $uit = $regels->voorstel('Mida flow 1L');

        $this->assertTrue($uit['dubbelzinnig']);
        $this->assertSame('Mida flow 1L', $uit['tekst']);
    }
}
