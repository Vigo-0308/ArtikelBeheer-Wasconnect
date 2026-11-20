<?php

namespace App\Services;

class ArtikelControle
{
    private OmschrijvingRegels $regels;

    public function __construct(private array $config)
    {
        $this->regels = new OmschrijvingRegels($config);
    }

    /**
     * @return array{meldingen: array<int, array{soort: string, onderdeel: string, tekst: string}>, voorstel: string, groep: string}
     */
    public function controleer(array $rij, ?string $gekozenGroep = null): array
    {
        $meldingen = [];

        
        $omschrijving = trim((string) ($rij['Omschrijving'] ?? ''));
        $voorstel = $this->regels->voorstel($omschrijving);
        $max = $this->config['max_omschrijving'];

        if (mb_strlen($omschrijving) > $max) {
            $meldingen[] = $this->melding('fout', 'omschrijving', 'Omschrijving te lang ('.mb_strlen($omschrijving).')');
        }
        if ($voorstel['tekst'] !== $omschrijving) {
            $meldingen[] = $this->melding('let-op', 'omschrijving', 'Omschrijving wijkt af van de regels');
        }
        if ($voorstel['dubbelzinnig']) {
            $meldingen[] = $this->melding('let-op', 'omschrijving', '1L/2L/3L: laags of liter?');
        }
        

       
        $leverancier = trim((string) ($rij['Leveranciercode'] ?? ''));
        $artikelcodeLeverancier = trim((string) ($rij['Artikelcode leverancier'] ?? ''));
        $isMts = $this->config['mts_code'] !== '' && $leverancier === $this->config['mts_code'];
        if ($isMts && $artikelcodeLeverancier === '') {
            $meldingen[] = $this->melding('let-op', 'leverancier', 'MTS zonder artikelcode leverancier');
        }
        if (! $isMts && $artikelcodeLeverancier !== '') {
            $meldingen[] = $this->melding('info', 'leverancier', 'Artikelcode leverancier alleen bij MTS');
        }
        if ($leverancier !== '' && ! isset($this->config['leveranciers'][$leverancier])) {
            $meldingen[] = $this->melding('info', 'leverancier', "Leverancier $leverancier niet in de lijst");
        }
        // ===== einde TIM =====

        // ===== DENNIS – Epic 2 (US-2.3): artikelgroep =====
        $groep = $this->groepVoorstel($rij);
        if ($groep !== '' && $groep !== $gekozenGroep) {
            $meldingen[] = $this->melding('info', 'artikelgroep', 'Voorstel artikelgroep');
        }
       

        return ['meldingen' => $meldingen, 'voorstel' => $voorstel['tekst'], 'groep' => $groep];
    }

   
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
        if ($gevonden === '') {
            return '';
        }
        // Verkoop of service/onderhoud halen we uit de groep die er nu staat.
        if (preg_match('/onderhoud/iu', $huidig)) {
            $gevonden = str_replace('verkoop', 'onderhoud', $gevonden);
        } elseif (preg_match('/service/iu', $huidig)) {
            $gevonden = str_replace('verkoop', 'service', $gevonden);
        }

        return in_array($gevonden, $this->config['artikelgroepen'], true) && $gevonden !== $huidig ? $gevonden : '';
    }

    private function melding(string $soort, string $onderdeel, string $tekst): array
    {
        return compact('soort', 'onderdeel', 'tekst');
    }
}
