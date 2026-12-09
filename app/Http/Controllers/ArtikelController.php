<?php

// DENNIS – Epic 2: artikelen controleren, bewerken en voorstellen overnemen.
// Aangevuld door Vigo (Epic 4: prijzen, btw) en Max (Epic 3).

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Services\Bedrag;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ArtikelController extends Controller
{
    // DENNIS / VIGO – Epic 2 en 4: invoerveld => Exact-veld.
    private const BEWERKBAAR = [
        'omschrijving' => 'Omschrijving',
        'zoekcode' => 'Zoekcode',
        'inkoopprijs' => 'Inkoopprijs',
        'verkoopprijs' => 'Verkoopprijs',
        'btw_verkoop' => 'Btw-code: Verkoop',
        'btw_inkoop' => 'Btw-code inkoop',
    ];


    // DENNIS – Epic 2 (US-2.1 t/m 2.3): overzicht met meldingen, zoeken en
    // filteren.
    public function index(Request $request)
    {
        $controle = $this->controle();
        // VIGO – Epic 4 (US-4.5): kolommen van het bestand, voor lege velden
        $kolommen = $this->import()->kolommen;
        $alle = $this->import()->artikelen()->orderBy('id')->get()
            ->each(function (Artikel $a) use ($controle, $kolommen) {
                $a->controle = $controle->controleer($a->huidig);
                // VIGO – Epic 4 (US-4.5): welke velden zijn leeg?
                $a->leeg = $controle->legeVelden($a->huidig, $kolommen);
            });
        $onderdelen = fn (Artikel $a) => array_column(
            $a->controle['meldingen'], 'onderdeel'
        );
        $tel = fn (string $onderdeel) => $alle->filter(
            fn ($a) => in_array($onderdeel, $onderdelen($a), true)
        )->count();

        $cijfers = [
            'artikelen' => $alle->count(),
            'meldingen' => $alle->filter(fn ($a) => $onderdelen($a))->count(),
            'omschrijving' => $tel('omschrijving'),
            'btw' => $tel('btw'),
            'btw_inkoop' => $tel('btw_inkoop'),
            'leverancier' => $tel('leverancier'),
            'artikelgroep' => $tel('artikelgroep'),
            'gewijzigd' => $alle->filter->isGewijzigd()->count(),
            // VIGO – Epic 4 (US-4.5): artikelen met een of meer lege velden
            'leeg' => $alle->filter(fn ($a) => $a->leeg !== [])->count(),
            'te_verbeteren' => $alle->filter(
                fn ($a) => $a->controle['voorstel'] !== $a->veld('Omschrijving')
            )->count(),
        ];

        $zoek = mb_strtolower(trim((string) $request->query('q', '')));
        $toon = $request->query('toon', 'alle');
        $leverancier = (string) $request->query('leverancier', '');
        $leeg = (string) $request->query('leeg', '');

        $lijst = $alle->filter(function (Artikel $a) use (
            $zoek, $toon, $leverancier, $onderdelen, $leeg
        ) {
            $tekst = mb_strtolower(implode(' ', [
                $a->veld('Code'), $a->veld('Omschrijving'),
                $a->veld('Zoekcode'), $a->veld('Barcode'),
            ]));
            if ($zoek !== '' && ! str_contains($tekst, $zoek)) {
                return false;
            }
            if ($leverancier !== ''
                && $a->veld('Leveranciercode') !== $leverancier) {
                return false;
            }
            // VIGO – Epic 4 (US-4.5): filter op een leeg veld ('*' = een of
            // meer lege velden)
            $lege = $leeg === '*'
                ? $a->leeg : array_intersect([$leeg], $a->leeg);
            if ($leeg !== '' && $lege === []) {
                return false;
            }

            return match ($toon) {
                'meldingen' => $onderdelen($a) !== [],
                'gewijzigd' => $a->isGewijzigd(),
                'omschrijving', 'btw', 'btw_inkoop', 'leverancier',
                'artikelgroep' => in_array($toon, $onderdelen($a), true),
                default => true,
            };
        })->values();

        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $artikelen = new LengthAwarePaginator(
            $lijst->forPage($pagina, 50), $lijst->count(), 50, $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('artikelen', [
            'artikelen' => $artikelen,
            'cijfers' => $cijfers,
            'leveranciers' => config('wasconnect.leveranciers', []),
            'leverancierCodes' => $alle->map->veld('Leveranciercode')
                ->filter()->unique()->sort()->values(),
            'max' => config('wasconnect.max_omschrijving'),
            // VIGO – Epic 4 (US-4.3): artikelgroepen om uit te kiezen
            'artikelgroepen' => $alle->map->veld('Artikelgroep')
                ->filter()->unique()->sort()->values(),
            // VIGO – Epic 4 (US-4.5): velden voor het filter "Leeg veld"
            'legeVelden' => array_values(array_intersect(
                config('wasconnect.lege_velden'), $kolommen
            )),
        ]);
    }


    // DENNIS – Epic 2 (US-2.2): een artikel aanpassen en opslaan.
    public function update(Request $request, Artikel $artikel)
    {
        foreach (self::BEWERKBAAR as $invoer => $veld) {
            if (! $request->has($invoer)) {
                continue;
            }
            $waarde = trim((string) $request->input($invoer));

            // VIGO – Epic 4 (US-4.2): prijs is een bedrag, btw in hoofdletters
            if (str_ends_with($invoer, 'prijs') && $waarde !== '') {
                $waarde = Bedrag::lees($waarde);
                if ($waarde === null) {
                    return back()->withErrors([$invoer => "Vul bij $veld een "
                        .'bedrag in, bijvoorbeeld 12,50.']);
                }
            }
            if (str_starts_with($invoer, 'btw_')) {
                $waarde = strtoupper($waarde);
            }

            $artikel->zet($veld, $waarde);
        }
        $artikel->save();

        return back()->with('melding', "Artikel {$artikel->code} opgeslagen.");
    }


    // DENNIS – Epic 2 (US-2.1, US-2.2): voorstel voor de omschrijving
    // overnemen.
    public function voorstel(Artikel $artikel)
    {
        $voorstel = $this->controle()->controleer($artikel->huidig)['voorstel'];
        $artikel->zet('Omschrijving', $voorstel);
        $artikel->save();

        return back();
    }


    // DENNIS – Epic 2 (US-2.2): alle omschrijvingen in één keer verbeteren.
    public function verbeterAlles()
    {
        $controle = $this->controle();
        $aantal = 0;
        foreach ($this->import()->artikelen()->cursor() as $artikel) {
            $voorstel = $controle->controleer($artikel->huidig)['voorstel'];
            if ($voorstel !== $artikel->veld('Omschrijving')) {
                $artikel->zet('Omschrijving', $voorstel);
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with('melding', "$aantal omschrijvingen verbeterd.");
    }


    // VIGO – Epic 4 (US-4.2): btw-code verkoop overal op VH zetten.
    public function btwAlles()
    {
        $code = config('wasconnect.btw_verkoop');
        $aantal = 0;
        foreach ($this->import()->artikelen()->cursor() as $artikel) {
            if (strtoupper($artikel->veld('Btw-code: Verkoop')) !== $code) {
                $artikel->zet('Btw-code: Verkoop', $code);
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with(
            'melding', "Btw-code verkoop op $code gezet bij $aantal artikelen."
        );
    }


    // MAX – Epic 3: leverancierscodes die niet in .env staan, elk één keer.
    public function onbekendeLeveranciers()
    {
        $bekend = config('wasconnect.leveranciers', []);
        $codes = [];   // [code => aantal artikelen]
        $zonderCode = 0;
        foreach ($this->import()->artikelen()->cursor() as $artikel) {
            $code = $artikel->veld('Leveranciercode');
            if ($code === '') {
                $zonderCode++;
            } elseif (! isset($bekend[$code])) {
                $codes[$code] = ($codes[$code] ?? 0) + 1;
            }
        }
        ksort($codes, SORT_NATURAL);

        return view('leveranciers-onbekend', compact(
            'codes', 'zonderCode', 'bekend'
        ));
    }
}
