<?php

// MAX – Epic 3: koppelt Tricorp-artikelen uit Exact (Lijst 1) aan de
// Tricorp-prijslijst (Lijst 2) op model + kleur + maat. Elk artikel krijgt
// een status; alleen MATCH_EXACT en MATCH_NORMALIZED worden automatisch
// gekoppeld. Twijfel gaat naar handmatige controle, er wordt nooit een
// koppeling geforceerd. Vertaaltabellen staan in config/tricorp.php.

namespace App\Services;

use Illuminate\Support\Str;

class TricorpMatching
{
    public const AUTOMATISCH = ['MATCH_EXACT', 'MATCH_NORMALIZED'];


    public const STATUSSEN = [
        'MATCH_EXACT', 'MATCH_NORMALIZED', 'REVIEW_CONFLICT',
        'REVIEW_MULTIPLE', 'REVIEW_INCOMPLETE', 'NO_MATCH_MODEL',
        'NO_MATCH_VARIANT',
    ];


    // Kolommen die het rapport achter de Exact-kolommen zet.
    public const EXTRA_KOLOMMEN = [
        'Gevonden modelnummer', 'Gevonden kleur broncode',
        'Gevonden kleur omschrijving', 'Genormaliseerde kleur',
        'Gevonden maat broncode', 'Gevonden maat omschrijving',
        'Genormaliseerde maat', 'Artikel Lijst 2', 'Artikelnaam Lijst 2',
        'Kleur Lijst 2', 'Maat Lijst 2', 'EAN', 'Verkoopadviesprijs',
        'Nettoprijs', 'Matchstatus', 'Toegepaste matchregel',
        'Aantal kandidaten', 'Reden eventuele afwijking',
    ];


    // Maten die aan een kleurafkorting vast kunnen zitten: 33-201006gL.
    private const LOSSE_MATEN = [
        'XXXXL', 'XXXL', 'XXL', 'XXS', 'XL', 'XS', 'S', 'M', 'L',
        '2XL', '3XL', '4XL', '5XL', '6XL', '7XL', '8XL',
    ];


    private array $config;

    // Kolomnamen van de Tricorp-lijst.
    private array $kol;

    // Artikel => [nr, rij, model, kleur, maat]
    private array $lijst = [];

    // model => kleur => genormaliseerde maat => Artikel
    private array $perModel = [];

    // Alle kleuren uit de lijst en de vertaaltabel [kleur => true].
    private array $alleKleuren = [];

    // Samengestelde sleutels die meer dan één keer in de lijst staan.
    private array $dubbeleSleutels = [];

    // model => platte afkorting => kleur, geleerd uit zekere koppelingen.
    private array $geleerd = [];

    // Cache: kleur => [minimale lengte => varianten].
    private array $varianten = [];


    // MAX – Epic 3: instellingen uit config/tricorp.php; kolomnamen van de
    // lijst uit het profiel (sleutel, kleur, maat, product, inkoop, advies).
    public function __construct(?array $config = null, array $kolommen = [])
    {
        $this->config = $config ?? (array) config('tricorp', []);
        $this->kol = array_filter($kolommen) + [
            'sleutel' => 'Artikel', 'kleur' => 'Kleur', 'maat' => 'Maat',
            'product' => 'Artikelnaam', 'inkoop' => 'Nettoprijs',
            'advies' => 'Verkoopadviesprijs', 'ean' => 'EAN',
        ];
    }


    /**
     * MAX – Epic 3: alles in één keer. Geeft per artikel-id een uitkomst,
     * plus de validatie.
     *
     * @param  iterable<array<string, mixed>>  $regels  Lijst 2
     * @param  array<int|string, array<string, mixed>>  $artikelen  Lijst 1
     * @param  string|null  $leverancier  null = uit config, '' = niet filteren
     * @return array{resultaten: array, samenvatting: array}
     */
    public function koppel(
        iterable $regels,
        array $artikelen,
        ?string $leverancier = null,
    ): array {
        $this->indexeer($regels);
        $bron = $this->filter($artikelen, $leverancier);

        // Twee rondes: in de tweede tellen afkortingen mee die we in de
        // eerste ronde van zekere koppelingen hebben geleerd.
        $resultaten = array_map(fn ($rij) => $this->bepaal($rij), $bron);
        $this->leer($resultaten);
        if ($this->geleerd !== []) {
            $resultaten = array_map(fn ($rij) => $this->bepaal($rij), $bron);
        }
        foreach ($resultaten as $id => $r) {
            $resultaten[$id]['id'] = $id;
        }

        return $this->valideer($resultaten, count($bron));
    }


    // MAX – Epic 3 (stap 2): alleen artikelen van de leverancier. Zonder
    // $leverancier telt de code uit .env; staat die er niet, dan geen
    // artikelen. '' betekent: al gefilterd, alles doet mee.
    public function filter(array $artikelen, ?string $leverancier = null): array
    {
        if ($leverancier === null) {
            $leverancier = (string) ($this->config['leveranciercode'] ?? '');
            if ($leverancier === '') {
                return [];
            }
        } elseif ($leverancier === '') {
            return $artikelen;
        }

        return array_filter(
            $artikelen,
            fn ($rij) => trim((string) ($rij['Leveranciercode'] ?? ''))
                === $leverancier
        );
    }


