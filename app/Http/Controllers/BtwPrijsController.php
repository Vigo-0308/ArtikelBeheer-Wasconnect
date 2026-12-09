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
    // VIGO – Epic 4 (US-4.4): keuze in het formulier => Exact-velden.
    private const PRIJZEN = [
        'inkoop' => ['Inkoopprijs'],
        'verkoop' => ['Verkoopprijs'],
        'beide' => ['Inkoopprijs', 'Verkoopprijs'],
    ];

    // VIGO – Epic 4 (US-4.4): zoveel regels laten we zien bij oud en nieuw.
    private const VOORBEELD_MAX = 200;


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


    // VIGO – Epic 4 (US-4.4): eerst laten zien wat er verandert: per artikel
    // de oude en de nieuwe prijs. Er wordt nog niets opgeslagen.
    public function voorbeeld(Request $request)
    {
        [$procent, $velden, $artikelen] = $this->invoer($request);

        $rijen = [];
        $aantal = 0;
        foreach ($artikelen as $artikel) {
            $prijzen = $this->nieuwePrijzen($artikel, $velden, $procent);
            if ($prijzen === []) {
                continue;
            }
            $aantal++;
            if (count($rijen) < self::VOORBEELD_MAX) {
                $rijen[] = [
                    'code' => $artikel->code,
                    'omschrijving' => $artikel->veld('Omschrijving'),
                    'prijzen' => $prijzen,
                ];
            }
        }

        return view('prijzen-voorbeeld', [
            'rijen' => $rijen,
            'aantal' => $aantal,
            'velden' => $velden,
            'procentTekst' => $this->procentTekst($procent),
            'invoer' => $request->only([
                'procent', 'prijs', 'artikelgroep', 'leverancier',
            ]),
            'ids' => (array) $request->input('artikelen', []),
        ]);
    }


    // VIGO – Epic 4 (US-4.4): de nieuwe prijzen echt opslaan (knop
    // Doorvoeren).
    public function procent(Request $request)
    {
        [$procent, $velden, $artikelen] = $this->invoer($request);

        $aantal = 0;
        foreach ($artikelen as $artikel) {
            $prijzen = $this->nieuwePrijzen($artikel, $velden, $procent);
            foreach ($prijzen as $veld => $prijs) {
                $artikel->zet($veld, $prijs['nieuw']);
            }
            if ($prijzen !== []) {
                $artikel->save();
                $aantal++;
            }
        }

        $tekst = $this->procentTekst($procent);

        return redirect()->route('artikelen.index')->with('melding',
            "Prijzen $tekst aangepast bij $aantal artikelen.");
    }


    // VIGO – Epic 4 (US-4.4): percentage, prijsvelden en gekozen artikelen
    // uit het formulier. Klopt er iets niet? Dan terug met een melding.
    private function invoer(Request $request): array
    {
        $procent = Bedrag::lees($request->input('procent', ''));
        $velden = self::PRIJZEN[$request->input('prijs')] ?? null;
        $artikelen = $this->selectie($request);

        if ($procent === null || $procent == 0 || $procent <= -100) {
            $this->terug(['procent' => 'Vul een percentage in, '
                .'bijvoorbeeld 5 of -2,5.']);
        }
        if ($velden === null) {
            $this->terug(['prijs' => 'Kies welke prijs.']);
        }
        if ($artikelen === null) {
            $this->terug(['artikelen' => 'Kies eerst artikelen, '
                .'een artikelgroep of een leverancier.']);
        }

        return [$procent, $velden, $artikelen];
    }


    // VIGO – Epic 4 (US-4.4): oude en nieuwe prijs per veld, afgerond op
    // centen. Een lege prijs slaan we over.
    private function nieuwePrijzen(
        Artikel $artikel,
        array $velden,
        float $procent,
    ): array {
        $prijzen = [];
        foreach ($velden as $veld) {
            $oud = Bedrag::lees($artikel->huidig[$veld] ?? '');
            if ($oud !== null) {
                $nieuw = round($oud * (1 + $procent / 100), 2);
                $prijzen[$veld] = ['oud' => $oud, 'nieuw' => $nieuw];
            }
        }

        return $prijzen;
    }


    // VIGO – Epic 4 (US-4.4): percentage als tekst: 5 wordt "+5%", -2.5
    // wordt "-2,5%".
    private function procentTekst(float $procent): string
    {
        $teken = $procent > 0 ? '+' : '';

        return $teken.str_replace('.', ',', (string) $procent).'%';
    }


    // VIGO – Epic 4 (US-4.4): terug naar Artikelen met een foutmelding.
    private function terug(array $fout): never
    {
        abort(redirect()->route('artikelen.index')
            ->withErrors($fout)->withInput());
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
