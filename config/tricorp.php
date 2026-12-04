<?php

// MAX – Epic 3: instellingen voor het koppelen van Tricorp-artikelen
// (App\Services\TricorpMatching). Alles wat het team met de hand goedkeurt,
// komt hier te staan; bij de volgende keer koppelen telt het mee.

return [
    // MAX – Epic 3: alleen artikelen van deze leverancier (Exact). De code
    // staat alleen in .env; zonder code wordt niets gekoppeld.
    'leveranciercode' => (string) env('WASCONNECT_LEV_TRICORP', ''),


    // MAX – Epic 3: interne voorvoegsels vóór het modelnummer in de Code:
    // 33-, 33., TRI-, TRP-, TR-, DSY- en 20>33-.
    'voorvoegsels' => '/^(?:\d+>)?(?:33[-.]|TRI-|TRP-|TR-|DSY-)/i',


    // MAX – Epic 3: goedgekeurde vervangende modelnummers [oud => nieuw].
    // Zonder regel hier worden verschillende modellen nooit gekoppeld.
    'model_vertaling' => [
        // '453006' => '453016',
    ],


    // MAX – Epic 3: handmatig goedgekeurde koppelingen
    // [Exact-code => Artikel uit de Tricorp-lijst].
    'goedgekeurd' => [
        // '33-453005g..L' => '453005YellowXL',
    ],


    // MAX – Epic 3: kleur uit de Tricorp-lijst => hoe die in Exact staat
    // (afkorting in de code of woord in de omschrijving). Spaties en
    // streepjes tellen niet mee. Een samengestelde kleur (BlackGrey) kent
    // ook alle combinaties van zijn delen in dezelfde volgorde: zw-gr,
    // zwart grijs. Eén afkorting mag bij meer kleuren staan (g = greymel
    // of geel); de beschikbare kleuren van het model beslissen dan.
    'kleuren' => [
        'Black' => ['zwart', 'zw', 'z', 'b', 'bl', 'blk'],
        'White' => ['wit', 'w', 'wh', 'wht'],
        'Navy' => [
            'n', 'nv', 'nvy', 'dbl', 'marine', 'marineblauw', 'donkerblauw',
        ],
        'Royalblue' => [
            'royalblauw', 'royal', 'rb', 'kbl', 'korenblauw', 'koningsblauw',
        ],
        'Red' => ['rood', 'r', 'rd'],
        'Bottlegreen' => ['fg', 'fgr', 'flessengroen', 'groen', 'g'],
        'Greymel' => [
            'greymelange', 'grijsgemeleerd', 'grijsmelange', 'gg', 'gm', 'g',
        ],
        'Antramel' => [
            'anthracitemelange', 'antrmel', 'am', 'antracietgemeleerd',
        ],
        'Darkgrey' => [
            'dg', 'dgr', 'darkgrijs', 'donkergrijs', 'darkgray', 'dgrey',
        ],
        'Grey' => ['grijs', 'gr', 'gray'],
        'Ink' => ['inkt', 'inktblauw'],
        'Lime' => ['limoen', 'limoengroen'],
        'Orange' => ['oranje', 'or', 'o', 'orj'],
        'Yellow' => ['geel', 'gl', 'g'],
        'Turquoise' => ['turkoois', 'trq'],
        'Army' => ['legergroen', 'a'],
        'Anthracite' => ['antraciet', 'antr', 'a'],
        'Stonegreymel' => ['stonemel', 'stme', 'stonegreymelange'],
        'Brown' => ['bruin'],
        'Purple' => ['paars'],
        'Blue' => ['blauw', 'b'],
        'Khaki' => ['kh'],
        'Sand' => ['zand'],
        'Teal' => ['blauwgroen'],
        'Offwhite' => ['gebrokenwit'],
        'Fluoryellow' => ['fluorgeel', 'fgl', 'flg', 'gl', 'geel', 'g'],
        'Fluororange' => ['fluororanje', 'fo', 'or', 'o', 'oranje'],
        'Fluorred' => ['fluorrood'],

        // Samengestelde kleuren met een eigen afkorting.
        'BlackGrey' => ['bg', 'zg'],
        'BlackRed' => ['br', 'zr'],
        'BlackOrange' => ['bo', 'zo'],
        'BlackLime' => ['bl', 'zl'],
        'NavyRoyalblue' => ['nrb', 'nr'],
        'NavyLime' => ['nl'],
        'RoyalblueNavy' => ['rbn'],
        'InkDarkgrey' => ['id', 'idg'],
        'InkRoyalblue' => ['irb'],
        'DarkgreyRed' => ['dr', 'dgr'],
        'WhiteAnthracite' => ['wa'],
    ],
];
