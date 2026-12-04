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
//            Staat de maat achter een punt (BL-475325169998.L), dan moet de
//            hele code gelijk zijn: zonder BL-/BLK-, streepjes en punt is
//            dat 475325169998L.
//            Met een kleurkolom (Ballyclare/Haen: één artikelnr in veel
//            kleuren) kiest elk artikel de best passende regel: model uit
//            het Exact-veld of de Code, plus kleur(nummer) en productnaam.
//  - model:  modelnummer + maat uit de Exact-code, kleur uit de lijst staat
//            in de omschrijving. Tricorp: 33-101001n.3XL ↔ 101001/Navy/3XL.
//  - kopje:  geen artikelcode per regel; de modelcode staat in een
//            tussenkopje ("… - OVK2KL"). Bestex: 1116-OVK2KLz.46 ↔ kopje
//            OVK2KL, regel "Overall zwart/grijs".
//  - variant: Tricorp volgens de matchregels van TricorpMatching (model +
//            kleur + maat, met status). Alleen zekere matches koppelen.
//  - modelcode: Havep. Lijstcode = model + kwaliteit + kleurcode + maat
//            (40145395106-2XL). Elk artikel zoekt de regel met hetzelfde
//            model en dezelfde maat; kleurcode "(C106)" of kleurnaam
//            beslist. Twijfel = niet koppelen.
// Bij "gelijk" met Artikelcode leverancier telt als reserve de code
// zonder voorvoegsel: 34-120214 en AZ-456120 vinden 120214 en 456120.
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
        if ($methode === 'variant') {
            yield from $this->regelsVariant(
                $prijsregels, $artikelen, $instelling
            );

            return;
        }
        if ($methode === 'modelcode') {
            yield from $this->regelsModelcode(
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
                    $sleutel, null, null, $inkoop, $advies, $ids !== []
                );

                continue;
            }
            foreach ($nieuw as $id) {
                $gekoppeld[$id] = true;
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false
                );
            }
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
            // Eigen code achter de regel: "Foodbroek wit - FKBM6535-240-WIT".
            $eigen = '';
            $kaal = $tekst;
            if (preg_match(
                '/\s-\s*([A-Za-z]+\d[A-Za-z0-9\/-]*)\s*$/', $tekst, $m
            )) {
                $eigen = $m[1];
                $kaal = substr($tekst, 0, strlen($tekst) - strlen($m[0]));
            }
            $kaal = trim((string) preg_replace('/\(.*?\)/', '', $kaal));
            $woorden = preg_split('/\s+/', $kaal);
            $regels[] = [
                'regel' => $regel,
                'tekst' => $tekst,
                'model' => $eigen !== ''
                    ? strtolower(explode('-', $eigen)[0])
                    : $model,
                'eigen' => self::plat($eigen),
                'product' => self::plat($woorden[0] ?? ''),
                'kleur' => count($woorden) > 1 ? self::plat(end($woorden)) : '',
                'kleurtekst' => count($woorden) > 1 ? end($woorden) : '',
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
                    $sleutel, null, null, $inkoop, $advies, false
                );

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false
                );
            }
        }
    }


    // MAX – Epic 3: methode "variant" (Tricorp). TricorpMatching bepaalt per
    // artikel de status; alleen MATCH_EXACT en MATCH_NORMALIZED worden
    // gekoppeld. De lijst gaat in zijn geheel in het geheugen.
    private function regelsVariant(
        iterable $prijsregels,
        array $artikelen,
        array $instelling,
    ): \Generator {
        $regels = is_array($prijsregels)
            ? array_values($prijsregels)
            : iterator_to_array($prijsregels, false);
        $matching = new TricorpMatching(null, [
            'sleutel' => $instelling['sleutel'] ?? '',
            'kleur' => $instelling['kleur'] ?? '',
            'maat' => $instelling['maat'] ?? '',
            'product' => $instelling['product'] ?? '',
            'inkoop' => $instelling['inkoop'] ?? '',
        ]);
        // De artikelen zijn hierboven al op leverancier gefilterd.
        $uitkomst = $matching->koppel($regels, $artikelen, '');

        $beste = [];   // regelnummer => [artikel-ids]
        foreach ($uitkomst['resultaten'] as $id => $r) {
            $nr = in_array($r['status'], TricorpMatching::AUTOMATISCH, true)
                ? $matching->regelnummer($r['artikel'])
                : null;
            if ($nr !== null) {
                $beste[$nr][] = $id;
            }
        }

        foreach ($regels as $nr => $regel) {
            $inkoop = self::prijs($regel, $instelling['inkoop']);
            $advies = self::prijs($regel, $instelling['advies']);
            $sleutel = trim((string) ($regel[$instelling['sleutel']] ?? ''));
            if (! isset($beste[$nr])) {
                yield $this->uitkomst(
                    $sleutel, null, null, $inkoop, $advies, false
                );

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false
                );
            }
        }
    }


    // MAX – Epic 3: methode "modelcode" (Havep). Werkt per artikel, dus de
    // lijst gaat in zijn geheel in het geheugen.
    private function regelsModelcode(
        iterable $prijsregels,
        array $artikelen,
        array $instelling,
    ): \Generator {
        $kolom = fn (array $regel, string $naam) => trim((string) (
            $regel[$instelling[$naam] ?? ''] ?? ''
        ));

        // 1. Lijstregels per model: [nr, kleurcode, kleurnaam, maat, prijs].
        $regels = [];
        $perModel = [];
        foreach ($prijsregels as $regel) {
            $regels[] = $regel;
            $nr = count($regels) - 1;
            $model = self::havepModel($kolom($regel, 'sleutel'));
            if ($model !== '') {
                $perModel[$model][] = [
                    $nr,
                    ltrim(strtoupper($kolom($regel, 'kleurnr')), '0'),
                    $kolom($regel, 'kleur'),
                    self::maat($kolom($regel, 'maat')),
                    self::prijs($regel, (string) $instelling['inkoop']),
                ];
            }
        }

        // 2. Per artikel de enige passende regel.
        $beste = [];   // regelnummer => [artikel-ids]
        foreach ($artikelen as $id => $rij) {
            $nr = $this->besteModelcodeRegel(
                $rij, $perModel, (string) $instelling['veld']
            );
            if ($nr !== null) {
                $beste[$nr][] = $id;
            }
        }

        // 3. Uitkomst in de volgorde van de lijst.
        foreach ($regels as $nr => $regel) {
            $inkoop = self::prijs($regel, $instelling['inkoop']);
            $advies = self::prijs($regel, $instelling['advies']);
            $sleutel = $kolom($regel, 'sleutel');
            if (! isset($beste[$nr])) {
                yield $this->uitkomst(
                    $sleutel, null, null, $inkoop, $advies, false
                );

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false
                );
            }
        }
    }


    // MAX – Epic 3: model uit een Havep-lijstcode: 40145395106-2XL → 40145,
    // 10072889AAB-2XL → 10072, 1654-139100-2XL → 1654 (na het model komen
    // kwaliteit en kleurcode, elk 3 tekens).
    private static function havepModel(string $code): string
    {
        $patroon = '/^(\d{4,5})-?[0-9A-Z]{3}[0-9A-Z]{3}-/i';

        return preg_match($patroon, $code, $m) ? $m[1] : '';
    }


    /**
     * MAX – Epic 3: regelnummer dat bij dit Havep-artikel hoort, of null.
     * Code 35-40145chg.L of 35-2163470.48 (model 2163, kleurcode 470).
     * Punten per regel met hetzelfde model en dezelfde maat: kleurcode uit
     * de omschrijving "(C520)" of uit de code (1000), kleurafkortingen in
     * de code (HVP-2725-DBL = marine, 500), anders de langste kleurnaam die
     * in de omschrijving staat. Noemt de omschrijving een kleurcode, dan
     * moet die kloppen. Gelijke stand tussen twee kleuren = niet koppelen.
     * Zonder maat in de code (HVP-2725-DBL) telt elke maat, en kiezen we
     * de regel met de gewone prijs: de prijs die de meeste maten hebben
     * (grote maten zijn duurder).
     */
    private function besteModelcodeRegel(
        array $rij,
        array $perModel,
        string $veld,
    ): ?int {
        $code = trim((string) ($rij[$veld] ?? ''));
        $patroon = '/^[A-Za-z0-9]+-(\d{4,})(?:-(\d{3}))?[A-Za-z]*\.(.+)$/';
        $zonderMaat = '/^[A-Za-z]+-(\d{4,5})(?:[-.]([A-Za-z0-9\/-]+))?$/';
        $kleurDeel = '';
        $kleurcodes = fn (string $model) => array_column(
            $perModel[$model] ?? [], 1
        );
        // HVP-2090.550: na de punt staat een kleurcode van het model.
        $kleurNaPunt = fn (array $m) => $m[2] === ''
            && preg_match('/^\d{3}$/', $m[3])
            && in_array(ltrim($m[3], '0'), $kleurcodes($m[1]), true);
        if (preg_match($patroon, $code, $m) && self::isMaat($m[3])
            && ! $kleurNaPunt($m)) {
            $maat = self::maat($m[3]);
        } elseif (preg_match($patroon, $code, $m) && $kleurNaPunt($m)) {
            $maat = null;
            $m[2] = $m[3];
        } elseif (preg_match($zonderMaat, $code, $m)) {
            // HVP-2725-DBL, HVP-20432.
            $maat = null;
            $kleurDeel = $m[2] ?? '';
            $m[2] = preg_match('/^\d{3}$/', $kleurDeel) ? $kleurDeel : '';
        } else {
            return null;
        }
        $cijfers = $m[1];
        $opties = [[$cijfers, $m[2]]];
        if (strlen($cijfers) >= 7) {
            // Model + kleurcode aan elkaar: 2163470.
            $opties[] = [substr($cijfers, 0, -3), substr($cijfers, -3)];
        }
        $stukjes = self::stukjes($kleurDeel);
        $oms = (string) ($rij['Omschrijving'] ?? '');
        $omsCode = preg_match('/\(C([0-9A-Z]{3})\)/i', $oms, $c)
            ? ltrim(strtoupper($c[1]), '0')
            : '';
        if ($omsCode === '' && preg_match('/\(([0-9A-Z]{3})\)/', $oms, $c)
            && in_array(ltrim($c[1], '0'), $kleurcodes($m[1]), true)) {
            // "(EZP)" zonder C: alleen als het model die kleurcode kent.
            $omsCode = ltrim($c[1], '0');
        }
        $omsStukjes = self::stukjes($oms);

        $score = [];   // regelnummer => punten
        $kleurVan = [];
        $prijsVan = [];
        foreach ($opties as [$model, $kleurnr]) {
            foreach ($perModel[$model] ?? [] as $r) {
                [$nr, $kleur, $naam, $m2, $prijs] = $r;
                if ($maat !== null && $m2 !== $maat) {
                    continue;
                }
                $punten = max(array_map(
                    fn ($n) => self::losseKleur($n, $oms),
                    self::synoniemen($naam)
                ));
                $delen = count(explode('/', $naam));
                if ($stukjes !== [] && count($stukjes) === $delen
                    && self::afkortingen($naam, $stukjes) === $delen) {
                    $punten += 500;
                } elseif ($delen >= 2
                    && self::afkortingen($naam, $omsStukjes) === $delen) {
                    // Samengestelde kleur als afkortingen in de omschrijving:
                    // "ZW/GR" = zwart/charcoal.
                    $punten = max($punten, 300);
                }
                if ($kleur !== '' && in_array(
                    $kleur, [$omsCode, ltrim((string) $kleurnr, '0')], true
                )) {
                    $punten += 1000;
                } elseif ($omsCode !== '') {
                    // Omschrijving noemt een andere kleurcode.
                    $punten = 0;
                }
                if ($punten > 0) {
                    $score[$nr] = $punten;
                    $kleurVan[$nr] = $kleur;
                    $prijsVan[$nr] = (string) $prijs;
                }
            }
        }
        if ($score === []) {
            return null;
        }
        $max = max($score);
        $winnaars = array_keys(array_filter($score, fn ($p) => $p === $max));
        $kleuren = array_unique(array_map(
            fn ($nr) => $kleurVan[$nr], $winnaars
        ));
        if (count($kleuren) !== 1) {
            return null;
        }
        if ($maat !== null) {
            return $winnaars[0];
        }

        // Zonder maat: de prijs van de meeste maten; gelijk = de laagste.
        $prijzen = array_count_values(array_map(
            fn ($nr) => $prijsVan[$nr], $winnaars
        ));
        uksort($prijzen, fn ($a, $b) => [$prijzen[$b], (float) $a]
            <=> [$prijzen[$a], (float) $b]);
        $gewoon = (string) array_key_first($prijzen);
        foreach ($winnaars as $nr) {
            if ($prijsVan[$nr] === $gewoon) {
                return $nr;
            }
        }

        return null;
    }


    // MAX – Epic 3: staat de kleur als los geheel in de tekst? "charcoal"
    // telt in "charcoal (C520)", "marine" in "marineblauw", maar niet in
    // "zand/charcoal" (dat is een andere kleur, ook als de omschrijving is
    // afgekapt). Een korte afkorting (dbl, ma) moet een heel woord zijn,
    // anders zit "ma" in "maat". Geeft de lengte, of 0.
    private static function losseKleur(string $kleur, string $tekst): int
    {
        $netjes = fn (string $t) => (string) preg_replace(
            ['/\s*\/\s*/', '/\s+/'], ['/', ' '],
            mb_strtolower(Str::ascii(trim($t)))
        );
        $kleur = $netjes($kleur);
        if ($kleur === '') {
            return 0;
        }
        $na = strlen($kleur) < 4 ? '(?![a-z\/])' : '(?!\/)';
        $patroon = '/(?<![a-z\/])'.preg_quote($kleur, '/').$na.'/';

        return preg_match($patroon, $netjes($tekst)) ? strlen($kleur) : 0;
    }


    /**
     * MAX – Epic 3: de kleur en zijn andere namen uit config
     * wasconnect.kleur_afkortingen: "marine" → marine, navy, dbl.
     *
     * @return array<int, string>
     */
    private static function synoniemen(string $kleur): array
    {
        static $lijst = null;
        $lijst ??= (array) config('wasconnect.kleur_afkortingen', []);
        $plat = self::plat($kleur);
        $uit = [$kleur];
        foreach ($lijst as $sleutel => $namen) {
            $alle = array_merge([(string) $sleutel], (array) $namen);
            if (in_array($plat, $alle, true)) {
                $uit = array_merge($uit, $alle);
            }
        }

        return array_values(array_unique($uit));
    }


    // MAX – Epic 3: lijkt dit op een maat? L, 3XL, XXL, 52, C50, D96.
    private static function isMaat(string $maat): bool
    {
        $patroon = '/^(?:\d{1,3}|[A-Z]\d{2,3}|\d?X{0,4}[SML]|XXS|XS'
            .'|ONE-?SIZE)$/i';

        return preg_match($patroon, trim($maat)) === 1;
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
    // Staat de code van een artikel in "Artikelcode leverancier"
    // (BSX-1000 ↔ WBC6040-NAVY), dan telt die ook: het model is het stuk
    // vóór het eerste streepje, de rest helpt bij de kleur. Een regel met
    // een eigen code die precies gelijk is, wint altijd. Is het model uit
    // de artikelcode leverancier gelijk (FKJ6535, TBC6040), dan hoeft de
    // productnaam niet te passen ("Foodjack" ↔ "Foodjasje", "Am. Overall"
    // ↔ "Tuinoverall"). Een samengestelde kleur mag als afkortingen
    // ("FLGRN/ZW" = flessengroen-zwart).
    private function besteRegel(array $rij, array $regels, string $veld): ?int
    {
        $deel = strtolower((string) preg_replace(
            ['/^(?:\d+>)*[^-]*-/', '/\..*$/'], '', (string) ($rij[$veld] ?? '')
        ));
        $alc = trim((string) ($rij['Artikelcode leverancier'] ?? ''));
        $alcModel = strtolower(explode('-', $alc)[0]);
        $alcPlat = self::plat($alc);
        if (strlen($deel) < 4 && strlen($alcModel) < 4) {
            return null;
        }
        $omschrijving = self::plat((string) ($rij['Omschrijving'] ?? ''));
        $kleurTekst = $omschrijving.$alcPlat;
        $stukjes = self::stukjes(
            ($rij['Omschrijving'] ?? '').' '.$alc
        );
        $winnaar = null;
        $score = 0;
        foreach ($regels as $nr => $r) {
            if ($r['eigen'] !== '' && $r['eigen'] === $alcPlat) {
                return $nr;
            }
            $eigenModel = strlen($alcModel) >= 4 && $alcModel === $r['model'];
            if ($r['model'] === '' || $r['kleur'] === '' || (! $eigenModel
                && ! str_contains($omschrijving, $r['product']))) {
                continue;
            }
            $kleurPast = array_filter(
                self::kleurvarianten($r['kleur']),
                fn ($variant) => str_contains($kleurTekst, $variant)
            );
            $delen = explode('/', str_replace('-', '/', $r['kleurtekst']));
            if (! $kleurPast && (count($delen) < 2 || self::afkortingen(
                implode('/', $delen), $stukjes
            ) !== count($delen))) {
                continue;
            }
            // Code begint met het model (OVK2KLz ↔ OVK2KL) telt zwaarder dan
            // alleen dezelfde cijfers aan het eind (6535 ↔ OVPK6535).
            $past = match (true) {
                strlen($deel) >= 4 && str_starts_with($deel, $r['model']) => 2,
                $alcModel === $r['model'] => 2,
                ctype_digit($deel) && strlen($deel) >= 4
                    && str_ends_with($r['model'], $deel) => 1,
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
                    $sleutel, null, null, $inkoop, $advies, false
                );

                continue;
            }
            foreach ($beste[$nr] as $id) {
                yield $this->uitkomst(
                    $sleutel, $id, $artikelen[$id], $inkoop, $advies, false
                );
            }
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
        ];
    }


    // TIM / MAX – Epic 3: zoektabel van de artikelen, per methode.
    private function index(
        array $artikelen,
        array $instelling,
        string $methode,
    ): array {
        $index = [
            'sleutels' => [], 'lengtes' => [], 'volledig' => [],
            'reserve' => [],
        ];
        foreach ($artikelen as $id => $rij) {
            $waarde = trim((string) ($rij[$instelling['veld']] ?? ''));
            if ($methode === 'gelijk' && $instelling['veld'] !== 'Code') {
                // Reserve: zonder voorvoegsel, of de Code als het veld leeg
                // is. 34-120214 → 120214, AZ-456120 → 456120.
                $reserves = self::reservecodes(
                    $waarde !== '' ? $waarde : (string) ($rij['Code'] ?? '')
                );
                foreach ($reserves as $reserve) {
                    if ($reserve !== mb_strtolower($waarde)) {
                        $index['reserve'][$reserve][] = $id;
                    }
                }
            }
            if ($methode === 'begin' && strlen(self::cijfers(
                preg_split('/[.\/]/', $waarde)[0]
            )) < 5) {
                // BL-1466: te kort; Artikelcode leverancier als reserve.
                $alc = trim((string) ($rij['Artikelcode leverancier'] ?? ''));
                if (strlen(self::cijfers($alc)) >= 5) {
                    $waarde = $alc;
                }
            }
            if ($waarde === '') {
                continue;
            }
            $punt = strrpos($waarde, '.');
            if ($methode === 'begin' && $punt !== false
                && self::isMaat(substr($waarde, $punt + 1))) {
                // Maat achter de punt: alleen de hele code telt, anders
                // pakken alle maten dezelfde regel.
                $index['volledig'][self::kaal($waarde)][] = $id;
            } elseif ($methode === 'begin') {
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
            $volledig = $index['volledig'][self::kaal($sleutel)] ?? [];
            if ($volledig !== []) {
                return $volledig;
            }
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
            return $index['sleutels'][mb_strtolower($sleutel)]
                ?? $index['reserve'][mb_strtolower($sleutel)] ?? [];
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


    // MAX – Epic 3: code zonder voorvoegsel, streepjes en punt, met de maat
    // gelijk geschreven: BL-475325169998.XXXL en 475325169998XXXL worden
    // allebei 4753251699983xl.
    private static function kaal(string $code): string
    {
        $plat = self::plat((string) preg_replace(
            '/^[A-Za-z]+-/', '', trim($code)
        ));

        return (string) preg_replace_callback(
            '/(x{2,})l$/', fn ($m) => strlen($m[1]).'xl', $plat
        );
    }


    /**
     * MAX – Epic 3: andere schrijfwijzen van een code, klein en zonder
     * "(…)" erachter. Zonder voorvoegsel: 34-P52112 → p52112, AZ-456120 →
     * 456120. Zonder letters ervoor of één letter erachter: H437112 →
     * 437112, 34-441104B (bruikleen) → 441104. Met een P ervoor:
     * Tork-420601 → p420601.
     *
     * @return array<int, string>
     */
    private static function reservecodes(string $code): array
    {
        $code = (string) preg_replace('/\s*\(.*\)\s*$/', '', trim($code));
        $kaal = mb_strtolower((string) preg_replace(
            '/^(?:\d{2}|[A-Za-z]+)-/', '', $code
        ));
        if ($kaal === '') {
            return [];
        }
        $uit = [$kaal];
        if (preg_match('/^[a-z]{1,2}(\d{5,})$/', $kaal, $m)
            || preg_match('/^(\d{5,})[a-z]$/', $kaal, $m)) {
            $uit[] = $m[1];
        }
        if (ctype_digit($kaal) && strlen($kaal) >= 5) {
            $uit[] = 'p'.$kaal;
        }

        return array_values(array_unique($uit));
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
