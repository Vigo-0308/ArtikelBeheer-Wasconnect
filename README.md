# Artikelbeheer Wasconnect

Laravel-tool om de artikelexport uit Exact Online te controleren, te
verbeteren en weer te exporteren.

1. **Importeren** – artikelbestand uit Exact inlezen (Max, Epic 1).
2. **Artikelen** – omschrijving, artikelgroep, leverancier en btw-code
   controleren en aanpassen (Dennis, Vigo, Max; Epic 2 en 4).
3. **Prijslijst** – prijslijsten van leveranciers koppelen en prijzen
   overnemen (Tim, Max; Epic 3).
4. **Exporteren** – bewerkt bestand terug naar Exact (Max, Epic 1).

Uitleg per persoon, met codevoorbeelden: [Max](docs/max.md),
[Dennis](docs/dennis.md), [Tim](docs/tim.md), [Vigo](docs/vigo.md).

## Starten

```sh
composer setup   # installeren, .env, sleutel en database
composer dev     # php artisan serve (of gebruik Herd)
composer test    # alle tests
```

De spelregels staan in `config/wasconnect.php`; leverancierscodes in `.env`
(`WASCONNECT_LEV_*`).

## Afspraken

- Maximaal 80 tekens per regel.
- Twee lege regels tussen methodes en blokken.
- Boven elk stuk code een comment met wie het gemaakt heeft, bijvoorbeeld
  `// MAX – Epic 1 (US-1.1): ...`.
- **Docs bijwerken in dezelfde commit.** Pas je code aan, toe of weg? Werk
  dan ook `docs/<naam>.md` bij van de eigenaar van die code (zie de
  comment boven het stuk code). Denk aan:
  - regelnummers in links (`bestand.php#L10-L20`) en in de tabel
    "Overzicht van jouw code";
  - codevoorbeelden die niet meer kloppen met de echte code;
  - een nieuwe functie, knop of user story: voeg een kort stukje uitleg
    toe, in dezelfde simpele taal;
  - code van iemand anders aangepast? Werk dan zijn of haar doc bij en
    zeg het even in de groep.
  Zo weet iedereen altijd hoe de code nu werkt.
