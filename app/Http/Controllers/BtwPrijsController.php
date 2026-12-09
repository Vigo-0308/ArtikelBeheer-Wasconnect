<?php

// VIGO – Epic 4: land van de leveranciers, btw-code inkoop op herkomst
// zetten en prijzen procentueel aanpassen.

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Services\Bedrag;
use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;

class BtwPrijsController extends Controller
{
    // VIGO – Epic 4: keuze in het formulier => Exact-velden.
    private const PRIJZEN = [
        'inkoop' => ['Inkoopprijs'],
        'verkoop' => ['Verkoopprijs'],
        'beide' => ['Inkoopprijs', 'Verkoopprijs'],
    ];


    // VIGO – Epic 4 (US-4.1): overzicht per leverancier: land, herkomst,
    // btw-code inkoop en hoeveel artikelen een foute btw-code hebben.
    public function landen()
    {
        $controle = $this->controle();
        $tellers = [];   // [code => ['artikelen' => .., 'fout' => ..]]
        foreach ($this->import()->artikelen()->cursor() as $artikel) {
            $code = $artikel->veld('Leveranciercode');
            $moet = $controle->btwInkoop($artikel->huidig);
            $nu = strtoupper($artikel->veld('Btw-code inkoop'));
            $tellers[$code] ??= ['artikelen' => 0, 'fout' => 0];
            $tellers[$code]['artikelen']++;
            if ($moet !== '' && $nu !== $moet) {
                $tellers[$code]['fout']++;
            }
        }

        $leveranciers = [];
        foreach (config('wasconnect.leveranciers', []) as $code => $naam) {
            $leveranciers[] = ['code' => $code, 'naam' => $naam]
                + $controle->herkomst($naam)
                + ($tellers[$code] ?? ['artikelen' => 0, 'fout' => 0]);
        }

        return view('leveranciers-landen', [
            'leveranciers' => $leveranciers,
            'euLanden' => config('wasconnect.eu_landen'),
        ]);
    }


    // VIGO – Epic 4 (US-4.2): btw-code inkoop overal laten passen bij de
    // herkomst van de leverancier.
    public function btwInkoop()
    {
        $controle = $this->controle();
        $aantal = 0;
        foreach ($this->import()->artikelen()->cursor() as $artikel) {
            $moet = $controle->btwInkoop($artikel->huidig);
            $nu = strtoupper($artikel->veld('Btw-code inkoop'));
            if ($moet !== '' && $nu !== $moet) {
                $artikel->zet('Btw-code inkoop', $moet);
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with('melding',
            "Btw-code inkoop aangepast op herkomst bij $aantal artikelen.");
    }


    // VIGO – Epic 4: prijzen met een percentage verhogen of verlagen voor
    // de gekozen artikelen.
    public function procent(Request $request)
    {
        $procent = Bedrag::lees($request->input('procent', ''));
        $velden = self::PRIJZEN[$request->input('prijs')] ?? null;
        $artikelen = $this->selectie($request);

        if ($procent === null || $procent == 0 || $procent <= -100) {
            return back()->withErrors(['procent' => 'Vul een percentage in, '
                .'bijvoorbeeld 5 of -2,5.']);
        }
        if ($velden === null) {
            return back()->withErrors(['prijs' => 'Kies welke prijs.']);
        }
        if ($artikelen === null) {
            return back()->withErrors(['artikelen' => 'Kies eerst artikelen, '
                .'een artikelgroep of een leverancier.']);
        }

        $factor = 1 + $procent / 100;
        $aantal = 0;
        foreach ($artikelen as $artikel) {
            $aangepast = false;
            foreach ($velden as $veld) {
                $oud = Bedrag::lees($artikel->huidig[$veld] ?? '');
                if ($oud !== null) {
                    $artikel->zet($veld, round($oud * $factor, 2));
                    $aangepast = true;
                }
            }
            if ($aangepast) {
                $artikel->save();
                $aantal++;
            }
        }

        $teken = $procent > 0 ? '+' : '';
        $tekst = str_replace('.', ',', (string) $procent);

        return back()->with('melding',
            "Prijzen $teken$tekst% aangepast bij $aantal artikelen.");
    }


    // VIGO – Epic 4 (US-4.3): de artikelen die de medewerker koos. Vinkjes,
    // artikelgroep en leverancier mogen samen; een artikel moet dan aan
    // alles voldoen. Niets gekozen? Dan null.
    private function selectie(Request $request): ?LazyCollection
    {
        $ids = array_map('intval', (array) $request->input('artikelen', []));
        $leverancier = trim((string) $request->input('leverancier', ''));
        $groep = trim((string) $request->input('artikelgroep', ''));
        if ($ids === [] && $leverancier === '' && $groep === '') {
            return null;
        }

        $query = $this->import()->artikelen()->orderBy('id');
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $past = function (Artikel $a) use ($leverancier, $groep): bool {
            $levGoed = $leverancier === ''
                || $a->veld('Leveranciercode') === $leverancier;
            $groepGoed = $groep === '' || $a->veld('Artikelgroep') === $groep;

            return $levGoed && $groepGoed;
        };

        return $query->cursor()->filter($past);
    }
}
