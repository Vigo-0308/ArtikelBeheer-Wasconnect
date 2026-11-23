# Dennis – Epic 2: artikelen controleren en verbeteren

## Waar gaat het over?

In Exact staan duizenden artikelen, en de omschrijvingen zijn een rommeltje:
`TOILETPAPIER 2-LGS`, `Handzeep 5L`, `T-Shirt BlackLime maat l`.
Wasconnect wil dat ze er allemaal hetzelfde uitzien, en dat elk artikel
in de goede **artikelgroep** zit.

Jouw epic:

| User story | Wat kan de medewerker?                                        |
|------------|---------------------------------------------------------------|
| US-2.1     | Zien welke artikelen niet aan de spelregels voldoen.          |
| US-2.2     | Omschrijvingen aanpassen, of het voorstel van de tool nemen.  |
| US-2.3     | Een voorstel voor een nieuwe artikelgroep overnemen.          |

Zie het als een **spellingscontrole** zoals in Word: de tool zet een
kringeltje onder wat fout is, en zegt erbij hoe het wel moet. De
medewerker beslist zelf of hij het voorstel neemt.

---

## 1. De spelregels staan in de config

[`config/wasconnect.php:50-58`](../config/wasconnect.php#L50-L58)

```php
// DENNIS – Epic 2 (US-2.1, US-2.3): omschrijving en artikelgroep
'max_omschrijving' => 60,

'artikelgroepen' => [
    'Bedrijfskleding verkoop', 'Bedrijfskleding onderhoud',
    'Toilet hygiëne service', 'Toilet hygiëne verkoop',
    // ...
],
```

En de **trefwoorden** waarmee we een artikelgroep raden:

[`config/wasconnect.php:62-66`](../config/wasconnect.php#L62-L66)

```php
'groep_trefwoorden' => [
    'PBM' => '/handschoen|helm\b|veiligheidsbril|gehoor|oordop|masker'
        .'|stofkap/u',
    'Werkschoenen' => '/schoen|laars|laarzen|klomp/u',
    // ...
],
```

Staat "handschoen" in de omschrijving? Dan is het waarschijnlijk PBM.
Verderop in hetzelfde stuk staan ook de **kleurvertalingen**
(`black` → `zwart`) en de woorden die hoofdletters houden (`XL`, `LED`).

---

## 2. Het voorstel voor een omschrijving

Dit is de "spellingscontrole" zelf. Er gaat een omschrijving in, en er
komt een nette versie uit.

[`app/Services/OmschrijvingRegels.php:21-79`](../app/Services/OmschrijvingRegels.php#L21-L79)

```php
public function voorstel(?string $omschrijving): array
{
    $s = trim(preg_replace('/\s+/u', ' ', (string) $omschrijving));

    // "1L" kan 1 laags of 1 liter zijn. Dat laten we staan en melden we.
    $dubbelzinnig = (bool) preg_match(
        '/(^|[^\d.,])[123] ?[Ll]\b(?!aags)/u', $s
    );

    // 2-LGS, 2 lgs, 2LGS => 2 laags
    $s = preg_replace(
        '/\b([123])\s*-?\s*(?:lgs|laags|lg)\b\.?/iu', '$1 laags', $s
    );
    // ...
```

Het is een lopende band met stapjes. Elk stapje poetst één ding:

| Regel | Stapje                                   | Voorbeeld                         |
|-------|------------------------------------------|-----------------------------------|
| 23    | Dubbele spaties weg                      | `Allesreiniger   citroen` → `Allesreiniger citroen` |
| 26    | 1L/2L/3L onthouden (laags of liter?)     | blijft staan, wel melding         |
| 31    | Laags uitschrijven                       | `2-LGS` → `2 laags`               |
| 36    | Liter uitschrijven                       | `5L` → `5 liter`                  |
| 43    | CEL uitschrijven                         | `CEL` → `cellulose`               |
| 45    | "kleur" weghalen                         | `kleur navy` → `navy`             |
| 48    | Kleine letters (behalve codes/maten)     | `MIDA FLOW` → `mida flow`         |
| 57    | Engelse kleuren vertalen                 | `black` → `zwart`                 |
| 63    | Maat in hoofdletters                     | `maat l` → `maat L`               |
| 68    | T-shirt netjes                           | `t-shirt` → `T-shirt`             |
| 71    | Te lang? "cellulose" eruit               |                                   |
| 76    | Eerste letter hoofdletter                | `mida flow` → `Mida flow`         |

Die `/.../` dingen heten **regex**: een zoekpatroon. Bijvoorbeeld
`(ltr|lt|l)` betekent "ltr óf lt óf l".

### Wanneer blijven hoofdletters staan?

[`app/Services/OmschrijvingRegels.php:82-90`](../app/Services/OmschrijvingRegels.php#L82-L90)

```php
// DENNIS – Epic 2: merktekens, vaste woorden en codes als T25 of S3.
private function houdtHoofdletters(string $woord): bool
{
    return preg_match('/[®™]/u', $woord)
        || preg_match($this->config['behoud_hoofdletters'], $woord)
        || (preg_match('/\d/', $woord)
            && preg_match('/[A-Z]/', $woord)
            && ! preg_match('/[a-z]/', $woord));
}
```

Een woord houdt zijn hoofdletters als het een ® of ™ heeft, in het
lijstje staat (XL, LED, PBM...), of een code is met cijfers en alleen
hoofdletters (T25, S3).

### Twee kleuren aan elkaar

[`app/Services/OmschrijvingRegels.php:93-111`](../app/Services/OmschrijvingRegels.php#L93-L111)
knipt `BlackLime` in stukjes (`Black` + `Lime`), vertaalt elk stukje en
plakt ze met een `/` aan elkaar: `zwart/limoengroen`.

---

## 3. De controle-machine: meldingen per artikel

`ArtikelControle` kijkt naar één artikel en geeft een lijstje meldingen
terug. Tim en Vigo hebben er ook een stukje in gezet.

[`app/Services/ArtikelControle.php:35-53`](../app/Services/ArtikelControle.php#L35-L53)

```php
// DENNIS – Epic 2 (US-2.1): omschrijving
$omschrijving = $tekst('Omschrijving');
$voorstel = $this->regels->voorstel($omschrijving);
$lengte = mb_strlen($omschrijving);
if ($lengte > $this->config['max_omschrijving']) {
    $meldingen[] = $this->melding(
        'fout', 'omschrijving', "Omschrijving te lang ($lengte)"
    );
}
if ($voorstel['tekst'] !== $omschrijving) {
    $meldingen[] = $this->melding(
        'let-op', 'omschrijving', 'Omschrijving wijkt af van de regels'
    );
}
```

Elke melding heeft drie dingen:

| Stukje      | Voorbeeld        | Waarvoor?                                  |
|-------------|------------------|--------------------------------------------|
| soort       | `fout`, `let-op`, `info` | De kleur van het label (rood/oranje/blauw). |
| onderdeel   | `omschrijving`   | Zodat het filter ze kan vinden.            |
| tekst       | "te lang (72)"   | Wat de medewerker leest.                   |

Het stukje voor de artikelgroep staat op
[`app/Services/ArtikelControle.php:83-89`](../app/Services/ArtikelControle.php#L83-L89).

### De artikelgroep raden

[`app/Services/ArtikelControle.php:101-123`](../app/Services/ArtikelControle.php#L101-L123)

```php
public function groepVoorstel(array $rij): string
{
    $huidig = trim((string) ($rij['Artikelgroep'] ?? ''));
    $omschrijving = mb_strtolower((string) ($rij['Omschrijving'] ?? ''));
    $gevonden = '';
    foreach ($this->config['groep_trefwoorden'] as $groep => $patroon) {
        if (preg_match($patroon, $omschrijving)) {
            $gevonden = $groep;
            break;
        }
    }

    // Verkoop of service/onderhoud halen we uit de huidige groep.
    if (preg_match('/onderhoud/iu', $huidig)) {
        $gevonden = str_replace('verkoop', 'onderhoud', $gevonden);
    } elseif (preg_match('/service/iu', $huidig)) {
        $gevonden = str_replace('verkoop', 'service', $gevonden);
    }

    $bestaat = in_array($gevonden, $this->config['artikelgroepen'], true);

    return $bestaat && $gevonden !== $huidig ? $gevonden : '';
}
```

1. Loop de trefwoorden langs; de **eerste** die past wint.
2. Stond er al "onderhoud" of "service" in de oude groep? Dan nemen we
   die variant (een broek voor onderhoud blijft onderhoud).
3. Alleen een voorstel als die groep echt bestaat **en** anders is dan
   nu. Anders een lege tekst: geen voorstel.

---

## 4. Het scherm Artikelen

### 4a. Alles controleren, tellen, zoeken

[`app/Http/Controllers/ArtikelController.php:28-55`](../app/Http/Controllers/ArtikelController.php#L28-L55)

```php
public function index(Request $request)
{
    $controle = $this->controle();
    $alle = $this->import()->artikelen()->orderBy('id')->get()
        ->each(function (Artikel $a) use ($controle) {
            $a->controle = $controle->controleer(
                $a->huidig, $a->nieuwe_artikelgroep
            );
        });
    // ...
    $cijfers = [
        'artikelen' => $alle->count(),
        'meldingen' => $alle->filter(fn ($a) => $onderdelen($a))->count(),
        'omschrijving' => $tel('omschrijving'),
        // ...
    ];
```

1. Pak alle artikelen en stuur ze één voor één door de controle-machine.
2. Tel hoeveel er meldingen hebben, hoeveel een omschrijvingsfout,
   enzovoort. Dat zijn de grote getallen bovenaan.

Daarna het **zoeken en filteren**:

[`app/Http/Controllers/ArtikelController.php:61-83`](../app/Http/Controllers/ArtikelController.php#L61-L83)

```php
$tekst = mb_strtolower(implode(' ', [
    $a->veld('Code'), $a->veld('Omschrijving'),
    $a->veld('Zoekcode'), $a->veld('Barcode'),
]));
if ($zoek !== '' && ! str_contains($tekst, $zoek)) {
    return false;
}
// ...
return match ($toon) {
    'meldingen' => $onderdelen($a) !== [],
    'gewijzigd' => $a->isGewijzigd(),
    'omschrijving', 'btw', 'leverancier', 'artikelgroep'
        => in_array($toon, $onderdelen($a), true),
    default => true,
};
```

We plakken code, omschrijving, zoekcode en barcode aan elkaar en kijken
of je zoekwoord erin zit. Het `match`-menu kiest wat het filter "Toon"
doet. Tot slot verdelen we de lijst in pagina's van 50 (regel 85-89).

### 4b. Eén voorstel overnemen

[`app/Http/Controllers/ArtikelController.php:133-140`](../app/Http/Controllers/ArtikelController.php#L133-L140)

```php
public function voorstel(Artikel $artikel)
{
    $voorstel = $this->controle()->controleer($artikel->huidig)['voorstel'];
    $artikel->zet('Omschrijving', $voorstel);
    $artikel->save();

    return back();
}
```

Vraag het voorstel op, zet het in de omschrijving, opslaan, terug.

### 4c. Artikelgroep overnemen of ongedaan maken

[`app/Http/Controllers/ArtikelController.php:145-153`](../app/Http/Controllers/ArtikelController.php#L145-L153)

```php
public function groep(Request $request, Artikel $artikel)
{
    $artikel->nieuwe_artikelgroep = $request->boolean('ongedaan')
        ? null
        : ($this->controle()->groepVoorstel($artikel->huidig) ?: null);
    $artikel->save();

    return back();
}
```

De nieuwe groep komt in een **apart vakje** (`nieuwe_artikelgroep`),
omdat Exact de artikelgroep niet via import kan wijzigen. Met
"Ongedaan" maken we dat vakje weer leeg (`null`).

### 4d. Alles in één keer verbeteren

[`app/Http/Controllers/ArtikelController.php:157-171`](../app/Http/Controllers/ArtikelController.php#L157-L171)

```php
public function verbeterAlles()
{
    $controle = $this->controle();
    $aantal = 0;
    foreach ($this->import()->artikelen()->cursor() as $artikel) {
        $voorstel = $controle->controleer($artikel->huidig)['voorstel'];
        if ($voorstel !== $artikel->veld('Omschrijving')) {
            $artikel->zet('Omschrijving', $voorstel);
            $artikel->save();
            $aantal++;
        }
    }

    return back()->with('melding', "$aantal omschrijvingen verbeterd.");
}
```

Hetzelfde als 4b, maar voor álle artikelen. Alleen als het voorstel
anders is, slaan we op, en we tellen mee.

### 4e. De tabel

In [`resources/views/artikelen.blade.php`](../resources/views/artikelen.blade.php)
zie je per kolom wie wat gemaakt heeft:

| Regels   | Wat                                                    |
|----------|--------------------------------------------------------|
| 19-34    | De grote getallen bovenaan                             |
| 36-43    | Knop "Alle omschrijvingen verbeteren"                  |
| 69-102   | Zoeken en filteren                                     |
| 144-168  | Omschrijving + teller `52/60` + voorstel + Overnemen   |
| 180-215  | Artikelgroep: oud doorgestreept, nieuw, Ongedaan       |
| 233-250  | Gekleurde meldingen en de Opslaan-knop                 |
| 266      | Vorige/volgende (`partials/pager.blade.php`)           |

Een stukje uit de omschrijvingskolom:

[`resources/views/artikelen.blade.php:150-152`](../resources/views/artikelen.blade.php#L150-L152)

```blade
<span @class(['over60' => $lengte > $max])>
    {{ $lengte }}/{{ $max }}
</span>
```

`@class` zet de class `over60` (rode tekst) alleen aan als de
omschrijving langer is dan 60 tekens.

---

## 5. Kleine hulpjes

- **`controle()`** in de basis-controller maakt de controle-machine met
  de spelregels, zodat niemand dat zelf hoeft te typen:
  [`app/Http/Controllers/Controller.php:19-23`](../app/Http/Controllers/Controller.php#L19-L23).
- **Waarschuwing op Exporteren**: hoeveel artikelen nog een rode melding
  hebben:
  [`app/Http/Controllers/ExportController.php:25-31`](../app/Http/Controllers/ExportController.php#L25-L31)
  en [`resources/views/exporteren.blade.php:19-33`](../resources/views/exporteren.blade.php#L19-L33).

---

## 6. Tests

[`tests/Unit/OmschrijvingRegelsTest.php:26-52`](../tests/Unit/OmschrijvingRegelsTest.php#L26-L52)

```php
'hoofdletters' => ['MIDA FLOW', 'Mida flow'],
'laags uitschrijven' => [
    'Toiletpapier 2-LGS', 'Toiletpapier 2 laags',
],
'liter uitschrijven' => ['Handzeep 5L', 'Handzeep 5 liter'],
```

Links wat erin gaat, rechts wat eruit moet komen. Draai ze met
`php artisan test`. Gaat er een rood kruisje aan, dan heeft iemand een
spelregel kapot gemaakt.

---

## Overzicht van jouw code

| Wat                          | Waar                                                |
|------------------------------|-----------------------------------------------------|
| Spelregels                   | `config/wasconnect.php:50`                          |
| Voorstel omschrijving        | `app/Services/OmschrijvingRegels.php:21`            |
| Controle-machine             | `app/Services/ArtikelControle.php:30`               |
| Artikelgroep raden           | `app/Services/ArtikelControle.php:101`              |
| Overzicht/zoeken/filteren    | `app/Http/Controllers/ArtikelController.php:28`     |
| Opslaan                      | `app/Http/Controllers/ArtikelController.php:103`    |
| Voorstel / groep / alles     | `app/Http/Controllers/ArtikelController.php:133-171`|
| Scherm                       | `resources/views/artikelen.blade.php`               |
| Routes                       | `routes/web.php:22-31`                              |
| Tests                        | `tests/Unit/OmschrijvingRegelsTest.php`             |
