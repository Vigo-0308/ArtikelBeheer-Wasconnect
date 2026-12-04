<?php

// MAX – Epic 3: vergelijkt een leverancierslijst (MTS) met de Exact-export.
// Koppelen gaat op nummer, nooit alleen op omschrijving. Elk artikel krijgt
// een Wijziging (GEEN, BIJGEWERKT, NIEUW of NAVRAGEN) met een Toelichting.
// Bij twijfel altijd NAVRAGEN. Instellingen: config/wasconnect.php
// (vergelijking).

namespace App\Services;

use Illuminate\Support\Str;

class LeverancierVergelijking
{
    public const EXTRA_KOLOMMEN = ['Wijziging', 'Toelichting'];


    // Woorden die niets over het product zeggen.
    private const LEEG = [
        'euro', 'stuks', 'doos', 'voor', 'type', 'rollen', 'tbv', 'incl',
        'met', 'per', 'pak', 'wit', 'zwart',
    ];


    // Kleurwoorden, Engels => Nederlands.
    private const KLEUREN = [
        'wit' => 'wit', 'white' => 'wit', 'zwart' => 'zwart',
        'black' => 'zwart', 'zilver' => 'zilver', 'silver' => 'zilver',
        'blauw' => 'blauw', 'blue' => 'blauw', 'grijs' => 'grijs',
        'grey' => 'grijs', 'groen' => 'groen', 'geel' => 'geel',
        'yellow' => 'geel', 'roze' => 'roze', 'rood' => 'rood',
    ];


    private array $config;


    private array $lijst = [];


    /**
     * @param  array{sleutel: string, inkoop: string}  $kol  kolommen lijst
     */
    public function __construct(private array $kol, ?array $config = null)
    {
        $this->config = $config
            ?? (array) config('wasconnect.vergelijking', []);
    }


    /**
     * MAX – Epic 3: de hele vergelijking.
     *
     * @param  iterable<array<string, mixed>>  $regels  regels van de lijst
     * @param  array<int, array<string, mixed>>  $artikelen  alle artikelen
     * @return array{regels: array, vragen: array, samenvatting: array}
     */
    public function vergelijk(
        iterable $regels,
        array $artikelen,
        string $leverancier,
    ): array {
        $this->indexeer($regels);
        $codes = [];
        $eigen = [];
        foreach ($artikelen as $id => $rij) {
            $codes[mb_strtolower(trim((string) ($rij['Code'] ?? '')))] = 1;
            $lev = trim((string) ($rij['Leveranciercode'] ?? ''));
            if ($lev === $leverancier) {
                $eigen[$id] = $rij;
            }
        }

        $uit = [];
        $vragen = [];
        $gebruikt = [];
        foreach ($eigen as $id => $rij) {
            $uit[$id] = $this->beoordeel($rij, $gebruikt, $vragen);
        }
        $alleenExact = array_filter(
            $uit, fn ($r) => $r['nummer'] === null && ! $r['huur']
        );
        $nieuw = [];
        foreach ($this->lijst as $nummer => $regel) {
            if (! isset($gebruikt[$nummer])) {
                $nieuw[] = $this->nieuw(
                    $nummer, $regel, $leverancier, $codes, $alleenExact,
                    $uit, $vragen
                );
            }
        }
        $nieuw = array_values(array_filter($nieuw));

        $ontbreekt = [];
        foreach ($alleenExact as $r) {
            $alc = trim((string) ($r['rij']['Artikelcode leverancier'] ?? ''));
            if ($alc !== '') {
                $ontbreekt[] = $alc;
            }
        }
        if ($ontbreekt !== []) {
            $vragen[] = count($ontbreekt).' nummers staan in Exact als uw '
                .'artikelcode, maar niet in uw lijst. Nog leverbaar, en tegen '
                .'welke prijs? '.implode(', ', $ontbreekt);
        }

        $alles = array_merge(array_values($uit), $nieuw);

        return [
            'regels' => $alles,
            'vragen' => array_values(array_unique($vragen)),
            'samenvatting' => $this->samenvatting(
                $alles, count($eigen), count($gebruikt), count($ontbreekt)
            ),
        ];
    }