    // MAX – Epic 3 (stap 3): zoekindex op model + kleur + maat. Een sleutel
    // die twee keer voorkomt wordt gemeld; de eerste regel telt.
    public function indexeer(iterable $regels): void
    {
        $this->lijst = $this->perModel = $this->dubbeleSleutels = [];
        $this->alleKleuren = array_fill_keys(
            array_keys((array) ($this->config['kleuren'] ?? [])), true
        );
        $nr = -1;
        foreach ($regels as $regel) {
            $nr++;
            $artikel = trim((string) ($regel[$this->kol['sleutel']] ?? ''));
            if (! preg_match('/^(\d{6})/', $artikel, $m)) {
                continue;
            }
            $kleur = trim((string) ($regel[$this->kol['kleur']] ?? ''));
            $maat = trim((string) ($regel[$this->kol['maat']] ?? ''));
            $norm = self::maat($maat);
            if (isset($this->perModel[$m[1]][$kleur][$norm])) {
                $this->dubbeleSleutels[] = $artikel;

                continue;
            }
            $this->perModel[$m[1]][$kleur][$norm] = $artikel;
            $this->alleKleuren[$kleur] = true;
            $this->lijst[$artikel] = [
                'nr' => $nr, 'rij' => $regel, 'model' => $m[1],
                'kleur' => $kleur, 'maat' => $maat,
            ];
        }
    }


    // MAX – Epic 3: regelnummer in de lijst van een Artikel (of null).
    public function regelnummer(string $artikel): ?int
    {
        return $this->lijst[$artikel]['nr'] ?? null;
    }


    /**
     * MAX – Epic 3 (stap 4 t/m 8): de uitkomst voor één Exact-artikel.
     *
     * @return array<string, mixed>
     */
    public function bepaal(array $rij): array
    {
        $code = trim((string) ($rij['Code'] ?? ''));
        $oms = (string) ($rij['Omschrijving'] ?? '');
        $alc = trim((string) ($rij['Artikelcode leverancier'] ?? ''));
        $r = [
            'rij' => $rij, 'model' => '', 'kleur_code' => '',
            'kleur_omschrijving' => '', 'kleur' => '', 'maat_code' => '',
            'maat_omschrijving' => '', 'maat' => '', 'artikel' => '',
            'status' => '', 'regels' => [], 'kandidaten' => 0,
            'redenen' => [], 'dubbel' => false, 'conflict' => false,
            'kleur_kandidaten' => [], 'kleur_meer' => false,
            'kleur_exact' => false, 'zonder_maat' => false,
        ];

        // Handmatig goedgekeurd gaat altijd voor.
        $goed = (string) ($this->config['goedgekeurd'][$code] ?? '');
        if ($goed !== '' && isset($this->lijst[$goed])) {
            $l = $this->lijst[$goed];
            $r['model'] = $l['model'];
            $r['kleur'] = $l['kleur'];
            $r['maat'] = self::maat($l['maat']);
            $r['regels'][] = 'handmatig goedgekeurd (config/tricorp.php)';

            return $this->klaar($r, 'MATCH_NORMALIZED', $goed, 1);
        }

        // Typfout: een 0 te veel (33-1020020wg.L = 102002), alleen als de
        // omschrijving de naam van dat model noemt.
        $zeven = '/(?<!\d)(\d{6})0(?!\d)/';
        if (preg_match($zeven, $code, $m) && $this->naamPast($m[1], $oms)) {
            $code = (string) preg_replace($zeven, '$1', $code, 1);
            $r['regels'][] = "modelnummer {$m[0]} met een 0 te veel";
        }

        // Stap 4: modelnummer uit Code, anders Artikelcode leverancier of
        // omschrijving. Verschillende modellen = handmatig.
        $c = $this->ontleed($code);
        $a = $alc !== '' ? $this->ontleed($alc) : null;
        $o = $this->modellen($oms);
        $alle = array_values(array_unique(array_merge(
            $c['modellen'], $a['modellen'] ?? [], $o
        )));
        $model = $c['modellen'][0] ?? $a['modellen'][0] ?? $o[0] ?? '';
        $r['model'] = $model;
        if ($model === '') {
            $r['redenen'][] = 'geen modelnummer in code, artikelcode '
                .'leverancier of omschrijving';
            if (preg_match('/\d{7,}/', $code, $m)) {
                $r['redenen'][] = "code bevat {$m[0]} (meer dan 6 cijfers)";
            }

            return $this->klaar($r, 'NO_MATCH_MODEL');
        }
        if ($c['modellen'] === []) {
            $r['regels'][] = 'model uit '
                .(($a['modellen'] ?? []) ? 'artikelcode leverancier'
                    : 'omschrijving');
        }
        if (count($alle) > 1) {
            $r['redenen'][] = 'verschillende modelnummers: '
                .implode(', ', $alle);

            return $this->klaar(
                $r, 'REVIEW_CONFLICT', '', $this->kandidaten($model)
            );
        }
        if (! isset($this->perModel[$model])) {
            $r['redenen'][] = "model $model staat niet in Lijst 2";

            return $this->klaar($r, 'NO_MATCH_MODEL');
        }

        // Stap 5: maat uit de code en uit de omschrijving.
        $omsMaat = self::maatUitOmschrijving($oms);
        [$kleurDeel, $codeMaat] = $this->kiesSplitsing($c, $model, $omsMaat);
        $r['kleur_code'] = $kleurDeel;
        $r['maat_code'] = $codeMaat;
        $r['maat_omschrijving'] = $omsMaat;
        $cm = self::maat($codeMaat);
        $om = self::maat($omsMaat);
        if ($cm !== '' && $om !== '' && $cm !== $om
            && self::isOnvolledig($cm, $om)) {
            // Code "X" of "3032", omschrijving "XL" of "30/32".
            $cm = '';
            $r['regels'][] = 'onvolledige maat aangevuld uit omschrijving';
        }
        if ($cm !== '' && $om !== '' && $cm !== $om) {
            $r['redenen'][] = "maat in code ($codeMaat) en omschrijving "
                ."($omsMaat) spreken elkaar tegen";
            $r['conflict'] = true;
        }
        $r['maat'] = $cm !== '' ? $cm : $om;
        if ($cm === '' && $om !== '') {
            $r['regels'][] = 'maat uit omschrijving';
        }

        // Stap 6: kleur.
        $this->bepaalKleur($r, $model, $kleurDeel, $oms);

        // Stap 7: artikelcode leverancier als controle.
        if ($a !== null && $a['modellen'] !== []) {
            $this->controleerArtikelcode($r, $a, $model, $alc);
        }

        // Stap 8: status.
        return $this->status($r, $model);
    }


