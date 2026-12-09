# Max – Epic 1: importeren en exporteren (+ basis en Epic 3)

## Waar gaat het over?

Alles in de tool begint en eindigt bij **Exact**. Jij hebt de deur naar
binnen en de deur naar buiten gemaakt:

| User story | Wat kan de medewerker?                                          |
|------------|-----------------------------------------------------------------|
| US-1.1     | Het artikelbestand uit Exact uploaden.                          |
| US-1.2     | Het verbeterde bestand weer downloaden voor Exact.              |
| US-1.4     | Een controlerapport zien: missen er kolommen, dubbele codes?    |

Daarnaast heb je de **basis** gemaakt (layout, menu, stijl, database) en
in Epic 3 meegeholpen: meerdere grote prijslijsten tegelijk,
leveranciers herkennen, onbekende leveranciers opzoeken.

Zie de tool als een **kopieerapparaat met een gum**: jij zorgt dat het
papier erin gaat (importeren), de anderen gummen en verbeteren, en jij
zorgt dat er een nette kopie uitkomt (exporteren).

---

## 1. De basis

### 1a. Database: twee tabellen

[`database/migrations/2026_11_16_000000_create_imports_and_artikelen_tables.php:23-34`](../database/migrations/2026_11_16_000000_create_imports_and_artikelen_tables.php#L23-L34)

```php
Schema::create('artikelen', function (Blueprint $table) {
    $table->id();
    $table->foreignId('import_id')->constrained()->cascadeOnDelete();
    // Code uit Exact, wordt nooit gewijzigd.
    $table->string('code')->index();
    // De rij zoals hij binnenkwam, en na bewerken.
    $table->json('origineel');
    $table->json('huidig');
    // Kan niet geïmporteerd worden, komt op een apart tabblad.
    $table->string('nieuwe_artikelgroep')->nullable();
    $table->timestamps();
});
```

Het slimme idee: we bewaren elk artikel **twee keer**.
- `origineel` = zoals het uit Exact kwam. Daar komt niemand aan.
- `huidig` = zoals het nu is, na alle verbeteringen.

Zo kunnen we later precies zien wat er veranderd is. `json` betekent dat
de hele rij (alle 37 kolommen) in één vakje past.

Het vakje `nieuwe_artikelgroep` is later weer weggehaald, omdat Exact de
artikelgroep niet via import kan wijzigen. Dat doet een tweede migratie:

[`database/migrations/2026_11_27_000000_drop_nieuwe_artikelgroep_from_artikelen.php:13-18`](../database/migrations/2026_11_27_000000_drop_nieuwe_artikelgroep_from_artikelen.php#L13-L18)

```php
public function up(): void
{
    Schema::table('artikelen', function (Blueprint $table) {
        $table->dropColumn('nieuwe_artikelgroep');
    });
}
```

Heb je de database al? Draai dan `php artisan migrate`.

### 1b. Het Artikel-model

[`app/Models/Artikel.php:21-37`](../app/Models/Artikel.php#L21-L37)

```php
// MAX – Epic 1: huidige waarde van een veld als nette tekst.
public function veld(string $naam): string
{
    return trim((string) ($this->huidig[$naam] ?? ''));
}


// MAX – Epic 1: past één veld aan. Code mag nooit gewijzigd worden.
public function zet(string $veld, mixed $waarde): void
{
    if ($veld === 'Code') {
        return;
    }
    $rij = $this->huidig;
    $rij[$veld] = $waarde;
    $this->huidig = $rij;
}
```

- `veld('Omschrijving')` – lees een vakje. Bestaat het niet, dan krijg je
  een lege tekst in plaats van een foutmelding.
- `zet('Omschrijving', '...')` – schrijf een vakje. De **Code** is
  heilig: die kan nooit veranderd worden, want daarmee herkent Exact het
  artikel.

Iedereen in het team gebruikt deze twee.

### 1c. Wat is er veranderd?

[`app/Models/Artikel.php:45-61`](../app/Models/Artikel.php#L45-L61)

```php
public function wijzigingen(): array
{
    $uit = [];
    foreach ($this->huidig as $veld => $nieuw) {
        $oud = $this->origineel[$veld] ?? '';
        $isPrijs = str_contains(mb_strtolower($veld), 'prijs')
            && Bedrag::lees($nieuw) !== null;
        $zelfde = $isPrijs
            ? Bedrag::gelijk($oud, $nieuw)
            : trim((string) $oud) === trim((string) $nieuw);
        if (! $zelfde) {
            $uit[] = ['veld' => $veld, 'oud' => $oud, 'nieuw' => $nieuw];
        }
    }

    return $uit;
}
```

Leg `origineel` en `huidig` naast elkaar, vakje voor vakje. Bij prijzen
vergelijken we als bedrag (`12.5` = `12,50`), anders als tekst. Wat
anders is, komt in het lijstje.

### 1d. Altijd het laatste bestand

[`app/Models/Import.php:24-28`](../app/Models/Import.php#L24-L28)

```php
// MAX – Epic 1: de tool werkt altijd met het laatst geïmporteerde bestand.
public static function huidige(): ?self
{
    return static::latest('id')->first();
}
```

En in de basis-controller een hulpje dat iedereen gebruikt:

[`app/Http/Controllers/Controller.php:12-16`](../app/Http/Controllers/Controller.php#L12-L16)

```php
// MAX – Epic 1: huidige import; zonder import terug naar Importeren.
protected function import(): Import
{
    return Import::huidige() ?? abort(redirect()->route('import.create'));
}
```

Is er nog geen bestand? Dan stuurt `abort(redirect(...))` je meteen
terug naar Importeren. Zo hoeft niet elke functie dat zelf te checken.

### 1e. Layout, menu en stijl

- Header met het geladen bestand en het menu met de 4 stappen:
  [`resources/views/layouts/app.blade.php:14-47`](../resources/views/layouts/app.blade.php#L14-L47)
- Groene en rode briefjes (meldingen/fouten):
  [`resources/views/layouts/app.blade.php:50-60`](../resources/views/layouts/app.blade.php#L50-L60)
- Alle kleuren staan als variabelen bovenaan de CSS, met een donkere
  versie voor dark mode:
  [`public/css/app.css:5-43`](../public/css/app.css#L5-L43)

### 1f. Bedragen lezen

[`app/Services/Bedrag.php:10-21`](../app/Services/Bedrag.php#L10-L21)

```php
public static function lees(mixed $waarde): ?float
{
    if (is_int($waarde) || is_float($waarde)) {
        return (float) $waarde;
    }
    $tekst = preg_replace('/[€\s]/u', '', trim((string) $waarde));
    if (str_contains($tekst, ',')) {
        $tekst = str_replace(['.', ','], ['', '.'], $tekst);
    }

    return is_numeric($tekst) ? (float) $tekst : null;
}
```

Nederlanders schrijven `€ 1.234,56`, computers willen `1234.56`.
1. Euroteken en spaties weg.
2. Staat er een komma? Dan zijn de punten duizendtallen (weg) en is de
   komma de decimaal (wordt een punt).
3. Is het nu een getal? Dan krijg je het getal, anders `null`.

`toon` doet het omgekeerde en `gelijk` vergelijkt op de cent
([regel 25-37](../app/Services/Bedrag.php#L25-L37)).

---

## 2. Importeren (US-1.1, US-1.4)

### 2a. Excel lezen

[`app/Services/Bestand.php:21-48`](../app/Services/Bestand.php#L21-L48)

```php
public static function lees(string $pad, array $verplicht = []): array
{
    ini_set('memory_limit', '512M');
    $blad = IOFactory::load($pad)->getActiveSheet();
    $bereik = 'A1:'.$blad->getHighestDataColumn()
        .$blad->getHighestDataRow();
    $raster = $blad->rangeToArray($bereik, null, true, false, false);

    $kopIndex = 0;
    foreach (array_slice($raster, 0, 15) as $i => $regel) {
        if ($verplicht && ! array_diff($verplicht, self::cellen($regel))) {
            $kopIndex = $i;
            break;
        }
    }
    // ... rijen maken met de kolomnamen als sleutel ...
```

1. Open het Excel-bestand (met de bibliotheek PhpSpreadsheet).
2. Lees alleen het stuk waar echt iets in staat.
3. Zoek in de eerste 15 regels de **kopregel**: de regel waarin "Code"
   en "Omschrijving" staan. Soms zet Exact er een titel boven.
4. Maak van elke regel een lijstje `['Code' => '...', 'Omschrijving' =>
   '...']`. Zo herkennen we kolommen aan hun **naam**, niet aan de
   letter. Staat Omschrijving in kolom C of in kolom F, maakt niet uit.

### 2b. Opslaan in de database

[`app/Http/Controllers/ImportController.php:50-73`](../app/Http/Controllers/ImportController.php#L50-L73)

```php
DB::transaction(function () use ($data, $naam) {
    // Eén werkbestand tegelijk; het oude vervalt.
    Import::query()->delete();
    $import = Import::create([
        'bestandsnaam' => $naam,
        'kolommen' => $data['kolommen'],
    ]);
    $nu = now();
    foreach (array_chunk($data['rijen'], 500) as $blok) {
        // ... per rij: origineel en huidig zijn eerst hetzelfde ...
        $import->artikelen()->insert($regels);
    }
});
```

- Het oude bestand gaat weg; je werkt altijd met één bestand.
- `array_chunk(..., 500)`: we stoppen de artikelen in **pakketjes van
  500** in de database. Dat is veel sneller dan één voor één.
- `DB::transaction`: alles of niks. Gaat het halverwege mis, dan blijft
  het oude bestand gewoon staan.

### 2c. Het controlerapport (US-1.4)

[`app/Http/Controllers/ImportController.php:81-88`](../app/Http/Controllers/ImportController.php#L81-L88)

```php
return redirect()->route('import.create')->with('rapport', [
    'bestand' => $naam,
    'aantal' => count($codes),
    'ontbreekt' => array_values(array_diff($verwacht, $kolommen)),
    'onbekend' => array_values(array_diff($kolommen, $verwacht)),
    'dubbel' => count($codes) - count(array_unique($codes)),
    'zonder_code' => count(array_keys($codes, '', true)),
]);
```

| Getal          | Hoe?                                                       |
|----------------|------------------------------------------------------------|
| `ontbreekt`    | Kolommen die we verwachten maar niet in het bestand staan. |
| `onbekend`     | Kolommen in het bestand die we niet kennen.                |
| `dubbel`       | Aantal codes min aantal **unieke** codes.                  |
| `zonder_code`  | Hoeveel regels een lege code hebben.                       |

De verwachte 37 kolommen staan in
[`config/wasconnect.php:34-46`](../config/wasconnect.php#L34-L46). Het
rapport wordt getoond op
[`resources/views/importeren.blade.php:29-72`](../resources/views/importeren.blade.php#L29-L72).

---

## 3. Exporteren (US-1.2)

[`app/Http/Controllers/ExportController.php:52-76`](../app/Http/Controllers/ExportController.php#L52-L76)

```php
$blad = [$kolommen];
$log = [['Code', 'Veld', 'Oud', 'Nieuw']];
foreach ($import->artikelen()->orderBy('id')->get() as $artikel) {
    $rij = $artikel->huidig;
    $wijzigingen = $artikel->wijzigingen();
    if (! $alleenGewijzigd || $wijzigingen !== []) {
        $blad[] = array_map(
            fn ($k) => self::vinkje($rij[$k] ?? ''), $kolommen
        );
    }
    foreach ($wijzigingen as $w) {
        $log[] = [
            $artikel->code, $w['veld'],
            self::vinkje($w['oud']), self::vinkje($w['nieuw']),
        ];
    }
}
```

**Vinkjes worden "ja".** Exact zet een vinkje (Inkoop, Verkoop,
Voorraad, Ordergestuurd, Deelbaar, Webwinkel) als de letter `V` in het
bestand. In de export maken we daar het woord `ja` van. Alleen een vakje
met precies `V` verandert; `VH` (btw-code) blijft gewoon `VH`:
[`app/Http/Controllers/ExportController.php:80-85`](../app/Http/Controllers/ExportController.php#L80-L85)

```php
private static function vinkje(mixed $waarde): mixed
{
    return is_string($waarde) && trim($waarde) === 'V' ? 'ja' : $waarde;
}
```

De test staat in `tests/Feature/ExportTest.php`.

Het Excel-bestand krijgt twee tabbladen:

1. **Artikelen** – precies dezelfde kolommen in dezelfde volgorde als
   de import. Daardoor kan het zo terug naar Exact.
2. **Wijzigingen** – een logboek: welke code, welk veld, oud, nieuw.

Een tabblad voor nieuwe artikelgroepen is er niet meer: Exact kan de
artikelgroep niet via import wijzigen. De tool laat het voorstel alleen
zien op het scherm Artikelen.

Het vinkje "Alleen gewijzigde artikelen" laat ongewijzigde regels weg.

Het Excel-bestand schrijven we **zelf**, regel voor regel naar schijf:
[`app/Services/Bestand.php:389-447`](../app/Services/Bestand.php#L389-L447).
Eerst deden we dat met PhpSpreadsheet, maar die houdt elk vakje als
los object in het geheugen. Bij 8.000+ artikelen × 28 kolommen raakte
het geheugen op ("Allowed memory size exhausted"). Een xlsx is gewoon
een **zip met XML**, dus elk tabblad gaat als XML-bestand de zip in
([`schrijfBlad`, regel 464](../app/Services/Bestand.php#L464)).

Bij het schrijven blijven codes **tekst**, anders maakt Excel van
`00123` het getal `123`:
[`app/Services/Bestand.php:489-503`](../app/Services/Bestand.php#L489-L503)

```php
if (is_int($waarde) || (is_float($waarde) && is_finite($waarde))) {
    return "<c r=\"$ref\"><v>".var_export($waarde, true).'</v></c>';
}

return "<c r=\"$ref\" t=\"inlineStr\"><is><t xml:space=\"preserve\">"
    .self::xml((string) $waarde).'</t></is></c>';
```

Getallen worden een getal-vakje, al het andere een tekst-vakje. De test
staat in `tests/Unit/BestandSchrijfTest.php`.

---

## 4. Epic 3: grote prijslijsten

### 4a. Heel grote bestanden lezen zonder te ontploffen

Een prijslijst kan een miljoen regels hebben. Alles tegelijk inlezen
past niet in het geheugen. Daarom lees je **regel voor regel**, net als
een lopende band.

[`app/Services/Bestand.php:60-95`](../app/Services/Bestand.php#L60-L95)

```php
public static function doorloop(
    string $pad,
    string $extensie,
    callable $perRij,
): array {
    // ...
    $extensie = strtolower($extensie);
    if (in_array($extensie, ['csv', 'txt'], true)) {
        self::doorloopCsv($pad, $geef);
    } elseif ($extensie !== 'xlsx' || ! self::doorloopXlsx($pad, $geef)) {
        // Oud .xls, of een xlsx die we niet zelf kunnen openen.
        self::doorloopExcel($pad, $geef);
    }
    $kop ??= self::kiesKop($buffer, $perRij);

    return self::namen($kop);
}
```

Drie soorten bestanden, drie manieren:

| Soort  | Hoe                                                      | Waar        |
|--------|----------------------------------------------------------|-------------|
| CSV    | Regel voor regel; raadt zelf `;` `,` of tab              | regel 99    |
| XLSX   | Een xlsx is een **zip met XML**; we lezen de XML stroom  | regel 136   |
| XLS    | Via PhpSpreadsheet in blokken van 50.000 regels          | regel 305   |

De kopregel kiezen we uit de eerste 15 regels: de regel met de meeste
gevulde vakjes ([regel 360](../app/Services/Bestand.php#L360)).

### 4b. Uploaden: elke lijst één keer inlezen

[`app/Http/Controllers/PrijslijstController.php:123-153`](../app/Http/Controllers/PrijslijstController.php#L123-L153)

```php
foreach ($request->file('bestanden') as $bestand) {
    $naam = $bestand->getClientOriginalName();
    $id = strtolower((string) Str::ulid());
    $pad = "prijslijsten/$id.jsonl";
    // ...
    $schrijf = function (array $rij) use ($uit, &$aantal) {
        // ... elke regel als één regel JSON in het bestand ...
        $aantal++;
    };

    try {
        $kolommen = Bestand::doorloop(
            $bestand->getRealPath(),
            $bestand->getClientOriginalExtension(),
            $schrijf
        );
    } catch (\Throwable $e) {
        // ... kapot bestand: foutmelding, en door met de volgende ...
    }
```

- Tot 20 bestanden tegelijk.
- Elke lijst wordt **één keer** gelezen en opgeslagen als `.jsonl`
  (één regel JSON per prijsregel). Daarna hoeft het trage Excel-bestand
  nooit meer open.
- Is één bestand kapot? Dan krijg je daarvoor een melding, en de rest
  gaat gewoon door.

### 4c. Welke leverancier is dit?

[`app/Http/Controllers/PrijslijstController.php:398-420`](../app/Http/Controllers/PrijslijstController.php#L398-L420)

```php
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
    // ...
    default => 'vrij',
};
```

Twee hints, net als een detective:
1. **De bestandsnaam**: staat "Havep" in "Havep prijslijst 2026.xlsx"?
2. **De kolommen**: heeft de lijst "OwnArticleNumber"? Dan is het vast
   Blåkläder.

### 4d. Slimmere koppelmethodes

Tim's methode "gelijk" werkt alleen als de codes precies hetzelfde zijn.
Bij echte leveranciers is dat vaak niet zo. Jij hebt er drie bijgemaakt
in [`app/Services/PrijslijstKoppeling.php`](../app/Services/PrijslijstKoppeling.php):

| Methode | Voorbeeld                                       | Waar           |
|---------|-------------------------------------------------|----------------|
| begin   | Exact `BKL-175018329900b` ↔ lijst `175018329900D96` | regel 459  |
| model   | `33-101001n.3XL` ↔ model 101001 + kleur + maat | regel 474     |
| kopje   | Bestex: modelcode staat in een tussenkopje      | regel 127     |

Bij "model" vergelijken we ook de **kleur**. Omdat Dennis de
omschrijvingen vertaalt (`Black` → `zwart`), zoekt
[`kleurvarianten`](../app/Services/PrijslijstKoppeling.php#L531) naar
allebei.

### 4e. Ballyclare: de juiste kleur kiezen

Van Ballyclare zijn er **twee** prijslijsten:

| Lijst               | Kolommen                                       | Artikelen in Exact |
|---------------------|------------------------------------------------|--------------------|
| Haen (zorgkleding)  | Artikelnr, Kleurnr, Kleur, Product naam        | `HAE-74155-6106`   |
| Werkkleding (Engels)| Product code, Colour code, Colour, Product name | `BLY-18006-DBL-KBL` |

Het profiel kent beide. Staat er een lijstje kolomnamen, dan pakt de tool
de eerste die in het bestand staat:

[`config/wasconnect.php:160-169`](../config/wasconnect.php#L160-L169)

```php
'ballyclare' => $profiel([
    'naam' => 'Ballyclare', 'methode' => 'begin',
    'sleutel' => ['Artikelnr', 'Product code'],
    'veld' => 'Artikelcode leverancier',
    'kleur' => ['Kleur', 'Colour'],
    'kleurnr' => ['Kleurnr', 'Colour code'],
    'product' => ['Product naam', 'Product name'],
    'inkoop' => ['HAEN A (50%)', 'AA-4640'],
    'advies' => ['Adviesprijs', 'RRP'],
]),
```

In beide lijsten staat één artikelnummer meerdere keren, één regel per
kleur. "begin" koppelt alleen op het nummer, dus dan pakt elk artikel de
**eerste** regel, ook als dat de verkeerde kleur is.

Heeft het profiel een kleurkolom, dan draaien we het om: elk artikel
zoekt **zelf** de regel die het best past
([`app/Services/PrijslijstKoppeling.php:302-374`](../app/Services/PrijslijstKoppeling.php#L302-L374)).
Elke regel krijgt punten:

| Wat past?                                              | Punten |
|--------------------------------------------------------|--------|
| Nummer uit "Artikelcode leverancier" (`18006/480`)     | 4      |
| Nummer uit de Code (`HAE-74160-6106` → `74160`)        | 5      |
| Kleurcode als los stukje (`-6106`, `96010/854/G001`)   | 2      |
| Kleur in Code of omschrijving                          | 2      |
| ...alleen de eerste kleur past ("Zwart/Groen")         | 1      |
| Kleur staat ook in de Code zelf (`HAE-74033-NAVY`)     | +1     |
| Een woord uit de productnaam (`Milo`, `Vincent`)       | 1      |

[`app/Services/PrijslijstKoppeling.php:328-335`](../app/Services/PrijslijstKoppeling.php#L328-L335)

```php
foreach ($modellen as [$model, $waarde]) {
    if (strlen($model) >= 5 && str_starts_with($lijst, $model)) {
        $punten += $waarde;
    }
}
if ($punten === 0) {
    continue;
}
```

Zonder passend nummer nooit een koppeling. De regel met de meeste punten
wint. De Code telt iets zwaarder dan "Artikelcode leverancier", omdat dat
veld in Exact soms verkeerd is overgetypt (de Milo-jas heeft het nummer
van de Mila-jas, het T-shirt Vincent dat van de polo Aaron).

**Kleuren als afkorting.** In Exact staan kleuren als afkorting
(`DBL` = donkerblauw = navy, `KBL` = korenblauw = royal blue). Welke
afkorting bij welke kleur hoort, staat in de config:

[`config/wasconnect.php:100-109`](../config/wasconnect.php#L100-L109)

```php
'kleur_afkortingen' => [
    'navy' => ['dbl', 'navy', 'marine'],
    'royalblue' => ['kbl', 'rb'], 'royal' => ['kbl', 'rb'],
    'black' => ['zw', 'zwart'], 'grey' => ['gr', 'grijs'],
    // ...
],
```

"Navy / Royal Blue" past dan bij `DBL-KBL`, en niet bij `KBL-DBL`: de
volgorde telt ([`afkortingen`](../app/Services/PrijslijstKoppeling.php#L594)).
Komt er een nieuwe afkorting bij, zet hem dan in dit lijstje.

**Kopjes tellen niet mee.** De werkkleding-lijst heeft tussenkopjes
("THE FOOD COLLECTION") en herhaalt de kopregel. Regels zonder cijfers in
de koppelkolom slaan we over
([regel 249](../app/Services/PrijslijstKoppeling.php#L249)). Zulke
lijsten zijn klein, dus ze mogen in één keer in het geheugen.

Op het scherm Prijslijst kies je bij "begin" de kolommen voor kleur,
kleurnummer en productnaam
([`resources/views/prijslijst.blade.php:130-138`](../resources/views/prijslijst.blade.php#L130-L138)).
Laat je de kleur leeg, dan werkt "begin" zoals altijd.

---

## 5. Epic 3: onbekende leveranciers

### Onbekende leveranciers opzoeken

[`app/Http/Controllers/ArtikelController.php:182-200`](../app/Http/Controllers/ArtikelController.php#L182-L200)

```php
foreach ($this->import()->artikelen()->cursor() as $artikel) {
    $code = $artikel->veld('Leveranciercode');
    if ($code === '') {
        $zonderCode++;
    } elseif (! isset($bekend[$code])) {
        $codes[$code] = ($codes[$code] ?? 0) + 1;
    }
}
ksort($codes, SORT_NATURAL);
```

Tel per onbekende code hoeveel artikelen ermee. `SORT_NATURAL` sorteert
zoals een mens: `2, 10, 100` in plaats van `10, 100, 2`.

Het scherm is
[`resources/views/leveranciers-onbekend.blade.php`](../resources/views/leveranciers-onbekend.blade.php).
Het laat alleen zien welke codes onbekend zijn, met een link "Bekijk
artikelen" per code. **Verwijderen kan hier niet**: leveranciers pas je
aan in Exact zelf, niet via dit bestand.

---

## 6. Tests

| Test                                     | Wat wordt gecontroleerd?                       |
|------------------------------------------|------------------------------------------------|
| `tests/Feature/ExampleTest.php`          | `/` stuurt door naar Importeren.               |
| `tests/Feature/OnbekendeLeveranciersTest.php` | Alleen onbekende codes in beeld, geen verwijderen. |
| `tests/Feature/PrijslijstTest.php:129`   | 60.000 + 12.000 regels tegelijk, overnemen.    |
| `tests/Feature/PrijslijstTest.php:197`   | Kapot bestand: de rest gaat door.              |
| `tests/Feature/PrijslijstTest.php:213`   | Bestex (kopje), Tricorp (kleur), Blåkläder (begin). |
| `tests/Feature/PrijslijstTest.php:345`   | Ballyclare/Haen: juiste kleur, ook bij verkeerd nummer. |
| `tests/Feature/PrijslijstTest.php:388`   | Ballyclare-werkkleding: afkortingen, volgorde, kopjes. |

---

## Overzicht van jouw code

| Wat                          | Waar                                                  |
|------------------------------|-------------------------------------------------------|
| Database                     | `database/migrations/2026_11_*.php` (2 stuks)         |
| Artikel (`veld`, `zet`)      | `app/Models/Artikel.php:22`                           |
| Laatste import               | `app/Models/Import.php:25`, `Controller.php:13`       |
| Bedragen                     | `app/Services/Bedrag.php`                             |
| Excel/CSV lezen en schrijven | `app/Services/Bestand.php`                            |
| Importeren + rapport         | `app/Http/Controllers/ImportController.php:24`        |
| Exporteren                   | `app/Http/Controllers/ExportController.php:46`        |
| Prijslijsten uploaden        | `app/Http/Controllers/PrijslijstController.php:102`   |
| Profiel herkennen            | `app/Http/Controllers/PrijslijstController.php:398`   |
| Onbekende leveranciers       | `app/Http/Controllers/ArtikelController.php:182`      |
| Layout en stijl              | `resources/views/layouts/app.blade.php`, `public/css/app.css` |
