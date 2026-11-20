<?php

// Spelregels van Wasconnect (ontvangen 09-11-2026 en 13-11-2026).
// Alles wat de klant later wil kunnen aanpassen staat hier op één plek.
// Bestand gemaakt door Max; de anderen vullen het aan. Elk deel staat tussen comments met de naam.

// ===== TIM – Epic 3: leverancierscodes =====
// Leverancierscodes staan in .env (WASCONNECT_LEV_*), niet in de code.
$leveranciers = [
    'MTS' => env('WASCONNECT_LEV_MTS'),
    'Ballyclare' => env('WASCONNECT_LEV_BALLYCLARE'),
    'Tricorp' => env('WASCONNECT_LEV_TRICORP'),
    'Blaklader' => env('WASCONNECT_LEV_BLAKLADER'),
    'Havep' => env('WASCONNECT_LEV_HAVEP'),
    'Dassy' => env('WASCONNECT_LEV_DASSY'),
    'Bestex' => env('WASCONNECT_LEV_BESTEX'),
];
// ===== einde TIM =====

return [
    // ===== MAX – Epic 1 (US-1.1, US-1.2) =====
    // De 37 kolommen van de Exact-export. We herkennen kolommen aan de veldnaam, niet aan de letter.
    'kolommen' => [
        'Code', 'Zoekcode', 'Omschrijving', 'Artikelcode leverancier', 'Inkoopprijs', 'Artikelgroep',
        'Artikelgroep: Code', 'Barcode', 'Extra tekst', 'Btw-code inkoop', 'Inkoopeenheid', 'Besteldoorlooptijd',
        'Drop shipment', 'Leveranciercode', 'Inkoopeenheidsfactor', 'Opmerkingen: Inkoop', 'Valuta: Inkoop',
        'Aangemaakt', 'Aanmaker', 'Gewijzigd', 'Wijziger', 'Btw-code: Verkoop', 'Eenheid', 'Eenheid: Code',
        'Kostprijs', 'Verkoopprijs', 'Actief vanaf', 'Actief tot', 'Status', 'Maximum voorraad', 'Bestelniveau',
        'Inkoop', 'Ordergestuurd', 'Verkoop', 'Voorraad', 'Webwinkel', 'Deelbaar',
    ],
    // ===== einde MAX =====

    // ===== DENNIS – Epic 2 (US-2.1, US-2.3): omschrijving en artikelgroep =====
    'max_omschrijving' => 60,

    'artikelgroepen' => [
        'Bedrijfskleding verkoop', 'Bedrijfskleding onderhoud', 'Toilet hygiëne service', 'Toilet hygiëne verkoop',
        'Schoonloopmatten verkoop', 'Schoonloopmatten service', 'Schoonmaakartikelen', 'Vuilniszakken', 'PBM', 'Werkschoenen',
    ],

    // Trefwoorden voor het voorstel van de artikelgroep. De eerste regel die past wint.
    'groep_trefwoorden' => [
        'PBM' => '/handschoen|helm\b|veiligheidsbril|gehoor|oordop|masker|stofkap/u',
        'Werkschoenen' => '/schoen|laars|laarzen|klomp/u',
        'Vuilniszakken' => '/vuilniszak|afvalzak|pedaalemmerzak|containerzak/u',
        'Schoonloopmatten verkoop' => '/schoonloop|\bmat\b|logomat|droogloop/u',
        'Toilet hygiëne verkoop' => '/toilet|handdoek|zeep|handwash|dispenser|luchtverfris|\blaags\b|\blgs\b/u',
        'Schoonmaakartikelen' => '/reiniger|schoonmaak|\bmop\b|spons|ontkalker|microvezel|werkdoek|\bmida\b/u',
        'Bedrijfskleding verkoop' => '/\bjas\b|regenjas|broek|shirt|polo|overall|sweater|\bvest\b|\bjack\b|trui|bodywarmer/u',
    ],

    // Kleuren (Engels => Nederlands), start met de Tricorp-lijst.
    // 'kleuren_altijd' wordt overal vertaald; de rest alleen binnen een samengestelde kleur zoals BlackLime.
    'kleuren' => [
        'black' => 'zwart', 'white' => 'wit', 'red' => 'rood', 'blue' => 'blauw', 'green' => 'groen', 'yellow' => 'geel',
        'grey' => 'grijs', 'gray' => 'grijs', 'orange' => 'oranje', 'brown' => 'bruin', 'purple' => 'paars',
        'lime' => 'limoengroen', 'navy' => 'marineblauw', 'ink' => 'inktblauw', 'army' => 'legergroen', 'teal' => 'blauwgroen',
        'turquoise' => 'turkoois', 'darkgrey' => 'donkergrijs', 'brightred' => 'helderrood', 'royalblue' => 'koningsblauw',
        'fluoryellow' => 'fluorgeel', 'fluororange' => 'fluororanje', 'fluorred' => 'fluorrood', 'khaki' => 'khaki',
        'sand' => 'zand', 'anthracite' => 'antraciet',
    ],
    'kleuren_altijd' => ['black', 'white', 'red', 'blue', 'green', 'yellow', 'grey', 'gray', 'orange', 'brown', 'purple'],

    // Woorden die hun hoofdletters houden.
    'behoud_hoofdletters' => '/^(XXS|XS|S|M|L|XL|XXL|XXXL|\dXL|WC|PBM|MTS|UV|LED|HACCP|S[1-5]P?|EN\d*)$/',
    // ===== einde DENNIS =====

    // ===== TIM – Epic 3 (US-3.1): leveranciers en leveranciersprofielen =====
    'mts_code' => (string) env('WASCONNECT_LEV_MTS', ''),

    // [code => naam]; leveranciers zonder code in .env vallen weg.
    'leveranciers' => array_flip(array_map('strval', array_filter($leveranciers))),

    // Leveranciersprofielen: hoe koppelt een prijslijst aan onze artikelen, en welke kolom is welke prijs.
    // MAX: aangepast aan de echte prijslijsten (okt/nov 2026). De Exact-export heeft geen kolom Barcode,
    // dus koppelen gaat via Code of Artikelcode leverancier. "methode": gelijk, begin of model
    // (zie App\Services\PrijslijstKoppeling). Prijskolommen mogen met de naam beginnen ("Nettoprijs \n2026").
    'profielen' => [
        'tricorp' => ['naam' => 'Tricorp', 'methode' => 'model', 'sleutel' => 'Artikel', 'veld' => 'Code', 'maat' => 'Maat', 'kleur' => 'Kleur', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Nettoprijs', 'advies' => 'Verkoopadviesprijs'],
        'lijst2' => ['naam' => 'Prijslijst 2 (Artnr / EANnummer)', 'methode' => 'gelijk', 'sleutel' => 'Artnr', 'veld' => 'Artikelcode leverancier', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'NettoPrijs', 'advies' => 'BrutoPrijs'],
        'dassy' => ['naam' => 'Dassy', 'methode' => 'gelijk', 'sleutel' => '', 'veld' => 'Code', 'voorvoegsel' => (string) env('WASCONNECT_DASSY_VOORVOEGSEL', ''), 'eerste_tekens' => 0, 'inkoop' => 'Inkoop', 'advies' => 'Advies verkoopprijs'],
        'havep' => ['naam' => 'Havep', 'methode' => 'model', 'sleutel' => 'Modelnummer', 'veld' => 'Code', 'maat' => 'Maat', 'kleur' => 'Kleur omschrijving', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Nettoprijs', 'advies' => 'Brutoprijs'],
        'bestex' => ['naam' => 'Bestex', 'methode' => 'kopje', 'sleutel' => '', 'veld' => 'Code', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Prijs excl. BTW', 'advies' => 'Verkoopadviesprijs'],
        'blaklader' => ['naam' => 'Blaklader', 'methode' => 'begin', 'sleutel' => 'OwnArticleNumber', 'veld' => 'Code', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'Inkoop', 'advies' => 'Adviesverkoop'],
        'ballyclare' => ['naam' => 'Ballyclare', 'methode' => 'begin', 'sleutel' => 'Artikelnr', 'veld' => 'Artikelcode leverancier', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'HAEN A (50%)', 'advies' => 'Adviesprijs'],
        'mts' => ['naam' => 'MTS', 'methode' => 'gelijk', 'sleutel' => 'Artnr', 'veld' => 'Artikelcode leverancier', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => 'NettoPrijs', 'advies' => 'BrutoPrijs'],
        'vrij' => ['naam' => 'Handmatig instellen', 'methode' => 'gelijk', 'sleutel' => '', 'veld' => 'Code', 'voorvoegsel' => '', 'eerste_tekens' => 0, 'inkoop' => '', 'advies' => ''],
    ],
    // ===== einde TIM =====

    // ===== VIGO – Epic 4 (US-4.3): btw-code verkoop moet altijd VH zijn =====
    'btw_verkoop' => 'VH',
    // ===== einde VIGO =====
];