    // MAX – Epic 3: lijst op nummer (tekst). Dubbel nummer (palletprijs):
    // de eerste regel telt.
    private function indexeer(iterable $regels): void
    {
        $this->lijst = [];
        foreach ($regels as $regel) {
            $nummer = trim((string) ($regel[$this->kol['sleutel']] ?? ''));
            if ($nummer !== '' && ! isset($this->lijst[$nummer])) {
                $this->lijst[$nummer] = $regel;
            }
        }
    }


    // MAX – Epic 3: één Exact-artikel beoordelen.
    private function beoordeel(
        array $rij,
        array &$gebruikt,
        array &$vragen,
    ): array {
        $code = trim((string) ($rij['Code'] ?? ''));
        $oms = (string) ($rij['Omschrijving'] ?? '');
        $alc = trim((string) ($rij['Artikelcode leverancier'] ?? ''));
        $huur = (bool) preg_match($this->config['huur'] ?? '/^$/', $oms);
        $uit = ['rij' => $rij, 'nummer' => null, 'huur' => $huur];

        [$nummer, $viaCode] = $this->zoekNummer($code, $alc);
        if ($nummer !== null && $viaCode
            && ! $this->zelfdeProduct($oms, $this->tekst($nummer))) {
            // Niet ook als nieuw artikel voorstellen.
            $gebruikt[$nummer] = true;

            return $uit + [
                'wijziging' => 'NAVRAGEN',
                'toelichting' => "nummer $nummer staat in de code, maar de "
                    .'omschrijving lijkt een ander product',
            ];
        }
        if ($nummer === null) {
            return $uit + [
                'wijziging' => $huur ? 'GEEN' : 'NAVRAGEN',
                'toelichting' => $huur
                    ? 'huur/bruikleen: niet in de lijst, blijft staan'
                    : ($alc !== ''
                        ? "Artikelcode leverancier $alc staat niet in de lijst"
                        : 'niet gevonden in de lijst'),
            ];
        }

        $gebruikt[$nummer] = true;
        $uit['nummer'] = $nummer;
        $wijzigingen = [];
        if ($alc !== $nummer) {
            $uit['rij']['Artikelcode leverancier'] = $nummer;
            $wijzigingen[] = "Artikelcode leverancier: '$alc' → '$nummer'";
        }
        $navragen = $this->afwijkingen($rij, $nummer);
        $prijs = $this->prijs($rij, $nummer, $navragen);
        if ($prijs !== null) {
            $uit['rij']['Inkoopprijs'] = $prijs[1];
            $wijzigingen[] = 'Inkoopprijs: '.Bedrag::toon($prijs[0]).' → '
                .Bedrag::toon($prijs[1]);
        }
        if ($navragen !== []) {
            $vragen[] = "$nummer (Exact $code): ".implode('; ', $navragen);
        }

        return $uit + [
            'wijziging' => $navragen !== [] ? 'NAVRAGEN'
                : ($wijzigingen !== [] ? 'BIJGEWERKT' : 'GEEN'),
            'toelichting' => implode('; ', array_merge(
                $navragen, $wijzigingen
            )),
        ];
    }


