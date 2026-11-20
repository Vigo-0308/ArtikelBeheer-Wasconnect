<?php

// MAX – Epic 1 (US-1.2, US-1.4): exporteren. Dennis vult aantalOpen() later in.

namespace App\Http\Controllers;

use App\Models\Import;
use App\Services\Bestand;
use Illuminate\Http\Request;

/** Epic 1: het bewerkte artikelbestand exporteren voor Exact. */
class ExportController extends Controller
{
    public function index()
    {
        $import = Import::huidige();
        if (! $import) {
            return redirect()->route('import.create');
        }

        $artikelen = $import->artikelen()->orderBy('id')->get();
        $wijzigingen = [];
        $perVeld = [];
        foreach ($artikelen as $artikel) {
            foreach ($artikel->wijzigingen() as $w) {
                $wijzigingen[] = ['code' => $artikel->code] + $w;
                $perVeld[$w['veld']] = ($perVeld[$w['veld']] ?? 0) + 1;
            }
        }

        return view('exporteren', [
            'wijzigingen' => $wijzigingen,
            'perVeld' => $perVeld,
            'gewijzigd' => $artikelen->filter(fn ($a) => $a->wijzigingen() !== [])->count(),
            'groepen' => $artikelen->whereNotNull('nieuwe_artikelgroep')->count(),
            'open' => $this->aantalOpen($artikelen),
        ]);
    }

    public function download(Request $request)
    {
        $import = Import::huidige();
        abort_unless($import, 404);

        $kolommen = $import->kolommen;
        $artikelen = $import->artikelen()->orderBy('id')->get();
        $alleenGewijzigd = $request->boolean('alleen_gewijzigd');

        // Zelfde kolommen en volgorde als de import, zodat het bestand terug kan naar Exact.
        $blad = [$kolommen];
        $log = [['Code', 'Veld', 'Oud', 'Nieuw']];
        $groepen = [['Code', 'Omschrijving', 'Artikelgroep nu', 'Artikelgroep nieuw']];
        foreach ($artikelen as $artikel) {
            $wijzigingen = $artikel->wijzigingen();
            if (! $alleenGewijzigd || $wijzigingen !== []) {
                $blad[] = array_map(fn ($kolom) => $artikel->huidig[$kolom] ?? '', $kolommen);
            }
            foreach ($wijzigingen as $w) {
                $log[] = [$artikel->code, $w['veld'], $w['oud'], $w['nieuw']];
            }
            if ($artikel->nieuwe_artikelgroep) {
                $groepen[] = [$artikel->code, $artikel->huidig['Omschrijving'] ?? '', $artikel->huidig['Artikelgroep'] ?? '', $artikel->nieuwe_artikelgroep];
            }
        }

        $tabbladen = ['Artikelen' => $blad, 'Wijzigingen' => $log];
        if (count($groepen) > 1) {
            $tabbladen['Artikelgroepen'] = $groepen;
        }

        $pad = tempnam(sys_get_temp_dir(), 'export');
        Bestand::schrijf($tabbladen, $pad);

        return response()->download($pad, 'artikelen-wasconnect-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }

    /** Hoeveel artikelen hebben nog een fout (rode melding)? Wordt bovenaan de exportpagina getoond. */
    private function aantalOpen($artikelen): int
    {
        // ===== DENNIS – Epic 2: meldingen tellen met ArtikelControle =====
        $controle = new \App\Services\ArtikelControle(config('wasconnect'));

        return $artikelen->filter(fn ($a) => in_array('fout', array_column($controle->controleer($a->huidig)['meldingen'], 'soort'), true))->count();
        // ===== einde DENNIS =====
        return 0;
    }
}
