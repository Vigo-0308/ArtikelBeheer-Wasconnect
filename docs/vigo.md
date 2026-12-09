# Vigo – Epic 4: btw-codes, prijzen en ontbrekende gegevens

## Waar gaat het over?

In Exact heeft elk artikel een **inkoopprijs**, een **verkoopprijs** en
een **btw-code voor verkoop**. Wasconnect wil dat die btw-code altijd
**VH** is (hoog tarief).

Daarnaast heeft elk artikel een **btw-code inkoop**. Welke code goed is,
hangt af van **uit welk land de leverancier komt**: uit Nederland, uit
een ander EU-land, of van buiten de EU.

Epic 4 heeft deze user stories:

| User story | Wat kan de medewerker?                                    |
|------------|-----------------------------------------------------------|
| US-4.1     | Per leverancier zien uit welk land hij komt.              |
| US-4.2     | Zien welke btw-code inkoop niet past bij het land, en     |
|            | die aanpassen.                                            |
| US-4.3     | Losse artikelen, een artikelgroep of een leverancier      |
|            | kiezen om de prijzen van aan te passen.                   |
| US-4.4     | Prijzen met een percentage verhogen of verlagen, en oud   |
|            | en nieuw vergelijken.                                     |
| US-4.5     | Filteren op artikelen met een leeg veld.                  |
| US-4.6     | De lijst met lege velden downloaden.                      |

Bij US-4.2 hoort ook de btw-code **verkoop**: die moet altijd **VH**
zijn (hoofdstuk 1 t/m 3). In hoofdstuk 4 lees je hoe je prijzen en
btw-codes met de hand aanpast.

Zie het als een juf die huiswerk nakijkt: ze zet een rode streep bij
elke foute btw-code, en ze heeft een stempel waarmee ze in één keer
alles goed kan zetten.

---

## 1. De spelregel: "btw moet VH zijn"

De regel staat niet in de code, maar in de config. Zo kan de klant hem
later zelf veranderen zonder dat er iets geprogrammeerd hoeft te worden.

