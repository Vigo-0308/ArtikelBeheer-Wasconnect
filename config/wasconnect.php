<?php

// Spelregels van Wasconnect (ontvangen 09-11-2026 en 13-11-2026).
// Alles wat de klant later wil kunnen aanpassen staat hier op één plek.
// Bestand gemaakt door Max; de anderen vullen het aan. Elk deel staat tussen comments met de naam.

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

];
