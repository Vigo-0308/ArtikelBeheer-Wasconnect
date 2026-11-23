<?php

// DENNIS – Epic 2: artikelen controleren, bewerken en voorstellen overnemen.
// Aangevuld door Vigo (Epic 4: prijzen, btw) en Max (Epic 2 en 3).

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Services\Bedrag;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ArtikelController extends Controller
{
    // DENNIS / VIGO – Epic 2 en 4: invoerveld => Exact-veld.
    private const BEWERKBAAR = [
        'omschrijving' => 'Omschrijving',
        'zoekcode' => 'Zoekcode',
        'inkoopprijs' => 'Inkoopprijs',
        'verkoopprijs' => 'Verkoopprijs',
        'btw_verkoop' => 'Btw-code: Verkoop',
    ];


    // DENNIS – Epic 2 (US-2.1 t/m 2.3): overzicht met meldingen, zoeken en
    // filteren.
    public function index(Request $request)
    {
        $controle = $this->controle();
        $alle = $this->import()->artikelen()->orderBy('id')->get()
            ->each(function (Artikel $a) use ($controle) {
                $a->controle = $controle->controleer(
                    $a->huidig, $a->nieuwe_artikelgroep
                );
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
            'leverancier' => $tel('leverancier'),
            'artikelgroep' => $tel('artikelgroep'),
            'gewijzigd' => $alle->filter->isGewijzigd()->count(),
            'te_verbeteren' => $alle->filter(
                fn ($a) => $a->controle['voorstel'] !== $a->veld('Omschrijving')
            )->count(),
        ];

        $zoek = mb_strtolower(trim((string) $request->query('q', '')));
        $toon = $request->query('toon', 'alle');
        $leverancier = (string) $request->query('leverancier', '');

        $lijst = $alle->filter(function (Artikel $a) use (
            $zoek, $toon, $leverancier, $onderdelen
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

            return match ($toon) {
                'meldingen' => $onderdelen($a) !== [],
                'gewijzigd' => $a->isGewijzigd(),
                'omschrijving', 'btw', 'leverancier', 'artikelgroep'
                    => in_array($toon, $onderdelen($a), true),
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
            if ($invoer === 'btw_verkoop') {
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


    // DENNIS – Epic 2 (US-2.3): nieuwe artikelgroep overnemen of ongedaan
    // maken.
    public function groep(Request $request, Artikel $artikel)
    {
        $artikel->nieuwe_artikelgroep = $request->boolean('ongedaan')
            ? null
            : ($this->controle()->groepVoorstel($artikel->huidig) ?: null);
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


    // MAX – Epic 2 (US-2.3): alle voorgestelde artikelgroepen overnemen.
    public function groepAlles()
    {
        $controle = $this->controle();
        $aantal = 0;
        foreach ($this->import()->artikelen()->cursor() as $artikel) {
            $voorstel = $controle->groepVoorstel($artikel->huidig);
            $nieuw = $voorstel !== ''
                && $voorstel !== $artikel->nieuwe_artikelgroep;
            if ($nieuw) {
                $artikel->nieuwe_artikelgroep = $voorstel;
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with(
            'melding', "Nieuwe artikelgroep overgenomen bij $aantal artikelen."
        );
    }


    // VIGO – Epic 4 (US-4.3): btw-code verkoop overal op VH zetten.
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


    // MAX – Epic 3: artikelen van onbekende leverancierscodes verwijderen;
    // met "code" alleen die code. Artikelen zonder code of van bekende
    // leveranciers blijven altijd staan.
    public function verwijderOnbekendeLeveranciers(Request $request)
    {
        $import = $this->import();
        $bekend = config('wasconnect.leveranciers', []);
        $alleen = $request->filled('code')
            ? trim((string) $request->input('code'))
            : null;
        if ($alleen !== null && isset($bekend[$alleen])) {
            return back()->withErrors(['code' => "Leveranciercode $alleen is "
                .'een bekende leverancier; die artikelen worden niet '
                .'verwijderd.']);
        }

        $ids = [];
        foreach ($import->artikelen()->cursor() as $artikel) {
            $code = $artikel->veld('Leveranciercode');
            if ($code !== '' && ! isset($bekend[$code])
                && ($alleen === null || $code === $alleen)) {
                $ids[] = $artikel->id;
            }
        }
        DB::transaction(function () use ($ids) {
            foreach (array_chunk($ids, 500) as $blok) {
                Artikel::whereIn('id', $blok)->delete();
            }
        });

        $wat = $alleen !== null
            ? "met leveranciercode $alleen"
            : 'van onbekende leveranciers';

        return redirect()->route('artikelen.leveranciers')
            ->with('melding', count($ids)." artikelen $wat verwijderd.");
    }
}
