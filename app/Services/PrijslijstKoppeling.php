<?php

// TIM – Epic 3 (US-3.2 t/m 3.4): koppelt regels uit een prijslijst aan onze
// artikelen en laat zien waar de inkoop- of adviesprijs afwijkt.
// MAX – Epic 3: koppelmethodes per leverancier, en regel voor regel.
//
// Koppelmethodes (instelling "methode"):
//  - gelijk: kolom uit de lijst = Exact-veld (hoofdletters/spaties tellen
//            niet mee).
//  - begin:  cijfers van het Exact-veld (tot de eerste . of /) zijn het
//            begin van de cijfers in de lijst. Blåkläder:
//            BKL-175018329900b ↔ 175018329900D96; Ballyclare: 12708/230.
//            Met een kleurkolom (Ballyclare/Haen: één artikelnr in veel
//            kleuren) kiest elk artikel de best passende regel: model uit
//            het Exact-veld of de Code, plus kleur(nummer) en productnaam.
//  - model:  modelnummer + maat uit de Exact-code, kleur uit de lijst staat
//            in de omschrijving. Tricorp: 33-101001n.3XL ↔ 101001/Navy/3XL.
//  - kopje:  geen artikelcode per regel; de modelcode staat in een
//            tussenkopje ("… - OVK2KL"). Bestex: 1116-OVK2KLz.46 ↔ kopje
//            OVK2KL, regel "Overall zwart/grijs".
// Elk artikel wordt hooguit één keer gekoppeld (aan de eerste passende
// regel).

namespace App\Services;

use Illuminate\Support\Str;

class PrijslijstKoppeling
{
    /**
     * TIM – Epic 3: alle uitkomsten in één array.
     *
     * @param  array<int, array<string, mixed>>  $prijsregels
     * @param  array<int|string, array<string, mixed>>  $artikelen
     *     [artikel-id => huidige rij]
     * @return array<int, array<string, mixed>>
     */
    public function vergelijk(
        array $prijsregels,
        array $artikelen,
        array $instelling,
    ): array {
        $regels = $this->regels($prijsregels, $artikelen, $instelling);

        return iterator_to_array($regels, false);
    }


    /**
     * MAX – Epic 3: zoals vergelijk(), maar regel voor regel, zodat een
     * lijst met honderdduizenden regels niet in één keer in het geheugen
     * hoeft.
     *
     * @param  iterable<array<string, mixed>>  $prijsregels
     * @return \Generator<int, array<string, mixed>>
     */
    public function regels(
        iterable $prijsregels,
        array $artikelen,
        array $instelling,
    ): \Generator {
        $methode = $instelling['methode'] ?? 'gelijk';
        $leverancier = (string) ($instelling['leverancier'] ?? '');
        if ($leverancier !== '') {
            $artikelen = array_filter(
                $artikelen,
                fn ($rij) => trim((string) ($rij['Leveranciercode'] ?? ''))
                    === $leverancier
            );
        }
        if ($methode === 'kopje') {
            yield from $this->regelsMetKopjes(
                $prijsregels, $artikelen, $instelling
            );

            return;
        }
        if ($methode === 'begin' && ($instelling['kleur'] ?? '') !== '') {
            yield from $this->regelsPerArtikel(
                $prijsregels, $artikelen, $instelling
            );

            return;
        }
        $index = $this->index($artikelen, $instelling, $methode);
        $gekoppeld = [];

        foreach ($prijsregels as $regel) {
            $sleutel = trim((string) ($regel[$instelling['sleutel']] ?? ''));
            if ($methode === 'gelijk') {
                if ($instelling['eerste_tekens'] > 0) {
                    $sleutel = mb_substr(
                        $sleutel, 0, (int) $instelling['eerste_tekens']
                    );
                }
                if ($sleutel !== '') {
                    $sleutel = $instelling['voorvoegsel'].$sleutel;
                }
            }
            $ids = $this->zoek($regel, $sleutel, $index, $instelling, $methode);
            $inkoop = self::prijs($regel, $instelling['inkoop']);
            $advies = self::prijs($regel, $instelling['advies']);

            $nieuw = array_filter($ids, fn ($id) => ! isset($gekoppeld[$id]));
            if ($nieuw === []) {
                // Geen artikel, of alleen artikelen die al aan een eerdere
                // regel (bijv. andere maat) hangen.
                yield $this->uitkomst(
                    $sleutel, null, null, $inkoop, $advies, $ids !== [],
                    $regel[$instelling['eenheid'] ?? ''] ?? null,
                    $regel[$instelling['factor'] ?? ''] ?? null,
                    $regel[$instelling['verkoopeenheid'] ?? ''] ?? null
                ) + ['bron' => $regel['_regelnummer'] ?? null];

                continue;
            }
            foreach ($nieuw as $id) {
                $gekoppeld[$id] = true;
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false,
                    $regel[$instelling['eenheid'] ?? ''] ?? null,
                    $regel[$instelling['factor'] ?? ''] ?? null,
                    $regel[$instelling['verkoopeenheid'] ?? ''] ?? null
                ) + ['bron' => $regel['_regelnummer'] ?? null];
            }
        }

