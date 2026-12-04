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
leveranciers herkennen, onbekende leveranciers opzoeken, Blåkläder per
maat koppelen, Tricorp matchen met een status per artikel en MTS
vergelijken met Exact (een bijgewerkt Exact-bestand met Wijziging).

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
[`config/wasconnect.php:35-47`](../config/wasconnect.php#L35-L47). Het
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

[`app/Http/Controllers/PrijslijstController.php:125-155`](../app/Http/Controllers/PrijslijstController.php#L125-L155)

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

**Totaal.** Staan er meer lijsten in het overzicht, dan telt de onderste
regel **Totaal** alle kolommen bij elkaar op: hoeveel regels, hoeveel
gekoppeld, hoeveel prijsverschillen en hoeveel niet gevonden
([`resources/views/prijslijst.blade.php:100-115`](../resources/views/prijslijst.blade.php#L100-L115)):

```php
{{ $getal(array_sum(array_map(
    fn ($l) => $l['cijfers'][$cijfer],
    $lijsten
))) }}
```

Let op: hetzelfde artikel kan in twee lijsten gekoppeld zijn (Ballyclare
heeft er twee). Dan telt het in het totaal twee keer.

### 4c. Welke leverancier is dit?

[`app/Http/Controllers/PrijslijstController.php:480-506`](../app/Http/Controllers/PrijslijstController.php#L480-L506)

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
    $heeft('Maten', 'Prijs excl. BTW') => 'bestex',
    default => 'vrij',
};
```

Twee hints, net als een detective:
1. **De bestandsnaam**: staat "Havep" in "Havep prijslijst 2026.xlsx"?
2. **De kolommen**: heeft de lijst "OwnArticleNumber"? Dan is het vast
   Blåkläder.

### 4d. Slimmere koppelmethodes

Tim's methode "gelijk" werkt alleen als de codes precies hetzelfde zijn.
Bij echte leveranciers is dat vaak niet zo. Jij hebt er vijf bijgemaakt
in [`app/Services/PrijslijstKoppeling.php`](../app/Services/PrijslijstKoppeling.php):

| Methode | Voorbeeld                                       | Waar           |
|---------|-------------------------------------------------|----------------|
| begin   | Exact `BKL-175018329900b` ↔ lijst `175018329900D96` | [regel 860](../app/Services/PrijslijstKoppeling.php#L860) |
| model   | model + maat uit de code (`33-101001n.3XL`)     | [regel 825](../app/Services/PrijslijstKoppeling.php#L825) |
| kopje   | Bestex: modelcode staat in een tussenkopje      | [regel 152](../app/Services/PrijslijstKoppeling.php#L152) |
| variant | Tricorp: model + kleur + maat mét status (4g)   | [regel 231](../app/Services/PrijslijstKoppeling.php#L231) |
| modelcode | Havep: model + kleurcode + maat (4h)          | [regel 281](../app/Services/PrijslijstKoppeling.php#L281) |

Bij "model" vergelijken we ook de **kleur**. Omdat Dennis de
omschrijvingen vertaalt (`Black` → `zwart`), zoekt
[`kleurvarianten`](../app/Services/PrijslijstKoppeling.php#L983) naar
allebei.

### 4e. Ballyclare: de juiste kleur kiezen

Van Ballyclare zijn er **twee** prijslijsten:

| Lijst               | Kolommen                                       | Artikelen in Exact |
|---------------------|------------------------------------------------|--------------------|
| Haen (zorgkleding)  | Artikelnr, Kleurnr, Kleur, Product naam        | `HAE-74155-6106`   |
| Werkkleding (Engels)| Product code, Colour code, Colour, Product name | `BLY-18006-DBL-KBL` |

Het profiel kent beide. Staat er een lijstje kolomnamen, dan pakt de tool
de eerste die in het bestand staat:

[`config/wasconnect.php:199-208`](../config/wasconnect.php#L199-L208)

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
([`app/Services/PrijslijstKoppeling.php:673-745`](../app/Services/PrijslijstKoppeling.php#L673-L745)).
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

[`app/Services/PrijslijstKoppeling.php:699-706`](../app/Services/PrijslijstKoppeling.php#L699-L706)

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

[`config/wasconnect.php:101-123`](../config/wasconnect.php#L101-L123)

```php
'kleur_afkortingen' => [
    'navy' => ['dbl', 'navy', 'marine'],
    'royalblue' => ['kbl', 'rb'], 'royal' => ['kbl', 'rb'],
    'black' => ['zw', 'zwart'], 'grey' => ['gr', 'grijs'],
    // ...
],
```

"Navy / Royal Blue" past dan bij `DBL-KBL`, en niet bij `KBL-DBL`: de
volgorde telt ([`afkortingen`](../app/Services/PrijslijstKoppeling.php#L1046)).
Komt er een nieuwe afkorting bij, zet hem dan in dit lijstje.

**Kopjes tellen niet mee.** De werkkleding-lijst heeft tussenkopjes
("THE FOOD COLLECTION") en herhaalt de kopregel. Regels zonder cijfers in
de koppelkolom slaan we over
([regel 628](../app/Services/PrijslijstKoppeling.php#L628)). Zulke
lijsten zijn klein, dus ze mogen in één keer in het geheugen.

Op het scherm Prijslijst kies je bij "begin" de kolommen voor kleur,
kleurnummer en productnaam
([`resources/views/prijslijst.blade.php:160-163`](../resources/views/prijslijst.blade.php#L160-L163)).
Laat je de kleur leeg, dan werkt "begin" zoals altijd.

### 4f. Blåkläder: elke maat zijn eigen regel

In Exact staat bij Blåkläder soms de maat achter een punt:
`BL-475325169998.L`. In de prijslijst heet dat artikel `475325169998L`.
Haal je `BL-`, het streepje en de punt weg, dan zijn ze precies gelijk.

Methode "begin" keek alleen naar de cijfers vóór de punt. Dan pakten
`.L`, `.XL` en `.XXL` allemaal de **eerste** regel van dat nummer, en
kreeg de XXL misschien de prijs van de S. Nu geldt: staat er een punt in
de code, dan moet de **hele** code gelijk zijn.

[`app/Services/PrijslijstKoppeling.php:813-818`](../app/Services/PrijslijstKoppeling.php#L813-L818)

```php
$punt = strrpos($waarde, '.');
if ($methode === 'begin' && $punt !== false
    && self::isMaat(substr($waarde, $punt + 1))) {
    // Maat achter de punt: alleen de hele code telt, anders
    // pakken alle maten dezelfde regel.
    $index['volledig'][self::kaal($waarde)][] = $id;
```

Alleen als het stukje achter de punt echt een **maat** is (`L`, `3XL`,
`52`, `C50`; [`isMaat`](../app/Services/PrijslijstKoppeling.php#L527)).
Bij `BL-1466.g` is `g` een kleur, dan werkt "begin" zoals altijd.

`kaal` maakt van beide kanten hetzelfde kaartje
([`app/Services/PrijslijstKoppeling.php:915-924`](../app/Services/PrijslijstKoppeling.php#L915-L924)):

```php
$plat = self::plat((string) preg_replace(
    '/^[A-Za-z]+-/', '', trim($code)
));

return (string) preg_replace_callback(
    '/(x{2,})l$/', fn ($m) => strlen($m[1]).'xl', $plat
);
```

- `BL-`, `BLK-` of `BKL-` vooraan valt weg.
- `plat` haalt streepjes en punten weg en maakt alles klein.
- `XXXL` wordt `3xl`, dus `.3XL` in Exact past ook bij `XXXL` in de lijst.

Bij het zoeken kijken we eerst naar de hele code
([regel 860-864](../app/Services/PrijslijstKoppeling.php#L860-L864)).
Codes zonder punt (`BL-14591845-9900`) werken zoals altijd: de cijfers
zijn het begin van de lijstcode. Is de Code te kort (`BL-1466`, minder
dan 5 cijfers), dan pakken we "Artikelcode leverancier" als die wel lang
genoeg is ([regel 801-809](../app/Services/PrijslijstKoppeling.php#L801-L809)). De inkoopprijs komt uit de kolom
"Inkoop" van dezelfde regel, net als eerst.

### 4g. Tricorp: artikelen matchen met een status

Bij Tricorp bestaat de lijstcode uit **model + kleur + maat**:
`101001Navy3XL`. In Exact is dat bijvoorbeeld `33-101001n.3XL` met
"T145 T-shirt navy maat 3XL". Dat lijkt makkelijk, maar Exact is rommelig:
afkortingen (`n`, `zg`, `DBL-KBL`), maten als `2X` of `XXXL`, en soms
spreken code en omschrijving elkaar tegen.

Daarom is er een eigen machine:
[`app/Services/TricorpMatching.php`](../app/Services/TricorpMatching.php).
Die doet per artikel stap voor stap:

| Stap | Wat                                                          | Waar |
|------|--------------------------------------------------------------|------|
| 1    | Alleen Tricorp-artikelen (code uit `.env`)                   | [`filter`](../app/Services/TricorpMatching.php#L116) |
| 2    | Zoekindex op model + kleur + maat (dubbele sleutels melden)  | [`indexeer`](../app/Services/TricorpMatching.php#L137) |
| 3    | Code ontleden: model (6 cijfers), kleurafkorting, maat       | [`ontleed`](../app/Services/TricorpMatching.php#L580) |
| 4    | Maat gelijk schrijven: `2X` → `XXL`, `XXXL` → `3XL`          | [`maat`](../app/Services/TricorpMatching.php#L1111) |
| 5    | Kleur: afkorting uit de code + woorden uit de omschrijving   | [`bepaalKleur`](../app/Services/TricorpMatching.php#L292) |
| 6    | Artikelcode leverancier alleen als controle                  | [`controleerArtikelcode`](../app/Services/TricorpMatching.php#L383) |
| 7    | Status kiezen                                                | [`status`](../app/Services/TricorpMatching.php#L426) |
| 8    | Dubbele koppelingen melden, tellen per status                | [`valideer`](../app/Services/TricorpMatching.php#L920) |
| 9    | Excel met tabbladen                                          | [`tabbladen`](../app/Services/TricorpMatching.php#L983) |

**De status.** Elk artikel krijgt er precies één:

| Status              | Betekenis                                          | Koppelen? |
|---------------------|----------------------------------------------------|-----------|
| `MATCH_EXACT`       | Model, kleur en maat letterlijk gelijk             | ja        |
| `MATCH_NORMALIZED`  | Gelijk na vertaling (zwart → Black, XXXL → 3XL)    | ja        |
| `REVIEW_CONFLICT`   | Code, omschrijving of artikelcode spreken elkaar tegen | nee   |
| `REVIEW_MULTIPLE`   | Meer kleuren mogelijk (`g` = greymel of geel?)     | nee       |
| `REVIEW_INCOMPLETE` | Te weinig info, bijvoorbeeld geen maat             | nee       |
| `NO_MATCH_MODEL`    | Model staat niet in de lijst                       | nee       |
| `NO_MATCH_VARIANT`  | Model wel, maar deze kleur/maat niet               | nee       |

Alleen de eerste twee worden gekoppeld. Twijfel? Dan **nooit** gokken.

[`app/Services/TricorpMatching.php:430-441`](../app/Services/TricorpMatching.php#L430-L441)

```php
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
```

Een tegenstrijdigheid gaat dus vóór alles: ook als kleur en maat verder
mooi passen, gaat het artikel naar handmatige controle.

**Geen maat.** Staat er geen maat in de code (`TRI-201003-NVY`), dan kijkt
[`zonderMaat`](../app/Services/TricorpMatching.php#L498) eerst of het
"kleurdeel" eigenlijk een maat is: `33-453011.M/L` is maat `M-L`. Zo
niet, dan kijken we naar de prijs
([`app/Services/TricorpMatching.php:510-527`](../app/Services/TricorpMatching.php#L510-L527)):

```php
$prijzen = array_unique(array_map(
    fn ($artikel) => (string) Bedrag::lees(
        $this->lijst[$artikel]['rij'][$this->kol['inkoop']] ?? ''
    ),
    $maten
));
if ($maten === [] || count($prijzen) !== 1 || reset($prijzen) === '') {
    // ... REVIEW_INCOMPLETE ...
}
$r['regels'][] = 'geen maat, alle maten zelfde prijs';
```

Hebben **alle** maten van die kleur dezelfde inkoopprijs, dan maakt de
maat voor de prijs niet uit: we koppelen aan de eerste maat. Verschilt de
prijs per maat, dan blijft het handmatig. Zo'n artikel deelt zijn regel
met het artikel van die maat; dat telt niet als dubbele koppeling.

**Artikelcode leverancier gekopieerd.** In Exact staat soms bij alle
maten dezelfde artikelcode leverancier (`TRI-101017w.L` bij de XL, XXL en
5XL). Zijn Code en omschrijving het samen eens, dan melden we dat, maar is
het geen conflict
([`app/Services/TricorpMatching.php:392-409`](../app/Services/TricorpMatching.php#L392-L409)).
Staat de maat alleen in de Code, dan wél.

**Kleuren.** Een afkorting kan meer betekenen: `g` is greymel bij het
ene model en geel bij het andere. Daarom kijken we alleen naar kleuren
die het model **echt** heeft in de lijst. Noemt de omschrijving een
kleur, dan beslist die. De volgorde telt: `zwart-grijs` is BlackGrey,
`grijs-zwart` is GreyBlack. Noemt de omschrijving een kleur die het model
niet heeft ("sweater antraciet" met code `a` = army), dan koppelen we
niet.

**Hulp uit de omschrijving.** Soms staat het antwoord niet in de code,
maar wel in de omschrijving:

- **Een 0 te veel**: `33-1020020wg.L` heeft 7 cijfers. Model `102002`
  heet in de lijst "T-shirt Bicolor Borstzak", en precies die woorden
  staan in de omschrijving. Dan lezen we 102002
  ([`app/Services/TricorpMatching.php:207-213`](../app/Services/TricorpMatching.php#L207-L213)).
  Noemt de omschrijving iets anders, dan niet.
- **Boordmaat**: in de code staat `L`, maar de lijst kent bij overhemden
  alleen boordmaten. De omschrijving "white 41/5 (maat L)" noemt de echte
  maat: 41/5 ([`app/Services/TricorpMatching.php:444-461`](../app/Services/TricorpMatching.php#L444-L461)).
- **Maar één kleur**: `TRI-502016` noemt geen kleur, maar het model heeft
  er in de lijst maar één (WhiteDarkgrey). Dan is het die
  ([`app/Services/TricorpMatching.php:357-361`](../app/Services/TricorpMatching.php#L357-L361)).

De 0 te veel in code
([`app/Services/TricorpMatching.php:207-213`](../app/Services/TricorpMatching.php#L207-L213)):

```php
// Typfout: een 0 te veel (33-1020020wg.L = 102002), alleen als de
// omschrijving de naam van dat model noemt.
$zeven = '/(?<!\d)(\d{6})0(?!\d)/';
if (preg_match($zeven, $code, $m) && $this->naamPast($m[1], $oms)) {
    $code = (string) preg_replace($zeven, '$1', $code, 1);
    $r['regels'][] = "modelnummer {$m[0]} met een 0 te veel";
}
```

**Leren.** Na een eerste ronde kijken we welke afkortingen zeker bleken
(`gb` was bij model 102002 steeds GreyBlack). In een tweede ronde tellen
die mee
([`app/Services/TricorpMatching.php:98-104`](../app/Services/TricorpMatching.php#L98-L104)):

```php
// Twee rondes: in de tweede tellen afkortingen mee die we in de
// eerste ronde van zekere koppelingen hebben geleerd.
$resultaten = array_map(fn ($rij) => $this->bepaal($rij), $bron);
$this->leer($resultaten);
if ($this->geleerd !== []) {
    $resultaten = array_map(fn ($rij) => $this->bepaal($rij), $bron);
}
```

**Instellingen.** Alle vertaaltabellen staan in
[`config/tricorp.php`](../config/tricorp.php): de kleurafkortingen,
goedgekeurde vervangende modelnummers (`model_vertaling`) en met de hand
goedgekeurde koppelingen (`goedgekeurd`). Keurt iemand een twijfelgeval
goed, zet het dan daar; de volgende keer gaat het vanzelf.

**Op het scherm.** Het profiel Tricorp gebruikt methode `variant`
([`app/Services/PrijslijstKoppeling.php:231`](../app/Services/PrijslijstKoppeling.php#L231)).
Op het scherm Prijslijst staan dus alleen de zekere koppelingen. Met de
knop **Matchrapport (Excel)**
([`resources/views/prijslijst.blade.php:313-323`](../resources/views/prijslijst.blade.php#L313-L323))
download je het hele rapport
([`app/Http/Controllers/PrijslijstController.php:326-357`](../app/Http/Controllers/PrijslijstController.php#L326-L357)),
met tabbladen Resultaat, Automatisch, Handmatige controle, Niet gematcht,
Ongebruikt Lijst 2, Vertaaltabellen en Samenvatting.

Met de echte lijsten (december 2026): 922 van de 1000 Tricorp-artikelen
gaan automatisch (92%), zonder dubbele koppelingen. De oude methode
"model" koppelde er 658, en ook twijfelgevallen.

### 4h. Meer koppelingen: Havep, MTS, Bestex en Tricorp

We hadden te weinig koppelingen. Per leverancier zat er iets anders
dwars. Met de echte lijsten (december 2026):

| Leverancier | Eerst | Nu  | Van        |
|-------------|-------|-----|------------|
| Tricorp     | 771   | 922 | 1000       |
| Havep       | 60    | 178 | 216        |
| MTS         | 146   | 169 | 296        |
| Bestex      | 17    | 35  | 39         |
| Blåkläder   | 36    | 38  | 46         |

Wat overblijft hebben we ook op **omschrijving** gezocht in de lijsten.
Bijna alles daarvan staat echt niet in de lijst (oude of uitlopende
artikelen, huur, logo's, schoenen), of is echt twijfel (zie het
matchrapport). Wat we wél vonden, staat hieronder als regel, zodat het
de volgende keer vanzelf gaat.
Tricorp staat in 4g.

**Havep: methode `modelcode`.** De Havep-code in de lijst is een rijtje
van model + kwaliteit + kleurcode + maat: `40145395106-2XL`. In Exact
staat `35-40145chg.L` met "charcoal (C520)" in de omschrijving. Elk
artikel zoekt zelf de regel met **hetzelfde model en dezelfde maat**
([`app/Services/PrijslijstKoppeling.php:281-337`](../app/Services/PrijslijstKoppeling.php#L281-L337)).
Dan beslist de kleur
([`app/Services/PrijslijstKoppeling.php:420-441`](../app/Services/PrijslijstKoppeling.php#L420-L441)):

```php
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
```

- Staat de kleurcode in de omschrijving (`(C520)`) of in de code
  (`35-2163470.48` = model 2163, kleur 470), dan telt die het zwaarst.
  Noemt de omschrijving een **andere** kleurcode, dan nooit.
- Kleurafkortingen in de code tellen ook: `HVP-2725-DBL` = marine,
  `DGR` = charcoal, `KBL-DBL` = korenblauw/marine (volgorde telt).
- Anders de kleurnaam, maar alleen als **los geheel**
  ([`losseKleur`](../app/Services/PrijslijstKoppeling.php#L486)):
  "charcoal" past niet in "zand/charcoal", want dat is een andere kleur.
  Een korte afkorting (`dbl`, `ma`) moet een heel woord zijn, anders
  zit "ma" in "maat".
- Andere namen voor dezelfde kleur komen uit `kleur_afkortingen`
  ([`synoniemen`](../app/Services/PrijslijstKoppeling.php#L509)):
  "navy" in Exact = "marine" in de lijst.
- Een samengestelde kleur mag ook als afkortingen in de omschrijving
  staan: "Werkbroek Shift KP ZW/GR" = zwart/charcoal. Havep Shift heeft
  geen grijs, dus `GR` is daar charcoal. Heeft een model allebei, dan
  is het twijfel.
- Een kleurcode tussen haakjes zonder C (`(EZP)`) telt ook, maar alleen
  als het model die kleurcode echt heeft.
- `HVP-2090.550`: na de punt staat geen maat maar kleurcode 550 (wit).
  Dat geloven we alleen als het model die kleurcode heeft.
- Twee kleuren even goed? Dan koppelen we niet.

**Havep zonder maat.** Veel Havep-artikelen hebben geen maat in de code
(`HVP-2725-DBL`). In de lijst heeft elke kleur twee prijzen: één voor de
gewone maten en een hogere voor de grote maten. In Exact staat de gewone
prijs. Is de kleur zeker, dan pakken we de regel met de prijs die de
**meeste** maten hebben
([`app/Services/PrijslijstKoppeling.php:464-475`](../app/Services/PrijslijstKoppeling.php#L464-L475)):

```php
// Zonder maat: de prijs van de meeste maten; gelijk = de laagste.
$prijzen = array_count_values(array_map(
    fn ($nr) => $prijsVan[$nr], $winnaars
));
```

**MTS: andere schrijfwijzen.** Bij MTS staat in "Artikelcode
leverancier" soms een voorvoegsel: `34-120214` of `AZ-456120`. In de
lijst staat `120214`. Vindt "gelijk" niks, dan proberen we andere
schrijfwijzen van de code
([`app/Services/PrijslijstKoppeling.php:789-800`](../app/Services/PrijslijstKoppeling.php#L789-L800)):

```php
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
```

Welke schrijfwijzen? Dat zie je in
[`reservecodes`](../app/Services/PrijslijstKoppeling.php#L936)
([`app/Services/PrijslijstKoppeling.php:945-952`](../app/Services/PrijslijstKoppeling.php#L945-L952)):

```php
$uit = [$kaal];
if (preg_match('/^[a-z]{1,2}(\d{5,})$/', $kaal, $m)
    || preg_match('/^(\d{5,})[a-z]$/', $kaal, $m)) {
    $uit[] = $m[1];
}
if (ctype_digit($kaal) && strlen($kaal) >= 5) {
    $uit[] = 'p'.$kaal;
}
```

- Letters ervoor: `H437112` → `437112` (Kompatto, zelfde prijs).
- Eén letter erachter: `34-441104B (bruikleen)` → `441104`.
- Een P ervoor in de lijst: `Tork-420601` → `P420601`.

We vonden deze door de omschrijvingen naast elkaar te leggen. Andere
MTS-artikelen lijken soms op een lijstregel, maar met een ander nummer
(`HA60165` ↔ `120065`). Die koppelen we **niet** zelf: dat is gokken.

**Bestex: de eigen code achter de regel.** Veel Bestex-regels hebben
achteraan een eigen code: "Foodbroek wit - FKBM6535-240-WIT". In Exact
staat `BSX-1004` met als "Artikelcode leverancier" `FKBM6535-240-WIT`.
Zijn die precies gelijk, dan is het die regel
([`app/Services/PrijslijstKoppeling.php:577-580`](../app/Services/PrijslijstKoppeling.php#L577-L580)):

```php
foreach ($regels as $nr => $r) {
    if ($r['eigen'] !== '' && $r['eigen'] === $alcPlat) {
        return $nr;
    }
```

Anders telt het stuk vóór het eerste streepje (`WBC6040` uit
`WBC6040-NAVY`) als model, en de rest helpt bij de kleur. Is dat model
gelijk, dan hoeft de productnaam niet te kloppen ("Am. Overall" in Exact,
"Tuinoverall" in de lijst). Een samengestelde kleur mag als afkortingen:
`FLGRN/ZW` = "flessengroen-zwart"
([`app/Services/PrijslijstKoppeling.php:559`](../app/Services/PrijslijstKoppeling.php#L559)). Het profiel
Bestex wordt nu ook herkend aan de kolommen "Maten" en "Prijs excl. BTW"
(4c).

**Op het scherm.** Bij methode `modelcode` kies je de kolommen voor maat,
kleur en kleurcode
([`resources/views/prijslijst.blade.php:156-159`](../resources/views/prijslijst.blade.php#L156-L159)).

### 4i. Vergelijking met Exact (MTS)

Wasconnect wil de MTS-lijst en Exact naast elkaar leggen en een
**bijgewerkt Exact-bestand** terugkrijgen. Daarvoor is de knop
**Vergelijking met Exact (Excel)**. Je ziet hem bij lijsten met methode
"Code is gelijk" en een leverancierscode, zoals MTS
([`resources/views/prijslijst.blade.php:325-337`](../resources/views/prijslijst.blade.php#L325-L337)).
De knop roept
[`app/Http/Controllers/PrijslijstController.php:360-392`](../app/Http/Controllers/PrijslijstController.php#L360-L392)
aan; het echte werk zit in
[`app/Services/LeverancierVergelijking.php`](../app/Services/LeverancierVergelijking.php).

**Koppelen gaat op nummer, nooit alleen op omschrijving**
([`zoekNummer`](../app/Services/LeverancierVergelijking.php#L204)):

1. "Artikelcode leverancier" in Exact is precies het nummer uit de lijst.
2. Anders: het nummer staat in de code na een voorvoegsel (`34-120214`,
   `AZ-456004`, `H437112`). Dat geloven we alleen als de omschrijving
   minstens één productwoord deelt met de lijst.

Elk artikel krijgt een **Wijziging** met een **Toelichting**:

| Wijziging    | Wanneer                                                    |
|--------------|------------------------------------------------------------|
| `GEEN`       | Klopt al, of huur/bruikleen dat niet in de lijst staat     |
| `BIJGEWERKT` | Artikelcode leverancier ingevuld/verbeterd of nieuwe prijs |
| `NIEUW`      | Alleen in de lijst: voorstel met code en omschrijving      |
| `NAVRAGEN`   | Twijfel: niet in de lijst, of iets wijkt af                |

**Wanneer navragen?** Dat kijkt
[`afwijkingen`](../app/Services/LeverancierVergelijking.php#L246)
na. Exact en de lijst moeten hetzelfde zeggen over:

- **lagen** (`2L` = "2 laags"),
- **verpakking** (`20 x 160 st`; maten als `40 x 40 cm` tellen niet),
- **papiersoort** (CEL, RW, RN),
- **kleur** (wit = white),
- **eenheid** (Exact `ds` tegen "p/pak" in de lijst).

Zegt de lijst `*BA*` of "UIT ASS.", dan melden we dat ook.

**De prijs** nemen we alleen over als er niets afwijkt
([`app/Services/LeverancierVergelijking.php:316-326`](../app/Services/LeverancierVergelijking.php#L316-L326)):

```php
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
```

Een prijs per kg ("Doos a 10 kg" voor € 1,90) of meer dan 30% verschil
gaat dus nooit vanzelf. Staat er geen prijs in de lijst, dan blijft de
oude staan. De omschrijving in Exact overschrijven we nooit.

**Alleen in de lijst**
([`nieuw`](../app/Services/LeverancierVergelijking.php#L334)):

- Voorgestelde code = het nummer van de leverancier (zoals bij `230013`).
  Bestaat die code al in Exact, dan laten we hem leeg.
- De omschrijving wordt uitgeschreven: `CEL 2L` → "Cellulose 2-laags".
- `*BA*` of "UIT ASS.": niet aanmaken, wel melden.
- Lijkt het op een Exact-artikel dat niet in de lijst staat (dezelfde
  productwoorden én dezelfde prijs of bijna hetzelfde nummer: `CLR1` /
  `CLR1L`), dan is het NAVRAGEN. Zo maken we geen dubbel artikel.

**Het Excel-bestand**
([`tabbladen`](../app/Services/LeverancierVergelijking.php#L593)) heeft drie tabbladen: **Exact** (dezelfde
kolommen + Wijziging en Toelichting), **Open vragen** (voor de
leverancier) en **Samenvatting**. Haal Wijziging en Toelichting weg vóór
de import in Exact, en test eerst met een paar regels.

**Instellingen** staan in
[`config/wasconnect.php:126-146`](../config/wasconnect.php#L126-L146):
de omschrijvingskolommen, de prijsgrens (30%), de afkortingen, de
eenheden, de woorden voor "uit assortiment" en wat huur is.

Met de echte lijsten (december 2026): 296 MTS-artikelen in Exact, 99
bijgewerkt, 36 geen wijziging, 31 nieuw en 175 navragen. 90 artikelcodes
uit Exact staan niet in de MTS-lijst; dat staat als vraag in het bestand.

---

## 5. Epic 3: onbekende leveranciers

### Onbekende leveranciers opzoeken

[`app/Http/Controllers/ArtikelController.php:178-196`](../app/Http/Controllers/ArtikelController.php#L178-L196)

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
| `tests/Feature/PrijslijstTest.php:129`   | 60.000 + 12.000 regels tegelijk, totaal, overnemen. |
| `tests/Feature/PrijslijstTest.php:198`   | Kapot bestand: de rest gaat door.              |
| `tests/Feature/PrijslijstTest.php:214`   | Bestex (kopje), Tricorp (kleur), Blåkläder (begin). |
| `tests/Feature/PrijslijstTest.php:346`   | Blåkläder met maat: hele code gelijk, elke maat eigen prijs. |
| `tests/Feature/PrijslijstTest.php:390`   | Havep: kleurcode, zand/charcoal ≠ charcoal, navy = marine, zonder maat, ZW/GR, `.550`. |
| `tests/Feature/PrijslijstTest.php:448`   | MTS: zonder voorvoegsel (`34-120214`), `H437112`, `441104B`, `P420601`. |
| `tests/Feature/PrijslijstTest.php:487`   | Bestex: eigen code achter de regel = Artikelcode leverancier. |
| `tests/Feature/PrijslijstTest.php:521`   | Tricorp met methode variant, matchrapport downloaden. |
| `tests/Feature/PrijslijstTest.php:549`   | MTS: Vergelijking met Exact downloaden (3 tabbladen). |
| `tests/Feature/PrijslijstTest.php:581`   | Ballyclare/Haen: juiste kleur, ook bij verkeerd nummer. |
| `tests/Feature/PrijslijstTest.php:624`   | Ballyclare-werkkleding: afkortingen, volgorde, kopjes. |
| `tests/Unit/LeverancierVergelijkingTest.php` | GEEN, BIJGEWERKT, NIEUW en NAVRAGEN, tabbladen. |
| `tests/Unit/TricorpMatchingTest.php`     | Elke matchregel van Tricorp: status, kleur, maat, rapport, hulp uit de omschrijving. |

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
| Prijslijsten uploaden        | `app/Http/Controllers/PrijslijstController.php:104`   |
| Profiel herkennen            | `app/Http/Controllers/PrijslijstController.php:483`   |
| Matchrapport Tricorp         | `app/Http/Controllers/PrijslijstController.php:329`   |
| Vergelijking met Exact (MTS) | `app/Http/Controllers/PrijslijstController.php:364`, `app/Services/LeverancierVergelijking.php` |
| Koppelmethodes               | `app/Services/PrijslijstKoppeling.php`                |
| Blåkläder: hele code (`kaal`) | `app/Services/PrijslijstKoppeling.php:915`           |
| Havep (`modelcode`)          | `app/Services/PrijslijstKoppeling.php:281`            |
| MTS reserve zonder voorvoegsel | `app/Services/PrijslijstKoppeling.php:789`          |
| MTS andere schrijfwijzen     | `app/Services/PrijslijstKoppeling.php:936`            |
| Bestex eigen code            | `app/Services/PrijslijstKoppeling.php:559`            |
| Tricorp zonder maat          | `app/Services/TricorpMatching.php:498`               |
| Tricorp hulp uit omschrijving | `app/Services/TricorpMatching.php:207`, `:444`      |
| Tricorp matchen              | `app/Services/TricorpMatching.php`                    |
| Tricorp vertaaltabellen      | `config/tricorp.php`                                  |
| Onbekende leveranciers       | `app/Http/Controllers/ArtikelController.php:178`      |
| Layout en stijl              | `resources/views/layouts/app.blade.php`, `public/css/app.css` |