    // MAX – Epic 3: welke kleur? Afkorting uit de code en woorden uit de
    // omschrijving, alleen kleuren die dit model echt heeft.
    private function bepaalKleur(
        array &$r,
        string $model,
        string $kleurDeel,
        string $oms,
    ): void {
        $plat = self::plat($kleurDeel);
        $uitCode = $this->kleurenUitCode($model, $kleurDeel);
        [$score, $omsExact] = $this->kleurenUitOmschrijving($oms);
        [$uitOms, $omsAlle] = $this->besteKleuren($score, $model);
        $r['kleur_omschrijving'] = implode(' / ', $uitOms);
        $r['kleur_kandidaten'] = $uitCode ?: $uitOms;
        $geleerd = $this->geleerd[$model][$plat] ?? null;

        if (count($uitCode) === 1) {
            $k = $uitCode[0];
            if ($uitOms === [] || in_array($k, $uitOms, true)) {
                $r['kleur'] = $k;
            } elseif (count($uitOms) === 1 && $this->isDeel($k, $uitOms[0])) {
                // Code "n", omschrijving "navy royal blauw".
                $r['kleur'] = $uitOms[0];
                $r['regels'][] = 'volledige kleur uit omschrijving';
            } elseif (array_filter(
                $uitOms, fn ($d) => ! $this->isDeel($d, $k)
            ) === []) {
                // Omschrijving noemt alleen een deel: "zwart" bij zg.
                $r['kleur'] = $k;
            } else {
                $r['redenen'][] = "kleur in code ($kleurDeel = $k) en "
                    .'omschrijving ('.implode(', ', $uitOms)
                    .') spreken elkaar tegen';
                $r['conflict'] = true;
            }
        } elseif (count($uitCode) > 1) {
            $samen = array_values(array_intersect($uitCode, $uitOms))
                ?: array_values(array_intersect($uitCode, $omsAlle));
            if (count($samen) === 1) {
                $r['kleur'] = $samen[0];
                $r['regels'][] = "afkorting '$kleurDeel' heeft meer "
                    .'betekenissen, omschrijving beslist';
            } elseif ($geleerd !== null && in_array($geleerd, $uitCode, true)) {
                $r['kleur'] = $geleerd;
                $r['regels'][] = "geleerde afkorting '$kleurDeel'";
            } else {
                $r['redenen'][] = "afkorting '$kleurDeel' kan zijn: "
                    .implode(', ', $uitCode);
                $r['kleur_meer'] = true;
            }
        } elseif ($plat !== '' && $geleerd !== null) {
            $r['kleur'] = $geleerd;
            $r['regels'][] = "geleerde afkorting '$kleurDeel'";
            if ($uitOms !== [] && ! in_array($geleerd, $uitOms, true)) {
                $r['redenen'][] = "geleerde kleur $geleerd past niet bij "
                    .'omschrijving ('.implode(', ', $uitOms).')';
                $r['conflict'] = true;
            }
        } elseif (count($uitOms) === 1) {
            $r['kleur'] = $uitOms[0];
            $r['regels'][] = $plat !== ''
                ? "onbekende afkorting '$kleurDeel', kleur uit omschrijving"
                : 'kleur uit omschrijving';
        } elseif (count($uitOms) > 1) {
            $r['redenen'][] = 'omschrijving past bij meer kleuren: '
                .implode(', ', $uitOms);
            $r['kleur_meer'] = true;
        } elseif ($plat === '' && count($this->perModel[$model] ?? []) === 1) {
            // Geen kleur in code of omschrijving, en het model heeft er
            // maar één (TRI-502016 = WhiteDarkgrey).
            $r['kleur'] = (string) array_key_first($this->perModel[$model]);
            $r['regels'][] = 'enige kleur van dit model';
        } else {
            $r['redenen'][] = 'kleur niet gevonden'
                .$this->voorstel($model, $kleurDeel, $oms);
        }

        // Precies: de kleurnaam uit de lijst staat letterlijk in de code of
        // de omschrijving (hoofdletters, spaties en streepjes tellen niet).
        $r['kleur_exact'] = $r['kleur'] !== '' && (
            $plat === self::plat($r['kleur'])
            || in_array($r['kleur'], $omsExact, true)
        );
        if ($r['kleur'] !== '' && ! $r['kleur_exact']
            && ! in_array('vertaaltabel kleur', $r['regels'], true)) {
            $r['regels'][] = 'vertaaltabel kleur';
        }
    }


    // MAX – Epic 3 (stap 7): Artikelcode leverancier mag alleen bevestigen.
    // Noemt hij een andere kleur of maat, dan gaat het artikel naar
    // handmatige controle.
    private function controleerArtikelcode(
        array &$r,
        array $a,
        string $model,
        string $alc,
    ): void {
        if ($a['modellen'][0] !== $model) {
            return;
        }
        // Zijn Code en omschrijving het samen eens, dan is de artikelcode
        // leverancier vaak gekopieerd van een andere maat of kleur
        // (TRI-101017w.L bij alle maten): melden, geen conflict.
        $omsMaat = self::maat($r['maat_omschrijving']);
        $maatZeker = $omsMaat !== ''
            && self::maat($r['maat_code']) === $omsMaat;
        $codeKleur = $this->kleurenUitCode($model, $r['kleur_code']);
        $kleurZeker = count($codeKleur) === 1
            && $codeKleur[0] === $r['kleur']
            && in_array(
                $r['kleur'], explode(' / ', $r['kleur_omschrijving']), true
            );
        $maat = self::maat($a['maat']);
        if ($maat !== '' && $r['maat'] !== '' && $maat !== $r['maat']) {
            $r['redenen'][] = "artikelcode leverancier ($alc) noemt maat "
                .$a['maat'].($maatZeker ? ' (code en omschrijving niet)' : '');
            $r['conflict'] = $r['conflict'] || ! $maatZeker;
        }
        $kleuren = $this->kleurenUitCode($model, $a['kleur']);
        if (count($kleuren) === 1 && $r['kleur'] !== ''
            && $kleuren[0] !== $r['kleur']
            && ! $this->isDeel($kleuren[0], $r['kleur'])) {
            $r['redenen'][] = "artikelcode leverancier ($alc) noemt kleur "
                .$kleuren[0]
                .($kleurZeker ? ' (code en omschrijving niet)' : '');
            $r['conflict'] = $r['conflict'] || ! $kleurZeker;
        }
        if (isset($this->lijst[$alc])) {
            $r['regels'][] = 'artikelcode leverancier bevestigt';
        }
    }


