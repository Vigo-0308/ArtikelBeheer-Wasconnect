<?php

// TIM – Epic 3 (US-3.1 t/m 3.4): prijslijst uploaden, profiel kiezen, prijzen overnemen.
// MAX – Epic 3: meerdere (grote) prijslijsten tegelijk. Elke lijst wordt bij het uploaden één keer
// ingelezen en als regels (JSON per regel) bewaard; daarna wordt het originele bestand niet meer geopend.

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\Import;
use App\Services\Bestand;
use App\Services\PrijslijstKoppeling;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Epic 3: prijslijsten van leveranciers koppelen en prijzen overnemen. */
class PrijslijstController extends Controller
{
    private const PER_PAGINA = 100;

    /** Ophogen als de profielen in config/wasconnect.php veranderen; ingelezen lijsten krijgen dan opnieuw hun profiel. */
    private const PROFIELVERSIE = 3;

    /** Exact-velden waarop gekoppeld kan worden. */
    public const VELDEN = ['Code', 'Artikelcode leverancier', 'Zoekcode', 'Barcode'];

    /** Artikelen van de huidige import [id => huidige rij], één keer per verzoek geladen. */
    private ?array $artikelen = null;

    public function index(Request $request)
    {
        $import = Import::huidige();
        if (! $import) {
            return redirect()->route('import.create');
        }

        $lijsten = $this->lijsten();
        foreach ($lijsten as $id => $l) {
            // Lijsten die met oudere profielen zijn ingelezen: profiel opnieuw herkennen.
            if (($l['profielversie'] ?? 1) < self::PROFIELVERSIE) {
                $l['profiel'] = $this->herkenProfiel($l['naam'], $l['kolommen']);
                $l['instelling'] = $this->instellingVan($l['profiel'], $l['kolommen']);
                $l['profielversie'] = self::PROFIELVERSIE;
                $l['cijfers'] = null;
            }
            $l['cijfers'] ??= $this->cijfers($l, $import);
            $lijsten[$id] = $l;
        }
        session(['prijslijsten' => $lijsten]);
        $actief = (string) $request->query('lijst', session('prijslijst_actief', ''));
        if (! isset($lijsten[$actief])) {
            $actief = (string) array_key_first($lijsten);
        }
        session(['prijslijst_actief' => $actief]);
        $lijst = $lijsten[$actief] ?? null;

        $toon = (string) $request->query('toon', 'verschillen');
        $regels = null;
        if ($lijst) {
            // Alleen de regels van de huidige pagina bewaren; de rest alleen tellen.
            $pagina = LengthAwarePaginator::resolveCurrentPage();
            $van = ($pagina - 1) * self::PER_PAGINA;
            $gevonden = 0;
            $opPagina = [];
            foreach ($this->regels($lijst, $import) as $regel) {
                if (! $this->past($regel, $toon)) {
                    continue;
                }
                if ($gevonden >= $van && $gevonden < $van + self::PER_PAGINA) {
                    $opPagina[] = $regel;
                }
                $gevonden++;
            }
            $regels = new LengthAwarePaginator($opPagina, $gevonden, self::PER_PAGINA, $pagina, [
                'path' => $request->url(), 'query' => $request->query(),
            ]);
        }

        return view('prijslijst', [
            'lijsten' => $lijsten,
            'lijst' => $lijst,
            'regels' => $regels,
            'toon' => $toon,
            'profielen' => config('wasconnect.profielen'),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'bestanden' => 'required|array|max:20',
            'bestanden.*' => 'file|mimes:xlsx,xls,csv,txt|max:204800',
        ], [
            'bestanden.required' => 'Kies één of meer prijslijsten.',
            'bestanden.max' => 'Je kunt maximaal 20 prijslijsten tegelijk uploaden.',
            'bestanden.*.uploaded' => 'Een prijslijst is niet goed aangekomen (te groot voor de server?). Probeer minder of kleinere bestanden tegelijk.',
            'bestanden.*.*' => 'Elke prijslijst moet een Excel- of CSV-bestand van maximaal 200 MB zijn.',
        ]);

        $import = Import::huidige();
        $lijsten = $this->lijsten();
        $fouten = [];
        $eersteNieuwe = null;

        foreach ($request->file('bestanden') as $bestand) {
            $naam = $bestand->getClientOriginalName();
            $id = strtolower((string) Str::ulid());
            $pad = "prijslijsten/$id.jsonl";
            Storage::put($pad, '');
            $uit = fopen(Storage::path($pad), 'wb');
            $aantal = 0;

            try {
                $kolommen = Bestand::doorloop($bestand->getRealPath(), $bestand->getClientOriginalExtension(), function (array $rij) use ($uit, &$aantal) {
                    fwrite($uit, json_encode($rij, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                    $aantal++;
                });
            } catch (\Throwable $e) {
                fclose($uit);
                Storage::delete($pad);
                report($e);
                $fouten[] = "$naam kon niet gelezen worden. Controleer of het een Excel- of CSV-bestand is.";

                continue;
            }
            fclose($uit);

            if ($aantal === 0) {
                Storage::delete($pad);
                $fouten[] = "$naam bevat geen regels.";

                continue;
            }

            $profiel = $this->herkenProfiel($naam, $kolommen);

            $lijst = [
                'id' => $id,
                'pad' => $pad,
                'naam' => $naam,
                'kolommen' => $kolommen,
                'profiel' => $profiel,
                'instelling' => $this->instellingVan($profiel, $kolommen),
                'profielversie' => self::PROFIELVERSIE,
            ];
            $lijst['cijfers'] = $import ? $this->cijfers($lijst, $import) : null;
            $lijsten[$id] = $lijst;
            $eersteNieuwe ??= $id;
        }

        session(['prijslijsten' => $lijsten]);
        if ($eersteNieuwe) {
            session(['prijslijst_actief' => $eersteNieuwe]);
        }

        $toegevoegd = count($request->file('bestanden')) - count($fouten);
        $terug = redirect()->route('prijslijst.index');
        if ($toegevoegd > 0) {
            $terug->with('melding', $toegevoegd === 1 ? '1 prijslijst ingelezen.' : "$toegevoegd prijslijsten ingelezen.");
        }

        return $fouten ? $terug->withErrors($fouten) : $terug;
    }

    /** Ander profiel kiezen of de koppeling met de hand bijstellen. */
    public function instellen(Request $request)
    {
        $lijsten = $this->lijsten();
        $lijst = $lijsten[(string) $request->input('lijst')] ?? null;
        $import = Import::huidige();
        if (! $lijst || ! $import) {
            return redirect()->route('prijslijst.index');
        }

        if ($request->input('profiel') !== $lijst['profiel']) {
            $lijst['profiel'] = array_key_exists($request->input('profiel'), config('wasconnect.profielen')) ? $request->input('profiel') : 'vrij';
            $lijst['instelling'] = $this->instellingVan($lijst['profiel'], $lijst['kolommen']);
        } else {
            $kolom = fn ($naam) => in_array($request->input($naam), $lijst['kolommen'], true) ? $request->input($naam) : '';
            $lijst['instelling'] = [
                'methode' => in_array($request->input('methode'), ['gelijk', 'begin', 'model', 'kopje'], true) ? $request->input('methode') : 'gelijk',
                'leverancier' => array_key_exists((string) $request->input('leverancier'), config('wasconnect.leveranciers', [])) ? (string) $request->input('leverancier') : '',
                'sleutel' => $kolom('sleutel') ?: ($lijst['kolommen'][0] ?? ''),
                'veld' => in_array($request->input('veld'), self::VELDEN, true) ? $request->input('veld') : 'Code',
                'maat' => $kolom('maat'),
                'kleur' => $kolom('kleur'),
                'voorvoegsel' => (string) $request->input('voorvoegsel', ''),
                'eerste_tekens' => max(0, (int) $request->input('eerste_tekens', 0)),
                'inkoop' => $kolom('inkoop'),
                'advies' => $kolom('advies'),
            ];
        }
        $lijst['cijfers'] = $this->cijfers($lijst, $import);
        $lijsten[$lijst['id']] = $lijst;
        session(['prijslijsten' => $lijsten]);

        return redirect()->route('prijslijst.index', ['lijst' => $lijst['id']]);
    }

    /** Aangevinkte prijzen overnemen, of met "alles" alle prijsverschillen van deze lijst. */
    public function overnemen(Request $request)
    {
        $lijsten = $this->lijsten();
        $lijst = $lijsten[(string) $request->input('lijst')] ?? null;
        $import = Import::huidige();
        if (! $lijst || ! $import) {
            return redirect()->route('prijslijst.index');
        }

        $alles = $request->boolean('alles');
        $gekozen = array_flip(array_map('intval', (array) $request->input('artikelen', [])));
        $wijzigingen = [];   // [artikel-id => [veld => prijs]]
        foreach ($this->regels($lijst, $import) as $regel) {
            if ($regel['artikel_id'] === null || ! ($regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af'])) {
                continue;
            }
            if (! $alles && ! isset($gekozen[$regel['artikel_id']])) {
                continue;
            }
            if ($regel['inkoop_wijkt_af']) {
                $wijzigingen[$regel['artikel_id']]['Inkoopprijs'] = $regel['inkoop_lijst'];
            }
            if ($regel['advies_wijkt_af']) {
                $wijzigingen[$regel['artikel_id']]['Verkoopprijs'] = $regel['advies_lijst'];
            }
        }

        DB::transaction(function () use ($wijzigingen) {
            foreach (array_chunk(array_keys($wijzigingen), 500) as $ids) {
                foreach (Artikel::whereIn('id', $ids)->get() as $artikel) {
                    foreach ($wijzigingen[$artikel->id] as $veld => $prijs) {
                        $artikel->zet($veld, $prijs);
                    }
                    $artikel->save();
                }
            }
        });

        // Prijzen zijn veranderd, dus de cijfers van alle lijsten opnieuw tellen.
        $this->artikelen = null;
        foreach ($lijsten as $id => $l) {
            $lijsten[$id]['cijfers'] = $this->cijfers($l, $import);
        }
        session(['prijslijsten' => $lijsten]);

        return redirect()->route('prijslijst.index', ['lijst' => $lijst['id']])
            ->with('melding', 'Prijzen overgenomen bij '.count($wijzigingen).' artikelen.');
    }

    /** Eén prijslijst verwijderen, of zonder "lijst" allemaal. */
    public function destroy(Request $request)
    {
        $lijsten = $this->lijsten();
        $weg = $request->filled('lijst') ? array_intersect_key($lijsten, [(string) $request->input('lijst') => true]) : $lijsten;
        foreach ($weg as $id => $lijst) {
            Storage::delete($lijst['pad']);
            unset($lijsten[$id]);
        }
        session(['prijslijsten' => $lijsten]);

        return redirect()->route('prijslijst.index');
    }

    /** Prijslijsten uit de sessie waarvan het bestand nog bestaat. */
    private function lijsten(): array
    {
        return array_filter((array) session('prijslijsten', []), fn ($l) => isset($l['pad']) && Storage::exists($l['pad']));
    }

    /** Loopt de opgeslagen regels van een lijst door en koppelt ze aan de artikelen. */
    private function regels(array $lijst, Import $import): \Generator
    {
        @set_time_limit(0);
        $this->artikelen ??= $import->artikelen()->get()->mapWithKeys(fn (Artikel $a) => [$a->id => $a->huidig])->all();

        $prijsregels = (function () use ($lijst) {
            $h = fopen(Storage::path($lijst['pad']), 'rb');
            while (($r = fgets($h)) !== false) {
                if (trim($r) !== '') {
                    yield json_decode($r, true);
                }
            }
            fclose($h);
        })();

        yield from (new PrijslijstKoppeling())->regels($prijsregels, $this->artikelen, $lijst['instelling']);
    }

    private function cijfers(array $lijst, Import $import): array
    {
        $c = ['regels' => 0, 'gekoppeld' => 0, 'verschillen' => 0, 'niet_gevonden' => 0, 'al_gekoppeld' => 0];
        foreach ($this->regels($lijst, $import) as $regel) {
            $c['regels']++;
            if ($regel['artikel_id'] === null) {
                $regel['dubbel'] ? $c['al_gekoppeld']++ : $c['niet_gevonden']++;
            } else {
                $c['gekoppeld']++;
                if ($regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af']) {
                    $c['verschillen']++;
                }
            }
        }

        return $c;
    }

    private function past(array $regel, string $toon): bool
    {
        $wijktAf = $regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af'];

        return match ($toon) {
            'verschillen' => $wijktAf,
            'niet-gevonden' => $regel['artikel_id'] === null && ! $regel['dubbel'],
            'gelijk' => $regel['artikel_id'] !== null && ! $wijktAf,
            default => true,
        };
    }

    /**
     * MAX: profiel kiezen. Eerst op de leveranciersnaam in de bestandsnaam ("Havep prijslijst 2026.xlsx"),
     * anders op kenmerkende kolommen.
     */
    private function herkenProfiel(string $bestandsnaam, array $kolommen): string
    {
        $plat = fn ($t) => preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii((string) $t)));
        foreach (config('wasconnect.profielen') as $sleutel => $p) {
            if ($sleutel !== 'vrij' && $sleutel !== 'lijst2' && str_contains($plat($bestandsnaam), $plat($p['naam']))) {
                return $sleutel;
            }
        }
        $heeft = fn (string $kolom) => in_array($kolom, $kolommen, true);

        return match (true) {
            $heeft('Nettoprijs') && $heeft('Kleur') && $heeft('Artikel') => 'tricorp',
            $heeft('OwnArticleNumber') => 'blaklader',
            $heeft('Modelnummer') && $heeft('Kleur omschrijving') => 'havep',
            $heeft('HAEN A (50%)') => 'ballyclare',
            $heeft('Artnr') && $heeft('EANnummer') => 'mts',
            default => 'vrij',
        };
    }

    private function instellingVan(string $profiel, array $kolommen): array
    {
        $p = config("wasconnect.profielen.$profiel");
        // Kolom zoeken: precies dezelfde naam, of een kolom die ermee begint ("Nettoprijs \n2026" voor "Nettoprijs").
        $plat = fn ($t) => preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii((string) $t)));
        $bestaat = function ($kolom) use ($kolommen, $plat) {
            if ($kolom === '' || $kolom === null) {
                return '';
            }
            if (in_array($kolom, $kolommen, true)) {
                return $kolom;
            }
            foreach ($kolommen as $k) {
                if (str_starts_with($plat($k), $plat($kolom))) {
                    return $k;
                }
            }

            return '';
        };
        // Leveranciercode uit .env bij dit profiel, zodat alleen artikelen van die leverancier meedoen.
        $leverancier = (string) (array_search($plat($p['naam']), array_map($plat, config('wasconnect.leveranciers', [])), true) ?: '');

        return [
            'methode' => $p['methode'] ?? 'gelijk',
            'leverancier' => $leverancier,
            'sleutel' => $bestaat($p['sleutel']) ?: ($kolommen[0] ?? ''),
            'veld' => $p['veld'],
            'maat' => $bestaat($p['maat'] ?? ''),
            'kleur' => $bestaat($p['kleur'] ?? ''),
            'voorvoegsel' => $p['voorvoegsel'],
            'eerste_tekens' => $p['eerste_tekens'],
            'inkoop' => $bestaat($p['inkoop']),
            'advies' => $bestaat($p['advies']),
        ];
    }
}
