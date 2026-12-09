# Artikelbeheer Wasconnect

Laravel-tool om de artikelexport uit Exact Online te controleren, te
verbeteren en weer te exporteren. Gemaakt door Max, Dennis, Tim en Vigo
(team Syntax Senpais).

Neem je deze repo over? Volg dan dit bestand van boven naar beneden.
Na stap 4 draait alles.


## Wat doet de tool?

De medewerker loopt vier stappen af, in de volgorde van het menu:

1. **Importeren** (Epic 1) – artikelbestand uit Exact (xlsx/csv)
   inlezen, met een rapport van ontbrekende kolommen en dubbele codes.
2. **Artikelen** (Epic 2 en 4) – omschrijving, artikelgroep,
   leverancier en btw-codes (verkoop, en inkoop op het land van de
   leverancier) controleren en verbeteren, prijzen procentueel aanpassen
   (eerst oud en nieuw vergelijken) en lege velden vinden en downloaden.
3. **Prijslijst** (Epic 3) – prijslijsten van leveranciers uploaden,
   koppelen en nieuwe prijzen overnemen.
4. **Exporteren** (Epic 1) – Excel terug naar Exact: dezelfde kolommen
   als de import, plus een tabblad met de wijzigingen. Vinkjes (`V`)
   worden daarin `ja`.

De tool werkt altijd met de **laatste** import. Een nieuwe import
vervangt dus wat je eerder deed.


## 1. Wat heb je nodig?

