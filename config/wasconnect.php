<?php

// MAX – basis: spelregels van Wasconnect (ontvangen 09-11 en 13-11-2026).
// Alles wat de klant later wil kunnen aanpassen staat hier op één plek.

// TIM – Epic 3: leverancierscodes staan in .env (WASCONNECT_LEV_*).
$leveranciers = [
    'MTS' => env('WASCONNECT_LEV_MTS'),
    'Ballyclare' => env('WASCONNECT_LEV_BALLYCLARE'),
    'Tricorp' => env('WASCONNECT_LEV_TRICORP'),
    'Blaklader' => env('WASCONNECT_LEV_BLAKLADER'),
    'Havep' => env('WASCONNECT_LEV_HAVEP'),
    'Dassy' => env('WASCONNECT_LEV_DASSY'),
    'Bestex' => env('WASCONNECT_LEV_BESTEX'),
];


// TIM / MAX – Epic 3: leveranciersprofielen. Hoe koppelt een prijslijst aan
// onze artikelen, en welke kolom is welke prijs. "methode": gelijk, begin,
// model, kopje of variant (zie App\Services\PrijslijstKoppeling).
// Prijskolommen mogen
// met de naam beginnen ("Nettoprijs \n2026").
$profiel = fn (array $p) => $p + [
    'methode' => 'gelijk',
    'sleutel' => '',
    'veld' => 'Code',
    'voorvoegsel' => '',
    'eerste_tekens' => 0,
    'inkoop' => '',
    'advies' => '',
];


