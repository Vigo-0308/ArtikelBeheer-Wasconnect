# Tim – Epic 3: leveranciers en prijslijsten

## Waar gaat het over?

Wasconnect koopt kleding en spullen bij leveranciers zoals Tricorp, MTS
en Havep. Elke leverancier stuurt een **prijslijst** (een Excel-bestand)
met hun nieuwe prijzen. Wasconnect wil weten: kloppen de prijzen in
Exact nog?

Jouw epic:

| User story | Wat kan de medewerker?                                       |
|------------|--------------------------------------------------------------|
| US-3.1     | Een prijslijst uploaden en het leveranciersprofiel kiezen.   |
| US-3.2     | Instellen hoe de lijst aan onze artikelen gekoppeld wordt.   |
| US-3.3     | Zien welke prijzen anders zijn dan in Exact.                  |
| US-3.4     | De nieuwe prijzen overnemen.                                  |

Zie het als **twee stapels kaartjes naast elkaar leggen**: links onze
artikelen, rechts de prijslijst van de leverancier. Je zoekt bij elk
kaartje het tweelingkaartje, en kijkt dan of de prijs hetzelfde is.

> Max heeft later uitgebreid dat je **meerdere** en **heel grote**
> lijsten tegelijk kunt uploaden, en heeft extra koppelmanieren gemaakt.
> Die stukken staan in [max.md](max.md).

---

## 1. Welke leveranciers kennen we?

De leverancierscodes zijn geheim-achtig en verschillen per omgeving,
daarom staan ze in `.env` en niet in de code.

