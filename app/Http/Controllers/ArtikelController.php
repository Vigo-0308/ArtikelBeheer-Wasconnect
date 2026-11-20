<?php

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\Import;
use App\Services\ArtikelControle;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Epic 2 en 4: artikelen controleren, bewerken en voorstellen overnemen.
 * Bestand gemaakt door Dennis; Vigo vult het aan. Elk deel staat tussen comments met de naam.
 */
class ArtikelController extends Controller
{
    private const BEWERKBAAR = [
        'omschrijving' => 'Omschrijving',
        'zoekcode' => 'Zoekcode',
        // ===== VIGO – Epic 4 (US-4.2, US-4.3): prijzen en btw-code bewerkbaar =====
        'inkoopprijs' => 'Inkoopprijs',
        'verkoopprijs' => 'Verkoopprijs',
        'btw_verkoop' => 'Btw-code: Verkoop',
        // ===== einde VIGO =====
    ];

    // ===== DENNIS – Epic 2 (US-2.1 t/m 2.3): overzicht met meldingen, zoeken en filteren =====
    public function index(Request $request)
    {
        $import = Import::huidige();
        if (! $import) {
            return redirect()->route('import.create');
        }

        $controle = new ArtikelControle(config('wasconnect'));
        $alle = $import->artikelen()->orderBy('id')->get()->map(function (Artikel $artikel) use ($controle) {
            $artikel->controle = $controle->controleer($artikel->huidig, $artikel->nieuwe_artikelgroep);

            return $artikel;
        });

        $tel = fn (string $onderdeel) => $alle->filter(fn ($a) => in_array($onderdeel, array_column($a->controle['meldingen'], 'onderdeel'), true))->count();
        $cijfers = [
            'artikelen' => $alle->count(),
            'meldingen' => $alle->filter(fn ($a) => $a->controle['meldingen'] !== [])->count(),
            'omschrijving' => $tel('omschrijving'),
            'btw' => $tel('btw'),
            'leverancier' => $tel('leverancier'),
            'gewijzigd' => $alle->filter->isGewijzigd()->count(),
            'te_verbeteren' => $alle->filter(fn ($a) => $a->controle['voorstel'] !== trim((string) ($a->huidig['Omschrijving'] ?? '')))->count(),
            'artikelgroep' => $tel('artikelgroep'),
        ];

        $zoek = mb_strtolower(trim((string) $request->query('q', '')));
        $toon = $request->query('toon', 'alle');
        $leverancier = (string) $request->query('leverancier', '');

        $lijst = $alle->filter(function (Artikel $a) use ($zoek, $toon, $leverancier) {
            $rij = $a->huidig;
            if ($zoek !== '' && ! str_contains(mb_strtolower(implode(' ', [$rij['Code'] ?? '', $rij['Omschrijving'] ?? '', $rij['Zoekcode'] ?? '', $rij['Barcode'] ?? ''])), $zoek)) {
                return false;
            }
            if ($leverancier !== '' && trim((string) ($rij['Leveranciercode'] ?? '')) !== $leverancier) {
                return false;
            }
            $onderdelen = array_column($a->controle['meldingen'], 'onderdeel');

            return match ($toon) {
                'meldingen' => $onderdelen !== [],
                'gewijzigd' => $a->isGewijzigd(),
                'omschrijving', 'btw', 'leverancier', 'artikelgroep' => in_array($toon, $onderdelen, true),
                default => true,
            };
        })->values();

        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $artikelen = new LengthAwarePaginator($lijst->forPage($pagina, 50), $lijst->count(), 50, $pagina, [
            'path' => $request->url(), 'query' => $request->query(),
        ]);

        return view('artikelen', [
            'artikelen' => $artikelen,
            'cijfers' => $cijfers,
            'leveranciers' => config('wasconnect.leveranciers', []),  // komt van Tim (Epic 3)
            'leverancierCodes' => $alle->map(fn ($a) => trim((string) ($a->huidig['Leveranciercode'] ?? '')))->filter()->unique()->sort()->values(),
            'max' => config('wasconnect.max_omschrijving'),
        ]);
    }

    // ===== DENNIS – Epic 2 (US-2.2): een artikel aanpassen en opslaan =====
    public function update(Request $request, Artikel $artikel)
    {
        foreach (self::BEWERKBAAR as $invoer => $veld) {
            if (! $request->has($invoer)) {
                continue;
            }
            $waarde = trim((string) $request->input($invoer));
            // ===== VIGO – Epic 4 (US-4.2): prijs moet een bedrag zijn, btw-code in hoofdletters =====
            if (in_array($invoer, ['inkoopprijs', 'verkoopprijs'], true)) {
                if ($waarde !== '' && \App\Services\Bedrag::lees($waarde) === null) {
                    return back()->withErrors([$invoer => "Vul bij $veld een bedrag in, bijvoorbeeld 12,50."]);
                }
                $waarde = $waarde === '' ? '' : \App\Services\Bedrag::lees($waarde);
            }
            if ($invoer === 'btw_verkoop') {
                $waarde = strtoupper($waarde);
            }
            // ===== einde VIGO =====
            $artikel->zet($veld, $waarde);
        }
        $artikel->save();

        return back()->with('melding', "Artikel {$artikel->code} opgeslagen.");
    }

