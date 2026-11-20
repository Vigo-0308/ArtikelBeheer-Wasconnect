<?php

// TIM – Epic 3 (US-3.2, US-3.3, US-3.4): prijslijst koppelen en prijsverschillen vinden.
// MAX – Epic 3: koppelmethodes per leverancier, alleen artikelen van die leverancier, en regel voor regel.

namespace App\Services;

/**
 * Epic 3: koppelt regels uit een prijslijst van een leverancier aan onze artikelen
 * en laat zien waar de inkoop- of adviesprijs afwijkt.
 *
 * Koppelmethodes (instelling "methode"):
 *  - gelijk: kolom uit de lijst is gelijk aan het Exact-veld (hoofdletters en spaties tellen niet mee).
 *  - begin:  de cijfers van het Exact-veld (tot de eerste . of /) zijn het begin van de cijfers in de lijst.
 *            Voorbeeld Blåkläder: BKL-175018329900b ↔ 175018329900D96; Ballyclare: 12708/230 ↔ 12708.
 *  - model:  modelnummer + maat uit de Exact-code, en de kleur uit de lijst staat in de omschrijving.
 *            Voorbeeld Tricorp: 33-101001n.3XL "T145 T-shirt navy maat 3XL" ↔ 101001 / Navy / 3XL.
 *  - kopje:  lijst zonder artikelcodes per regel; de modelcode staat in een tussenkopje ("… - OVK2KL").
 *            Een Exact-artikel past als de code met die modelcode begint (of, bij alleen cijfers, ermee eindigt)
 *            en het producttype en de kleur van de regel in de omschrijving staan. Voorbeeld Bestex:
 *            1116-OVK2KLz.46 "Overall 100% katoen OVK2KL zwart/grijs maat 46" ↔ kopje OVK2KL, regel "Overall zwart/grijs".
 * Elk artikel wordt hooguit één keer gekoppeld (aan de eerste passende regel).
 */
class PrijslijstKoppeling
{
    /**
     * @param  array<int, array<string, mixed>>  $prijsregels  rijen uit de prijslijst
     * @param  array<int|string, array<string, mixed>>  $artikelen  [artikel-id => huidige rij]
     * @param  array{sleutel: string, veld: string, voorvoegsel: string, eerste_tekens: int, inkoop: string, advies: string}  $instelling
     * @return array<int, array<string, mixed>>
     */
    public function vergelijk(array $prijsregels, array $artikelen, array $instelling): array
    {
        return iterator_to_array($this->regels($prijsregels, $artikelen, $instelling), false);
    }

    /**
     * Hetzelfde als vergelijk(), maar regel voor regel, zodat ook een prijslijst
     * met honderdduizenden regels niet in één keer in het geheugen hoeft.
     *
     * @param  iterable<array<string, mixed>>  $prijsregels
     * @return \Generator<int, array<string, mixed>>
     */
    public function regels(iterable $prijsregels, array $artikelen, array $instelling): \Generator
    {
        $methode = $instelling['methode'] ?? 'gelijk';
        $leverancier = (string) ($instelling['leverancier'] ?? '');
        if ($leverancier !== '') {
            $artikelen = array_filter($artikelen, fn ($rij) => trim((string) ($rij['Leveranciercode'] ?? '')) === $leverancier);
        }
        if ($methode === 'kopje') {
            yield from $this->regelsMetKopjes($prijsregels, $artikelen, $instelling);

            return;
        }
        $index = $this->index($artikelen, $instelling, $methode);
        $gekoppeld = [];

        foreach ($prijsregels as $regel) {
            $sleutel = trim((string) ($regel[$instelling['sleutel']] ?? ''));
            if ($methode === 'gelijk') {
                if ($instelling['eerste_tekens'] > 0) {
                    $sleutel = mb_substr($sleutel, 0, (int) $instelling['eerste_tekens']);
                }
                $sleutel = $sleutel === '' ? '' : $instelling['voorvoegsel'].$sleutel;
            }
            $ids = $this->zoek($regel, $sleutel, $index, $instelling, $methode);
            $inkoop = $instelling['inkoop'] !== '' ? Bedrag::lees($regel[$instelling['inkoop']] ?? '') : null;
            $advies = $instelling['advies'] !== '' ? Bedrag::lees($regel[$instelling['advies']] ?? '') : null;

            $nieuw = array_values(array_filter($ids, fn ($id) => ! isset($gekoppeld[$id])));
            if ($nieuw === []) {
                // Geen artikel, of alleen artikelen die al aan een eerdere regel (bijv. andere maat) hangen.
                yield $this->uitkomst($sleutel, null, null, $inkoop, $advies, $ids !== []);

                continue;
            }
            foreach ($nieuw as $id) {
                $gekoppeld[$id] = true;
                yield $this->uitkomst($sleutel, $id, $artikelen[$id], $inkoop, $advies, false);
            }
        }
    }