return [
    // MAX – Epic 1 (US-1.1, US-1.2): de 37 kolommen van de Exact-export.
    // We herkennen kolommen aan de veldnaam, niet aan de letter.
    'kolommen' => [
        'Code', 'Zoekcode', 'Omschrijving', 'Artikelcode leverancier',
        'Inkoopprijs', 'Artikelgroep', 'Artikelgroep: Code', 'Barcode',
        'Extra tekst', 'Btw-code inkoop', 'Inkoopeenheid',
        'Besteldoorlooptijd', 'Drop shipment', 'Leveranciercode',
        'Inkoopeenheidsfactor', 'Opmerkingen: Inkoop', 'Valuta: Inkoop',
        'Aangemaakt', 'Aanmaker', 'Gewijzigd', 'Wijziger',
        'Btw-code: Verkoop', 'Eenheid', 'Eenheid: Code', 'Kostprijs',
        'Verkoopprijs', 'Actief vanaf', 'Actief tot', 'Status',
        'Maximum voorraad', 'Bestelniveau', 'Inkoop', 'Ordergestuurd',
        'Verkoop', 'Voorraad', 'Webwinkel', 'Deelbaar',
    ],


    // DENNIS – Epic 2 (US-2.1, US-2.3): omschrijving en artikelgroep
    'max_omschrijving' => 60,

    'artikelgroepen' => [
        'Bedrijfskleding verkoop', 'Bedrijfskleding onderhoud',
        'Toilet hygiëne service', 'Toilet hygiëne verkoop',
        'Schoonloopmatten verkoop', 'Schoonloopmatten service',
        'Schoonmaakartikelen', 'Vuilniszakken', 'PBM', 'Werkschoenen',
    ],

    // Trefwoorden voor het voorstel van de artikelgroep. De eerste die past
    // wint.
    'groep_trefwoorden' => [
        'PBM' => '/handschoen|helm\b|veiligheidsbril|gehoor|oordop|masker'
            .'|stofkap/u',
        'Werkschoenen' => '/schoen|laars|laarzen|klomp/u',
        'Vuilniszakken' => '/vuilniszak|afvalzak|pedaalemmerzak'
            .'|containerzak/u',
        'Schoonloopmatten verkoop' => '/schoonloop|\bmat\b|logomat'
            .'|droogloop/u',
        'Toilet hygiëne verkoop' => '/toilet|handdoek|zeep|handwash'
            .'|dispenser|luchtverfris|\blaags\b|\blgs\b/u',
        'Schoonmaakartikelen' => '/reiniger|schoonmaak|\bmop\b|spons'
            .'|ontkalker|microvezel|werkdoek|\bmida\b/u',
        'Bedrijfskleding verkoop' => '/\bjas\b|regenjas|broek|shirt|polo'
            .'|overall|sweater|\bvest\b|\bjack\b|trui|bodywarmer/u',
    ],

    // Kleuren (Engels => Nederlands), start met de Tricorp-lijst.
    // 'kleuren_altijd' wordt overal vertaald; de rest alleen binnen een
    // samengestelde kleur zoals BlackLime.
    'kleuren' => [
        'black' => 'zwart', 'white' => 'wit', 'red' => 'rood',
        'blue' => 'blauw', 'green' => 'groen', 'yellow' => 'geel',
        'grey' => 'grijs', 'gray' => 'grijs', 'orange' => 'oranje',
        'brown' => 'bruin', 'purple' => 'paars', 'lime' => 'limoengroen',
        'navy' => 'marineblauw', 'ink' => 'inktblauw',
        'army' => 'legergroen', 'teal' => 'blauwgroen',
        'turquoise' => 'turkoois', 'darkgrey' => 'donkergrijs',
        'brightred' => 'helderrood', 'royalblue' => 'koningsblauw',
        'fluoryellow' => 'fluorgeel', 'fluororange' => 'fluororanje',
        'fluorred' => 'fluorrood', 'khaki' => 'khaki', 'sand' => 'zand',
        'anthracite' => 'antraciet',
    ],
    'kleuren_altijd' => [
        'black', 'white', 'red', 'blue', 'green', 'yellow', 'grey', 'gray',
        'orange', 'brown', 'purple',
    ],


    // MAX – Epic 3: kleur uit een prijslijst => hoe die in Exact-codes en
    // -omschrijvingen staat (BLY-18006-DBL-KBL = navy / royal blue).
    'kleur_afkortingen' => [
        'navy' => ['dbl', 'navy', 'marine'],
        'royalblue' => ['kbl', 'rb'], 'royal' => ['kbl', 'rb'],
        'black' => ['zw', 'zwart'], 'grey' => ['gr', 'grijs'],
        'midgrey' => ['gr', 'grijs'], 'red' => ['rd', 'rood'],
        'orange' => ['orj', 'oranje'], 'hivisyellow' => ['gl', 'geel'],
        'white' => ['wit'], 'bottlegreen' => ['groen'],
        // Havep en Bestex (Nederlandse kleurnamen in de lijst).
        'marine' => ['dbl', 'ma', 'nv', 'navy', 'marine'],
        'korenblauw' => ['kbl', 'kb', 'korenblauw'],
        // Havep Shift kent geen grijs: GR is daar charcoal. Heeft een model
        // allebei, dan is het twijfel en koppelen we niet.
        'charcoal' => ['dgr', 'chc', 'ch', 'gr', 'charcoal'],
        'graphite' => ['gr', 'grijs'],
        'indigoblauw' => ['ib', 'dbl', 'indigo'],
        'fluogeel' => ['flg', 'fgl', 'gl', 'geel'],
        'zwart' => ['zw', 'zwart'], 'wit' => ['wt', 'wit'],
        'grijs' => ['gr', 'grijs'], 'rood' => ['rd', 'rood'],
        'flessengroen' => ['flgrn', 'flgroen', 'fg', 'flessengroen'],
        'fluooranje' => ['flor', 'or', 'orj'], 'khaki' => ['kh'],
    ],


    // MAX – Epic 3: vergelijking leverancierslijst ↔ Exact (MTS). Koppelen
    // op nummer; deze regels bepalen alleen GEEN/BIJGEWERKT/NAVRAGEN.
    'vergelijking' => [
        // Kolommen met de omschrijving in de lijst (als ze bestaan).
        'omschrijving' => ['Omschrijving', 'Omschrijving2'],
        // Prijs wijkt meer af dan dit percentage: niet overnemen.
        'prijsgrens' => 30,
        // Afkortingen van de leverancier, voor nieuwe omschrijvingen.
        'afkortingen' => [
            '/\bCEL\b/' => 'Cellulose', '/\bRW\b/' => 'Recycled Wit',
            '/\bRN\b/' => 'Recycled Naturel', '/\bzk\b/' => 'zonder koker',
            '/\b([1-4])L\b/' => '$1-laags', '/\bperf\./' => 'geperforeerd',
            '/\bverl\./' => 'verlengd',
        ],
        // Exact-eenheid => hoe de lijst die schrijft.
        'eenheden' => ['ds' => ['p/ds', 'per doos'], 'pk' => ['p/pak']],
        // Uit assortiment: niet nieuw aanmaken, wel melden.
        'uit_assortiment' => ['*ba*', 'uit ass'],
        // Alleen in Exact, maar niet navragen.
        'huur' => '/^huur|bruikleen/i',
    ],

    // Woorden die hun hoofdletters houden.
    'behoud_hoofdletters' => '/^(XXS|XS|S|M|L|XL|XXL|XXXL|\dXL|WC|PBM|MTS'
        .'|UV|LED|HACCP|S[1-5]P?|EN\d*)$/',


    // TIM – Epic 3 (US-3.1): leveranciers [code => naam]; leveranciers
    // zonder code in .env vallen weg.
    'mts_code' => (string) env('WASCONNECT_LEV_MTS', ''),
    'leveranciers' => array_flip(
        array_map('strval', array_filter($leveranciers))
    ),


    // TIM / MAX – Epic 3: profielen, aangepast aan de echte prijslijsten
    // (okt/nov 2026). De Exact-export heeft geen kolom Barcode, dus
    // koppelen gaat via Code of Artikelcode leverancier.
    'profielen' => [
        // Tricorp: matchregels en vertaaltabellen in config/tricorp.php.
        'tricorp' => $profiel([
            'naam' => 'Tricorp', 'methode' => 'variant',
            'sleutel' => 'Artikel', 'maat' => 'Maat', 'kleur' => 'Kleur',
            'product' => 'Artikelnaam',
            'inkoop' => 'Nettoprijs', 'advies' => 'Verkoopadviesprijs',
        ]),
        'lijst2' => $profiel([
            'naam' => 'Prijslijst 2 (Artnr / EANnummer)',
            'sleutel' => 'Artnr', 'veld' => 'Artikelcode leverancier',
            'inkoop' => 'NettoPrijs', 'advies' => 'BrutoPrijs',
        ]),
        'dassy' => $profiel([
            'naam' => 'Dassy',
            'voorvoegsel' => (string) env('WASCONNECT_DASSY_VOORVOEGSEL', ''),
            'inkoop' => 'Inkoop', 'advies' => 'Advies verkoopprijs',
        ]),
        'havep' => $profiel([
            'naam' => 'Havep', 'methode' => 'modelcode',
            'sleutel' => 'Modelnummer', 'maat' => 'Maat',
            'kleur' => 'Kleur omschrijving', 'kleurnr' => 'Kleurcode',
            'inkoop' => 'Nettoprijs', 'advies' => 'Brutoprijs',
        ]),
        'bestex' => $profiel([
            'naam' => 'Bestex', 'methode' => 'kopje',
            'inkoop' => 'Prijs excl. BTW', 'advies' => 'Verkoopadviesprijs',
        ]),
        'blaklader' => $profiel([
            'naam' => 'Blaklader', 'methode' => 'begin',
            'sleutel' => 'OwnArticleNumber',
            'inkoop' => 'Inkoop', 'advies' => 'Adviesverkoop',
        ]),
        // Twee soorten lijsten: Haen (Nederlands) en werkkleding (Engels).
        // Bij meer kolomnamen telt de eerste die in de lijst staat.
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
        'mts' => $profiel([
            'naam' => 'MTS',
            'sleutel' => 'Artnr', 'veld' => 'Artikelcode leverancier',
            'inkoop' => 'NettoPrijs', 'advies' => 'BrutoPrijs',
        ]),
        'vrij' => $profiel(['naam' => 'Handmatig instellen']),
    ],


    // VIGO – Epic 4 (US-4.3): btw-code verkoop moet altijd VH zijn
    'btw_verkoop' => 'VH',
];
