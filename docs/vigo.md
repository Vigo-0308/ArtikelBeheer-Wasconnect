# Vigo – Epic 4: btw-codes, prijzen en ontbrekende gegevens

## Waar gaat het over?

In Exact heeft elk artikel een **inkoopprijs**, een **verkoopprijs** en
een **btw-code voor verkoop**. Wasconnect wil dat die btw-code altijd
**VH** is (hoog tarief).

Daarnaast heeft elk artikel een **btw-code inkoop**. Welke code goed is,
hangt af van **waar de leverancier vandaan komt**: uit Nederland, uit een
ander EU-land, of van buiten de EU.

Jouw stuk zorgt voor deze dingen:

| User story | Wat kan de medewerker?                                  |
|------------|---------------------------------------------------------|
| US-4.2     | Inkoop- en verkoopprijs van een artikel aanpassen.       |
| US-4.3     | Zien welke artikelen een foute btw-code hebben.          |
| US-4.3     | Met één knop de btw-code overal op VH zetten.            |
| US-4.4     | Btw-code inkoop controleren op herkomst leverancier.     |
| US-4.4     | Met één knop de btw-code inkoop op herkomst zetten.      |
| US-4.5     | Prijzen met een percentage aanpassen voor gekozen        |
|            | artikelen, een artikelgroep of een leverancier.          |

Zie het als een juf die huiswerk nakijkt: ze zet een rode streep bij
elke foute btw-code, en ze heeft een stempel waarmee ze in één keer
alles goed kan zetten.

---

## 1. De spelregel: "btw moet VH zijn"

De regel staat niet in de code, maar in de config. Zo kan de klant hem
later zelf veranderen zonder dat er iets geprogrammeerd hoeft te worden.