    /**
     * Methode "kopje". Werkt per artikel (welke regel past het best), dus de lijst gaat wel in zijn geheel
     * in het geheugen; zulke lijsten (Bestex) zijn klein. Kopjes zelf komen niet in de uitkomst.
     */
    private function regelsMetKopjes(iterable $prijsregels, array $artikelen, array $instelling): \Generator
    {
        $kolom = $instelling['sleutel'];
        $modelcode = fn (string $tekst) => preg_match('/-\s*([A-Za-z]*\d[A-Za-z0-9]{2,})\s*$/', $tekst, $m) ? strtolower($m[1]) : '';

        // 1. Regels doorlopen; het eerste model staat in de kolomnaam zelf (die kwam uit het eerste kopje).
        $model = $modelcode($kolom);
        $regels = [];
        foreach ($prijsregels as $regel) {
            // Een kopje herhaalt de kolomnamen ("Maten", "Prijs excl. BTW").
            $isKopje = false;
            foreach ($regel as $naam => $waarde) {
                if ($naam !== $kolom && is_string($waarde) && trim($waarde) === $naam) {
                    $isKopje = true;
                    break;
                }
            }
            $tekst = trim((string) ($regel[$kolom] ?? ''));
            if ($isKopje) {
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
            $deel = strtolower((string) preg_replace(['/^(?:\d+>)*[^-]*-/', '/\..*$/'], '', (string) ($rij[$instelling['veld']] ?? '')));
            $omschrijving = self::plat((string) ($rij['Omschrijving'] ?? ''));
            if (strlen($deel) < 4) {
                continue;
            }
            $winnaar = null;
            $score = 0;
            foreach ($regels as $nr => $r) {
                if ($r['model'] === '' || $r['kleur'] === '' || ! str_contains($omschrijving, $r['product'])) {
                    continue;
                }
                $kleurPast = false;
                foreach (self::kleurvarianten($r['kleur']) as $variant) {
                    $kleurPast = $kleurPast || str_contains($omschrijving, $variant);
                }
                if (! $kleurPast) {
                    continue;
                }
                // Code begint met het model (OVK2KLz ↔ OVK2KL) telt zwaarder dan alleen dezelfde cijfers aan het eind (6535 ↔ OVPK6535).
                $past = str_starts_with($deel, $r['model']) ? 2 : (ctype_digit($deel) && str_ends_with($r['model'], $deel) ? 1 : 0);
                $nieuw = $past * 1000 + strlen($r['kleur']);
                if ($past > 0 && $nieuw > $score) {
                    [$winnaar, $score] = [$nr, $nieuw];
                }
            }
            if ($winnaar !== null) {
                $beste[$winnaar][] = $id;
            }
        }

        // 3. Uitkomst in de volgorde van de lijst.
        foreach ($regels as $nr => $r) {
            $inkoop = $instelling['inkoop'] !== '' ? Bedrag::lees($r['regel'][$instelling['inkoop']] ?? '') : null;
            $advies = $instelling['advies'] !== '' ? Bedrag::lees($r['regel'][$instelling['advies']] ?? '') : null;
            $sleutel = $r['model'] !== '' ? strtoupper($r['model']).' · '.$r['tekst'] : $r['tekst'];
            if (! isset($beste[$nr])) {
                yield $this->uitkomst($sleutel, null, null, $inkoop, $advies, false);

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst($sleutel, $id, $artikelen[$id], $inkoop, $advies, false);
            }
        }
    }

    private function uitkomst(string $sleutel, int|string|null $id, ?array $rij, ?float $inkoop, ?float $advies, bool $dubbel): array
    {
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
            'inkoop_wijkt_af' => $rij !== null && $inkoop !== null && ! Bedrag::gelijk($inkoop, $rij['Inkoopprijs'] ?? 0),
            'advies_wijkt_af' => $rij !== null && $advies !== null && ! Bedrag::gelijk($advies, $rij['Verkoopprijs'] ?? 0),
        ];
    }