    /**
     * MAX – Epic 3: welk nummer van de lijst hoort bij dit artikel?
     * 1. Artikelcode leverancier is precies het nummer.
     * 2. Het nummer staat in de Code of artikelcode na een voorvoegsel:
     *    34-120214, AZ-456004, H437112 (dan moet de omschrijving kloppen).
     *
     * @return array{0: ?string, 1: bool}  [nummer, via de code]
     */
    private function zoekNummer(string $code, string $alc): array
    {
        if ($alc !== '' && isset($this->lijst[$alc])) {
            return [$alc, false];
        }
        foreach ([$code, $alc] as $waarde) {
            $waarde = (string) preg_replace(
                '/\s*\(.*\)\s*$/', '', trim($waarde)
            );
            // Eerst alleen het voorvoegsel eraf (34-P52112 → P52112), dan
            // letters zonder streepje (H437112 → 437112).
            $kaal = (string) preg_replace(
                '/^(?:\d{2}|[A-Za-z]+)-/', '', $waarde
            );
            $kaler = (string) preg_replace(
                '/^[A-Za-z]{1,2}(?=\d{5,}$)/', '', $waarde
            );
            foreach ([$kaal, $kaler] as $nummer) {
                if ($nummer !== '' && isset($this->lijst[$nummer])) {
                    return [$nummer, true];
                }
            }
        }

        return [null, false];
    }


    // MAX – Epic 3: hetzelfde product? Minstens één productwoord samen.
    private function zelfdeProduct(string $a, string $b): bool
    {
        return array_intersect(
            self::woorden($a), self::woorden($this->uitschrijven($b))
        ) !== [];
    }


    /**
     * MAX – Epic 3: inhoudelijke verschillen tussen Exact en de lijst.
     *
     * @return array<int, string>  redenen om na te vragen
     */
    private function afwijkingen(array $rij, string $nummer): array
    {
        $exact = mb_strtolower((string) ($rij['Omschrijving'] ?? ''));
        $lijst = mb_strtolower($this->uitschrijven($this->tekst($nummer)));
        $redenen = [];
        $kenmerken = [
            'lagen' => fn ($t) => self::lagen($t),
            'verpakking' => fn ($t) => self::verpakking($t),
            'materiaal' => fn ($t) => self::materiaal($t),
            'kleur' => fn ($t) => self::kleuren($t),
        ];
        foreach ($kenmerken as $naam => $lees) {
            $a = $lees($exact);
            $b = $lees($lijst);
            if ($a !== [] && $b !== [] && array_intersect($a, $b) === []) {
                $redenen[] = "$naam: Exact ".implode('/', $a)
                    .', lijst '.implode('/', $b);
            }
        }

        $eenheid = mb_strtolower(trim((string) ($rij['Inkoopeenheid'] ?? '')));
        $eenheden = (array) ($this->config['eenheden'] ?? []);
        if (isset($eenheden[$eenheid])) {
            $staat = fn ($e) => array_filter(
                (array) $eenheden[$e], fn ($w) => str_contains($lijst, $w)
            ) !== [];
            foreach (array_keys($eenheden) as $ander) {
                if ($ander !== $eenheid && $staat($ander)
                    && ! $staat($eenheid)) {
                    $redenen[] = "eenheid: Exact $eenheid, lijst $ander";
                }
            }
        }
        foreach ((array) ($this->config['uit_assortiment'] ?? []) as $w) {
            if (str_contains($lijst, $w)) {
                $redenen[] = 'de lijst noemt dit uit assortiment ('
                    .strtoupper($w).')';
                break;
            }
        }

        return $redenen;
    }


    /**
     * MAX – Epic 3: nieuwe inkoopprijs, of null als die niet verandert of
     * niet overgenomen mag worden (dan staat de reden in $navragen).
     *
     * @return array{0: float, 1: float}|null  [oud, nieuw]
     */
    private function prijs(
        array $rij,
        string $nummer,
        array &$navragen,
    ): ?array {
        $regel = $this->lijst[$nummer];
        $nieuw = Bedrag::lees($regel[$this->kol['inkoop']] ?? '');
        if ($nieuw === null) {
            return null;
        }
        $nieuw = round($nieuw, 2);
        $oud = round(Bedrag::lees($rij['Inkoopprijs'] ?? 0) ?? 0.0, 2);
        $tekst = mb_strtolower($this->tekst($nummer));
        $grens = (float) ($this->config['prijsgrens'] ?? 30) / 100;
        $toon = Bedrag::toon($oud).' → '.Bedrag::toon($nieuw);

        if (Bedrag::gelijk($oud, $nieuw)) {
            return null;
        }
        if (preg_match('/\d\s*kg\b/', $tekst)
            && ($oud == 0.0 || $nieuw / $oud < 0.5)) {
            $navragen[] = "prijs lijkt per kg ($toon), niet overgenomen";
        } elseif ($navragen !== []) {
            $navragen[] = "prijs niet overgenomen ($toon)";
        } elseif ($oud > 0 && abs($nieuw / $oud - 1) > $grens) {
            $navragen[] = 'prijs wijkt meer dan '.round($grens * 100)
                ."% af ($toon), niet overgenomen";
        } else {
            return [$oud, $nieuw];
        }

        return null;
    }


