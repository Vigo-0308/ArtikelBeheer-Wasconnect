<?php

// MAX – Epic 1 (US-1.2, US-1.4): het bewerkte bestand exporteren voor Exact.

namespace App\Http\Controllers;

use App\Services\Bestand;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    // MAX – Epic 1 (US-1.2): scherm Exporteren met de wijzigingen.
    public function index()
    {
        $artikelen = $this->import()->artikelen()->orderBy('id')->get();
        $wijzigingen = [];
        $perVeld = [];
        foreach ($artikelen as $artikel) {
            foreach ($artikel->wijzigingen() as $w) {
                $wijzigingen[] = ['code' => $artikel->code] + $w;
                $perVeld[$w['veld']] = ($perVeld[$w['veld']] ?? 0) + 1;
            }
        }

        // DENNIS – Epic 2: artikelen met een fout (rode melding).
        $controle = $this->controle();
        $open = $artikelen->filter(function ($a) use ($controle) {
            $meldingen = $controle->controleer($a->huidig)['meldingen'];

            return in_array('fout', array_column($meldingen, 'soort'), true);
        })->count();

        return view('exporteren', [
            'wijzigingen' => $wijzigingen,
            'perVeld' => $perVeld,
            'gewijzigd' => $artikelen->filter(
                fn ($a) => $a->wijzigingen() !== []
            )->count(),
            'open' => $open,
        ]);
    }


    // MAX – Epic 1 (US-1.2): Excel met dezelfde kolommen en volgorde als de
    // import, plus een tabblad met de wijzigingen.
    public function download(Request $request)
    {
        $import = $this->import();
        $kolommen = $import->kolommen;
        $alleenGewijzigd = $request->boolean('alleen_gewijzigd');

        $blad = [$kolommen];
        $log = [['Code', 'Veld', 'Oud', 'Nieuw']];
        foreach ($import->artikelen()->orderBy('id')->get() as $artikel) {
            $rij = $artikel->huidig;
            $wijzigingen = $artikel->wijzigingen();
            if (! $alleenGewijzigd || $wijzigingen !== []) {
                $blad[] = array_map(
                    fn ($k) => self::vinkje($rij[$k] ?? ''), $kolommen
                );
            }
            foreach ($wijzigingen as $w) {
                $log[] = [
                    $artikel->code, $w['veld'],
                    self::vinkje($w['oud']), self::vinkje($w['nieuw']),
                ];
            }
        }

        $tabbladen = ['Artikelen' => $blad, 'Wijzigingen' => $log];

        $pad = tempnam(sys_get_temp_dir(), 'export');
        Bestand::schrijf($tabbladen, $pad);
        $naam = 'artikelen-wasconnect-'.now()->format('Y-m-d').'.xlsx';

        return response()->download($pad, $naam)->deleteFileAfterSend();
    }


    // MAX – Epic 1 (US-1.2): Exact zet een vinkje als "V" (Inkoop,
    // Verkoop, Voorraad, ...). In de export wordt dat "ja".
    private static function vinkje(mixed $waarde): mixed
    {
        return is_string($waarde) && trim($waarde) === 'V' ? 'ja' : $waarde;
    }
}