    /** Zoektabel van de artikelen, passend bij de methode. */
    private function index(array $artikelen, array $instelling, string $methode): array
    {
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
                // ...<model van minstens 4 cijfers><kleurletters>.<maat>, bijv. 33-101001n.3XL of 35-1654g.L
                if (preg_match('/(\d{4,})[a-z]*\.([^.\s]+)$/i', $waarde, $m)) {
                    $index['sleutels'][$m[1].'|'.self::maat($m[2])][] = [$id, self::plat((string) ($rij['Omschrijving'] ?? ''))];
                }
            } else {
                $index['sleutels'][mb_strtolower($waarde)][] = $id;
            }
        }
        krsort($index['lengtes']);

        return $index;
    }

    /** @return array<int, int|string> artikel-ids die bij deze regel horen */
    private function zoek(array $regel, string $sleutel, array $index, array $instelling, string $methode): array
    {
        if ($sleutel === '') {
            return [];
        }
        if ($methode === 'begin') {
            $cijfers = self::cijfers($sleutel);
            foreach (array_keys($index['lengtes']) as $lengte) {
                if (isset($index['sleutels'][substr($cijfers, 0, $lengte)])) {
                    return $index['sleutels'][substr($cijfers, 0, $lengte)];
                }
            }

            return [];
        }
        if ($methode === 'model') {
            if (! preg_match('/^\D*(\d{4,})/', $sleutel, $m)) {
                return [];
            }
            $maat = self::maat((string) ($regel[$instelling['maat'] ?? ''] ?? ''));
            $kleuren = self::kleurvarianten((string) ($regel[$instelling['kleur'] ?? ''] ?? ''));
            if ($maat === '' || $kleuren === []) {
                return [];
            }
            $ids = [];
            foreach ($index['sleutels'][$m[1].'|'.$maat] ?? [] as [$id, $omschrijving]) {
                foreach ($kleuren as $kleur) {
                    if (str_contains($omschrijving, $kleur)) {
                        $ids[] = $id;
                        break;
                    }
                }
            }

            return $ids;
        }

        return $index['sleutels'][mb_strtolower($sleutel)] ?? [];
    }

    private static function cijfers(string $tekst): string
    {
        return (string) preg_replace('/\D/', '', $tekst);
    }

    /** Alleen letters en cijfers, kleine letters, zonder accenten: "Charcoal/Rood" → "charcoalrood". */
    private static function plat(string $tekst): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower(\Illuminate\Support\Str::ascii($tekst)));
    }

    /**
     * De kleur zoals in de lijst, en vertaald met de kleurenlijst van Dennis (config wasconnect.kleuren),
     * want na "omschrijvingen verbeteren" staat er in Exact "zwart" waar de lijst "Black" zegt.
     * Samengestelde kleuren worden per deel vertaald: "BlackLime" → "zwartlimoengroen".
     *
     * @return array<int, string> platte varianten, langste eerst
     */
    private static function kleurvarianten(string $kleur): array
    {
        static $vertaling = null;
        $vertaling ??= array_change_key_case((array) config('wasconnect.kleuren', []));
        $plat = self::plat($kleur);
        if ($plat === '') {
            return [];
        }
        $delen = preg_split('/[^A-Za-z0-9]+|(?<=[a-z])(?=[A-Z])/', \Illuminate\Support\Str::ascii($kleur), -1, PREG_SPLIT_NO_EMPTY);
        $vertaald = implode('', array_map(fn ($d) => self::plat($vertaling[strtolower($d)] ?? $d), $delen));
        $varianten = array_values(array_unique([$plat, self::plat($vertaling[$plat] ?? $plat), $vertaald]));
        usort($varianten, fn ($a, $b) => strlen($b) <=> strlen($a));

        return $varianten;
    }

    /** Maten gelijk schrijven: XXL = 2XL, XXXL = 3XL, "-L" = L. */
    private static function maat(string $maat): string
    {
        $maat = self::plat($maat);

        return match ($maat) {
            'xxl' => '2xl', 'xxxl' => '3xl', 'xxxxl' => '4xl', 'xxxxxl' => '5xl',
            default => $maat,
        };
    }
}