        if ($leverancier !== '') {
            yield from $this->ontbrekendeArtikelen(
                $artikelen, array_keys($gekoppeld)
            );
        }

    }


    // MAX – Epic 3: methode "kopje". Werkt per artikel (welke regel past
    // het best), dus de lijst gaat in zijn geheel in het geheugen; zulke
    // lijsten (Bestex) zijn klein. Kopjes komen niet in de uitkomst.
    private function regelsMetKopjes(
        iterable $prijsregels,
        array $artikelen,
        array $instelling,
    ): \Generator {
        $kolom = $instelling['sleutel'];
        $modelcode = fn (string $tekst) => preg_match(
            '/-\s*([A-Za-z]*\d[A-Za-z0-9]{2,})\s*$/', $tekst, $m
        ) ? strtolower($m[1]) : '';

        // 1. Regels doorlopen; het eerste model staat in de kolomnaam zelf.
        $model = $modelcode($kolom);
        $regels = [];
        foreach ($prijsregels as $regel) {
            $tekst = trim((string) ($regel[$kolom] ?? ''));
            if ($this->isKopje($regel, $kolom)) {
                $model = $modelcode($tekst);

                continue;
            }
            $woorden = preg_split('/\s+/', $tekst);
            $regels[] = [
                'regel' => $regel,
                'tekst' => $tekst,
                'model' => $model,
                'product' => self::plat($woorden[0] ?? ''),
                'kleur' => count($woorden) > 1 ? self::plat(end($woorden)) : '',
            ];
        }

        // 2. Per artikel de best passende regel zoeken.
        $beste = [];   // regelnummer => [artikel-ids]
        foreach ($artikelen as $id => $rij) {
            $winnaar = $this->besteRegel($rij, $regels, $instelling['veld']);
            if ($winnaar !== null) {
                $beste[$winnaar][] = $id;
            }
        }

        // 3. Uitkomst in de volgorde van de lijst.
        foreach ($regels as $nr => $r) {
            $inkoop = self::prijs($r['regel'], $instelling['inkoop']);
            $advies = self::prijs($r['regel'], $instelling['advies']);
            $sleutel = $r['model'] !== ''
                ? strtoupper($r['model']).' · '.$r['tekst']
                : $r['tekst'];
            if (! isset($beste[$nr])) {
                yield $this->uitkomst(
                    $sleutel, null, null, $inkoop, $advies, false,
                    $r['regel'][$instelling['eenheid'] ?? ''] ?? null,
                    $r['regel'][$instelling['factor'] ?? ''] ?? null,
                    $r['regel'][$instelling['verkoopeenheid'] ?? ''] ?? null
                ) + ['bron' => $r['regel']['_regelnummer'] ?? null];

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false,
                    $r['regel'][$instelling['eenheid'] ?? ''] ?? null,
                    $r['regel'][$instelling['factor'] ?? ''] ?? null,
                    $r['regel'][$instelling['verkoopeenheid'] ?? ''] ?? null
                ) + ['bron' => $r['regel']['_regelnummer'] ?? null];
            }
        }
        if (($instelling['leverancier'] ?? '') !== '') {
            yield from $this->ontbrekendeArtikelen(
                $artikelen, array_merge(...array_values($beste ?: [[]]))
            );
        }
    }


    // MAX – Epic 3: een kopje herhaalt de kolomnamen ("Maten", "Prijs").
    private function isKopje(array $regel, string $kolom): bool
    {
        foreach ($regel as $naam => $waarde) {
            if ($naam !== $kolom && is_string($waarde)
                && trim($waarde) === $naam) {
                return true;
            }
        }

        return false;
    }


    // MAX – Epic 3: nummer van de regel die het best bij dit artikel past.
    private function besteRegel(array $rij, array $regels, string $veld): ?int
    {
        $deel = strtolower((string) preg_replace(
            ['/^(?:\d+>)*[^-]*-/', '/\..*$/'], '', (string) ($rij[$veld] ?? '')
        ));
        if (strlen($deel) < 4) {
            return null;
        }
        $omschrijving = self::plat((string) ($rij['Omschrijving'] ?? ''));
        $winnaar = null;
        $score = 0;
        foreach ($regels as $nr => $r) {
            if ($r['model'] === '' || $r['kleur'] === ''
                || ! str_contains($omschrijving, $r['product'])) {
                continue;
            }
            $kleurPast = array_filter(
                self::kleurvarianten($r['kleur']),
                fn ($variant) => str_contains($omschrijving, $variant)
            );
            if (! $kleurPast) {
                continue;
            }
            // Code begint met het model (OVK2KLz ↔ OVK2KL) telt zwaarder dan
            // alleen dezelfde cijfers aan het eind (6535 ↔ OVPK6535).
            $past = match (true) {
                str_starts_with($deel, $r['model']) => 2,
                ctype_digit($deel) && str_ends_with($r['model'], $deel) => 1,
                default => 0,
            };
            $nieuw = $past * 1000 + strlen($r['kleur']);
            if ($past > 0 && $nieuw > $score) {
                [$winnaar, $score] = [$nr, $nieuw];
            }
        }

        return $winnaar;
    }


    // MAX – Epic 3: methode "begin" met een kleurkolom. Werkt per artikel
    // (welke regel past het best), dus de lijst gaat in zijn geheel in het
    // geheugen; zulke lijsten (Ballyclare/Haen) zijn klein. Regels zonder
    // cijfers in de koppelkolom zijn kopjes ("THE FOOD COLLECTION") of een
    // herhaalde kopregel; die tellen niet mee.
    private function regelsPerArtikel(
        iterable $prijsregels,
        array $artikelen,
        array $instelling,
    ): \Generator {
        $regels = [];
        foreach ($prijsregels as $regel) {
            $sleutel = (string) ($regel[$instelling['sleutel']] ?? '');
            if (self::cijfers($sleutel) !== '') {
                $regels[] = $regel;
            }
        }

        // 1. Per artikel de best passende regel zoeken.
        $beste = [];   // regelnummer => [artikel-ids]
        foreach ($artikelen as $id => $rij) {
            $winnaar = $this->besteKleurRegel($rij, $regels, $instelling);
            if ($winnaar !== null) {
                $beste[$winnaar][] = $id;
            }
        }

        // 2. Uitkomst in de volgorde van de lijst, met de kleur erbij.
        foreach ($regels as $nr => $regel) {
            $inkoop = self::prijs($regel, $instelling['inkoop']);
            $advies = self::prijs($regel, $instelling['advies']);
            $sleutel = trim((string) ($regel[$instelling['sleutel']] ?? ''));
            $kleur = trim((string) ($regel[$instelling['kleur']] ?? ''));
            if ($kleur !== '') {
                $sleutel .= ' · '.$kleur;
            }
            if (! isset($beste[$nr])) {
                yield $this->uitkomst(
                    $sleutel, null, null, $inkoop, $advies, false,
                    $regel[$instelling['eenheid'] ?? ''] ?? null,
                    $regel[$instelling['factor'] ?? ''] ?? null,
                    $regel[$instelling['verkoopeenheid'] ?? ''] ?? null
                ) + ['bron' => $regel['_regelnummer'] ?? null];

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false,
                    $regel[$instelling['eenheid'] ?? ''] ?? null,
                    $regel[$instelling['factor'] ?? ''] ?? null,
                    $regel[$instelling['verkoopeenheid'] ?? ''] ?? null
                ) + ['bron' => $regel['_regelnummer'] ?? null];
            }
        }
        if (($instelling['leverancier'] ?? '') !== '') {
            yield from $this->ontbrekendeArtikelen(
                $artikelen, array_merge(...array_values($beste ?: [[]]))
            );
        }
    }


    // MAX – Epic 3: nummer van de regel die het best bij dit artikel past.
    // Punten: model uit het Exact-veld (4) en/of uit de Code (5; die is
    // betrouwbaarder), kleurcode als los stukje in Code of Exact-veld (2),
    // kleur in Code of omschrijving (2, alleen de eerste kleur: 1, ook in
    // de Code zelf: +1), een woord uit de productnaam (1). Zonder passend
    // model nooit een koppeling. Bij gelijke punten wint de eerste regel.
    private function besteKleurRegel(
        array $rij,
        array $regels,
        array $instelling,
    ): ?int {
        $veld = trim((string) ($rij[$instelling['veld']] ?? ''));
        $code = (string) ($rij['Code'] ?? '');
        // [model, punten]
        $modellen = [
            [self::cijfers(preg_split('/[.\/]/', $veld)[0]), 4],
            [preg_match('/\d{5,}/', $code, $m) ? $m[0] : '', 5],
        ];
        $omschrijving = (string) ($rij['Omschrijving'] ?? '');
        $stukjes = self::stukjes($code.' '.$omschrijving);
        $codes = array_map(
            fn ($s) => ltrim($s, '0'), self::stukjes($code.' '.$veld)
        );
        $kolom = fn (array $regel, string $naam) => trim((string) (
            $regel[$instelling[$naam] ?? ''] ?? ''
        ));

        $winnaar = null;
        $score = 0;
        foreach ($regels as $nr => $regel) {
            $lijst = self::cijfers($kolom($regel, 'sleutel'));
            $punten = 0;
            foreach ($modellen as [$model, $waarde]) {
                if (strlen($model) >= 5 && str_starts_with($lijst, $model)) {
                    $punten += $waarde;
                }
            }
            if ($punten === 0) {
                continue;
            }

            // Kleurcode als los stukje: HAE-74155-6106, 96010/854/G001.
            $kleurnr = ltrim(self::plat($kolom($regel, 'kleurnr')), '0');
            if (strlen($kleurnr) >= 3 && in_array($kleurnr, $codes, true)) {
                $punten += 2;
            }

            // Kleur: voluit ("witmetnavy" gaat voor "wit"), of als
            // Exact-afkortingen achter elkaar ("Navy / Royal Blue" = DBL KBL).
            // Staat de kleur ook in de Code zelf, dan telt hij 1 extra: bij
            // HAE-74033-NAVY "Kara PK KBL" wint de code.
            $kleur = $kolom($regel, 'kleur');
            $kleurLengte = self::kleurPast($kleur, $code.' '.$omschrijving);
            if (self::kleurPast($kleur, $code) > 0) {
                $punten += 1;
            }
            if ($kleurLengte > 0) {
                $punten += 2;
            } elseif (str_contains($kleur, '/')
                && self::afkortingen(strtok($kleur, '/'), $stukjes)) {
                // Alleen de eerste kleur past: "Zwart/Groen" ≈ Black / Grey.
                $punten += 1;
            }

            // Een woord uit de productnaam: "Milo herenjas", "Jacket Troy".
            $woorden = self::stukjes($kolom($regel, 'product'));
            $woorden = array_filter($woorden, fn ($w) => strlen($w) >= 3);
            if (array_intersect($woorden, $stukjes)) {
                $punten += 1;
            }

            $nieuw = $punten * 100 + $kleurLengte;
            if ($nieuw > $score) {
                [$winnaar, $score] = [$nr, $nieuw];
            }
        }

        return $winnaar;
    }


    // TIM – Epic 3 (US-3.3): één regel van de uitkomst.
    private function uitkomst(
        string $sleutel,
        int|string|null $id,
        ?array $rij,
        ?float $inkoop,
        ?float $advies,
        bool $dubbel,
        mixed $eenheidLijst = null,
        mixed $factorLijst = null,
        mixed $verkoopEenheidLijst = null,
    ): array {
        $wijktAf = fn (?float $prijs, string $veld) => $rij !== null
            && $prijs !== null
            && ! Bedrag::gelijk($prijs, $rij[$veld] ?? 0);

        return [
            'sleutel' => $sleutel,
            'artikel_id' => $id,
            'dubbel' => $dubbel,
            'code' => $rij['Code'] ?? '',
            'omschrijving' => $rij['Omschrijving'] ?? '',
            'inkoop_nu' => $rij['Inkoopprijs'] ?? null,
            'verkoop_nu' => $rij['Verkoopprijs'] ?? null,
            'inkoop_lijst' => $inkoop,
            'advies_lijst' => $advies,
            'inkoop_wijkt_af' => $wijktAf($inkoop, 'Inkoopprijs'),
            'advies_wijkt_af' => $wijktAf($advies, 'Verkoopprijs'),
            'eenheid_lijst' => self::eenhedenTekst(
                $eenheidLijst, $factorLijst, $verkoopEenheidLijst
            ),
            'eenheid_nu' => self::eenhedenTekst(
                $rij['Inkoopeenheid'] ?? '',
                $rij['Inkoopeenheidsfactor'] ?? '',
                $rij['Eenheid'] ?? ''
            ),
            'eenheid_wijkt_af' => $rij !== null
                && self::eenhedenWijktAf(
                    $rij, $eenheidLijst, $factorLijst, $verkoopEenheidLijst
                ),
        ];
    }


    // TIM – Epic 3: artikelen van een leverancier die niet in de lijst staan.
    private function ontbrekendeArtikelen(
        array $artikelen,
        array $gekoppeld,
    ): \Generator {
        $gekoppeld = array_fill_keys($gekoppeld, true);
        foreach ($artikelen as $id => $rij) {
            if (! isset($gekoppeld[$id])) {
                yield $this->uitkomst(
                    'Niet in leveranciersbestand', $id, $rij,
                    null, null, false
                ) + ['ontbreekt_in_lijst' => true];
            }
        }
    }


    // TIM – Epic 3: vergelijk de drie velden voor de eenheden.
    private static function eenhedenWijktAf(
        array $rij,
        mixed $inkoop,
        mixed $factor,
        mixed $verkoop,
    ): bool {
        $verschilt = fn ($a, $b) => trim((string) $a) !== ''
            && mb_strtolower(trim((string) $a))
                !== mb_strtolower(trim((string) $b));
        if ($verschilt($inkoop, $rij['Inkoopeenheid'] ?? '')) {
            return true;
        }
        if ($verschilt($verkoop, $rij['Eenheid'] ?? '')) {
            return true;
        }
        if (trim((string) $factor) !== '') {
            $lijstFactor = Bedrag::lees($factor);
            $exactFactor = Bedrag::lees(
                $rij['Inkoopeenheidsfactor'] ?? ''
            ) ?? 1.0;

            return $lijstFactor === null
                || ! Bedrag::gelijk($lijstFactor, $exactFactor);
        }

        return false;
    }


    // TIM – Epic 3: toon inkoopeenheid, factor en verkoopeenheid.
    private static function eenhedenTekst(
        mixed $inkoop,
        mixed $factor,
        mixed $verkoop,
    ): string {
        $tekst = trim((string) $inkoop);
        if (trim((string) $factor) !== '') {
            $tekst .= ' (factor '.trim((string) $factor).')';
        }
        if (trim((string) $verkoop) !== '') {
            $tekst .= ' → '.trim((string) $verkoop);
        }

        return $tekst;
    }


    // TIM / MAX – Epic 3: zoektabel van de artikelen, per methode.
    private function index(
        array $artikelen,
        array $instelling,
        string $methode,
    ): array {
        $index = ['sleutels' => [], 'lengtes' => []];
        foreach ($artikelen as $id => $rij) {
            $waarde = trim((string) ($rij[$instelling['veld']] ?? ''));
            if ($waarde === '') {
                continue;
            }
            if ($methode === 'begin') {
                $cijfers = self::cijfers(preg_split('/[.\/]/', $waarde)[0]);
                if (strlen($cijfers) >= 5) {
                    $index['sleutels'][$cijfers][] = $id;
                    $index['lengtes'][strlen($cijfers)] = true;
                }
            } elseif ($methode === 'model') {
                // <model van 4+ cijfers><kleurletters>.<maat>: 33-101001n.3XL
                $patroon = '/(\d{4,})[a-z]*\.([^.\s]+)$/i';
                if (preg_match($patroon, $waarde, $m)) {
                    $sleutel = $m[1].'|'.self::maat($m[2]);
                    $omschrijving = (string) ($rij['Omschrijving'] ?? '');
                    $index['sleutels'][$sleutel][] = [
                        $id, self::plat($omschrijving),
                    ];
                }
            } else {
                $index['sleutels'][mb_strtolower($waarde)][] = $id;
            }
        }
        krsort($index['lengtes']);

        return $index;
    }


    /**
     * TIM / MAX – Epic 3: artikel-ids die bij deze regel horen.
     *
     * @return array<int, int|string>
     */
    private function zoek(
        array $regel,
        string $sleutel,
        array $index,
        array $instelling,
        string $methode,
    ): array {
        if ($sleutel === '') {
            return [];
        }
        if ($methode === 'begin') {
            $cijfers = self::cijfers($sleutel);
            foreach (array_keys($index['lengtes']) as $lengte) {
                $begin = substr($cijfers, 0, $lengte);
                if (isset($index['sleutels'][$begin])) {
                    return $index['sleutels'][$begin];
                }
            }

            return [];
        }
        if ($methode !== 'model') {
            return $index['sleutels'][mb_strtolower($sleutel)] ?? [];
        }

        if (! preg_match('/^\D*(\d{4,})/', $sleutel, $m)) {
            return [];
        }
        $kolom = fn ($naam) => (string) (
            $regel[$instelling[$naam] ?? ''] ?? ''
        );
        $maat = self::maat($kolom('maat'));
        $kleuren = self::kleurvarianten($kolom('kleur'));
        if ($maat === '' || $kleuren === []) {
            return [];
        }
        $ids = [];
        foreach ($index['sleutels'][$m[1].'|'.$maat] ?? [] as [$id, $tekst]) {
            foreach ($kleuren as $kleur) {
                if (str_contains($tekst, $kleur)) {
                    $ids[] = $id;
                    break;
                }
            }
        }

        return $ids;
    }


    // TIM – Epic 3: prijs uit een kolom van de lijst; null zonder kolom.
    private static function prijs(array $regel, string $kolom): ?float
    {
        return $kolom !== '' ? Bedrag::lees($regel[$kolom] ?? '') : null;
    }


    // MAX – Epic 3: alleen de cijfers.
    private static function cijfers(string $tekst): string
    {
        return (string) preg_replace('/\D/', '', $tekst);
    }


    // MAX – Epic 3: alleen letters en cijfers, klein, zonder accenten:
    // "Charcoal/Rood" → "charcoalrood".
    public static function plat(string $tekst): string
    {
        $ascii = mb_strtolower(Str::ascii($tekst));

        return (string) preg_replace('/[^a-z0-9]/', '', $ascii);
    }


    /**
     * MAX – Epic 3: de kleur zoals in de lijst, en vertaald met de
     * kleurenlijst van Dennis (config wasconnect.kleuren): na "omschrijvingen
     * verbeteren" staat er "zwart" waar de lijst "Black" zegt. Samengestelde
     * kleuren per deel: "BlackLime" → "zwartlimoengroen".
     *
     * @return array<int, string> platte varianten, langste eerst
     */
    private static function kleurvarianten(string $kleur): array
    {
        static $vertaling = null;
        $vertaling ??= array_change_key_case(
            (array) config('wasconnect.kleuren', [])
        );
        $plat = self::plat($kleur);
        if ($plat === '') {
            return [];
        }
        $delen = preg_split(
            '/[^A-Za-z0-9]+|(?<=[a-z])(?=[A-Z])/',
            Str::ascii($kleur),
            -1,
            PREG_SPLIT_NO_EMPTY
        );
        $vertaald = implode('', array_map(
            fn ($d) => self::plat($vertaling[strtolower($d)] ?? $d),
            $delen
        ));
        $varianten = array_values(array_unique([
            $plat, self::plat($vertaling[$plat] ?? $plat), $vertaald,
        ]));
        usort($varianten, fn ($a, $b) => strlen($b) <=> strlen($a));

        return $varianten;
    }


    // MAX – Epic 3: past de kleur uit de lijst bij deze tekst? Voluit
    // ("witmetnavy" gaat voor "wit") of als Exact-afkortingen achter elkaar
    // ("Navy / Royal Blue" = DBL KBL). Hoe hoger, hoe preciezer; 0 = nee.
    private static function kleurPast(string $kleur, string $tekst): int
    {
        $plat = self::plat($tekst);
        foreach (self::kleurvarianten($kleur) as $variant) {
            if (str_contains($plat, $variant)) {
                return strlen($variant);
            }
        }

        return 10 * self::afkortingen($kleur, self::stukjes($tekst));
    }


    // MAX – Epic 3: losse woorden, klein en zonder accenten:
    // "BLY-18006-DBL/KBL" → bly, 18006, dbl, kbl.
    private static function stukjes(string $tekst): array
    {
        $ascii = mb_strtolower(Str::ascii($tekst));

        return preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY);
    }


    /**
     * MAX – Epic 3: staat de kleur uit de lijst als Exact-afkortingen achter
     * elkaar in de tekst? "Navy / Royal Blue" past bij "DBL-KBL", niet bij
     * "KBL-DBL". De afkortingen staan in config wasconnect.kleur_afkortingen.
     *
     * @param  array<int, string>  $stukjes  losse woorden van het artikel
     * @return int aantal kleurdelen dat past (0 = past niet)
     */
    private static function afkortingen(string $kleur, array $stukjes): int
    {
        static $lijst = null;
        $lijst ??= (array) config('wasconnect.kleur_afkortingen', []);
        $opties = [];
        foreach (explode('/', $kleur) as $deel) {
            $deel = self::plat($deel);
            if ($deel !== '') {
                $opties[] = array_merge([$deel], $lijst[$deel] ?? []);
            }
        }
        $aantal = count($opties);
        if ($aantal === 0) {
            return 0;
        }
        for ($i = 0; $i + $aantal <= count($stukjes); $i++) {
            $past = true;
            foreach ($opties as $j => $mogelijk) {
                if (! in_array($stukjes[$i + $j], $mogelijk, true)) {
                    $past = false;
                    break;
                }
            }
            if ($past) {
                return $aantal;
            }
        }

        return 0;
    }


    // MAX – Epic 3: maten gelijk schrijven: XXL = 2XL, "-L" = L.
    private static function maat(string $maat): string
    {
        $maat = self::plat($maat);

        return match ($maat) {
            'xxl' => '2xl',
            'xxxl' => '3xl',
            'xxxxl' => '4xl',
            'xxxxxl' => '5xl',
            default => $maat,
        };
    }
}
