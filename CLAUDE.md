# Artikelbeheer Wasconnect

Laravel-tool voor een team van vier: Max (Epic 1), Dennis (Epic 2),
Tim (Epic 3) en Vigo (Epic 4). Code, comments en docs zijn in het
Nederlands.

## Codeafspraken

- Maximaal 80 tekens per regel (alleen een URL mag langer).
- Twee lege regels tussen methodes, route-groepen, config-blokken,
  view-blokken en CSS-secties. Binnen een methode één lege regel.
- Boven elk stuk code een comment van wie het is, in deze vorm:
  `// MAX – Epic 1 (US-1.1): korte uitleg` (Blade: `{{-- ... --}}`,
  CSS: `/* ... */`). Gedeeld werk: `// TIM / MAX – Epic 3: ...`.
- Gebruik in Blade alleen `@php ... @endphp`, nooit inline `@php(...)`.
  Een view met beide vormen wordt verkeerd gelezen.
- Draai na elke wijziging `php artisan test`.

## Docs bijwerken (verplicht)

In `docs/` staat per persoon een uitleg: `max.md`, `dennis.md`,
`tim.md` en `vigo.md`. Die moeten kloppen met de code.

Wanneer je code aanpast, toevoegt of weghaalt, werk dan in dezelfde
wijziging de doc bij van de eigenaar van die code (zie de comment boven
het stuk code):

1. **Regelnummers**: controleer elke link `pad#Lx-Ly` en elke regel in
   de tabel "Overzicht van jouw code" van de bestanden die je hebt
   aangeraakt. Regels schuiven ook als je erboven iets toevoegt.
2. **Codevoorbeelden**: een snippet in de doc moet gelijk zijn aan de
   echte code. Pas hem aan of kies een ander stuk.
3. **Nieuw gedrag**: een nieuwe functie, knop, route of user story krijgt
   een kort stukje uitleg met snippet en link, in dezelfde simpele
   taal (Jip-en-Janneke) als de rest van de doc.
4. **Weggehaald**: haal de uitleg en de verwijzingen ook weg.
5. Raakt de wijziging iemand anders z'n code? Werk dan die doc bij en
   noem in je antwoord welke docs je hebt aangepast, zodat het team het
   kan doorgeven.

Controleer aan het eind of elke `#L`-link nog naar de bedoelde regel
wijst.
