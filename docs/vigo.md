# Vigo – Epic 4: prijzen en btw-code

## Waar gaat het over?

In Exact heeft elk artikel een **inkoopprijs**, een **verkoopprijs** en
een **btw-code voor verkoop**. Wasconnect wil dat die btw-code altijd
**VH** is (hoog tarief).

Jouw stuk zorgt voor drie dingen:

| User story | Wat kan de medewerker?                                  |
|------------|---------------------------------------------------------|
| US-4.2     | Inkoop- en verkoopprijs van een artikel aanpassen.       |
| US-4.3     | Zien welke artikelen een foute btw-code hebben.          |
| US-4.3     | Met één knop de btw-code overal op VH zetten.            |

Zie het als een juf die huiswerk nakijkt: ze zet een rode streep bij
elke foute btw-code, en ze heeft een stempel waarmee ze in één keer
alles goed kan zetten.

---

## 1. De spelregel: "btw moet VH zijn"

De regel staat niet in de code, maar in de config. Zo kan de klant hem
later zelf veranderen zonder dat er iets geprogrammeerd hoeft te worden.

[`config/wasconnect.php:160-161`](../config/wasconnect.php#L160-L161)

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

[`resources/views/artikelen.blade.php:53-59`](../resources/views/artikelen.blade.php#L53-L59)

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

[`routes/web.php:47-49`](../routes/web.php#L47-L49)

```php
// VIGO – Epic 4 (US-4.3): btw-code verkoop overal op VH zetten
Route::post('/artikelen/btw-verkoop', [Artikel::class, 'btwAlles'])
    ->name('artikelen.btw');
```

En die route roept deze functie aan:

[`app/Http/Controllers/ArtikelController.php:196-212`](../app/Http/Controllers/ArtikelController.php#L196-L212)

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

[`app/Http/Controllers/ArtikelController.php:16-23`](../app/Http/Controllers/ArtikelController.php#L16-L23)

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

[`resources/views/artikelen.blade.php:217-231`](../resources/views/artikelen.blade.php#L217-L231)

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
[`resources/views/artikelen.blade.php:116-118`](../resources/views/artikelen.blade.php#L116-L118).

### 4c. Opslaan: is het wel een bedrag?

Als je op **Opslaan** drukt, komt alles binnen in `update`. Jouw stukje
controleert de prijzen en de btw-code.

[`app/Http/Controllers/ArtikelController.php:111-121`](../app/Http/Controllers/ArtikelController.php#L111-L121)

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

## Overzicht van jouw code

| Wat                          | Waar                                           |
|------------------------------|------------------------------------------------|
| Spelregel "VH"               | `config/wasconnect.php:160`                    |
| Controle btw-code            | `app/Services/ArtikelControle.php:55`          |
| Knop "overal VH"             | `resources/views/artikelen.blade.php:53`       |
| Route                        | `routes/web.php:47`                            |
| `btwAlles()`                 | `app/Http/Controllers/ArtikelController.php:196` |
| Bewerkbare velden            | `app/Http/Controllers/ArtikelController.php:16`  |
| Invulvakjes prijs/btw        | `resources/views/artikelen.blade.php:217`      |
| Prijs controleren bij opslaan | `app/Http/Controllers/ArtikelController.php:111` |

## Hulpjes van anderen die je gebruikt

- `Bedrag::lees` / `Bedrag::toon` (Max) –
  [`app/Services/Bedrag.php:10`](../app/Services/Bedrag.php#L10)
- `$artikel->zet(...)` en `$artikel->veld(...)` (Max) –
  [`app/Models/Artikel.php:22-37`](../app/Models/Artikel.php#L22-L37)
- `ArtikelControle` (Dennis) –
  [`app/Services/ArtikelControle.php:30`](../app/Services/ArtikelControle.php#L30)