[`config/wasconnect.php:179-180`](../config/wasconnect.php#L179-L180)

```php
// VIGO – Epic 4 (US-4.2): btw-code verkoop moet altijd VH zijn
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
// VIGO – Epic 4 (US-4.2): btw-code verkoop moet VH zijn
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

[`resources/views/artikelen.blade.php:47-53`](../resources/views/artikelen.blade.php#L47-L53)

```blade
{{-- VIGO – Epic 4 (US-4.2): btw-code verkoop overal VH --}}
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

[`routes/web.php:41-43`](../routes/web.php#L41-L43)

```php
// VIGO – Epic 4 (US-4.2): btw-code verkoop overal op VH zetten
Route::post('/artikelen/btw-verkoop', [Artikel::class, 'btwAlles'])
    ->name('artikelen.btw');
```

En die route roept deze functie aan:

[`app/Http/Controllers/ArtikelController.php:181-197`](../app/Http/Controllers/ArtikelController.php#L181-L197)

```php
// VIGO – Epic 4 (US-4.2): btw-code verkoop overal op VH zetten.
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
hebt daar de prijzen en de twee btw-codes aan toegevoegd.

[`app/Http/Controllers/ArtikelController.php:15-23`](../app/Http/Controllers/ArtikelController.php#L15-L23)

```php
// DENNIS / VIGO – Epic 2 en 4: invoerveld => Exact-veld.
private const BEWERKBAAR = [
    'omschrijving' => 'Omschrijving',
    'zoekcode' => 'Zoekcode',
    'inkoopprijs' => 'Inkoopprijs',
    'verkoopprijs' => 'Verkoopprijs',
    'btw_verkoop' => 'Btw-code: Verkoop',
    'btw_inkoop' => 'Btw-code inkoop',
];
```

Links staat de naam van het invulvakje op de website, rechts de naam
van de kolom in Exact. Alles wat **niet** in dit lijstje staat (zoals de
Code), kan niemand aanpassen.

### 4b. De invulvakjes in de tabel

[`resources/views/artikelen.blade.php:284-303`](../resources/views/artikelen.blade.php#L284-L303)

```blade
{{-- VIGO – Epic 4 (US-4.2): prijzen en btw-codes --}}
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
<td class="btw">
    <input type="text" form="{{ $formulier }}"
        name="btw_inkoop" aria-label="Btw-code inkoop"
        value="{{ $rij['Btw-code inkoop'] ?? '' }}">
</td>
```

- `@foreach` maakt twee vakjes (inkoop en verkoop) met dezelfde code,
  zodat we het niet twee keer hoeven te typen.
- `inputmode="decimal"`: op een telefoon krijg je een cijfertoetsenbord.
- `$bedrag(...)` laat de prijs netjes zien als `12,50` in plaats van
  `12.5`. Dat doet `Bedrag::toon` van Max.
- `form="{{ $formulier }}"`: het vakje hoort bij de **Opslaan**-knop aan
  het eind van dezelfde regel.
- De laatste twee vakjes zijn de btw-code verkoop ("Btw vk") en de
  btw-code inkoop ("Btw ink").

De kolomkoppen staan op
[`resources/views/artikelen.blade.php:202-204`](../resources/views/artikelen.blade.php#L202-L204).

### 4c. Opslaan: is het wel een bedrag?

Als je op **Opslaan** drukt, komt alles binnen in `update`. Jouw stukje
controleert de prijzen en de btw-codes.

[`app/Http/Controllers/ArtikelController.php:131-141`](../app/Http/Controllers/ArtikelController.php#L131-L141)

```php
// VIGO – Epic 4 (US-4.2): prijs is een bedrag, btw in hoofdletters
if (str_ends_with($invoer, 'prijs') && $waarde !== '') {
    $waarde = Bedrag::lees($waarde);
    if ($waarde === null) {
        return back()->withErrors([$invoer => "Vul bij $veld een "
            .'bedrag in, bijvoorbeeld 12,50.']);
    }
}
if (str_starts_with($invoer, 'btw_')) {
    $waarde = strtoupper($waarde);
}
```

1. Eindigt de naam op "prijs" (inkoopprijs of verkoopprijs)?
2. Dan probeert `Bedrag::lees` er een getal van te maken. Dat snapt
   `12,50`, `€ 1.234,56` en `12.5`.
3. Lukt dat niet (bijvoorbeeld "abc")? Dan `null`, en de medewerker
   krijgt de melding "Vul bij Inkoopprijs een bedrag in, bijvoorbeeld
   12,50." Er wordt **niets** opgeslagen.
4. Begint de naam met `btw_` (btw verkoop of btw inkoop)? Dan wordt de
   code altijd hoofdletters: `vh` wordt `VH`, `icp` wordt `ICP`.

---

## 5. Uit welk land komt de leverancier? (US-4.1)

### 5a. De spelregels: land, EU en btw-code

Ook deze regels staan in de config, net als "VH".

[`config/wasconnect.php:183-219`](../config/wasconnect.php#L183-L219)

```php
'landen' => [
    'MTS' => env('WASCONNECT_LAND_MTS', 'NL'),
    'Ballyclare' => env('WASCONNECT_LAND_BALLYCLARE', 'GB'),
    'Tricorp' => env('WASCONNECT_LAND_TRICORP', 'NL'),
    // ...
],
// ...
'eu_landen' => [
    'AT' => 'Oostenrijk', 'BE' => 'België', 'BG' => 'Bulgarije',
    // ...
],
// ...
'btw_inkoop' => [
    'nl' => 'IH',
    'eu' => 'ICP',
    'buiten-eu' => 'IMP',
],
```

Het zijn drie lijstjes:

1. **landen**: per leverancier de landcode, zoals `NL` (Nederland), `BE`
   (België) of `GB` (Verenigd Koninkrijk).
2. **eu_landen**: alle landen van de EU, behalve Nederland, met de naam
   die we op het scherm laten zien.
3. **btw_inkoop**: welke btw-code hoort bij Nederland (`nl`), de EU
   (`eu`) en de rest van de wereld (`buiten-eu`).

Let op: de landen en de codes zijn een **aanname**. Wasconnect moet nog
zeggen of het klopt, en de echte codes staan in Exact. Klopt er iets
niet? Pas het hier aan, of zet het in `.env` (bijvoorbeeld
`WASCONNECT_LAND_MTS=DE`). Dan hoeft er niets geprogrammeerd te worden.

### 5b. Het hulpje: land → herkomst → btw-code

[`app/Services/ArtikelControle.php:148-165`](../app/Services/ArtikelControle.php#L148-L165)

```php
public function herkomst(string $naam): array
{
    $land = strtoupper((string) ($this->config['landen'][$naam] ?? ''));
    $herkomst = match (true) {
        $land === '' => '',
        $land === 'NL' => 'nl',
        isset($this->config['eu_landen'][$land]) => 'eu',
        default => 'buiten-eu',
    };

    return [
        'land' => $land,
        'herkomst' => $herkomst,
        'btw' => $this->config['btw_inkoop'][$herkomst] ?? '',
    ];
}
```

Je geeft de naam van een leverancier, en je krijgt drie dingen terug:

1. Het **land**, bijvoorbeeld `BE`.
2. De **herkomst**: `match (true)` is een rijtje vragen; het eerste
   antwoord dat klopt wint. Geen land? Leeg. `NL`? Dan `nl`. Staat het in
   het EU-lijstje? Dan `eu`. Anders `buiten-eu`.
3. De **btw-code** die bij die herkomst hoort, bijvoorbeeld `ICP`.

### 5c. Het overzicht: leveranciers en landen

Op het scherm Artikelen staat de knop **Leveranciers en landen**
([`resources/views/artikelen.blade.php:68-71`](../resources/views/artikelen.blade.php#L68-L71)).
Die brengt je naar deze route:

[`routes/web.php:46-48`](../routes/web.php#L46-L48)

```php
// VIGO – Epic 4 (US-4.1): per leverancier het land en de btw-code inkoop
Route::get('/artikelen/leveranciers-landen', [BtwPrijs::class, 'landen'])
    ->name('artikelen.landen');
```

De functie `landen` maakt het lijstje:

[`app/Http/Controllers/BtwPrijsController.php:26-54`](../app/Http/Controllers/BtwPrijsController.php#L26-L54)

```php
foreach ($this->import()->artikelen()->cursor() as $artikel) {
    $code = $artikel->veld('Leveranciercode');
    $moet = $controle->btwInkoop($artikel->huidig);
    $nu = strtoupper($artikel->veld('Btw-code inkoop'));
    $tellers[$code] ??= ['artikelen' => 0, 'fout' => 0];
    $tellers[$code]['artikelen']++;
    if ($moet !== '' && $nu !== $moet) {
        $tellers[$code]['fout']++;
    }
}

$leveranciers = [];
foreach (config('wasconnect.leveranciers', []) as $code => $naam) {
    $leveranciers[] = ['code' => $code, 'naam' => $naam]
        + $controle->herkomst($naam)
        + ($tellers[$code] ?? ['artikelen' => 0, 'fout' => 0]);
}
```

1. Eerst tellen we per leverancier hoeveel artikelen hij heeft, en hoeveel
   daarvan een foute btw-code inkoop hebben. `??=` betekent: "bestaat dit
   vakje nog niet, zet er dan eerst nullen in".
2. Dan maken we per bekende leverancier (lijstje van Tim) één regel: naam
   en code, plus wat het hulpje van 5b zegt, plus de tellers.

Het scherm zelf staat in
[`resources/views/leveranciers-landen.blade.php`](../resources/views/leveranciers-landen.blade.php).
Per leverancier zie je: land, herkomst (Nederland, EU of buiten de EU),
de btw-code inkoop, het aantal artikelen en hoeveel er fout zijn. Klik
je op dat laatste getal, dan zie je meteen die foute artikelen.

[`resources/views/leveranciers-landen.blade.php:28-34`](../resources/views/leveranciers-landen.blade.php#L28-L34)

```blade
@php
    $landNamen = ['NL' => 'Nederland', 'GB' => 'Verenigd Koninkrijk',
        'CH' => 'Zwitserland', 'NO' => 'Noorwegen', 'TR' => 'Turkije',
        'CN' => 'China'] + $euLanden;
    $herkomstNamen = ['nl' => 'Nederland', 'eu' => 'EU',
        'buiten-eu' => 'Buiten de EU'];
@endphp
```

Zo wordt `BE` op het scherm "België". Een land dat niet in het lijstje
staat, laten we gewoon als code zien.

---

## 6. Btw-code inkoop controleren en aanpassen (US-4.2)

### 6a. Welke code hoort bij dit artikel?

Een klein hulpje zoekt het antwoord op, met het hulpje van 5b.

[`app/Services/ArtikelControle.php:168-176`](../app/Services/ArtikelControle.php#L168-L176)

```php
public function btwInkoop(array $rij): string
{
    $code = trim((string) ($rij['Leveranciercode'] ?? ''));
    $naam = $this->config['leveranciers'][$code] ?? '';

    return $this->herkomst($naam)['btw'];
}
```

Het is net een speurtocht:

1. Leveranciercode `436` → naam `Tricorp` (lijstje van Tim).
2. Naam `Tricorp` → land `NL` → herkomst `nl` → btw-code `IH`.

Weten we de leverancier of het land niet? Dan komt er niets (`''`) uit,
en doen we ook niets. Liever niets doen dan iets fout zetten.

### 6b. Controleren: rode melding

[`app/Services/ArtikelControle.php:91-101`](../app/Services/ArtikelControle.php#L91-L101)

```php
$naam = $this->config['leveranciers'][$tekst('Leveranciercode')] ?? '';
$herkomst = $this->herkomst($naam);
$btwInkoop = $tekst('Btw-code inkoop');
if ($herkomst['btw'] !== ''
    && strtoupper($btwInkoop) !== $herkomst['btw']) {
    $meldingen[] = $this->melding('fout', 'btw_inkoop',
        'Btw-code inkoop is '.($btwInkoop ?: 'leeg')
        .", moet {$herkomst['btw']} ({$herkomst['land']})");
}
```

- We zoeken de naam van de leverancier op, en vragen het hulpje van 5b
  welk land en welke btw-code erbij horen.
- Is de code anders? Dan een rode melding, zoals "Btw-code inkoop is IH,
  moet ICP (BE)". Tussen haakjes staat het land, zodat je meteen ziet
  waarom.
- `?: 'leeg'` betekent: staat er niks, schrijf dan het woord "leeg".
- Het woord `'btw_inkoop'` zorgt dat het filter **Toon → Btw-code
  inkoop** deze artikelen vindt, en dat het getal "btw inkoop" bovenaan
  klopt. Daarvoor staat `'btw_inkoop'` ook in de lijstjes van Dennis
  ([`app/Http/Controllers/ArtikelController.php:51`](../app/Http/Controllers/ArtikelController.php#L51)
  en [regel 92-93](../app/Http/Controllers/ArtikelController.php#L92-L93)).

### 6c. Eén knop: btw-code inkoop op herkomst

[`resources/views/artikelen.blade.php:55-61`](../resources/views/artikelen.blade.php#L55-L61)

```blade
{{-- VIGO – Epic 4 (US-4.2): btw-code inkoop op het land --}}
<form method="post" action="{{ route('artikelen.btw-inkoop') }}">
    @csrf
    <button type="submit" @disabled(! $cijfers['btw_inkoop'])>
        Btw-code inkoop op herkomst ({{ $cijfers['btw_inkoop'] }})
    </button>
</form>
```

Dit werkt net als de knop "overal VH": tussen haakjes staat hoeveel
artikelen fout zijn, en bij 0 kun je niet drukken.

De route voor deze knop:

[`routes/web.php:51-53`](../routes/web.php#L51-L53)

```php
// VIGO – Epic 4 (US-4.2): btw-code inkoop op het land van de leverancier
Route::post('/artikelen/btw-inkoop', [BtwPrijs::class, 'btwInkoop'])
    ->name('artikelen.btw-inkoop');
```

Die gaat naar jouw eigen controller, `BtwPrijsController`:

[`app/Http/Controllers/BtwPrijsController.php:57-75`](../app/Http/Controllers/BtwPrijsController.php#L57-L75)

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

### 6d. Met de hand aanpassen

Kent de app het land van een leverancier niet, dan kan de knop niets
doen. Daarom staat de btw-code inkoop ook als invulvakje in de tabel
(kolom "Btw ink"). Pas hem aan en druk op **Opslaan**. Hoe dat werkt,
lees je in hoofdstuk 4.

---

## 7. Kiezen welke prijzen je aanpast (US-4.3)

Stel: Tricorp wordt 5% duurder. Dan wil je niet 1000 prijzen met de hand
aanpassen. Eerst kies je **welke** artikelen het zijn. Dat kan op drie
manieren, en je mag ze ook samen gebruiken:

1. losse artikelen **aanvinken** in de tabel;
2. een **artikelgroep** kiezen;
3. een **leverancier** kiezen.

### 7a. Het formulier

[`resources/views/artikelen.blade.php:76-123`](../resources/views/artikelen.blade.php#L76-L123)

```blade
<form id="prijzen-procent" class="panel" method="post"
    action="{{ route('artikelen.procent.voorbeeld') }}">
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

1. **Percentage** en **Prijs**: daarover gaat hoofdstuk 8.
2. **Artikelgroep** en/of **Leverancier** (mag ook "Alle" blijven).

Alle velden staan in een `<div class="row">`. Die class zet ze netjes
**naast elkaar** op één regel, net als bij het zoekformulier.

De lijst met artikelgroepen komt uit de controller van Dennis, waar jij
één regel bij hebt gezet
([`app/Http/Controllers/ArtikelController.php:111-113`](../app/Http/Controllers/ArtikelController.php#L111-L113)).

### 7b. Artikelen aanvinken

Voor elke regel in de tabel staat een vinkje.

[`resources/views/artikelen.blade.php:225-230`](../resources/views/artikelen.blade.php#L225-L230)

```blade
{{-- VIGO – Epic 4 (US-4.3): artikel kiezen voor prijs in % --}}
<td>
    <input type="checkbox" form="prijzen-procent"
        name="artikelen[]" value="{{ $artikel->id }}"
        aria-label="Kies {{ $artikel->code }}">
</td>
```

- `form="prijzen-procent"`: het vinkje hoort bij het formulier van 7a,
  ook al staat het ergens anders op de pagina.
- `name="artikelen[]"`: de `[]` betekent "een lijstje". Vink je er drie
  aan, dan krijgt de controller drie nummers.
- Vinkjes werken per pagina (50 artikelen). Wil je meer? Kies dan een
  artikelgroep of leverancier.

### 7c. Alles op deze pagina aanvinken

Bovenaan de kolom staat één extra vinkje. Klik je erop, dan gaan alle
vinkjes op deze pagina aan (of weer uit).

[`resources/views/artikelen.blade.php:194-199`](../resources/views/artikelen.blade.php#L194-L199)
en [`resources/views/artikelen.blade.php:348-354`](../resources/views/artikelen.blade.php#L348-L354)

```blade
<script>
    function kiesAlles(vak) {
        document.querySelectorAll('input[name="artikelen[]"]')
            .forEach((vinkje) => { vinkje.checked = vak.checked; });
    }
</script>
```

Dit is een klein stukje JavaScript. Het zoekt alle vinkjes met de naam
`artikelen[]` en zet ze op hetzelfde als het vinkje bovenaan
(`vak.checked`).

### 7d. Wie is er gekozen?

De controller rekent uit welke artikelen bij jouw keuze horen.

[`app/Http/Controllers/BtwPrijsController.php:201-227`](../app/Http/Controllers/BtwPrijsController.php#L201-L227)

```php
private function selectie(Request $request): ?LazyCollection
{
    $ids = array_map('intval', (array) $request->input('artikelen', []));
    $leverancier = trim((string) $request->input('leverancier', ''));
    $groep = trim((string) $request->input('artikelgroep', ''));
    if ($ids === [] && $leverancier === '' && $groep === '') {
        return null;
    }

    $query = $this->import()->artikelen()->orderBy('id');
    if ($ids !== []) {
        $query->whereIn('id', $ids);
    }

    $past = function (Artikel $a) use ($leverancier, $groep): bool {
        $levGoed = $leverancier === ''
            || $a->veld('Leveranciercode') === $leverancier;
        $groepGoed = $groep === '' || $a->veld('Artikelgroep') === $groep;

        return $levGoed && $groepGoed;
    };

    return $query->cursor()->filter($past);
}
```

1. Pak de aangevinkte nummers, de leverancier en de artikelgroep.
2. Niets gekozen? Dan `null` (niks). Zo pas je nooit per ongeluk
   **alle** 20.000 prijzen aan.
3. Zijn er vinkjes? Dan alleen die artikelen (`whereIn`).
4. `$past` kijkt per artikel of het bij de leverancier **én** de
   artikelgroep hoort. Heb je iets niet gekozen, dan telt het als goed.

Voorbeeld: kies je groep "PBM" en leverancier Tricorp, dan krijg je alleen
de PBM-artikelen van Tricorp.

---

## 8. Prijzen met een percentage aanpassen en vergelijken (US-4.4)

Een prijs aanpassen gaat in **twee stappen**, zodat je geen fouten maakt:

1. Je klikt op **Bekijk oud en nieuw**. Je ziet per artikel de oude en de
   nieuwe prijs. Er is dan nog **niets** opgeslagen.
2. Klopt alles? Dan klik je op **Doorvoeren**. Pas dan worden de nieuwe
   prijzen opgeslagen. Twijfel je? Klik op **Annuleren**.

### 8a. De routes

[`routes/web.php:56-62`](../routes/web.php#L56-L62)

```php
// VIGO – Epic 4 (US-4.4): prijzen in %: eerst oud en nieuw bekijken, dan
// doorvoeren
Route::post('/artikelen/prijzen-procent/voorbeeld', [
    BtwPrijs::class, 'voorbeeld',
])->name('artikelen.procent.voorbeeld');
Route::post('/artikelen/prijzen-procent', [BtwPrijs::class, 'procent'])
    ->name('artikelen.procent');
```

Het formulier op het scherm Artikelen gaat naar `voorbeeld` (stap 1). De
knop **Doorvoeren** gaat naar `procent` (stap 2).

### 8b. Klopt het formulier?

Beide stappen controleren eerst wat je hebt ingevuld, met dezelfde
functie `invoer`.

[`app/Http/Controllers/BtwPrijsController.php:139-160`](../app/Http/Controllers/BtwPrijsController.php#L139-L160)

```php
$procent = Bedrag::lees($request->input('procent', ''));
$velden = self::PRIJZEN[$request->input('prijs')] ?? null;
$artikelen = $this->selectie($request);

if ($procent === null || $procent == 0 || $procent <= -100) {
    $this->terug(['procent' => 'Vul een percentage in, '
        .'bijvoorbeeld 5 of -2,5.']);
}
if ($velden === null) {
    $this->terug(['prijs' => 'Kies welke prijs.']);
}
if ($artikelen === null) {
    $this->terug(['artikelen' => 'Kies eerst artikelen, '
        .'een artikelgroep of een leverancier.']);
}
```

- `Bedrag::lees` (van Max) maakt van `-2,5` een getal.
- Geen getal, 0, of -100% of minder? Dan een melding. (-100% zou alle
  prijzen 0 maken, dat wil niemand.)
- Welke velden horen bij "inkoop", "verkoop" en "beide", staat bovenaan
  in `PRIJZEN`
  ([`app/Http/Controllers/BtwPrijsController.php:15-20`](../app/Http/Controllers/BtwPrijsController.php#L15-L20)).
- Niets gekozen (`selectie` uit 7d gaf `null`)? Dan ook een melding.
- `terug` stuurt je terug naar Artikelen met de rode melding
  ([`app/Http/Controllers/BtwPrijsController.php:193-197`](../app/Http/Controllers/BtwPrijsController.php#L193-L197)).

### 8c. Het rekenwerk

[`app/Http/Controllers/BtwPrijsController.php:163-180`](../app/Http/Controllers/BtwPrijsController.php#L163-L180)

```php
$prijzen = [];
foreach ($velden as $veld) {
    $oud = Bedrag::lees($artikel->huidig[$veld] ?? '');
    if ($oud !== null) {
        $nieuw = round($oud * (1 + $procent / 100), 2);
        $prijzen[$veld] = ['oud' => $oud, 'nieuw' => $nieuw];
    }
}

return $prijzen;
```

1. 5% wordt `1 + 5 / 100` = `1,05`. -2,5% wordt `0,975`.
2. Oude prijs × dat getal, afgerond op 2 cijfers achter de komma
   (`round`). Dus € 12,50 + 10% = € 13,75.
3. We onthouden per prijs de **oude** en de **nieuwe**. Die hebben we
   nodig voor het vergelijken.
4. Is een prijs leeg? Dan slaan we hem over.

### 8d. Stap 1: oud en nieuw bekijken

[`app/Http/Controllers/BtwPrijsController.php:78-111`](../app/Http/Controllers/BtwPrijsController.php#L78-L111)

```php
foreach ($artikelen as $artikel) {
    $prijzen = $this->nieuwePrijzen($artikel, $velden, $procent);
    if ($prijzen === []) {
        continue;
    }
    $aantal++;
    if (count($rijen) < self::VOORBEELD_MAX) {
        $rijen[] = [
            'code' => $artikel->code,
            'omschrijving' => $artikel->veld('Omschrijving'),
            'prijzen' => $prijzen,
        ];
    }
}
```

We rekenen alles uit, maar we slaan **niets** op (er staat nergens
`save`). Op het scherm laten we maximaal 200 regels zien
(`VOORBEELD_MAX`), anders wordt de pagina te zwaar. We tellen wel alle
artikelen mee.

Het scherm staat in
[`resources/views/prijzen-voorbeeld.blade.php`](../resources/views/prijzen-voorbeeld.blade.php).
Per artikel zie je naast elkaar "Inkoopprijs oud", "Inkoopprijs nieuw",
enzovoort. De nieuwe prijs is **vet**.

Hoe weet de knop Doorvoeren straks wat je had gekozen? Dat sturen we
onzichtbaar mee:

[`resources/views/prijzen-voorbeeld.blade.php:31-42`](../resources/views/prijzen-voorbeeld.blade.php#L31-L42)

```blade
<form method="post" action="{{ route('artikelen.procent') }}">
    @csrf
    @foreach ($invoer as $naam => $waarde)
        <input type="hidden" name="{{ $naam }}" value="{{ $waarde }}">
    @endforeach
    @foreach ($ids as $id)
        <input type="hidden" name="artikelen[]" value="{{ $id }}">
    @endforeach
    <button type="submit" class="primary" @disabled(! $aantal)>
        Doorvoeren
    </button>
</form>
```

`type="hidden"` is een vakje dat je niet ziet, maar dat wel wordt
verstuurd. Zo krijgt stap 2 precies hetzelfde percentage en dezelfde
keuze als stap 1.

### 8e. Stap 2: doorvoeren

[`app/Http/Controllers/BtwPrijsController.php:114-136`](../app/Http/Controllers/BtwPrijsController.php#L114-L136)

```php
foreach ($artikelen as $artikel) {
    $prijzen = $this->nieuwePrijzen($artikel, $velden, $procent);
    foreach ($prijzen as $veld => $prijs) {
        $artikel->zet($veld, $prijs['nieuw']);
    }
    if ($prijzen !== []) {
        $artikel->save();
        $aantal++;
    }
}
```

Nu zetten we de nieuwe prijzen echt in het artikel (`zet`) en slaan we
het op (`save`). Daarna ga je terug naar Artikelen met een groen
briefje, bijvoorbeeld: "Prijzen +5% aangepast bij 1000 artikelen."

Wil je later nog eens oud en nieuw zien? De aangepaste regels krijgen op
het scherm Artikelen een blauw streepje ("gewijzigd"), en op het scherm
**Exporteren** van Max staat per veld de oude en de nieuwe waarde.

---

## 9. Lege velden vinden (US-4.5)

Soms ontbreekt er iets bij een artikel: geen inkoopprijs, geen btw-code
of geen eenheid. Met het filter **Leeg veld** zie je meteen welke
artikelen dat zijn, zodat je ze kunt aanvullen.

### 9a. Op welke velden kun je filteren?

[`config/wasconnect.php:222-228`](../config/wasconnect.php#L222-L228)

```php
'lege_velden' => [
    'Inkoopprijs', 'Verkoopprijs', 'Btw-code inkoop', 'Btw-code: Verkoop',
    'Eenheid', 'Artikelgroep', 'Leveranciercode',
    'Artikelcode leverancier',
],
```

Wil de klant op een ander veld filteren? Dan zet je het in dit lijstje.
Staat een veld niet in het geïmporteerde bestand, dan laten we het weg.
Anders zou elk artikel dat veld "leeg" hebben.

### 9b. Het hulpje: welke velden zijn leeg?

[`app/Services/ArtikelControle.php:179-187`](../app/Services/ArtikelControle.php#L179-L187)

```php
public function legeVelden(array $rij, array $kolommen): array
{
    $velden = array_intersect($this->config['lege_velden'], $kolommen);

    return array_values(array_filter($velden,
        fn ($veld) => trim((string) ($rij[$veld] ?? '')) === ''));
}
```

1. `array_intersect` houdt alleen de velden over die in het lijstje
   **én** in het bestand staan.
2. `array_filter` houdt daarvan alleen de velden over die leeg zijn.
   `trim` haalt eerst spaties weg, zodat een vakje met alleen een spatie
   ook als leeg telt.

Bij een artikel zonder verkoopprijs en zonder btw-code inkoop krijg je
dus `['Verkoopprijs', 'Btw-code inkoop']`.

### 9c. Filteren op het scherm Artikelen

Je stuk zit in de controller van Dennis. Eerst onthouden we per artikel
welke velden leeg zijn:

[`app/Http/Controllers/ArtikelController.php:31-37`](../app/Http/Controllers/ArtikelController.php#L31-L37)

```php
// VIGO – Epic 4 (US-4.5): kolommen van het bestand, voor lege velden
$kolommen = $this->import()->kolommen;
// ...
    // VIGO – Epic 4 (US-4.5): welke velden zijn leeg?
    $a->leeg = $controle->legeVelden($a->huidig, $kolommen);
```

Daarna het filter zelf:

[`app/Http/Controllers/ArtikelController.php:81-87`](../app/Http/Controllers/ArtikelController.php#L81-L87)

```php
// VIGO – Epic 4 (US-4.5): filter op een leeg veld ('*' = een of
// meer lege velden)
$lege = $leeg === '*'
    ? $a->leeg : array_intersect([$leeg], $a->leeg);
if ($leeg !== '' && $lege === []) {
    return false;
}
```

- Kies je **Een of meer lege velden** (`*`), dan blijven alle artikelen
  over waar iets leeg is.
- Kies je één veld, zoals `Inkoopprijs`, dan blijven alleen de artikelen
  over waar **dat** veld leeg is.
- `return false` betekent: dit artikel laten we niet zien.

Bovenaan telt het getal **met lege velden** hoeveel artikelen ergens een
gat hebben
([`app/Http/Controllers/ArtikelController.php:55-56`](../app/Http/Controllers/ArtikelController.php#L55-L56)).
De lijst met velden voor de keuzelijst staat op
[`app/Http/Controllers/ArtikelController.php:114-117`](../app/Http/Controllers/ArtikelController.php#L114-L117).

### 9d. De keuzelijst en de melding

[`resources/views/artikelen.blade.php:150-162`](../resources/views/artikelen.blade.php#L150-L162)

```blade
{{-- VIGO – Epic 4 (US-4.5): filter op een leeg veld --}}
<label class="f">Leeg veld
    <select name="leeg">
        <option value="">Niet filteren</option>
        <option value="*" @selected(request('leeg') === '*')>
            Een of meer lege velden
        </option>
        @foreach ($legeVelden as $veld)
            <option value="{{ $veld }}"
                @selected(request('leeg') === $veld)>{{ $veld }}</option>
        @endforeach
    </select>
</label>
```

Filter je op lege velden, dan staat bij elk artikel onder de meldingen
welke velden leeg zijn, bijvoorbeeld "Leeg: Verkoopprijs, Btw-code
inkoop"
([`resources/views/artikelen.blade.php:316-322`](../resources/views/artikelen.blade.php#L316-L322)).
Vul het vakje in de tabel in en druk op **Opslaan**.

---

## 10. Lege velden downloaden (US-4.6)

Wil je de ontbrekende gegevens rustig aanvullen, bijvoorbeeld samen met
de leverancier? Dan download je de lijst als Excel-bestand.

### 10a. De knop

Naast **Filteren** staat de knop **Lege velden downloaden**.

[`resources/views/artikelen.blade.php:174-183`](../resources/views/artikelen.blade.php#L174-L183)

```blade
{{-- VIGO – Epic 4 (US-4.6): lijst met lege velden downloaden --}}
@php
    $download = route('artikelen.leeg.download', [
        'leeg' => request('leeg'),
    ]);
@endphp
<label class="f">&nbsp;
    <a class="btn" href="{{ $download }}">Lege velden downloaden</a>
</label>
```

Heb je bij **Leeg veld** al iets gekozen, zoals `Inkoopprijs`? Dan gaat
die keuze mee (`request('leeg')`), en krijg je alleen de artikelen
zonder inkoopprijs. Anders krijg je alle artikelen waar iets leeg is.

De route:

[`routes/web.php:65-67`](../routes/web.php#L65-L67)

```php
// VIGO – Epic 4 (US-4.6): artikelen met lege velden downloaden
Route::get('/artikelen/lege-velden/download', [LegeVelden::class, 'download'])
    ->name('artikelen.leeg.download');
```

### 10b. Het Excel-bestand maken

Dit staat in een eigen controller:
[`app/Http/Controllers/LegeVeldenController.php:13-47`](../app/Http/Controllers/LegeVeldenController.php#L13-L47)

```php
$blad = [array_merge(['Code', 'Omschrijving', 'Leeg'], $velden)];
foreach ($import->artikelen()->orderBy('id')->cursor() as $artikel) {
    $lege = $controle->legeVelden($artikel->huidig, $import->kolommen);
    $doetMee = $leeg === '' || $leeg === '*'
        ? $lege !== [] : in_array($leeg, $lege, true);
    if (! $doetMee) {
        continue;
    }
    $blad[] = array_merge(
        [
            $artikel->code, $artikel->veld('Omschrijving'),
            implode(', ', $lege),
        ],
        array_map(fn ($veld) => $artikel->huidig[$veld] ?? '', $velden)
    );
}

$pad = tempnam(sys_get_temp_dir(), 'leeg');
Bestand::schrijf(['Lege velden' => $blad], $pad);
```

1. De eerste regel is de kop: `Code`, `Omschrijving`, `Leeg` en daarna
   alle velden uit het lijstje van 9a.
2. Per artikel vragen we het hulpje van 9b welke velden leeg zijn.
3. `$doetMee`: hoort dit artikel in de lijst? Zonder keuze: als er iets
   leeg is. Met een keuze: als **dat** veld leeg is.
4. Per artikel komt er één regel: code, omschrijving, welke velden leeg
   zijn (bijvoorbeeld "Verkoopprijs, Btw-code inkoop"), en daarna de
   velden zelf. De lege vakjes kun je in Excel invullen.
5. `Bestand::schrijf` van Max maakt er een echt Excel-bestand van, en
   dat krijg je als download: `lege-velden-2026-12-09.xlsx`.

Daarna vul je de gegevens in de app aan (in de tabel, met **Opslaan**),
of in Exact zelf.

---

## 11. Testen

Alles van Epic 4 wordt getest in
[`tests/Feature/BtwPrijsTest.php`](../tests/Feature/BtwPrijsTest.php):
het overzicht van leveranciers en landen, foute btw-code inkoop zien, de
knop "op herkomst", en prijzen in % per
leverancier, per artikelgroep, voor allebei samen en voor aangevinkte
artikelen, het scherm met oud en nieuw, het filter op lege velden en de
download. Draai ze met
`php artisan test`.

---

## Overzicht van jouw code

| Wat                          | Waar                                           |
|------------------------------|------------------------------------------------|
| Spelregel "VH"               | `config/wasconnect.php:179`                    |
| Landen, EU, btw-code inkoop  | `config/wasconnect.php:183`                    |
| Controle btw-code            | `app/Services/ArtikelControle.php:55`          |
| Controle btw-code inkoop     | `app/Services/ArtikelControle.php:91`          |
| Hulpje `herkomst()`          | `app/Services/ArtikelControle.php:148`         |
| Hulpje `btwInkoop()`         | `app/Services/ArtikelControle.php:168`         |
| Knop "overal VH"             | `resources/views/artikelen.blade.php:47`       |
| Knop "inkoop op herkomst"    | `resources/views/artikelen.blade.php:55`       |
| Formulier prijzen in %       | `resources/views/artikelen.blade.php:76`       |
| Vinkjes in de tabel          | `resources/views/artikelen.blade.php:225`      |
| Vinkje "alles"               | `resources/views/artikelen.blade.php:194`      |
| Script "alles aanvinken"     | `resources/views/artikelen.blade.php:348`      |
| Knop "leveranciers en landen" | `resources/views/artikelen.blade.php:68`      |
| Scherm leveranciers en landen | `resources/views/leveranciers-landen.blade.php` |
| Route "overal VH"            | `routes/web.php:41`                            |
| Route leveranciers en landen | `routes/web.php:46`                            |
| Route btw inkoop             | `routes/web.php:51`                            |
| Route prijzen in %           | `routes/web.php:56`                            |
| `btwAlles()`                 | `app/Http/Controllers/ArtikelController.php:181` |
| Artikelgroepen om te kiezen  | `app/Http/Controllers/ArtikelController.php:111`  |
| `landen()`                   | `app/Http/Controllers/BtwPrijsController.php:26` |
| `btwInkoop()`                | `app/Http/Controllers/BtwPrijsController.php:57` |
| `voorbeeld()`                | `app/Http/Controllers/BtwPrijsController.php:78` |
| `procent()`                  | `app/Http/Controllers/BtwPrijsController.php:114` |
| `invoer()` en `nieuwePrijzen()` | `app/Http/Controllers/BtwPrijsController.php:139` |
| `selectie()`                 | `app/Http/Controllers/BtwPrijsController.php:201` |
| Bewerkbare velden            | `app/Http/Controllers/ArtikelController.php:15`  |
| Invulvakjes prijs/btw        | `resources/views/artikelen.blade.php:284`      |
| Prijs controleren bij opslaan | `app/Http/Controllers/ArtikelController.php:131` |
| Scherm oud en nieuw          | `resources/views/prijzen-voorbeeld.blade.php`  |
| Lijst lege velden            | `config/wasconnect.php:222`                    |
| Hulpje `legeVelden()`        | `app/Services/ArtikelControle.php:179`         |
| Filter lege velden           | `app/Http/Controllers/ArtikelController.php:81`  |
| Keuzelijst "Leeg veld"       | `resources/views/artikelen.blade.php:150`      |
| Knop "lege velden downloaden" | `resources/views/artikelen.blade.php:174`     |
| Route download               | `routes/web.php:65`                            |
| `download()`                 | `app/Http/Controllers/LegeVeldenController.php:13` |
| Tests                        | `tests/Feature/BtwPrijsTest.php`               |

## Hulpjes van anderen die je gebruikt

- `Bedrag::lees` / `Bedrag::toon` (Max) –
  [`app/Services/Bedrag.php:10`](../app/Services/Bedrag.php#L10)
- `$artikel->zet(...)` en `$artikel->veld(...)` (Max) –
  [`app/Models/Artikel.php:22-37`](../app/Models/Artikel.php#L22-L37)
- Leverancierslijst `config('wasconnect.leveranciers')` (Tim) –
  [`config/wasconnect.php:116-121`](../config/wasconnect.php#L116-L121)
- `Bestand::schrijf` (Max), om het Excel-bestand te maken –
  [`app/Services/Bestand.php:389`](../app/Services/Bestand.php#L389)
- `ArtikelControle` (Dennis) –
  [`app/Services/ArtikelControle.php:30`](../app/Services/ArtikelControle.php#L30)