    // MAX – Epic 3: regel die alleen in de lijst staat: NIEUW voorstellen,
    // of NAVRAGEN als hij uit assortiment is of op een Exact-artikel lijkt.
    private function nieuw(
        string $nummer,
        array $regel,
        string $leverancier,
        array $codes,
        array $alleenExact,
        array &$uit,
        array &$vragen,
    ): ?array {
        $tekst = $this->tekst($nummer);
        if (preg_replace('/[\s.|\/-]+/', '', $tekst) === '') {
            $vragen[] = "$nummer: regel zonder omschrijving, overgeslagen";

            return null;
        }
        $prijs = Bedrag::lees($regel[$this->kol['inkoop']] ?? '');
        $rij = [
            'Code' => '', 'Omschrijving' => $this->nieuweOmschrijving($nummer),
            'Artikelcode leverancier' => $nummer,
            'Inkoopprijs' => $prijs, 'Leveranciercode' => $leverancier,
            'Inkoopeenheid' => $this->eenheidVan($tekst),
        ];
        $uitAssortiment = array_filter(
            (array) ($this->config['uit_assortiment'] ?? []),
            fn ($w) => str_contains(mb_strtolower($tekst), $w)
        );
        if ($uitAssortiment !== []) {
            $vragen[] = "$nummer ($tekst): uit assortiment? Niet aangemaakt.";

            return $this->uitkomst($rij, 'NAVRAGEN',
                'alleen in de lijst, uit assortiment: niet aangemaakt');
        }

        // Dezelfde productwoorden én dezelfde prijs of bijna hetzelfde
        // nummer: staat waarschijnlijk al in Exact (HA60165 = 120065,
        // CLR1 = CLR1L, Tork-420601 = P420601). Niet aanmaken, navragen.
        foreach ($alleenExact as $id => $r) {
            $oms = (string) ($r['rij']['Omschrijving'] ?? '');
            $woorden = array_intersect(
                self::woorden($oms),
                self::woorden($this->uitschrijven($tekst))
            );
            $exact = (string) ($r['rij']['Code'] ?? '');
            $zelfdePrijs = $prijs !== null
                && Bedrag::gelijk($prijs, $r['rij']['Inkoopprijs'] ?? null);
            if (count($woorden) >= 2 && ($zelfdePrijs
                || self::bijnaGelijk($exact, $nummer))) {
                $uit[$id]['toelichting'] .= "; lijkt op $nummer in de lijst";
                $vragen[] = "Is $exact ($oms) hetzelfde als uw $nummer?";

                return $this->uitkomst($rij, 'NAVRAGEN',
                    "lijkt op Exact $exact, niet aangemaakt");
            }
        }

        $vrij = ! isset($codes[mb_strtolower($nummer)]);
        $rij['Code'] = $vrij ? $nummer : '';

        return $this->uitkomst($rij, 'NIEUW', ($vrij
            ? "voorgestelde code $nummer (nummer van de leverancier)"
            : "code $nummer bestaat al in Exact, kies een andere")
            .($prijs === null ? '; geen prijs in de lijst' : ''));
    }


    // MAX – Epic 3: één uitkomstregel.
    private function uitkomst(array $rij, string $w, string $t): array
    {
        return [
            'rij' => $rij, 'nummer' => $rij['Artikelcode leverancier'],
            'huur' => false, 'wijziging' => $w, 'toelichting' => $t,
        ];
    }