[`config/wasconnect.php:6-15`](../config/wasconnect.php#L6-L15)

```php
// TIM – Epic 3: leverancierscodes staan in .env (WASCONNECT_LEV_*).
$leveranciers = [
    'MTS' => env('WASCONNECT_LEV_MTS'),
    'Ballyclare' => env('WASCONNECT_LEV_BALLYCLARE'),
    'Tricorp' => env('WASCONNECT_LEV_TRICORP'),
    // ...
];
```

Daarna draaien we het lijstje om, zodat we met een code de naam kunnen
opzoeken:

[`config/wasconnect.php:116-121`](../config/wasconnect.php#L116-L121)

```php
// TIM – Epic 3 (US-3.1): leveranciers [code => naam]; leveranciers
// zonder code in .env vallen weg.
'mts_code' => (string) env('WASCONNECT_LEV_MTS', ''),
'leveranciers' => array_flip(
    array_map('strval', array_filter($leveranciers))
),
```

- `array_filter` gooit leveranciers zonder code weg.
- `array_flip` draait om: van `['Tricorp' => '436']` naar
  `['436' => 'Tricorp']`.

---

## 2. Leveranciersprofielen

Elke leverancier maakt zijn Excel anders. Bij Tricorp heet de prijs
"Nettoprijs", bij MTS "NettoPrijs", bij Ballyclare "HAEN A (50%)". Een
**profiel** is een spiekbriefje per leverancier: "in deze kolom staat de
code, in die kolom de prijs".

[`config/wasconnect.php:127-132`](../config/wasconnect.php#L127-L132)

```php
'profielen' => [
    'tricorp' => $profiel([
        'naam' => 'Tricorp', 'methode' => 'model',
        'sleutel' => 'Artikel', 'maat' => 'Maat', 'kleur' => 'Kleur',
        'inkoop' => 'Nettoprijs', 'advies' => 'Verkoopadviesprijs',
    ]),
```

| Sleutelwoord | Betekenis                                              |
|--------------|--------------------------------------------------------|
| `sleutel`    | Kolom in de **prijslijst** waarmee we zoeken.          |
| `veld`       | Veld in **Exact** waar we mee vergelijken.             |
| `inkoop`     | Kolom met de inkoopprijs.                              |
| `advies`     | Kolom met de adviesprijs (onze verkoopprijs).          |
| `methode`    | Hoe streng het zoeken is (zie hieronder).              |

Velden die je niet invult krijgen een standaardwaarde; die staan op
[`config/wasconnect.php:22-30`](../config/wasconnect.php#L22-L30).

---

## 3. Controle in de artikellijst: is de leverancier bekend?

Ook op het scherm Artikelen kijk jij naar de leverancier. Dat zit in de
controle-machine van Dennis:

[`app/Services/ArtikelControle.php:68-81`](../app/Services/ArtikelControle.php#L68-L81)

```php
// TIM – Epic 3: leverancier controleren
$leverancier = $tekst('Leveranciercode');
$mts = $this->config['mts_code'];
if ($mts !== '' && $leverancier === $mts
    && $tekst('Artikelcode leverancier') === '') {
    $meldingen[] = $this->melding(
        'let-op', 'leverancier', 'MTS zonder artikelcode leverancier'
    );
}
if ($leverancier !== ''
    && ! isset($this->config['leveranciers'][$leverancier])) {
    $meldingen[] = $this->melding('info', 'leverancier',
        "Leverancier $leverancier niet in de lijst");
}
```

Twee regels:

1. **MTS-artikel zonder "Artikelcode leverancier"?** → oranje melding.
   Zonder die code kunnen we de MTS-prijslijst niet koppelen.
2. **Leveranciercode die we niet kennen?** → blauwe info-melding.

In de tabel laat je de naam van de leverancier zien:
[`resources/views/artikelen.blade.php:233-241`](../resources/views/artikelen.blade.php#L233-L241).

---

## 4. Het hart: prijslijst koppelen

De slimme koppel-machine is `PrijslijstKoppeling`. Je stopt er de regels
van de prijslijst, onze artikelen en een profiel in. Er komt per regel
een uitkomst uit.

### 4a. Regel voor regel

[`app/Services/PrijslijstKoppeling.php:88-120`](../app/Services/PrijslijstKoppeling.php#L88-L120)

```php
foreach ($prijsregels as $regel) {
    $sleutel = trim((string) ($regel[$instelling['sleutel']] ?? ''));
    // ... (voorvoegsel / eerste tekens) ...
    $ids = $this->zoek($regel, $sleutel, $index, $instelling, $methode);
    $inkoop = self::prijs($regel, $instelling['inkoop']);
    $advies = self::prijs($regel, $instelling['advies']);

    $nieuw = array_filter($ids, fn ($id) => ! isset($gekoppeld[$id]));
    if ($nieuw === []) {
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
```

In gewone woorden, voor elke regel uit de prijslijst:

1. Lees de code (`$sleutel`) en de twee prijzen.
2. `zoek` het tweelingkaartje bij onze artikelen.
3. Niks gevonden? Dan een uitkomst **zonder** artikel ("Niet in Exact").
4. Wel gevonden? Dan een uitkomst **met** het artikel. We onthouden in
   `$gekoppeld` dat dit artikel al een tweeling heeft. Elk artikel wordt
   maar één keer gekoppeld.

`yield` betekent: geef deze uitkomst alvast terug en ga dan pas verder.
Zo hoeft niet de hele lijst tegelijk in het geheugen.

### 4b. Zoeken: methode "gelijk"

De simpelste methode: de code in de lijst is precies hetzelfde als het
veld in Exact (hoofdletters maken niet uit).

[`app/Services/PrijslijstKoppeling.php:585-587`](../app/Services/PrijslijstKoppeling.php#L585-L587)

```php
if ($methode !== 'model') {
    return $index['sleutels'][mb_strtolower($sleutel)] ?? [];
}
```

`$index` is een soort **telefoonboek** dat we vooraf maken: per code
staat erin welk artikel erbij hoort. Opzoeken in een telefoonboek is
veel sneller dan elke keer alle artikelen langslopen.

### 4c. Prijs uit een kolom halen

[`app/Services/PrijslijstKoppeling.php:615-619`](../app/Services/PrijslijstKoppeling.php#L615-L619)

```php
// TIM – Epic 3: prijs uit een kolom van de lijst; null zonder kolom.
private static function prijs(array $regel, string $kolom): ?float
{
    return $kolom !== '' ? Bedrag::lees($regel[$kolom] ?? '') : null;
}
```

Geen kolom gekozen? Dan `null`, en die prijs wordt niet vergeleken.

### 4d. De uitkomst: wijkt de prijs af?

[`app/Services/PrijslijstKoppeling.php:413-450`](../app/Services/PrijslijstKoppeling.php#L413-L450)

```php
$wijktAf = fn (?float $prijs, string $veld) => $rij !== null
    && $prijs !== null
    && ! Bedrag::gelijk($prijs, $rij[$veld] ?? 0);

return [
    'sleutel' => $sleutel,
    'artikel_id' => $id,
    // ...
    'inkoop_lijst' => $inkoop,
    'advies_lijst' => $advies,
    'inkoop_wijkt_af' => $wijktAf($inkoop, 'Inkoopprijs'),
    'advies_wijkt_af' => $wijktAf($advies, 'Verkoopprijs'),
];
```

Een prijs "wijkt af" als:
- er een artikel gevonden is, **en**
- de lijst een prijs heeft, **en**
- die prijs niet gelijk is aan wat in Exact staat.

`Bedrag::gelijk` vergelijkt op de cent, zodat `12.5` en `12,50`
hetzelfde zijn.

---

## 5. Het scherm Prijslijst

### 5a. Tellen

[`app/Http/Controllers/PrijslijstController.php:468-494`](../app/Http/Controllers/PrijslijstController.php#L468-L494)

```php
// TIM – Epic 3 (US-3.3): tellingen voor een lijst.
private function cijfers(array $lijst, Import $import): array
{
    $c = [
        'regels' => 0, 'gekoppeld' => 0, 'verschillen' => 0,
        'niet_gevonden' => 0, 'al_gekoppeld' => 0,
    ];
    foreach ($this->regels($lijst, $import) as $regel) {
        $c['regels']++;
        if ($regel['artikel_id'] === null) {
            $c[$regel['dubbel'] ? 'al_gekoppeld' : 'niet_gevonden']++;
        } else {
            $c['gekoppeld']++;
            if ($regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af']) {
                $c['verschillen']++;
            }
        }
    }

    return $c;
}
```

Dit zijn de grote getallen bovenaan het scherm (regels, gekoppeld,
prijsverschillen, niet gevonden). Ze worden getoond op
[`resources/views/prijslijst.blade.php:259-296`](../resources/views/prijslijst.blade.php#L259-L296).

### 5b. Filteren

[`app/Http/Controllers/PrijslijstController.php:498-512`](../app/Http/Controllers/PrijslijstController.php#L498-L512)

```php
// TIM – Epic 3 (US-3.3): past de regel bij het gekozen filter?
private function past(array $regel, string $toon): bool
{
    $wijktAf = $regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af'];
    $gekoppeld = $regel['artikel_id'] !== null;

    return match ($toon) {
        'verschillen' => $wijktAf,
        'niet-gevonden' => ! $gekoppeld && ! $regel['dubbel'],
        'gelijk' => $gekoppeld && ! $wijktAf,
        default => true,
    };
}
```

`match` is een soort keuzemenu: kies je "verschillen", dan zie je alleen
regels met een afwijkende prijs, enzovoort.

### 5c. Welke kolom is de prijs?

De medewerker kan zelf kiezen welke kolom de inkoop- en adviesprijs is:
[`resources/views/prijslijst.blade.php:196-215`](../resources/views/prijslijst.blade.php#L196-L215).

### 5d. Prijzen overnemen (US-3.4)

[`app/Http/Controllers/PrijslijstController.php:266-318`](../app/Http/Controllers/PrijslijstController.php#L266-L318)

```php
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
    // ... alle artikelen aanpassen en opslaan ...
});
```

1. Alleen regels **met** een artikel, en alleen als het vinkje aan staat
   (of als je op "Alle prijsverschillen overnemen" drukte).
2. We verzamelen eerst alle wijzigingen in een lijstje.
3. `DB::transaction` slaat alles **in één keer** op. Gaat er halverwege
   iets mis, dan wordt niks opgeslagen. Alles of niks.

---

## Routes

[`routes/web.php:58-71`](../routes/web.php#L58-L71)

```php
// TIM – Epic 3 (US-3.1 t/m 3.4): prijslijsten van leveranciers
Route::prefix('prijslijst')->name('prijslijst.')->group(function () {
    Route::get('/', [Prijslijst::class, 'index'])->name('index');
    Route::get('/nieuw', [Prijslijst::class, 'nieuweProducten'])
        ->name('nieuwe');
    Route::post('/', [Prijslijst::class, 'store'])->name('store');
    Route::delete('/', [Prijslijst::class, 'destroy'])->name('destroy');
    Route::post('/instellen', [Prijslijst::class, 'instellen'])
        ->name('instellen');
    Route::post('/overnemen', [Prijslijst::class, 'overnemen'])
        ->name('overnemen');
    Route::post('/aanmaken', [Prijslijst::class, 'aanmaken'])
        ->name('aanmaken');
});
```

## 6. Eenheden en nieuwe artikelen

Bij het instellen kun je de kolommen kiezen voor de inkoopeenheid, de
omrekenfactor en de verkoopeenheid. Zo kan de lijst bijvoorbeeld aangeven
dat een doos een factor 12 heeft en de verkoopeenheid stuk is. De tool
vergelijkt deze drie gegevens met `Inkoopeenheid`,
`Inkoopeenheidsfactor` en `Eenheid` uit Exact. Bij een
afwijking kun je een nieuw artikel maken met de waarden uit de lijst.
Een niet gekoppelde regel heeft ook een knop om een artikel aan te maken.

Artikelen van de gekozen leverancier die niet in de prijslijst zijn
gekoppeld, verschijnen onder het filter **Ontbreekt bij leverancier**.

[`app/Services/PrijslijstKoppeling.php:413-497`](../app/Services/PrijslijstKoppeling.php#L413-L497)

De tabel toont de huidige en aangeleverde eenheden. Als nog geen
leverancier is gekozen, kun je dat direct bij de aanmaakknop doen. Prijzen
worden alleen via de bestaande knop overgenomen.

[`app/Http/Controllers/PrijslijstController.php:308-390`](../app/Http/Controllers/PrijslijstController.php#L308-L390)

De aanmaakknop gebruikt de geselecteerde leverancierscode en de regels
uit het geüploade bestand. De artikelcode wordt automatisch uniek gemaakt.

## 7. Nieuw aangemaakte producten terugvinden

Artikelen die via de knop **Artikel aanmaken** worden toegevoegd, krijgen
een herkenning in de database. Via het tabblad **Nieuwe aangemaakte
producten** zie je deze artikelen met hun leverancier, eenheden, factor en
inkoopprijs. Het overzicht hoort bij de huidige Exact-import.

[`app/Http/Controllers/PrijslijstController.php:103-112`](../app/Http/Controllers/PrijslijstController.php#L103-L112)

De marker staat in een eigen kolom, zodat hij niet als Exact-artikelveld
wordt geëxporteerd.

[`database/migrations/2026_12_09_000000_add_aangemaakt_via_prijslijst_to_artikelen.php`](../database/migrations/2026_12_09_000000_add_aangemaakt_via_prijslijst_to_artikelen.php)

---

## Overzicht van jouw code

| Wat                          | Waar                                                  |
|------------------------------|-------------------------------------------------------|
| Leveranciers uit `.env`      | `config/wasconnect.php:6`, `:116`                     |
| Profielen                    | `config/wasconnect.php:127`                           |
| Controle leverancier         | `app/Services/ArtikelControle.php:68`                 |
| Koppelen regel voor regel    | `app/Services/PrijslijstKoppeling.php:57`             |
| Uitkomst + afwijkende eenheid | `app/Services/PrijslijstKoppeling.php:413`           |
| Prijs uit kolom              | `app/Services/PrijslijstKoppeling.php:615`            |
| Tellen                       | `app/Http/Controllers/PrijslijstController.php:456`   |
| Filteren                     | `app/Http/Controllers/PrijslijstController.php:486`   |
| Overnemen                    | `app/Http/Controllers/PrijslijstController.php:252`   |
| Nieuw artikel maken          | `app/Http/Controllers/PrijslijstController.php:308`   |
| Nieuw-producten-tab          | `app/Http/Controllers/PrijslijstController.php:103`    |
| Scherm                       | `resources/views/prijslijst.blade.php`                |
| Nieuw-productenscherm        | `resources/views/prijslijst-nieuwe.blade.php`         |
| Routes                       | `routes/web.php:58`                                   |
