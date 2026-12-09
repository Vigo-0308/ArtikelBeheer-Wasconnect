<?php

// TIM – Epic 3 (US-3.1 t/m 3.4): prijslijst uploaden, profiel kiezen en
// prijzen overnemen.
// MAX – Epic 3: meerdere (grote) prijslijsten tegelijk. Elke lijst wordt bij
// het uploaden één keer ingelezen en per regel (JSON) bewaard; daarna wordt
// het originele bestand niet meer geopend.

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\Import;
use App\Services\Bestand;
use App\Services\Bedrag;
use App\Services\PrijslijstKoppeling;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PrijslijstController extends Controller
{
    private const PER_PAGINA = 100;

    // Ophogen als de profielen in config/wasconnect.php veranderen;
    // ingelezen lijsten krijgen dan opnieuw hun profiel.
    private const PROFIELVERSIE = 7;

    // Exact-velden waarop gekoppeld kan worden.
    public const VELDEN = [
        'Code', 'Artikelcode leverancier', 'Zoekcode', 'Barcode',
    ];

    // Artikelen van de huidige import [id => huidige rij], één keer geladen.
    private ?array $artikelen = null;


    // TIM / MAX – Epic 3 (US-3.1, US-3.3): scherm Prijslijst.
    public function index(Request $request)
    {
        $import = $this->import();
        $lijsten = $this->lijsten();
        foreach ($lijsten as $id => $l) {
            // Ingelezen met oudere profielen: profiel opnieuw herkennen.
            if (($l['profielversie'] ?? 1) < self::PROFIELVERSIE) {
                $l['profiel'] = $this->herkenProfiel(
                    $l['naam'], $l['kolommen']
                );
                $l['instelling'] = $this->instellingVan(
                    $l['profiel'], $l['kolommen']
                );
                $l['profielversie'] = self::PROFIELVERSIE;
                $l['cijfers'] = null;
            }
            $l['cijfers'] ??= $this->cijfers($l, $import);
            $lijsten[$id] = $l;
        }

        $actief = (string) $request->query(
            'lijst', session('prijslijst_actief', '')
        );
        if (! isset($lijsten[$actief])) {
            $actief = (string) array_key_first($lijsten);
        }
        session(['prijslijsten' => $lijsten, 'prijslijst_actief' => $actief]);
        $lijst = $lijsten[$actief] ?? null;

        $toon = (string) $request->query('toon', 'verschillen');
        $regels = null;
        if ($lijst) {
            // Alleen de regels van deze pagina bewaren; de rest tellen.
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
            $regels = new LengthAwarePaginator(
                $opPagina, $gevonden, self::PER_PAGINA, $pagina,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        return view('prijslijst', [
            'lijsten' => $lijsten,
            'lijst' => $lijst,
            'regels' => $regels,
            'toon' => $toon,
            'profielen' => config('wasconnect.profielen'),
        ]);
    }


    // TIM – Epic 3: toon producten die via een leverancierslijst zijn gemaakt.
    public function nieuweProducten()
    {
        $artikelen = $this->import()->artikelen()
            ->where('aangemaakt_via_prijslijst', true)
            ->orderByDesc('created_at')
            ->paginate(50);

        return view('prijslijst-nieuwe', ['artikelen' => $artikelen]);
    }


    // MAX – Epic 3 (US-3.1): één of meer prijslijsten uploaden en inlezen.
    public function store(Request $request)
    {
        $request->validate([
            'bestanden' => 'required|array|max:20',
            'bestanden.*' => 'file|mimes:xlsx,xls,csv,txt|max:204800',
        ], [
            'bestanden.required' => 'Kies één of meer prijslijsten.',
            'bestanden.max' => 'Je kunt maximaal 20 prijslijsten tegelijk '
                .'uploaden.',
            'bestanden.*.uploaded' => 'Een prijslijst is niet goed aangekomen '
                .'(te groot voor de server?). Probeer minder of kleinere '
                .'bestanden tegelijk.',
            'bestanden.*.*' => 'Elke prijslijst moet een Excel- of '
                .'CSV-bestand van maximaal 200 MB zijn.',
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
            $schrijf = function (array $rij) use ($uit, &$aantal) {
                $json = json_encode(
                    $rij, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                );
                fwrite($uit, $json."\n");
                $aantal++;
            };

            try {
                $kolommen = Bestand::doorloop(
                    $bestand->getRealPath(),
                    $bestand->getClientOriginalExtension(),
                    $schrijf
                );
            } catch (\Throwable $e) {
                fclose($uit);
                Storage::delete($pad);
                report($e);
                $fouten[] = "$naam kon niet gelezen worden. Controleer of "
                    .'het een Excel- of CSV-bestand is.';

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
            $lijst['cijfers'] = $import
                ? $this->cijfers($lijst, $import)
                : null;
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
            $terug->with('melding', $toegevoegd === 1
                ? '1 prijslijst ingelezen.'
                : "$toegevoegd prijslijsten ingelezen.");
        }

        return $fouten ? $terug->withErrors($fouten) : $terug;
    }


    // TIM / MAX – Epic 3 (US-3.2): ander profiel kiezen of de koppeling met
    // de hand bijstellen.
    public function instellen(Request $request)
    {
        $import = $this->import();
        $lijsten = $this->lijsten();
        $lijst = $lijsten[(string) $request->input('lijst')] ?? null;
        if (! $lijst) {
            return redirect()->route('prijslijst.index');
        }

        $invoer = fn ($naam, $toegestaan, $anders = '') => in_array(
            $request->input($naam), $toegestaan, true
        ) ? $request->input($naam) : $anders;
        $kolom = fn ($naam) => $invoer($naam, $lijst['kolommen']);

        $profiel = $request->input('profiel');
        if ($profiel !== $lijst['profiel']) {
            $profielen = array_keys(config('wasconnect.profielen'));
            $lijst['profiel'] = $invoer('profiel', $profielen, 'vrij');
            $lijst['instelling'] = $this->instellingVan(
                $lijst['profiel'], $lijst['kolommen']
            );
        } else {
            $lev = (string) $request->input('leverancier');
            $bekend = config('wasconnect.leveranciers', []);
            $methodes = ['gelijk', 'begin', 'model', 'kopje'];
            $lijst['instelling'] = [
                'methode' => $invoer('methode', $methodes, 'gelijk'),
                'leverancier' => array_key_exists($lev, $bekend) ? $lev : '',
                'sleutel' => $kolom('sleutel') ?: ($lijst['kolommen'][0] ?? ''),
                'veld' => $invoer('veld', self::VELDEN, 'Code'),
                'maat' => $kolom('maat'),
                'kleur' => $kolom('kleur'),
                'kleurnr' => $kolom('kleurnr'),
                'product' => $kolom('product'),
                'eenheid' => $kolom('eenheid'),
                'factor' => $kolom('factor'),
                'verkoopeenheid' => $kolom('verkoopeenheid'),
                'voorvoegsel' => (string) $request->input('voorvoegsel', ''),
                'eerste_tekens' => max(
                    0, (int) $request->input('eerste_tekens', 0)
                ),
                'inkoop' => $kolom('inkoop'),
                'advies' => $kolom('advies'),
            ];
        }
        $lijst['cijfers'] = $this->cijfers($lijst, $import);
        $lijsten[$lijst['id']] = $lijst;
        session(['prijslijsten' => $lijsten]);

        return redirect()->route('prijslijst.index', ['lijst' => $lijst['id']]);
    }


    // TIM / MAX – Epic 3 (US-3.4): aangevinkte prijzen overnemen, of met
    // "alles" alle prijsverschillen van deze lijst.
    public function overnemen(Request $request)
    {
        $import = $this->import();
        $lijsten = $this->lijsten();
        $lijst = $lijsten[(string) $request->input('lijst')] ?? null;
        if (! $lijst) {
            return redirect()->route('prijslijst.index');
        }

        $alles = $request->boolean('alles');
        $gekozen = array_flip(
            array_map('intval', (array) $request->input('artikelen', []))
        );
        $wijzigingen = [];   // [artikel-id => [veld => prijs]]
        foreach ($this->regels($lijst, $import) as $regel) {
            $id = $regel['artikel_id'];
            if ($id === null || (! $alles && ! isset($gekozen[$id]))) {
                continue;
            }
            if ($regel['inkoop_wijkt_af']) {
                $wijzigingen[$id]['Inkoopprijs'] = $regel['inkoop_lijst'];
            }
            if ($regel['advies_wijkt_af']) {
                $wijzigingen[$id]['Verkoopprijs'] = $regel['advies_lijst'];
            }
        }

        DB::transaction(function () use ($wijzigingen) {
            $blokken = array_chunk(array_keys($wijzigingen), 500);
            foreach ($blokken as $ids) {
                foreach (Artikel::whereIn('id', $ids)->get() as $artikel) {
                    foreach ($wijzigingen[$artikel->id] as $veld => $prijs) {
                        $artikel->zet($veld, $prijs);
                    }
                    $artikel->save();
                }
            }
        });

        // Prijzen zijn veranderd, dus de cijfers van alle lijsten opnieuw.
        $this->artikelen = null;
        foreach ($lijsten as $id => $l) {
            $lijsten[$id]['cijfers'] = $this->cijfers($l, $import);
        }
        session(['prijslijsten' => $lijsten]);

        return redirect()
            ->route('prijslijst.index', ['lijst' => $lijst['id']])
            ->with('melding', 'Prijzen overgenomen bij '
                .count($wijzigingen).' artikelen.');
    }


    // TIM – Epic 3: maak een artikel aan vanuit een niet gekoppelde regel.
    public function aanmaken(Request $request)
    {
        $request->validate([
            'lijst' => 'required|string', 'bron' => 'required|integer|min:0',
        ]);
        $import = $this->import();
        $lijst = $this->lijsten()[(string) $request->input('lijst')] ?? null;
        if (! $lijst || ! isset($lijst['instelling']['leverancier'])) {
            return redirect()->route('prijslijst.index');
        }

        $bron = (int) $request->input('bron');
        $bronRegel = null;
        foreach ($this->regels($lijst, $import) as $regel) {
            if (($regel['bron'] ?? null) === $bron
                && (($regel['artikel_id'] === null
                    && ! ($regel['dubbel'] ?? false))
                    || $regel['eenheid_wijkt_af'])) {
                $bronRegel = $regel;

                break;
            }
        }
        if (! $bronRegel) {
            return back()->withErrors([
                'lijst' => 'Deze regel is al gekoppeld of niet beschikbaar.',
            ]);
        }

        $pad = Storage::path($lijst['pad']);
        $bestand = new \SplFileObject($pad, 'r');
        $bestand->seek($bron);
        $rij = json_decode((string) $bestand->current(), true) ?: [];
        $inst = $lijst['instelling'];
        $leverancier = (string) $request->input(
            'leverancier', $inst['leverancier']
        );
        if (trim($leverancier) === '' || mb_strlen($leverancier) > 50) {
            return back()->withErrors([
                'lijst' => 'Vul een geldige leverancierscode in.',
            ]);
        }
        $leverancier = trim($leverancier);
        $sleutel = trim((string) ($rij[$inst['sleutel']] ?? ''));
        if ($sleutel === '') {
            return back()->withErrors(['lijst' => 'De artikelcode ontbreekt.']);
        }

        $kolommen = $import->kolommen;
        $nieuw = array_fill_keys($kolommen, '');
        $code = 'LEV-'.$leverancier.'-'.$sleutel;
        $code = mb_substr($code, 0, 100);
        $basis = $code;
        $volg = 1;
        while ($import->artikelen()->where('code', $code)->exists()) {
            $code = mb_substr($basis, 0, 94).'-'.$volg++;
        }
        $omschrijving = $rij[$inst['product'] ?? ''] ?? '';
        $nieuw['Code'] = $code;
        $nieuw['Omschrijving'] = trim((string) ($omschrijving ?: $sleutel));
        $nieuw['Artikelcode leverancier'] = $sleutel;
        $nieuw['Leveranciercode'] = $leverancier;
        if (! empty($inst['eenheid'])) {
            $nieuw['Inkoopeenheid'] = $rij[$inst['eenheid']] ?? '';
        }
        if (! empty($inst['factor'])) {
            $nieuw['Inkoopeenheidsfactor'] = Bedrag::lees(
                $rij[$inst['factor']] ?? ''
            ) ?? '';
        }
        if (! empty($inst['verkoopeenheid'])) {
            $nieuw['Eenheid'] = $rij[$inst['verkoopeenheid']] ?? '';
        }
        if (! empty($inst['inkoop'])) {
            $nieuw['Inkoopprijs'] = Bedrag::lees($rij[$inst['inkoop']] ?? '');
        }
        if (! empty($inst['advies'])) {
            $nieuw['Verkoopprijs'] = Bedrag::lees($rij[$inst['advies']] ?? '');
        }
        $import->artikelen()->create([
            'code' => $code, 'origineel' => $nieuw, 'huidig' => $nieuw,
            'aangemaakt_via_prijslijst' => true,
        ]);
        $this->artikelen = null;

        return redirect()->route('prijslijst.index', [
            'lijst' => $lijst['id'], 'toon' => 'alle',
        ])->with('melding', "Artikel $code aangemaakt.");
    }


    // MAX – Epic 3: één prijslijst verwijderen, of zonder "lijst" allemaal.
    public function destroy(Request $request)
    {
        $lijsten = $this->lijsten();
        $ids = $request->filled('lijst')
            ? [(string) $request->input('lijst')]
            : array_keys($lijsten);
        foreach ($ids as $id) {
            if (isset($lijsten[$id])) {
                Storage::delete($lijsten[$id]['pad']);
                unset($lijsten[$id]);
            }
        }
        session(['prijslijsten' => $lijsten]);

        return redirect()->route('prijslijst.index');
    }


    // MAX – Epic 3: prijslijsten uit de sessie waarvan het bestand bestaat.
    private function lijsten(): array
    {
        return array_filter(
            (array) session('prijslijsten', []),
            fn ($l) => isset($l['pad']) && Storage::exists($l['pad'])
        );
    }


    // MAX – Epic 3: opgeslagen regels van een lijst, gekoppeld aan de
    // artikelen.
    private function regels(array $lijst, Import $import): \Generator
    {
        @set_time_limit(0);
        $this->artikelen ??= $import->artikelen()->get()
            ->mapWithKeys(fn (Artikel $a) => [$a->id => $a->huidig])
            ->all();

        $prijsregels = (function () use ($lijst) {
            $h = fopen(Storage::path($lijst['pad']), 'rb');
            $nummer = 0;
            while (($r = fgets($h)) !== false) {
                if (trim($r) !== '') {
                    yield ['_regelnummer' => $nummer++]
                        + json_decode($r, true);
                }
            }
            fclose($h);
        })();

        yield from (new PrijslijstKoppeling())->regels(
            $prijsregels, $this->artikelen, $lijst['instelling']
        );
    }


    // TIM – Epic 3 (US-3.3): tellingen voor een lijst.
    private function cijfers(array $lijst, Import $import): array
    {
        $c = [
            'regels' => 0, 'gekoppeld' => 0, 'verschillen' => 0,
            'niet_gevonden' => 0, 'al_gekoppeld' => 0,
            'eenheid_afwijkingen' => 0, 'ontbreekt_in_lijst' => 0,
        ];
        foreach ($this->regels($lijst, $import) as $regel) {
            if ($regel['ontbreekt_in_lijst'] ?? false) {
                $c['ontbreekt_in_lijst']++;

                continue;
            }
            $c['regels']++;
            if ($regel['artikel_id'] === null) {
                $c[$regel['dubbel'] ? 'al_gekoppeld' : 'niet_gevonden']++;
            } else {
                $c['gekoppeld']++;
                $c['eenheid_afwijkingen'] += $regel['eenheid_wijkt_af'];
                if ($regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af']) {
                    $c['verschillen']++;
                }
            }
        }

        return $c;
    }


    // TIM – Epic 3 (US-3.3): past de regel bij het gekozen filter?
    private function past(array $regel, string $toon): bool
    {
        $wijktAf = $regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af'];
        $gekoppeld = $regel['artikel_id'] !== null;

        return match ($toon) {
            'eenheid' => $regel['eenheid_wijkt_af'],
            'ontbreekt' => $regel['ontbreekt_in_lijst'] ?? false,
            'verschillen' => $wijktAf,
            'niet-gevonden' => ! $gekoppeld && ! $regel['dubbel'],
            'gelijk' => $gekoppeld && ! $wijktAf,
            default => true,
        };
    }


    // MAX – Epic 3: profiel kiezen. Eerst op de leveranciersnaam in de
    // bestandsnaam ("Havep prijslijst 2026.xlsx"), anders op kenmerkende
    // kolommen.
    private function herkenProfiel(
        string $bestandsnaam,
        array $kolommen,
    ): string {
        $naam = PrijslijstKoppeling::plat($bestandsnaam);
        foreach (config('wasconnect.profielen') as $sleutel => $p) {
            if (! in_array($sleutel, ['vrij', 'lijst2'], true)
                && str_contains($naam, PrijslijstKoppeling::plat($p['naam']))) {
                return $sleutel;
            }
        }
        $heeft = fn (string ...$namen) => ! array_diff($namen, $kolommen);

        return match (true) {
            $heeft('Nettoprijs', 'Kleur', 'Artikel') => 'tricorp',
            $heeft('OwnArticleNumber') => 'blaklader',
            $heeft('Modelnummer', 'Kleur omschrijving') => 'havep',
            $heeft('HAEN A (50%)'),
            $heeft('Product code', 'Colour code', 'RRP') => 'ballyclare',
            $heeft('Artnr', 'EANnummer') => 'mts',
            default => 'vrij',
        };
    }


    // TIM / MAX – Epic 3: instelling van een profiel voor deze kolommen.
    private function instellingVan(string $profiel, array $kolommen): array
    {
        $p = config("wasconnect.profielen.$profiel");
        $plat = [PrijslijstKoppeling::class, 'plat'];

        // Kolom met precies dezelfde naam, of een kolom die ermee begint
        // ("Nettoprijs \n2026" voor "Nettoprijs"). Bij een lijstje namen
        // (Haen of Engels) telt de eerste die gevonden wordt.
        $zoek = function (array|string|null $namen) use ($kolommen, $plat) {
            foreach ((array) $namen as $kolom) {
                if ($kolom === null || $kolom === '') {
                    continue;
                }
                if (in_array($kolom, $kolommen, true)) {
                    return $kolom;
                }
                foreach ($kolommen as $k) {
                    if (str_starts_with($plat($k), $plat($kolom))) {
                        return $k;
                    }
                }
            }

            return '';
        };

        // Leveranciercode uit .env bij dit profiel: alleen die artikelen.
        $namen = array_map($plat, config('wasconnect.leveranciers', []));
        $leverancier = array_search($plat($p['naam']), $namen, true);

        return [
            'methode' => $p['methode'] ?? 'gelijk',
            'leverancier' => (string) ($leverancier ?: ''),
            'sleutel' => $zoek($p['sleutel']) ?: ($kolommen[0] ?? ''),
            'veld' => $p['veld'],
            'maat' => $zoek($p['maat'] ?? ''),
            'kleur' => $zoek($p['kleur'] ?? ''),
            'kleurnr' => $zoek($p['kleurnr'] ?? ''),
            'product' => $zoek($p['product'] ?? ''),
            'eenheid' => $zoek($p['eenheid'] ?? ''),
            'factor' => $zoek($p['factor'] ?? ''),
            'verkoopeenheid' => $zoek($p['verkoopeenheid'] ?? ''),
            'voorvoegsel' => $p['voorvoegsel'],
            'eerste_tekens' => $p['eerste_tekens'],
            'inkoop' => $zoek($p['inkoop']),
            'advies' => $zoek($p['advies']),
        ];
    }
}