    // MAX – Epic 3: omschrijving uitgeschreven: "Handdoekpapier Z-fold
    // Cellulose 2-laags | 24x21 cm - 20 x 160 st p/ds".
    private function nieuweOmschrijving(string $nummer): string
    {
        $kolommen = $this->omschrijvingKolommen($nummer);
        $delen = array_map(
            fn ($k) => trim((string) preg_replace(
                '/\s*\(\d+\)\s*(-.*)?$/', '',
                (string) $this->lijst[$nummer][$k]
            ), ' /-'),
            $kolommen
        );
        $delen = array_values(array_filter($delen, fn ($d) => $d !== ''));
        if ($delen === []) {
            return '';
        }
        $delen[0] = $this->uitschrijven($delen[0]);

        return implode(' | ', $delen);
    }


    // MAX – Epic 3: afkortingen van de leverancier uitschrijven.
    private function uitschrijven(string $tekst): string
    {
        foreach ((array) ($this->config['afkortingen'] ?? []) as $p => $v) {
            $tekst = (string) preg_replace($p, $v, $tekst);
        }

        return $tekst;
    }


    // MAX – Epic 3: alle omschrijvingskolommen van een regel samen.
    private function tekst(string $nummer): string
    {
        return implode(' / ', array_map(
            fn ($k) => trim((string) $this->lijst[$nummer][$k]),
            $this->omschrijvingKolommen($nummer)
        ));
    }


    // MAX – Epic 3: omschrijvingskolommen die deze regel heeft.
    private function omschrijvingKolommen(string $nummer): array
    {
        return array_values(array_filter(
            (array) ($this->config['omschrijving'] ?? []),
            fn ($k) => array_key_exists($k, $this->lijst[$nummer])
        ));
    }


    // MAX – Epic 3: Exact-eenheid uit "6 rol p/pak" (anders leeg).
    private function eenheidVan(string $tekst): string
    {
        $tekst = mb_strtolower($tekst);
        foreach ((array) ($this->config['eenheden'] ?? []) as $e => $w) {
            foreach ((array) $w as $woord) {
                if (str_contains($tekst, $woord)) {
                    return $e === 'pk' ? 'Pk' : $e;
                }
            }
        }

        return '';
    }


    // MAX – Epic 3: bijna hetzelfde nummer: de een begint met de ander
    // (CLR1 / CLR1L) of dezelfde cijfers (Tork-420601 / P420601).
    private static function bijnaGelijk(string $a, string $b): bool
    {
        $plat = fn ($c) => (string) preg_replace(
            '/[^a-z0-9]/', '', mb_strtolower(
                (string) preg_replace('/^(?:\d{2}|[A-Za-z]+)-/', '', $c)
            )
        );
        [$a, $b] = [$plat($a), $plat($b)];
        $cijfers = fn ($c) => preg_match('/^[a-z]{0,2}(\d{5,})$/', $c, $m)
            ? $m[1] : null;

        return (strlen($a) >= 4 && strlen($b) >= 4
                && (str_starts_with($a, $b) || str_starts_with($b, $a)))
            || ($cijfers($a) !== null && $cijfers($a) === $cijfers($b));
    }


    // MAX – Epic 3: productwoorden (4+ letters), klein en zonder accenten.
    // "Soft-tex" = "softtex".
    private static function woorden(string $tekst): array
    {
        preg_match_all('/[a-z]{4,}/', str_replace(
            '-', '', mb_strtolower(Str::ascii($tekst))
        ), $m);

        return array_values(array_diff(array_unique($m[0]), self::LEEG));
    }


    // MAX – Epic 3: aantal lagen: "2L", "2-laags", "2 lgs".
    private static function lagen(string $tekst): array
    {
        preg_match_all(
            '/(?<!x\s)(?<![x\d])(\d)\s*-?\s*(?:l|lgs|laags|lagen)\b/',
            $tekst, $m
        );

        return array_values(array_unique($m[1]));
    }