    // MAX – Epic 3 (stap 8): status kiezen. Tegenstrijdig gaat voor alles.
    private function status(array $r, string $model): array
    {
        $kleuren = $r['kleur'] !== '' ? [$r['kleur']] : $r['kleur_kandidaten'];
        $aantal = $this->kandidaten($model, $kleuren, $r['maat']);
        if ($r['conflict']) {
            return $this->klaar($r, 'REVIEW_CONFLICT', '', $aantal);
        }
        if ($r['kleur_meer']) {
            return $this->klaar($r, 'REVIEW_MULTIPLE', '', $aantal);
        }
        if ($r['kleur'] === '') {
            return $this->klaar($r, 'REVIEW_INCOMPLETE', '', $aantal);
        }
        if ($r['maat'] === '') {
            return $this->zonderMaat($r, $model, $aantal);
        }
        $maten = $this->perModel[$model][$r['kleur']] ?? [];
        $artikel = $maten[$r['maat']] ?? '';
        if ($artikel === '' && $maten !== []) {
            // Code zegt L, de lijst kent alleen boordmaten; de omschrijving
            // noemt de echte maat: "41/5 (maat L)".
            $oms = (string) ($r['rij']['Omschrijving'] ?? '');
            $gevonden = array_values(array_filter(
                array_keys($maten),
                fn ($m) => strlen((string) $m) >= 3 && preg_match(
                    '/(?<![\w\/])'.preg_quote((string) $m, '/')
                        .'(?![\w\/])/i',
                    $oms
                )
            ));
            if (count($gevonden) === 1) {
                $r['maat'] = (string) $gevonden[0];
                $artikel = $maten[$gevonden[0]];
                $r['regels'][] = 'lijstmaat uit omschrijving';
            }
        }
        $anders = strtr($r['maat'], ['/' => '-', '-' => '/']);
        if ($artikel === '' && isset($maten[$anders])) {
            // Exact 29/32, lijst 29-32.
            $artikel = $maten[$anders];
            $r['maat'] = $anders;
            $r['regels'][] = 'maat met / of - gelijk gesteld';
        }
        if ($artikel === '' && $maten === []) {
            $r['redenen'][] = "model $model heeft geen kleur {$r['kleur']}"
                .$this->voorstel(
                    $model, $r['kleur_code'], (string) $r['rij']['Omschrijving']
                );
        } elseif ($artikel === '') {
            $r['redenen'][] = "model $model heeft geen {$r['kleur']} in "
                ."maat {$r['maat']}";
        }
        if ($artikel === '') {
            return $this->klaar($r, 'NO_MATCH_VARIANT');
        }

        $lijstMaat = $this->lijst[$artikel]['maat'];
        $exact = $r['kleur_exact'] && $r['regels'] === []
            && strtoupper($r['maat_code']) === strtoupper($lijstMaat);

        return $this->klaar(
            $r, $exact ? 'MATCH_EXACT' : 'MATCH_NORMALIZED', $artikel, 1
        );
    }


    // MAX – Epic 3: geen maat in code of omschrijving (TRI-201003-NVY).
    // Is het "kleurdeel" van de code eigenlijk een maat van dit model
    // (33-453011.M/L = M-L), dan die maat. Anders: hebben alle maten van
    // dit model in deze kleur dezelfde inkoopprijs, dan maakt de maat voor
    // de prijs niet uit en koppelen we aan de eerste maat. Verschilt de
    // prijs per maat, dan handmatig.
    private function zonderMaat(array $r, string $model, int $aantal): array
    {
        $maten = $this->perModel[$model][$r['kleur']] ?? [];
        $codeMaat = self::maat(strtr($r['kleur_code'], '/', '-'));
        if ($codeMaat !== '' && isset($maten[$codeMaat])) {
            $r['maat'] = $codeMaat;
            $r['regels'][] = 'maat uit code';

            return $this->klaar(
                $r, 'MATCH_NORMALIZED', $maten[$codeMaat], 1
            );
        }
        $prijzen = array_unique(array_map(
            fn ($artikel) => (string) Bedrag::lees(
                $this->lijst[$artikel]['rij'][$this->kol['inkoop']] ?? ''
            ),
            $maten
        ));
        if ($maten === [] || count($prijzen) !== 1 || reset($prijzen) === '') {
            $r['redenen'][] = 'geen maat in code of omschrijving'
                .($maten !== [] ? '; prijs verschilt per maat' : '');

            return $this->klaar($r, 'REVIEW_INCOMPLETE', '', $aantal);
        }
        $r['regels'][] = 'geen maat, alle maten zelfde prijs';
        $r['zonder_maat'] = true;

        return $this->klaar(
            $r, 'MATCH_NORMALIZED', (string) reset($maten), 1
        );
    }


    // MAX – Epic 3: staan alle woorden van de modelnaam uit de lijst
    // ("T-shirt Bicolor Borstzak") in de omschrijving?
    private function naamPast(string $model, string $oms): bool
    {
        $kleuren = $this->perModel[$model] ?? [];
        $maten = $kleuren !== [] ? reset($kleuren) : [];
        $artikel = $maten !== [] ? reset($maten) : null;
        $naam = $artikel !== null
            ? (string) ($this->lijst[$artikel]['rij'][$this->kol['product']]
                ?? '')
            : '';
        preg_match_all('/[a-z]{3,}/', mb_strtolower(Str::ascii($naam)), $w);
        $tekst = mb_strtolower(Str::ascii($oms));

        return $w[0] !== [] && array_filter(
            $w[0], fn ($woord) => ! str_contains($tekst, $woord)
        ) === [];
    }


