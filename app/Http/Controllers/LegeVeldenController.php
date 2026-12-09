<?php

// VIGO – Epic 4 (US-4.6): de lijst met artikelen met lege velden
// downloaden, om de gegevens met de hand aan te vullen.

namespace App\Http\Controllers;

use App\Services\Bestand;
use Illuminate\Http\Request;

class LegeVeldenController extends Controller
{
    // VIGO – Epic 4 (US-4.6): Excel met per artikel de code, omschrijving,
    // welke velden leeg zijn en die velden zelf (om in te vullen). Met
    // ?leeg=Inkoopprijs alleen de artikelen zonder inkoopprijs.
    public function download(Request $request)
    {
        $import = $this->import();
        $controle = $this->controle();
        $leeg = (string) $request->query('leeg', '');
        $velden = array_values(array_intersect(
            config('wasconnect.lege_velden'), $import->kolommen
        ));

        $blad = [array_merge(['Code', 'Omschrijving', 'Leeg'], $velden)];
        foreach ($import->artikelen()->orderBy('id')->cursor() as $artikel) {
            $lege = $controle->legeVelden($artikel->huidig, $import->kolommen);
            $doetMee = $leeg === '' || $leeg === '*'
                ? $lege !== [] : in_array($leeg, $lege, true);
            if (! $doetMee) {
                continue;
            }
            $blad[] = array_merge(
                [
                    $artikel->code, $artikel->veld('Omschrijving'),
                    implode(', ', $lege),
                ],
                array_map(fn ($veld) => $artikel->huidig[$veld] ?? '', $velden)
            );
        }

        $pad = tempnam(sys_get_temp_dir(), 'leeg');
        Bestand::schrijf(['Lege velden' => $blad], $pad);
        $naam = 'lege-velden-'.now()->format('Y-m-d').'.xlsx';

        return response()->download($pad, $naam)->deleteFileAfterSend();
    }
}