    // MAX – Epic 3: verpakking als "aantal x aantal": "20 x 160 st",
    // "10 rol a 20 st". Maten (40 x 40 cm, 6 x 1000 ml) tellen niet.
    private static function verpakking(string $tekst): array
    {
        preg_match_all(
            '/(?<![\d,.])(\d+)\s*(?:rol\s*)?(?:x|a|à)\s*(\d+)(?![\d,.x])'
                .'(?!\s*(?:cm|mm|m\b|mtr|meter|ml|ltr|l\b|liter|kg))/u',
            $tekst, $m, PREG_SET_ORDER
        );

        return array_values(array_unique(array_map(
            fn ($x) => $x[1].'x'.$x[2], $m
        )));
    }


    // MAX – Epic 3: papiersoort: cellulose, recycled wit, recycled naturel.
    private static function materiaal(string $tekst): array
    {
        $soorten = [
            'cel' => '/\bcel\b|cellulose/', 'rw' => '/\brw\b|recycled wit/',
            'rn' => '/\brn\b|recycled naturel/',
        ];

        return array_keys(array_filter(
            $soorten, fn ($p) => preg_match($p, $tekst) === 1
        ));
    }


    // MAX – Epic 3: kleurwoorden in het Nederlands. "Recycled wit" is een
    // papiersoort, geen kleur.
    private static function kleuren(string $tekst): array
    {
        $tekst = str_replace('recycled wit', '', $tekst);
        preg_match_all('/[a-z]+/', $tekst, $m);

        return array_values(array_unique(array_filter(array_map(
            fn ($w) => self::KLEUREN[$w] ?? null, $m[0]
        ))));
    }


    // MAX – Epic 3: aantallen per Wijziging.
    private function samenvatting(
        array $regels,
        int $exact,
        int $gebruikt,
        int $ontbreekt,
    ): array {
        $per = array_fill_keys(
            ['GEEN', 'BIJGEWERKT', 'NIEUW', 'NAVRAGEN'], 0
        );
        foreach ($regels as $r) {
            $per[$r['wijziging']]++;
        }

        return [
            'Artikelen in Exact (deze leverancier)' => $exact,
            'Regels in de lijst (uniek nummer)' => count($this->lijst),
            'Nummers uit de lijst gekoppeld' => $gebruikt,
            'Artikelcode leverancier niet in de lijst' => $ontbreekt,
        ] + $per;
    }


    /**
     * MAX – Epic 3: tabbladen voor Excel: Exact (zelfde kolommen + Wijziging
     * en Toelichting), Open vragen en Samenvatting.
     *
     * @return array<string, array<int, array<int, mixed>>>
     */
    public function tabbladen(array $uitkomst, array $kolommen): array
    {
        $tekst = ['Code', 'Artikelcode leverancier', 'Leveranciercode'];
        $exact = [array_merge($kolommen, self::EXTRA_KOLOMMEN)];
        foreach ($uitkomst['regels'] as $r) {
            $regel = [];
            foreach ($kolommen as $k) {
                $waarde = $r['rij'][$k] ?? null;
                $regel[] = in_array($k, $tekst, true) && $waarde !== null
                    ? (string) $waarde : $waarde;
            }
            $exact[] = array_merge($regel, [
                $r['wijziging'], $r['toelichting'],
            ]);
        }
        $samenvatting = [['Onderdeel', 'Aantal']];
        foreach ($uitkomst['samenvatting'] as $naam => $aantal) {
            $samenvatting[] = [$naam, $aantal];
        }
        $samenvatting[] = ['Let op', 'Haal Wijziging en Toelichting weg voor '
            .'de import in Exact; test eerst met een paar regels.'];

        return [
            'Exact' => $exact,
            'Open vragen' => array_merge(
                [['Vraag']], array_map(fn ($v) => [$v], $uitkomst['vragen'])
            ),
            'Samenvatting' => $samenvatting,
        ];
    }
}