    // MAX – Epic 3: uitkomst afmaken.
    private function klaar(
        array $r,
        string $status,
        string $artikel = '',
        int $kandidaten = 0,
    ): array {
        $r['status'] = $status;
        $r['artikel'] = $artikel;
        $r['kandidaten'] = $kandidaten;
        if (in_array($status, self::AUTOMATISCH, true)
            && ! in_array('handmatig goedgekeurd (config/tricorp.php)',
                $r['regels'], true)) {
            array_unshift($r['regels'], 'model + kleur + maat');
        }

        return $r;
    }


    /**
     * MAX – Epic 3 (stap 4 en 5): code ontleden in modelnummer(s), kleur-
     * afkorting en maat. 33-101001n.3XL → 101001, n, 3XL;
     * TRI-102004-DBL-KBL → 102004, DBL-KBL, geen maat; 33-201006gL → het
     * kleurdeel kan "gL" zijn of "g" met maat L (zie kiesSplitsing).
     *
     * @return array{modellen: array, kleur: string, maat: string,
     *     splitsingen: array}
     */
    public function ontleed(string $code): array
    {
        $zonder = (string) preg_replace(
            $this->config['voorvoegsels'] ?? '/^$/', '', trim($code), 1
        );
        $uit = ['modellen' => [], 'kleur' => '', 'maat' => '',
            'splitsingen' => []];
        if (! preg_match(
            '/(?<!\d)\d{6}(?!\d)/', $zonder, $m, PREG_OFFSET_CAPTURE
        )) {
            return $uit;
        }
        $uit['modellen'] = $this->modellen($zonder);
        $rest = substr($zonder, $m[0][1] + 6);

        if (str_contains($rest, '.')) {
            $punt = strrpos($rest, '.');
            $uit['maat'] = trim(substr($rest, $punt + 1));
            $uit['kleur'] = trim(substr($rest, 0, $punt), '.-/ ');
            if ($uit['kleur'] === '' && ! self::isMaat($uit['maat'])) {
                // TRI-201017.n: na de punt staat de kleur.
                [$uit['kleur'], $uit['maat']] = [$uit['maat'], ''];
            }
        } elseif (preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $rest)) {
            // Vastgeplakt: kleur met of zonder maat erachter (zg4XL).
            $uit['kleur'] = $rest;
            foreach (self::LOSSE_MATEN as $maat) {
                $lengte = strlen($rest) - strlen($maat);
                if ($lengte > 0
                    && strcasecmp(substr($rest, $lengte), $maat) === 0) {
                    $uit['splitsingen'][] = [
                        substr($rest, 0, $lengte), substr($rest, $lengte),
                    ];
                }
            }
            // Langste maat eerst: zg4XL is zg + 4XL, niet zg4 + XL.
            usort(
                $uit['splitsingen'],
                fn ($x, $y) => strlen($y[1]) <=> strlen($x[1])
            );
            if (! ctype_alpha($rest) && $uit['splitsingen'] !== []) {
                // Met een cijfer erin is het altijd kleur + maat.
                [$uit['kleur'], $uit['maat']] = $uit['splitsingen'][0];
                $uit['splitsingen'] = [];
            }
        } else {
            $uit['kleur'] = trim($rest, '.-/ ');
        }