    // ===== DENNIS – Epic 2 (US-2.1, US-2.2): voorstel voor de omschrijving overnemen =====
    public function voorstel(Artikel $artikel)
    {
        $controle = (new ArtikelControle(config('wasconnect')))->controleer($artikel->huidig);
        $artikel->zet('Omschrijving', $controle['voorstel']);
        $artikel->save();

        return back();
    }

    // ===== DENNIS – Epic 2 (US-2.3): nieuwe artikelgroep overnemen of ongedaan maken =====
    public function groep(Request $request, Artikel $artikel)
    {
        $artikel->nieuwe_artikelgroep = $request->boolean('ongedaan')
            ? null
            : ((new ArtikelControle(config('wasconnect')))->groepVoorstel($artikel->huidig) ?: null);
        $artikel->save();

        return back();
    }

    // ===== DENNIS – Epic 2 (US-2.2): alle omschrijvingen in één keer verbeteren =====
    public function verbeterAlles()
    {
        $controle = new ArtikelControle(config('wasconnect'));
        $aantal = 0;
        foreach (Import::huidige()?->artikelen()->cursor() ?? [] as $artikel) {
            $voorstel = $controle->controleer($artikel->huidig)['voorstel'];
            if ($voorstel !== trim((string) ($artikel->huidig['Omschrijving'] ?? ''))) {
                $artikel->zet('Omschrijving', $voorstel);
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with('melding', "$aantal omschrijvingen verbeterd.");
    }

    // ===== MAX – Epic 3: lijst met leverancierscodes die niet in .env staan, elke code één keer =====
    public function onbekendeLeveranciers()
    {
        $import = Import::huidige();
        if (! $import) {
            return redirect()->route('import.create');
        }

        $bekend = config('wasconnect.leveranciers', []);
        $codes = [];   // [code => aantal artikelen]
        $zonderCode = 0;
        foreach ($import->artikelen()->cursor() as $artikel) {
            $code = trim((string) ($artikel->huidig['Leveranciercode'] ?? ''));
            if ($code === '') {
                $zonderCode++;
            } elseif (! isset($bekend[$code])) {
                $codes[$code] = ($codes[$code] ?? 0) + 1;
            }
        }
        ksort($codes, SORT_NATURAL);

        return view('leveranciers-onbekend', ['codes' => $codes, 'zonderCode' => $zonderCode, 'bekend' => $bekend]);
    }

    /**
     * Artikelen van onbekende leverancierscodes verwijderen: met "code" alleen die code, zonder alles.
     * Artikelen zonder leveranciercode en van bekende leveranciers blijven altijd staan.
     */
    public function verwijderOnbekendeLeveranciers(Request $request)
    {
        $import = Import::huidige();
        if (! $import) {
            return redirect()->route('import.create');
        }

        $bekend = config('wasconnect.leveranciers', []);
        $alleen = $request->filled('code') ? trim((string) $request->input('code')) : null;
        if ($alleen !== null && isset($bekend[$alleen])) {
            return back()->withErrors(['code' => "Leveranciercode $alleen is een bekende leverancier; die artikelen worden niet verwijderd."]);
        }

        $ids = [];
        foreach ($import->artikelen()->cursor() as $artikel) {
            $code = trim((string) ($artikel->huidig['Leveranciercode'] ?? ''));
            if ($code === '' || isset($bekend[$code]) || ($alleen !== null && $code !== $alleen)) {
                continue;
            }
            $ids[] = $artikel->id;
        }
        DB::transaction(function () use ($ids) {
            foreach (array_chunk($ids, 500) as $blok) {
                Artikel::whereIn('id', $blok)->delete();
            }
        });

        $wat = $alleen !== null ? "met leveranciercode $alleen" : 'van onbekende leveranciers';

        return redirect()->route('artikelen.leveranciers')->with('melding', count($ids)." artikelen $wat verwijderd.");
    }
    // ===== einde MAX =====

    // ===== MAX – Epic 2 (US-2.3): alle voorgestelde artikelgroepen in één keer overnemen =====
    public function groepAlles()
    {
        $controle = new ArtikelControle(config('wasconnect'));
        $aantal = 0;
        foreach (Import::huidige()?->artikelen()->cursor() ?? [] as $artikel) {
            $voorstel = $controle->groepVoorstel($artikel->huidig);
            if ($voorstel !== '' && $voorstel !== $artikel->nieuwe_artikelgroep) {
                $artikel->nieuwe_artikelgroep = $voorstel;
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with('melding', "Nieuwe artikelgroep overgenomen bij $aantal artikelen.");
    }
    // ===== einde MAX =====

    // ===== VIGO – Epic 4 (US-4.3): btw-code verkoop overal op VH zetten =====
    public function btwAlles()
    {
        $code = config('wasconnect.btw_verkoop');
        $aantal = 0;
        foreach (Import::huidige()?->artikelen()->cursor() ?? [] as $artikel) {
            if (strtoupper(trim((string) ($artikel->huidig['Btw-code: Verkoop'] ?? ''))) !== $code) {
                $artikel->zet('Btw-code: Verkoop', $code);
                $artikel->save();
                $aantal++;
            }
        }

        return back()->with('melding', "Btw-code verkoop op $code gezet bij $aantal artikelen.");
    }
    // ===== einde VIGO =====
}
