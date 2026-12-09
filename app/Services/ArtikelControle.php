<?php

// DENNIS – Epic 2: toetst één artikel (rij uit Exact) aan de spelregels.
// Aangevuld door Tim (Epic 3: leverancier) en Vigo (Epic 4: btw-codes).

namespace App\Services;

class ArtikelControle
{
    private OmschrijvingRegels $regels;


    // DENNIS – Epic 2: spelregels uit config/wasconnect.php.
    public function __construct(private array $config)
    {
        $this->regels = new OmschrijvingRegels($config);
    }


    /**
     * DENNIS – Epic 2: alle meldingen en voorstellen voor één rij.
     *
     * @return array{
     *     meldingen: array<int, array{soort: string, onderdeel: string,
     *         tekst: string}>,
     *     voorstel: string,
     *     groep: string,
     * }
     */
    public function controleer(array $rij): array
    {
        $tekst = fn (string $veld) => trim((string) ($rij[$veld] ?? ''));
        $meldingen = [];

        // DENNIS – Epic 2 (US-2.1): omschrijving
        $omschrijving = $tekst('Omschrijving');
        $voorstel = $this->regels->voorstel($omschrijving);
        $lengte = mb_strlen($omschrijving);
        if ($lengte > $this->config['max_omschrijving']) {
            $meldingen[] = $this->melding(
                'fout', 'omschrijving', "Omschrijving te lang ($lengte)"
            );
        }
        if ($voorstel['tekst'] !== $omschrijving) {
            $meldingen[] = $this->melding(
                'let-op', 'omschrijving', 'Omschrijving wijkt af van de regels'
            );
        }
        if ($voorstel['dubbelzinnig']) {
            $meldingen[] = $this->melding(
                'let-op', 'omschrijving', '1L/2L/3L: laags of liter?'
            );
        }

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

        // TIM – Epic 3: leverancier controleren
        $leverancier = $tekst('Leveranciercode');
        $mts = $this->config['mts_code'];
        if ($mts !== '' && $leverancier === $mts
            && $tekst('Artikelcode leverancier') === '') {
            $meldingen[] = $this->melding(
                'let-op', 'leverancier', 'MTS zonder artikelcode leverancier'
            );
        }
        if ($leverancier !== ''
            && ! isset($this->config['leveranciers'][$leverancier])) {
            $meldingen[] = $this->melding('info', 'leverancier',
                "Leverancier $leverancier niet in de lijst");
        }

        // DENNIS – Epic 2 (US-2.3): artikelgroep
        $groep = $this->groepVoorstel($rij);
        if ($groep !== '') {
            $meldingen[] = $this->melding(
                'info', 'artikelgroep', 'Voorstel artikelgroep'
            );
        }

        // VIGO – Epic 4 (US-4.2): btw-code inkoop past bij het land van de
        // leverancier
        $naam = $this->config['leveranciers'][$tekst('Leveranciercode')] ?? '';
        $herkomst = $this->herkomst($naam);
        $btwInkoop = $tekst('Btw-code inkoop');
        if ($herkomst['btw'] !== ''
            && strtoupper($btwInkoop) !== $herkomst['btw']) {
            $meldingen[] = $this->melding('fout', 'btw_inkoop',
                'Btw-code inkoop is '.($btwInkoop ?: 'leeg')
                .", moet {$herkomst['btw']} ({$herkomst['land']})");
        }

        return [
            'meldingen' => $meldingen,
            'voorstel' => $voorstel['tekst'],
            'groep' => $groep,
        ];
    }


    // DENNIS – Epic 2 (US-2.3): nieuwe artikelgroep die bij de omschrijving
    // past. Leeg als er geen (ander) voorstel is.
    public function groepVoorstel(array $rij): string
    {
        $huidig = trim((string) ($rij['Artikelgroep'] ?? ''));
        $omschrijving = mb_strtolower((string) ($rij['Omschrijving'] ?? ''));
        $gevonden = '';
        foreach ($this->config['groep_trefwoorden'] as $groep => $patroon) {
            if (preg_match($patroon, $omschrijving)) {
                $gevonden = $groep;
                break;
            }
        }

        // Verkoop of service/onderhoud halen we uit de huidige groep.
        if (preg_match('/onderhoud/iu', $huidig)) {
            $gevonden = str_replace('verkoop', 'onderhoud', $gevonden);
        } elseif (preg_match('/service/iu', $huidig)) {
            $gevonden = str_replace('verkoop', 'service', $gevonden);
        }

        $bestaat = in_array($gevonden, $this->config['artikelgroepen'], true);

        return $bestaat && $gevonden !== $huidig ? $gevonden : '';
    }


    // DENNIS – Epic 2: één melding.
    private function melding(
        string $soort,
        string $onderdeel,
        string $tekst,
    ): array {
        return compact('soort', 'onderdeel', 'tekst');
    }


    // VIGO – Epic 4 (US-4.1): land, herkomst (nl, eu of buiten-eu) en
    // btw-code inkoop van een leverancier. Leeg als we het land niet weten.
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


    // VIGO – Epic 4 (US-4.2): welke btw-code inkoop hoort bij dit artikel?
    // Leeg als we het land van de leverancier niet weten.
    public function btwInkoop(array $rij): string
    {
        $code = trim((string) ($rij['Leveranciercode'] ?? ''));
        $naam = $this->config['leveranciers'][$code] ?? '';

        return $this->herkomst($naam)['btw'];
    }


    // VIGO – Epic 4 (US-4.5): welke velden uit 'lege_velden' zijn leeg bij
    // dit artikel? Alleen velden die ook in het bestand staan ($kolommen).
    public function legeVelden(array $rij, array $kolommen): array
    {
        $velden = array_intersect($this->config['lege_velden'], $kolommen);

        return array_values(array_filter($velden,
            fn ($veld) => trim((string) ($rij[$veld] ?? '')) === ''));
    }
}