[`config/wasconnect.php:179-180`](../config/wasconnect.php#L179-L180)

```php
// VIGO – Epic 4 (US-4.3): btw-code verkoop moet altijd VH zijn
'btw_verkoop' => 'VH',
```

Overal waar we "VH" nodig hebben, vragen we het op met
`config('wasconnect.btw_verkoop')`.

---

## 2. Controleren: rode melding bij een foute btw-code

Elk artikel gaat door de "controle-machine" van Dennis
(`ArtikelControle`). Jij hebt daar een stukje in gezet dat naar de
btw-code kijkt.

[`app/Services/ArtikelControle.php:55-66`](../app/Services/ArtikelControle.php#L55-L66)

```php
// VIGO – Epic 4 (US-4.3): btw-code verkoop moet VH zijn
$btw = $tekst('Btw-code: Verkoop');
$moet = $this->config['btw_verkoop'];
if ($btw === '') {
    $meldingen[] = $this->melding(
        'fout', 'btw', 'Btw-code verkoop leeg'
    );
} elseif (strtoupper($btw) !== $moet) {
    $meldingen[] = $this->melding(
        'fout', 'btw', "Btw-code verkoop is $btw, moet $moet"
    );
}
```

Stap voor stap:

1. Pak de btw-code van het artikel (`$btw`).
2. Pak wat het moet zijn (`$moet`, dus "VH").
3. Is het vakje **leeg**? → rode melding "Btw-code verkoop leeg".
4. Staat er iets anders dan VH? → rode melding "is VL, moet VH".
   `strtoupper` maakt er eerst hoofdletters van, dus "vh" telt ook als
   goed.

Het woord `'fout'` zorgt dat de melding **rood** wordt op het scherm.
Het woord `'btw'` zorgt dat het filter "Btw-code" deze artikelen kan
vinden.

---

## 3. Eén knop: overal VH

Op het scherm Artikelen staat een knop met het aantal foute artikelen
erachter.

[`resources/views/artikelen.blade.php:46-52`](../resources/views/artikelen.blade.php#L46-L52)

```blade
{{-- VIGO – Epic 4 (US-4.3): btw-code overal VH --}}
<form method="post" action="{{ route('artikelen.btw') }}">
    @csrf
    <button type="submit" @disabled(! $cijfers['btw'])>
        Btw-code verkoop overal VH ({{ $cijfers['btw'] }})
    </button>
</form>
```

- `@disabled(...)`: als er **0** foute artikelen zijn, kun je niet op de
  knop drukken. Logisch, er valt niks te verbeteren.
- `@csrf`: een geheim kaartje dat Laravel meestuurt, zodat niemand
  anders stiekem dit formulier kan versturen.

De knop stuurt je naar deze route:

[`routes/web.php:40-42`](../routes/web.php#L40-L42)

```php
// VIGO – Epic 4 (US-4.3): btw-code verkoop overal op VH zetten
Route::post('/artikelen/btw-verkoop', [Artikel::class, 'btwAlles'])
    ->name('artikelen.btw');
```

En die route roept deze functie aan:

[`app/Http/Controllers/ArtikelController.php:162-178`](../app/Http/Controllers/ArtikelController.php#L162-L178)

```php
// VIGO – Epic 4 (US-4.3): btw-code verkoop overal op VH zetten.
public function btwAlles()
{
    $code = config('wasconnect.btw_verkoop');
    $aantal = 0;
    foreach ($this->import()->artikelen()->cursor() as $artikel) {
        if (strtoupper($artikel->veld('Btw-code: Verkoop')) !== $code) {
            $artikel->zet('Btw-code: Verkoop', $code);
            $artikel->save();
            $aantal++;
        }
    }

    return back()->with(
        'melding', "Btw-code verkoop op $code gezet bij $aantal artikelen."
    );
}
```

Wat gebeurt er?

1. `$this->import()` pakt het bestand waar we nu mee werken.
2. `->cursor()` loopt de artikelen **één voor één** langs. Dat is zuinig
   met geheugen, ook bij 20.000 artikelen.
3. Is de code niet VH? Dan `zet` (aanpassen) en `save` (opslaan).
4. We tellen hoeveel we veranderd hebben.
5. `back()` stuurt je terug naar het scherm, met een groen briefje:
   "Btw-code verkoop op VH gezet bij 312 artikelen."

---

## 4. Prijzen en btw met de hand aanpassen

### 4a. Welke velden mogen aangepast worden?

Dennis heeft een lijstje gemaakt van velden die je mag aanpassen. Jij
hebt daar de prijzen en de btw-code aan toegevoegd.

[`app/Http/Controllers/ArtikelController.php:15-22`](../app/Http/Controllers/ArtikelController.php#L15-L22)

```php
// DENNIS / VIGO – Epic 2 en 4: invoerveld => Exact-veld.
private const BEWERKBAAR = [
    'omschrijving' => 'Omschrijving',
    'zoekcode' => 'Zoekcode',
    'inkoopprijs' => 'Inkoopprijs',
    'verkoopprijs' => 'Verkoopprijs',
    'btw_verkoop' => 'Btw-code: Verkoop',
];
```

Links staat de naam van het invulvakje op de website, rechts de naam
van de kolom in Exact. Alles wat **niet** in dit lijstje staat (zoals de
Code), kan niemand aanpassen.

### 4b. De invulvakjes in de tabel

[`resources/views/artikelen.blade.php:251-265`](../resources/views/artikelen.blade.php#L251-L265)

```blade
{{-- VIGO – Epic 4 (US-4.2, US-4.3): prijzen en btw-code --}}
@foreach (['inkoopprijs' => 'Inkoopprijs',
    'verkoopprijs' => 'Verkoopprijs'] as $naam => $veld)
    <td class="price num">
        <input type="text" inputmode="decimal"
            form="{{ $formulier }}" name="{{ $naam }}"
            aria-label="{{ $veld }}"
            value="{{ $bedrag($rij[$veld] ?? '') }}">
    </td>
@endforeach
<td class="btw">
    <input type="text" form="{{ $formulier }}"
        name="btw_verkoop" aria-label="Btw-code verkoop"
        value="{{ $rij['Btw-code: Verkoop'] ?? '' }}">
</td>
```

- `@foreach` maakt twee vakjes (inkoop en verkoop) met dezelfde code,
  zodat we het niet twee keer hoeven te typen.
- `inputmode="decimal"`: op een telefoon krijg je een cijfertoetsenbord.
- `$bedrag(...)` laat de prijs netjes zien als `12,50` in plaats van
  `12.5`. Dat doet `Bedrag::toon` van Max.
- `form="{{ $formulier }}"`: het vakje hoort bij de **Opslaan**-knop aan
  het eind van dezelfde regel.

De kolomkoppen staan op
[`resources/views/artikelen.blade.php:169-171`](../resources/views/artikelen.blade.php#L169-L171).

### 4c. Opslaan: is het wel een bedrag?

Als je op **Opslaan** drukt, komt alles binnen in `update`. Jouw stukje
controleert de prijzen en de btw-code.

[`app/Http/Controllers/ArtikelController.php:112-122`](../app/Http/Controllers/ArtikelController.php#L112-L122)

```php
// VIGO – Epic 4 (US-4.2): prijs is een bedrag, btw in hoofdletters
if (str_ends_with($invoer, 'prijs') && $waarde !== '') {
    $waarde = Bedrag::lees($waarde);
    if ($waarde === null) {
        return back()->withErrors([$invoer => "Vul bij $veld een "
            .'bedrag in, bijvoorbeeld 12,50.']);
    }
}
if ($invoer === 'btw_verkoop') {
    $waarde = strtoupper($waarde);
}
```

1. Eindigt de naam op "prijs" (inkoopprijs of verkoopprijs)?
2. Dan probeert `Bedrag::lees` er een getal van te maken. Dat snapt
   `12,50`, `€ 1.234,56` en `12.5`.
3. Lukt dat niet (bijvoorbeeld "abc")? Dan `null`, en de medewerker
   krijgt de melding "Vul bij Inkoopprijs een bedrag in, bijvoorbeeld
   12,50." Er wordt **niets** opgeslagen.
4. De btw-code wordt altijd hoofdletters: `vh` wordt `VH`.

---

## 5. Btw-code inkoop op basis van herkomst (US-4.4)

### 5a. De spelregel: waar komt de leverancier vandaan?

Ook deze regel staat in de config, net als "VH".

[`config/wasconnect.php:183-201`](../config/wasconnect.php#L183-L201)

```php
'herkomst' => [
    'MTS' => env('WASCONNECT_HERKOMST_MTS', 'nl'),
    'Ballyclare' => env('WASCONNECT_HERKOMST_BALLYCLARE', 'buiten-eu'),
    'Tricorp' => env('WASCONNECT_HERKOMST_TRICORP', 'nl'),
    'Blaklader' => env('WASCONNECT_HERKOMST_BLAKLADER', 'eu'),
    'Havep' => env('WASCONNECT_HERKOMST_HAVEP', 'nl'),
    'Dassy' => env('WASCONNECT_HERKOMST_DASSY', 'eu'),
    'Bestex' => env('WASCONNECT_HERKOMST_BESTEX', 'nl'),
],
'btw_inkoop' => [
    'nl' => 'IH',
    'eu' => 'ICP',
    'buiten-eu' => 'IMP',
],
```

Het zijn twee lijstjes:

1. **herkomst**: per leverancier staat er waar hij vandaan komt. Er zijn
   maar drie keuzes: `nl`, `eu` of `buiten-eu`.
2. **btw_inkoop**: per herkomst staat welke btw-code erbij hoort.

Let op: dit is een **aanname**. Wasconnect moet nog zeggen of het klopt,
en de echte codes staan in Exact. Klopt er iets niet? Pas het hier aan,
of zet het in `.env` (bijvoorbeeld `WASCONNECT_HERKOMST_MTS=eu`). Dan
hoeft er niets geprogrammeerd te worden.

### 5b. Welke code hoort bij dit artikel?

Een klein hulpje in de controle-machine zoekt het antwoord op.

[`app/Services/ArtikelControle.php:145-154`](../app/Services/ArtikelControle.php#L145-L154)

```php
// VIGO – Epic 4 (US-4.4): welke btw-code inkoop hoort bij de herkomst
// van de leverancier? Leeg als we de herkomst niet weten.
public function btwInkoop(array $rij): string
{
    $code = trim((string) ($rij['Leveranciercode'] ?? ''));
    $naam = $this->config['leveranciers'][$code] ?? '';
    $herkomst = $this->config['herkomst'][$naam] ?? '';

    return $this->config['btw_inkoop'][$herkomst] ?? '';
}
```

Het is net een speurtocht met drie stappen:

1. Leveranciercode `436` → naam `Tricorp` (lijstje van Tim).
2. Naam `Tricorp` → herkomst `nl`.
3. Herkomst `nl` → btw-code `IH`.

Weten we de leverancier niet? Dan komt er niets (`''`) uit, en doen we
ook niets. Liever niets doen dan iets fout zetten.

### 5c. Controleren: rode melding

[`app/Services/ArtikelControle.php:91-98`](../app/Services/ArtikelControle.php#L91-L98)

```php
// VIGO – Epic 4 (US-4.4): btw-code inkoop past bij de herkomst
$inkoop = $this->btwInkoop($rij);
$btwInkoop = $tekst('Btw-code inkoop');
if ($inkoop !== '' && strtoupper($btwInkoop) !== $inkoop) {
    $meldingen[] = $this->melding('fout', 'btw_inkoop',
        'Btw-code inkoop is '.($btwInkoop ?: 'leeg')
        .", moet $inkoop");
}
```

- Is de code anders dan het hulpje zegt? Dan een rode melding, zoals
  "Btw-code inkoop is IH, moet ICP".
- `?: 'leeg'` betekent: staat er niks, schrijf dan het woord "leeg".
- Het woord `'btw_inkoop'` zorgt dat het filter **Toon → Btw-code
  inkoop** deze artikelen vindt, en dat het getal "btw inkoop" bovenaan
  klopt. Daarvoor staat `'btw_inkoop'` ook in de lijstjes van Dennis
  ([`app/Http/Controllers/ArtikelController.php:46`](../app/Http/Controllers/ArtikelController.php#L46)
  en [regel 77-78](../app/Http/Controllers/ArtikelController.php#L77-L78)).

### 5d. Eén knop: btw-code inkoop op herkomst

[`resources/views/artikelen.blade.php:54-60`](../resources/views/artikelen.blade.php#L54-L60)

```blade
{{-- VIGO – Epic 4 (US-4.4): btw-code inkoop op herkomst --}}
<form method="post" action="{{ route('artikelen.btw-inkoop') }}">
    @csrf
    <button type="submit" @disabled(! $cijfers['btw_inkoop'])>
        Btw-code inkoop op herkomst ({{ $cijfers['btw_inkoop'] }})
    </button>
</form>
```

Dit werkt net als de knop "overal VH": tussen haakjes staat hoeveel
artikelen fout zijn, en bij 0 kun je niet drukken.

De routes voor deze knop en voor "prijzen in %" (hoofdstuk 6):

[`routes/web.php:45-50`](../routes/web.php#L45-L50)

```php
// VIGO – Epic 4 (US-4.4, US-4.5): btw-code inkoop op herkomst en prijzen
// procentueel aanpassen
Route::post('/artikelen/btw-inkoop', [BtwPrijs::class, 'btwInkoop'])
    ->name('artikelen.btw-inkoop');
Route::post('/artikelen/prijzen-procent', [BtwPrijs::class, 'procent'])
    ->name('artikelen.procent');
```

Beide gaan naar jouw eigen controller, `BtwPrijsController`:

[`app/Http/Controllers/BtwPrijsController.php:21-39`](../app/Http/Controllers/BtwPrijsController.php#L21-L39)

```php
public function btwInkoop()
{
    $controle = $this->controle();
    $aantal = 0;
    foreach ($this->import()->artikelen()->cursor() as $artikel) {
        $moet = $controle->btwInkoop($artikel->huidig);
        $nu = strtoupper($artikel->veld('Btw-code inkoop'));
        if ($moet !== '' && $nu !== $moet) {
            $artikel->zet('Btw-code inkoop', $moet);
            $artikel->save();
            $aantal++;
        }
    }

    return back()->with('melding',
        "Btw-code inkoop aangepast op herkomst bij $aantal artikelen.");
}
```

1. Loop alle artikelen één voor één langs (`cursor()`).
2. Vraag het hulpje welke code het moet zijn (`$moet`).
3. Weten we het, en is het nu anders? Dan aanpassen en opslaan.
4. Terug naar het scherm met een groen briefje.

---

## 6. Prijzen procentueel aanpassen (US-4.5)

Stel: Tricorp wordt 5% duurder. Dan wil je niet 1000 prijzen met de hand
aanpassen. Met dit formulier doe je het in één keer.

### 6a. Het formulier

[`resources/views/artikelen.blade.php:70-116`](../resources/views/artikelen.blade.php#L70-L116)

```blade
<form id="prijzen-procent" class="panel" method="post"
    action="{{ route('artikelen.procent') }}">
    @csrf
    {{-- ... kopje en uitleg ... --}}
    <div class="row">
        <label class="f">Percentage
            <input type="text" inputmode="decimal" name="procent"
                placeholder="bijv. 5 of -2,5" value="{{ old('procent') }}">
        </label>
        <label class="f">Prijs
            <select name="prijs">
                <option value="beide">Inkoop en verkoop</option>
                <option value="inkoop">Alleen inkoop</option>
                <option value="verkoop">Alleen verkoop</option>
            </select>
        </label>
        {{-- ... keuzelijst Artikelgroep en Leverancier ... --}}
```

Je vult in:

1. **Percentage**: `5` maakt alles 5% duurder, `-2,5` maakt het 2,5%
   goedkoper.
2. **Prijs**: inkoop, verkoop of allebei.
3. **Artikelgroep** en/of **Leverancier** (mag ook "Alle" blijven).

Alle velden staan in een `<div class="row">`. Die class zet ze netjes
**naast elkaar** op één regel, net als bij het zoekformulier.

De lijst met artikelgroepen komt uit de controller van Dennis, waar jij
één regel bij hebt gezet
([`app/Http/Controllers/ArtikelController.php:96-98`](../app/Http/Controllers/ArtikelController.php#L96-L98)).

### 6b. Artikelen aanvinken

Voor elke regel in de tabel staat nu een vinkje.

[`resources/views/artikelen.blade.php:192-197`](../resources/views/artikelen.blade.php#L192-L197)

```blade
{{-- VIGO – Epic 4 (US-4.5): artikel kiezen voor prijs in % --}}
<td>
    <input type="checkbox" form="prijzen-procent"
        name="artikelen[]" value="{{ $artikel->id }}"
        aria-label="Kies {{ $artikel->code }}">
</td>
```

- `form="prijzen-procent"`: het vinkje hoort bij het formulier van 6a,
  ook al staat het ergens anders op de pagina.
- `name="artikelen[]"`: de `[]` betekent "een lijstje". Vink je er drie
  aan, dan krijgt de controller drie nummers.
- Vinkjes werken per pagina (50 artikelen). Wil je meer? Kies dan een
  artikelgroep of leverancier.

De kolomkop met het `%`-teken staat op
[`resources/views/artikelen.blade.php:165-166`](../resources/views/artikelen.blade.php#L165-L166).

### 6c. Rekenen en opslaan

[`app/Http/Controllers/BtwPrijsController.php:42-97`](../app/Http/Controllers/BtwPrijsController.php#L42-L97)

Eerst controleren we of alles goed is ingevuld:

```php
if ($procent === null || $procent == 0 || $procent <= -100) {
    return back()->withErrors(['procent' => 'Vul een percentage in, '
        .'bijvoorbeeld 5 of -2,5.']);
}
if ($velden === null) {
    return back()->withErrors(['prijs' => 'Kies welke prijs.']);
}
if ($ids === [] && $leverancier === '' && $groep === '') {
    return back()->withErrors(['artikelen' => 'Kies eerst artikelen, '
        .'een artikelgroep of een leverancier.']);
}
```

- Geen getal, 0, of -100% of minder? Dan een melding. (-100% zou alle
  prijzen 0 maken, dat wil niemand.)
- Niets gekozen? Dan ook een melding. Zo pas je nooit per ongeluk
  **alle** 20.000 prijzen aan.

Dan het rekenwerk:

```php
$factor = 1 + $procent / 100;
// ...
foreach ($velden as $veld) {
    $oud = Bedrag::lees($artikel->huidig[$veld] ?? '');
    if ($oud !== null) {
        $artikel->zet($veld, round($oud * $factor, 2));
        $aangepast = true;
    }
}
```

1. 5% wordt de factor `1,05`. -2,5% wordt `0,975`.
2. `Bedrag::lees` (van Max) maakt van `12,50` een getal.
3. Oude prijs × factor, afgerond op 2 cijfers achter de komma (`round`).
   Dus € 12,50 + 10% = € 13,75.
4. Is een prijs leeg? Dan blijft hij leeg.

Welke velden horen bij "inkoop", "verkoop" en "beide", staat bovenaan in
`PRIJZEN`
([`app/Http/Controllers/BtwPrijsController.php:13-18`](../app/Http/Controllers/BtwPrijsController.php#L13-L18)).

Kies je artikelen **én** een leverancier, dan moet een artikel aan
allebei voldoen. Aan het eind krijg je een groen briefje, bijvoorbeeld:
"Prijzen +5% aangepast bij 1000 artikelen."

---

## 7. Testen

Alles van Epic 4 wordt getest in
[`tests/Feature/BtwPrijsTest.php`](../tests/Feature/BtwPrijsTest.php):
foute btw-code inkoop zien, de knop "op herkomst", en prijzen in % per
leverancier, per artikelgroep en voor aangevinkte artikelen. Draai ze met
`php artisan test`.

---

## Overzicht van jouw code

| Wat                          | Waar                                           |
|------------------------------|------------------------------------------------|
| Spelregel "VH"               | `config/wasconnect.php:179`                    |
| Herkomst + btw-code inkoop   | `config/wasconnect.php:183`                    |
| Controle btw-code            | `app/Services/ArtikelControle.php:55`          |
| Controle btw-code inkoop     | `app/Services/ArtikelControle.php:91`          |
| Hulpje `btwInkoop()`         | `app/Services/ArtikelControle.php:145`         |
| Knop "overal VH"             | `resources/views/artikelen.blade.php:46`       |
| Knop "inkoop op herkomst"    | `resources/views/artikelen.blade.php:54`       |
| Formulier prijzen in %       | `resources/views/artikelen.blade.php:70`       |
| Vinkjes in de tabel          | `resources/views/artikelen.blade.php:192`      |
| Route "overal VH"            | `routes/web.php:40`                            |
| Routes inkoop en prijzen %   | `routes/web.php:45`                            |
| `btwAlles()`                 | `app/Http/Controllers/ArtikelController.php:162` |
| Artikelgroepen voor %        | `app/Http/Controllers/ArtikelController.php:96`  |
| `btwInkoop()`                | `app/Http/Controllers/BtwPrijsController.php:21` |
| `procent()`                  | `app/Http/Controllers/BtwPrijsController.php:42` |
| Bewerkbare velden            | `app/Http/Controllers/ArtikelController.php:15`  |
| Invulvakjes prijs/btw        | `resources/views/artikelen.blade.php:251`      |
| Prijs controleren bij opslaan | `app/Http/Controllers/ArtikelController.php:112` |
| Tests                        | `tests/Feature/BtwPrijsTest.php`               |

## Hulpjes van anderen die je gebruikt

- `Bedrag::lees` / `Bedrag::toon` (Max) –
  [`app/Services/Bedrag.php:10`](../app/Services/Bedrag.php#L10)
- `$artikel->zet(...)` en `$artikel->veld(...)` (Max) –
  [`app/Models/Artikel.php:22-37`](../app/Models/Artikel.php#L22-L37)
- Leverancierslijst `config('wasconnect.leveranciers')` (Tim) –
  [`config/wasconnect.php:116-121`](../config/wasconnect.php#L116-L121)
- `ArtikelControle` (Dennis) –
  [`app/Services/ArtikelControle.php:30`](../app/Services/ArtikelControle.php#L30)
