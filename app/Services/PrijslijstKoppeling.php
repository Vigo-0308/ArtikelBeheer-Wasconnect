<?php

// TIM – Epic 3 (US-3.2, US-3.3, US-3.4): prijslijst koppelen en prijsverschillen vinden.

namespace App\Services;

/**
 * Epic 3: koppelt regels uit een prijslijst van een leverancier aan onze artikelen
 * en laat zien waar de inkoop- of adviesprijs afwijkt.
 */
class PrijslijstKoppeling
{
    /**
     * @param  array<int, array<string, mixed>>  $prijsregels  rijen uit de prijslijst
     * @param  array<int|string, array<string, mixed>>  $artikelen  [artikel-id => huidige rij]
     * @param  array{sleutel: string, veld: string, voorvoegsel: string, eerste_tekens: int, inkoop: string, advies: string}  $instelling
     * @return array<int, array<string, mixed>>
     */
    public function vergelijk(array $prijsregels, array $artikelen, array $instelling): array
    {
        $index = [];
        foreach ($artikelen as $id => $rij) {
            $waarde = trim((string) ($rij[$instelling['veld']] ?? ''));
            if ($waarde !== '' && ! isset($index[$waarde])) {
                $index[$waarde] = $id;
            }
        }

        $uit = [];
        foreach ($prijsregels as $regel) {
            $sleutel = trim((string) ($regel[$instelling['sleutel']] ?? ''));
            if ($instelling['eerste_tekens'] > 0) {
                $sleutel = mb_substr($sleutel, 0, (int) $instelling['eerste_tekens']);
            }
            $sleutel = $sleutel === '' ? '' : $instelling['voorvoegsel'].$sleutel;
            $id = $index[$sleutel] ?? null;
            $inkoop = $instelling['inkoop'] !== '' ? Bedrag::lees($regel[$instelling['inkoop']] ?? '') : null;
            $advies = $instelling['advies'] !== '' ? Bedrag::lees($regel[$instelling['advies']] ?? '') : null;
            $rij = $id !== null ? $artikelen[$id] : null;

            $uit[] = [
                'sleutel' => $sleutel,
                'artikel_id' => $id,
                'code' => $rij['Code'] ?? '',
                'omschrijving' => $rij['Omschrijving'] ?? '',
                'inkoop_nu' => $rij['Inkoopprijs'] ?? null,
                'verkoop_nu' => $rij['Verkoopprijs'] ?? null,
                'inkoop_lijst' => $inkoop,
                'advies_lijst' => $advies,
                'inkoop_wijkt_af' => $rij !== null && $inkoop !== null && ! Bedrag::gelijk($inkoop, $rij['Inkoopprijs'] ?? 0),
                'advies_wijkt_af' => $rij !== null && $advies !== null && ! Bedrag::gelijk($advies, $rij['Verkoopprijs'] ?? 0),
            ];
        }

        return $uit;
    }
}