- **PHP 8.2 of hoger** (getest met 8.4) met de extensies `zip`,
  `pdo_sqlite`, `mbstring`, `xml` en `xmlreader`. Met
  [Laravel Herd](https://herd.laravel.com) heb je dit allemaal al.
- **Composer** 2.
- **Git**.

Node/npm is **niet** nodig: er is geen Vite-build. De stijl staat in
`public/css/app.css`. Een losse databaseserver is ook niet nodig: de
tool gebruikt SQLite (`database/database.sqlite`).


## 2. Installeren

```sh
git clone https://github.com/AventusCT/2026-f3-2-syntax-senpais.git
cd 2026-f3-2-syntax-senpais
composer setup
```

`composer setup` doet in één keer:

1. `composer install` (pakketten in `vendor/`);
2. `.env` maken uit `.env.example`;
3. een `APP_KEY` maken;
4. `database/database.sqlite` aanmaken en alle migraties draaien.

Controleer daarna of alles werkt:

```sh
composer test
```

Alle tests moeten groen zijn.


## 3. Instellen

### 3a. Leverancierscodes in `.env`

De codes waarmee leveranciers in Exact staan, staan **niet** in git. Vul
ze in `.env` in (vraag ze op bij Wasconnect of het vorige team):

```dotenv
WASCONNECT_LEV_MTS=
WASCONNECT_LEV_BALLYCLARE=
WASCONNECT_LEV_TRICORP=
WASCONNECT_LEV_BLAKLADER=
WASCONNECT_LEV_HAVEP=
WASCONNECT_LEV_DASSY=
WASCONNECT_LEV_BESTEX=
WASCONNECT_DASSY_VOORVOEGSEL=
```

Een lege code betekent: die leverancier kent de tool niet. Alles start
dan wel, maar bij Prijslijst ontbreekt hij en zijn artikelen staan bij
"Onbekende leverancierscodes" (knop op het scherm Artikelen). `WASCONNECT_DASSY_VOORVOEGSEL` is het stukje dat vóór Dassy-codes
in Exact staat; leeg laten mag.

Pas je `.env` aan terwijl de server draait? Draai dan
`php artisan config:clear`.

### 3b. PHP-limieten voor grote bestanden

Standaard staat PHP op 2 MB per upload en 8 MB per formulier. Een
Exact-export of prijslijst is vaak veel groter. Zet in je `php.ini`:

```ini
upload_max_filesize = 200M
post_max_size = 512M
memory_limit = 512M
```

- **Herd**: Settings → PHP → "Max file upload size" en "Memory limit",
  of open `php.ini` via de PHP-versie in Herd. Herstart daarna Herd.
- **Zonder Herd**: `php --ini` laat zien welk `php.ini` geladen wordt.

De tool zelf staat import tot 20 MB toe en prijslijsten tot 200 MB per
bestand (20 tegelijk). Is `post_max_size` te klein, dan krijg je een
nette melding in plaats van een foutpagina.

Geheugen: het lezen van grote prijslijsten zet zelf het geheugen hoger
(`app/Services/Bestand.php`). Exporteren schrijft het Excel-bestand regel
voor regel en past ruim in 128 MB.


## 4. Starten

Kies één van de twee:

- **Herd**: zet de map in je Herd-map (bijv. `~/Herd`). Open
  `http://2026-f3-2-syntax-senpais.test`.
- **Zonder Herd**:

  ```sh
  composer dev
  ```

  en open <http://127.0.0.1:8000>.

Je komt op het scherm Importeren. Upload een artikelexport uit Exact
(xlsx of csv met in ieder geval de kolommen `Code` en `Omschrijving`).


## Opnieuw beginnen

Alle imports, artikelen en sessies weggooien:

```sh
php artisan migrate:fresh
```

Geüploade prijslijsten staan in `storage/app/private/`. Die mag je
leegmaken als er geen sessie meer naar verwijst.


## Waar staat wat?

| Wat                              | Waar                                   |
|----------------------------------|----------------------------------------|
| Routes (alle schermen)           | `routes/web.php`                       |
| Schermen (controllers)           | `app/Http/Controllers/`                |
| Excel/CSV lezen en schrijven     | `app/Services/Bestand.php`             |
| Controle omschrijving/groep/btw  | `app/Services/ArtikelControle.php`,    |
|                                  | `app/Services/OmschrijvingRegels.php`  |
| Prijslijst koppelen              | `app/Services/PrijslijstKoppeling.php` |
| Bedragen (komma/punt)            | `app/Services/Bedrag.php`              |
| Modellen                         | `app/Models/Import.php`, `Artikel.php` |
| Spelregels van Wasconnect        | `config/wasconnect.php`                |
| Views en stijl                   | `resources/views/`, `public/css/`      |
| Tests                            | `tests/Feature/`, `tests/Unit/`        |

**Spelregels aanpassen** (verwachte kolommen, artikelgroepen,
trefwoorden, kleuren, maximale lengte van een omschrijving,
leveranciersprofielen) doe je in `config/wasconnect.php`. Daar hoef je
geen code voor te veranderen.


## Uitleg per persoon

In `docs/` staat per teamlid een uitleg in simpele taal, met
codevoorbeelden en links naar de regels:

- [Max](docs/max.md) – Epic 1 (importeren, exporteren) en grote
  prijslijsten in Epic 3.
- [Dennis](docs/dennis.md) – Epic 2 (omschrijvingen en controle).
- [Tim](docs/tim.md) – Epic 3 (leveranciers en prijslijsten).
- [Vigo](docs/vigo.md) – Epic 4 (btw-codes en prijzen).

Begin hier als je een stuk code wilt begrijpen.


## Afspraken

Deze staan ook in `CLAUDE.md` (voor Claude Code). Houd ze aan, dan
blijft de code en de uitleg bij elkaar passen.

- Code, comments en docs zijn in het **Nederlands**.
- Maximaal **80 tekens** per regel (alleen een URL mag langer).
- **Twee lege regels** tussen methodes, route-groepen, config-blokken,
  view-blokken en CSS-secties. Binnen een methode één lege regel.
- Boven elk stuk code een comment van wie het is:
  `// MAX – Epic 1 (US-1.1): korte uitleg` (Blade: `{{-- ... --}}`,
  CSS: `/* ... */`). Gedeeld werk: `// TIM / MAX – Epic 3: ...`.
  Neem je de repo over, gebruik dan je eigen naam.
- In Blade alleen `@php ... @endphp`, nooit inline `@php(...)`.
- Draai na elke wijziging `composer test`.
- **Docs bijwerken in dezelfde commit.** Pas je code aan, toe of weg?
  Werk dan ook `docs/<naam>.md` bij van de eigenaar van die code (zie de
  comment boven het stuk code):
  - regelnummers in links (`bestand.php#L10-L20`) en in de tabel
    "Overzicht van jouw code";
  - codevoorbeelden die niet meer kloppen met de echte code;
  - nieuwe functie, knop of user story: kort stukje uitleg erbij;
  - weggehaalde code: ook de uitleg weghalen.


## Problemen oplossen

| Probleem                                | Oplossing                       |
|-----------------------------------------|---------------------------------|
| "No application encryption key"         | `php artisan key:generate`      |
| "Database file does not exist"          | `php artisan migrate`           |
|                                         | (maakt het bestand aan)         |
| "no such table: sessions"               | `php artisan migrate`           |
| Upload komt niet aan / "te groot"       | PHP-limieten, zie stap 3b       |
| "Allowed memory size ... exhausted"     | `memory_limit` hoger, zie 3b    |
| Leverancier ontbreekt bij Prijslijst    | Code in `.env`, zie stap 3a,    |
|                                         | dan `php artisan config:clear`  |
| Wijziging in `.env`/config werkt niet   | `php artisan config:clear`      |