        return $uit;
    }


    // MAX – Epic 3: bij een vastgeplakte maat (33-201006gL) de splitsing
    // kiezen die past bij de maat in de omschrijving, of anders de enige
    // waarvan de kleur bij dit model bestaat.
    private function kiesSplitsing(
        array $c,
        string $model,
        string $omsMaat,
    ): array {
        if ($c['splitsingen'] === []) {
            return [$c['kleur'], $c['maat']];
        }
        $opties = array_merge([[$c['kleur'], '']], $c['splitsingen']);
        if ($omsMaat !== '') {
            foreach ($c['splitsingen'] as [$kleur, $maat]) {
                if (self::maat($maat) === self::maat($omsMaat)) {
                    return [$kleur, $maat];
                }
            }
        }
        $passend = array_values(array_filter(
            $opties,
            fn ($o) => $this->kleurenUitCode($model, $o[0]) !== []
        ));

        return count($passend) === 1 ? $passend[0] : [$c['kleur'], ''];
    }


    // MAX – Epic 3: alle modelnummers (zes cijfers op een rij) in een
    // tekst, na de goedgekeurde vertaaltabel.
    public function modellen(string $tekst): array
    {
        preg_match_all('/(?<!\d)\d{6}(?!\d)/', $tekst, $m);
        $vertaling = (array) ($this->config['model_vertaling'] ?? []);

        return array_values(array_unique(array_map(
            fn ($model) => (string) ($vertaling[$model] ?? $model),
            $m[0]
        )));
    }


    /**
     * MAX – Epic 3 (stap 6): kleuren van dit model die bij een afkorting uit
     * de code passen: "n" → Navy, "DBL-KBL" → NavyRoyalblue.
     *
     * @return array<int, string>
     */
    public function kleurenUitCode(string $model, string $deel): array
    {
        $plat = self::plat($deel);
        if ($plat === '') {
            return [];
        }

        return array_values(array_filter(
            array_keys($this->perModel[$model] ?? []),
            fn ($kleur) => isset($this->varianten($kleur, 1)[$plat])
        ));
    }


    /**
     * MAX – Epic 3 (stap 6): kleuren in de omschrijving. We plakken 1 tot 4
     * woorden achter elkaar aan ("navy royal blauw") en zoeken die op. De
     * langste treffer wint, dus een volledige samengestelde kleur gaat voor
     * een deel ervan. We zoeken in álle bekende kleuren: noemt de
     * omschrijving een kleur die het model niet heeft ("antraciet"), dan
     * mag de afkorting uit de code dat niet overstemmen.
     *
     * @return array{0: array<string, int>, 1: array} [kleur => lengte
     *     treffer, letterlijk genoemde kleuren]
     */
    public function kleurenUitOmschrijving(string $oms): array
    {
        $woorden = preg_split(
            '/[^a-z0-9]+/', mb_strtolower(Str::ascii($oms)), -1,
            PREG_SPLIT_NO_EMPTY
        );
        $score = [];
        $exact = [];
        foreach (array_keys($this->alleKleuren) as $kleur) {
            $varianten = $this->varianten($kleur, 2);
            $naam = self::plat($kleur);
            foreach (array_keys($woorden) as $i) {
                $stuk = '';
                for ($n = 0; $n < 4 && isset($woorden[$i + $n]); $n++) {
                    $stuk .= $woorden[$i + $n];
                    if (isset($varianten[$stuk])) {
                        $score[$kleur] = max(
                            $score[$kleur] ?? 0, strlen($stuk)
                        );
                    }
                    if ($stuk === $naam) {
                        $exact[] = $kleur;
                    }
                }
            }
        }

        return [$score, array_values(array_unique($exact))];
    }


    /**
     * MAX – Epic 3 (stap 6): de beste kleuren uit de omschrijving. Kleuren
     * van dit model gaan voor. Een langere kleur die het model niet heeft,
     * wint alleen als de kleur van het model er een deel van is ("navy" bij
     * "navy royal blauw"). Heeft het model geen enkele genoemde kleur
     * ("antraciet"), dan tellen de andere kleuren.
     *
     * @param  array<string, int>  $score  kleur => lengte treffer
     * @return array{0: array, 1: array} [beste, alle genoemde]
     */
    private function besteKleuren(array $score, string $model): array
    {
        $beschikbaar = $this->perModel[$model] ?? [];
        $model = array_intersect_key($score, $beschikbaar);
        $ander = array_diff_key($score, $beschikbaar);
        $beste = fn (array $s) => $s === [] ? [] : array_keys(
            array_filter($s, fn ($lengte) => $lengte === max($s))
        );
        $uit = $beste($model) ?: $beste($ander);
        $langer = $beste($ander);
        if ($model !== [] && $ander !== [] && max($ander) > max($model)
            && array_filter($uit, fn ($k) => ! array_filter(
                $langer, fn ($l) => $this->isDeel($k, $l)
            )) === []) {
            $uit = $langer;
        }

        return [$uit, array_keys($score)];
    }


    /**
     * MAX – Epic 3: alle schrijfwijzen van een kleur uit de lijst, plat.
     * BlackGrey → blackgrey, bg, zg, zwartgrijs, zwgr, ... (delen in
     * dezelfde volgorde, nooit grijszwart).
     *
     * @return array<string, true>
     */
    private function varianten(string $kleur, int $minimaal): array
    {
        if (isset($this->varianten[$kleur][$minimaal])) {
            return $this->varianten[$kleur][$minimaal];
        }
        $tabel = array_change_key_case(
            (array) ($this->config['kleuren'] ?? [])
        );
        $woorden = function (string $naam) use ($tabel, $minimaal) {
            $lijst = array_merge(
                [self::plat($naam)],
                array_map(
                    [self::class, 'plat'],
                    (array) ($tabel[strtolower($naam)] ?? [])
                )
            );

            return array_filter(
                $lijst, fn ($w) => strlen($w) >= $minimaal
            );
        };

        $uit = $woorden($kleur);
        $delen = preg_split('/(?<=[a-z])(?=[A-Z])/', $kleur);
        if (count($delen) > 1) {
            $combinaties = [''];
            foreach ($delen as $deel) {
                $nieuw = [];
                foreach ($combinaties as $begin) {
                    foreach ($woorden($deel) as $woord) {
                        $nieuw[] = $begin.$woord;
                    }
                }
                $combinaties = $nieuw;
            }
            $uit = array_merge($uit, $combinaties);
        }

        return $this->varianten[$kleur][$minimaal] = array_fill_keys(
            $uit, true
        );
    }


    // MAX – Epic 3: is kleur $deel een deel van $geheel? Black is een deel
    // van BlackGrey, Grey is geen deel van Darkgrey.
    private function isDeel(string $deel, string $geheel): bool
    {
        $stukken = fn ($k) => preg_split('/(?<=[a-z])(?=[A-Z])/', $k);
        $d = $stukken($deel);
        $g = $stukken($geheel);
        if (count($d) >= count($g)) {
            return false;
        }
        for ($i = 0; $i + count($d) <= count($g); $i++) {
            if (array_slice($g, $i, count($d)) === $d) {
                return true;
            }
        }

        return false;
    }


    // MAX – Epic 3: aantal regels in Lijst 2 dat nog kan passen.
    private function kandidaten(
        string $model,
        array $kleuren = [],
        string $maat = '',
    ): int {
        $aantal = 0;
        foreach ($this->perModel[$model] ?? [] as $kleur => $maten) {
            if ($kleuren !== [] && ! in_array($kleur, $kleuren, true)) {
                continue;
            }
            $aantal += $maat === '' ? count($maten) : (int) isset(
                $maten[$maat]
            );
        }

        return $aantal;
    }


    // MAX – Epic 3: vage overeenkomst, alleen als voorstel voor handmatige
    // controle (nooit automatisch koppelen).
    private function voorstel(
        string $model,
        string $kleurDeel,
        string $oms,
    ): string {
        $woorden = preg_split(
            '/[^a-z0-9]+/', mb_strtolower(Str::ascii($oms)), -1,
            PREG_SPLIT_NO_EMPTY
        );
        $woorden = array_filter($woorden, fn ($w) => strlen($w) >= 3);
        $woorden[] = self::plat($kleurDeel);
        $scores = [];
        foreach (array_keys($this->perModel[$model] ?? []) as $kleur) {
            foreach ($woorden as $woord) {
                if ($woord === '') {
                    continue;
                }
                similar_text(self::plat($kleur), $woord, $procent);
                $scores[$kleur] = max($scores[$kleur] ?? 0, $procent);
            }
        }
        arsort($scores);
        $goed = array_keys(array_filter($scores, fn ($s) => $s >= 60));

        return $goed === []
            ? ''
            : '; voorstel (vaag, controleren): '
                .implode(', ', array_slice($goed, 0, 3));
    }


    // MAX – Epic 3: afkortingen leren van zekere koppelingen. Alleen per
    // model, en alleen als de afkorting steeds dezelfde kleur geeft.
    private function leer(array $resultaten): void
    {
        $gezien = [];
        foreach ($resultaten as $r) {
            $plat = self::plat($r['kleur_code']);
            if ($plat === '' || $r['kleur'] === ''
                || ! in_array($r['status'], self::AUTOMATISCH, true)) {
                continue;
            }
            $gezien[$r['model']][$plat][$r['kleur']] = true;
        }
        $this->geleerd = [];
        foreach ($gezien as $model => $afkortingen) {
            foreach ($afkortingen as $plat => $kleuren) {
                if (count($kleuren) === 1) {
                    $this->geleerd[$model][$plat] = array_key_first($kleuren);
                }
            }
        }
    }


    /**
     * MAX – Epic 3 (stap 10): dubbele koppelingen melden (niet weghalen),
     * controleren dat elk artikel één keer meedoet en tellen per status.
     */
    public function valideer(array $resultaten, int $aantalBron): array
    {
        // Een artikel zonder maat deelt zijn regel met het artikel van die
        // maat; dat is geen dubbele koppeling. Twee artikelen zonder maat
        // op dezelfde kleur wel.
        $perArtikel = [];
        foreach ($resultaten as $id => $r) {
            if (in_array($r['status'], self::AUTOMATISCH, true)) {
                $sleutel = $r['artikel']
                    .(! empty($r['zonder_maat']) ? ' (zonder maat)' : '');
                $perArtikel[$sleutel][] = $id;
            }
        }
        $dubbel = 0;
        foreach ($perArtikel as $artikel => $ids) {
            if (count($ids) < 2) {
                continue;
            }
            $dubbel++;
            foreach ($ids as $id) {
                $anderen = array_map(
                    fn ($ander) => $resultaten[$ander]['rij']['Code'] ?? '',
                    array_diff($ids, [$id])
                );
                $resultaten[$id]['dubbel'] = true;
                $resultaten[$id]['redenen'][] = "dubbele koppeling: $artikel "
                    .'hoort ook bij '.implode(', ', $anderen);
            }
        }

        $perStatus = array_fill_keys(self::STATUSSEN, 0);
        foreach ($resultaten as $r) {
            $perStatus[$r['status']]++;
        }
        $automatisch = $perStatus['MATCH_EXACT']
            + $perStatus['MATCH_NORMALIZED'];
        $totaal = count($resultaten);

        return [
            'resultaten' => $resultaten,
            'samenvatting' => [
                'bronartikelen' => $aantalBron,
                'resultaatregels' => $totaal,
                'elk_artikel_een_keer' => $totaal === $aantalBron,
                'per_status' => $perStatus,
                'automatisch' => $automatisch,
                'procent_automatisch' => $totaal > 0
                    ? round(100 * $automatisch / $totaal, 1)
                    : 0.0,
                'dubbele_koppelingen' => $dubbel,
                'dubbele_sleutels_lijst2' => $this->dubbeleSleutels,
                'geleerd' => $this->geleerd,
            ],
        ];
    }


    /**
     * MAX – Epic 3 (stap 9): tabbladen voor het Excel-rapport.
     *
     * @param  array<int, string>  $bronKolommen  kolommen van de Exact-import
     * @return array<string, array<int, array<int, mixed>>>
     */
    public function tabbladen(array $uitkomst, array $bronKolommen): array
    {
        $kop = array_merge($bronKolommen, self::EXTRA_KOLOMMEN);
        $bladen = [
            'Resultaat' => [$kop], 'Automatisch' => [$kop],
            'Handmatige controle' => [$kop], 'Niet gematcht' => [$kop],
        ];
        $gebruikt = [];
        foreach ($uitkomst['resultaten'] as $r) {
            $regel = $this->rapportRegel($r, $bronKolommen);
            $bladen['Resultaat'][] = $regel;
            $blad = match (true) {
                in_array($r['status'], self::AUTOMATISCH, true)
                    => 'Automatisch',
                str_starts_with($r['status'], 'REVIEW') =>
                    'Handmatige controle',
                default => 'Niet gematcht',
            };
            $bladen[$blad][] = $regel;
            if ($blad === 'Automatisch') {
                $gebruikt[$r['artikel']] = true;
            }
        }

        $lijstKop = [];
        foreach ($this->lijst as $l) {
            $lijstKop = array_keys($l['rij']);
            break;
        }
        $bladen['Ongebruikt Lijst 2'] = [$lijstKop];
        foreach ($this->lijst as $artikel => $l) {
            if (! isset($gebruikt[$artikel])) {
                $bladen['Ongebruikt Lijst 2'][] = array_map(
                    fn ($k) => (string) ($l['rij'][$k] ?? ''), $lijstKop
                );
            }
        }
        $bladen['Vertaaltabellen'] = $this->vertaaltabellen(
            $uitkomst['samenvatting']['geleerd']
        );
        $bladen['Samenvatting'] = $this->samenvattingBlad(
            $uitkomst['samenvatting']
        );

        return $bladen;
    }


    // MAX – Epic 3: één regel van het rapport: Exact-kolommen + uitkomst.
    private function rapportRegel(array $r, array $bronKolommen): array
    {
        $l = $this->lijst[$r['artikel']] ?? null;
        $lijst = fn (string $kol) => $l === null
            ? ''
            : (string) ($l['rij'][$this->kol[$kol]] ?? '');
        $bedrag = fn (string $kol) => $l === null
            ? ''
            : (Bedrag::lees($l['rij'][$this->kol[$kol]] ?? '') ?? '');

        return array_merge(
            array_map(fn ($k) => $r['rij'][$k] ?? '', $bronKolommen),
            [
                $r['model'], $r['kleur_code'], $r['kleur_omschrijving'],
                $r['kleur'], $r['maat_code'], $r['maat_omschrijving'],
                $r['maat'], $r['artikel'], $lijst('product'),
                $lijst('kleur'), $lijst('maat'), $lijst('ean'),
                $bedrag('advies'), $bedrag('inkoop'), $r['status'],
                implode('; ', $r['regels']), $r['kandidaten'],
                implode('; ', $r['redenen']),
            ]
        );
    }


    // MAX – Epic 3: de gebruikte vertaaltabellen, ook wat er geleerd is.
    private function vertaaltabellen(array $geleerd): array
    {
        $regels = [['Tabel', 'Van', 'Naar']];
        foreach ((array) ($this->config['kleuren'] ?? []) as $kleur => $af) {
            $regels[] = ['Kleur', implode(', ', (array) $af), $kleur];
        }
        foreach ($geleerd as $model => $afkortingen) {
            foreach ($afkortingen as $afkorting => $kleur) {
                $regels[] = ["Geleerd (model $model)", $afkorting, $kleur];
            }
        }
        $model = (array) ($this->config['model_vertaling'] ?? []);
        foreach ($model as $oud => $nieuw) {
            $regels[] = ['Modelnummer', (string) $oud, (string) $nieuw];
        }
        foreach ((array) ($this->config['goedgekeurd'] ?? []) as $c => $a) {
            $regels[] = ['Handmatig goedgekeurd', (string) $c, (string) $a];
        }
        $regels[] = ['Maat', 'XX, 2X, 2XL', 'XXL'];
        $regels[] = ['Maat', '3X, XXX, XXXL', '3XL'];
        $regels[] = ['Maat', '4X, XXXXL', '4XL (enz.)'];

        return $regels;
    }


    // MAX – Epic 3: tabblad met de tellingen.
    private function samenvattingBlad(array $s): array
    {
        $regels = [
            ['Onderdeel', 'Waarde'],
            ['Gefilterde bronartikelen', $s['bronartikelen']],
            ['Resultaatregels', $s['resultaatregels']],
            ['Elk artikel precies één keer',
                $s['elk_artikel_een_keer'] ? 'ja' : 'NEE'],
        ];
        foreach ($s['per_status'] as $status => $aantal) {
            $regels[] = [$status, $aantal];
        }
        $regels[] = ['Automatisch gekoppeld', $s['automatisch']];
        $regels[] = ['Percentage automatisch', $s['procent_automatisch']];
        $regels[] = ['Dubbele koppelingen (zelfde Artikel Lijst 2)',
            $s['dubbele_koppelingen']];
        $regels[] = ['Dubbele sleutels in Lijst 2',
            count($s['dubbele_sleutels_lijst2'])];

        return $regels;
    }


    // MAX – Epic 3 (stap 5): maat gelijk schrijven. XX/2X/2XL → XXL,
    // 3X/XXX/XXXL → 3XL, XXXXL → 4XL. Numerieke maten, lengtematen
    // (30-32) en maten met een schuine streep (37/5) blijven zoals ze zijn.
    public static function maat(string $maat): string
    {
        $maat = strtoupper((string) preg_replace('/\s+/', '', $maat));
        if (in_array($maat, ['ONESIZE', 'ONE-SIZE', 'OS'], true)) {
            return 'ONESIZE';
        }
        $delen = preg_split('/([\/-])/', $maat, -1, PREG_SPLIT_DELIM_CAPTURE);
        $xl = fn (int $n) => $n <= 1 ? 'XL' : ($n === 2 ? 'XXL' : $n.'XL');

        return implode('', array_map(function ($deel) use ($xl) {
            if (preg_match('/^(\d)XL?$/', $deel, $m)) {
                return $xl((int) $m[1]);
            }
            if (preg_match('/^(X{2,})L?$/', $deel, $m)) {
                return $xl(strlen($m[1]));
            }

            return $deel;
        }, $delen));
    }


    // MAX – Epic 3 (stap 5): is de ene maat een onvolledige versie van de
    // andere? "X" bij "XL", "3032" bij "30/32" (zonder streepje).
    private static function isOnvolledig(string $kort, string $lang): bool
    {
        $plat = fn ($m) => (string) preg_replace('/[\/-]/', '', $m);

        return $plat($kort) === $plat($lang)
            || (strlen($kort) < strlen($lang)
                && str_starts_with($lang, $kort));
    }


    // MAX – Epic 3: lijkt dit op een maat? Cijfers, S/M/L/XL-achtig of
    // one size.
    private static function isMaat(string $maat): bool
    {
        $m = self::maat($maat);

        return preg_match('/\d/', $m) === 1 || $m === 'ONESIZE'
            || preg_match('/^(XXS|XS|S|M|L|XL|XXL)$/', $m) === 1;
    }


    // MAX – Epic 3 (stap 5): maat uit de omschrijving: "... maat 3XL",
    // "maat XL-XXL", "one size".
    public static function maatUitOmschrijving(string $oms): string
    {
        if (preg_match('/\bone[\s-]?size\b/i', $oms)) {
            return 'OneSize';
        }
        $maat = '[A-Za-z0-9]+(?:[\/-][A-Za-z0-9]+)*';

        return preg_match("/\\bmaat\\s+($maat)/i", $oms, $m) ? $m[1] : '';
    }


    // MAX – Epic 3: alleen letters en cijfers, klein, zonder accenten.
    public static function plat(string $tekst): string
    {
        return PrijslijstKoppeling::plat($tekst);
    }
}
