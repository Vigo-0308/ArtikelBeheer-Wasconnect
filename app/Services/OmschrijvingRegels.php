<?php

// DENNIS – Epic 2 (US-2.1): omschrijving omzetten naar de standaardopbouw.

namespace App\Services;

/**
 * Epic 2: regels voor omschrijvingen.
 * Geeft een voorstel terug; de medewerker beslist of het wordt overgenomen.
 */
class OmschrijvingRegels
{
    public function __construct(private array $config)
    {
    }

    /** @return array{tekst: string, dubbelzinnig: bool} */
    public function voorstel(?string $omschrijving): array
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $omschrijving));

        // "1L" kan 1 laags of 1 liter zijn. Dat laten we staan en melden we.
        $dubbelzinnig = (bool) preg_match('/(^|[^\d.,])[123] ?[Ll]\b(?!aags)/u', $s);

        // 2-LGS, 2 lgs, 2LGS => 2 laags
        $s = preg_replace('/\b([123])\s*-?\s*(?:lgs|laags|lg)\b\.?/iu', '$1 laags', $s);

        // 5L, 5 ltr, 0,5 lt => liter (behalve het dubbelzinnige 1L/2L/3L)
        $s = preg_replace_callback('/(\d+(?:[.,]\d+)?)\s*(ltr|lt|l)\b\.?/iu', function ($m) {
            return preg_match('/^[123]$/', $m[1]) && strtolower($m[2]) === 'l' ? $m[0] : $m[1].' liter';
        }, $s);

        $s = preg_replace('/\bCEL\b\.?/iu', 'cellulose', $s);
        $s = preg_replace('/\bkleur:?\s+/iu', '', $s);       // de kleur niet aankondigen

        // Per woord: kleine letters, behalve merktekens, maten en codes als T25 of S3.
        $woorden = array_map(function ($woord) {
            if (preg_match('/[®™]/u', $woord) || preg_match($this->config['behoud_hoofdletters'], $woord)
                || (preg_match('/\d/', $woord) && preg_match('/[A-Z]/', $woord) && ! preg_match('/[a-z]/', $woord))) {
                return $woord;
            }

            return $this->samengesteldeKleur($woord) ?? mb_strtolower($woord);
        }, explode(' ', $s));
        $s = implode(' ', $woorden);

        $altijd = implode('|', $this->config['kleuren_altijd']);
        $s = preg_replace_callback("/(?<![\\w'])($altijd)(?![\\w'])/u", fn ($m) => $this->config['kleuren'][$m[1]], $s);

        $s = preg_replace_callback('/\bmaat ([a-z0-9\/-]+)/u', fn ($m) => 'maat '.mb_strtoupper($m[1]), $s);
        $s = preg_replace('/\bt-shirt/u', 'T-shirt', $s);

        // Cellulose vervalt als het niet binnen de maximale lengte past.
        if (mb_strlen($s) > $this->config['max_omschrijving'] && str_contains($s, 'cellulose')) {
            $s = preg_replace('/\s*cellulose/u', '', $s, 1);
        }

        $s = trim(preg_replace('/\s+/u', ' ', $s));
        $s = mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);

        return ['tekst' => $s, 'dubbelzinnig' => $dubbelzinnig];
    }

    /** BlackLime => zwart/limoengroen */
    private function samengesteldeKleur(string $woord): ?string
    {
        if (! preg_match_all('/[A-Z][a-z]+/', $woord, $delen) || count($delen[0]) < 2 || implode('', $delen[0]) !== $woord) {
            return null;
        }
        $vertaald = [];
        foreach ($delen[0] as $deel) {
            $kleur = $this->config['kleuren'][strtolower($deel)] ?? null;
            if ($kleur === null) {
                return null;
            }
            $vertaald[] = $kleur;
        }

        return implode('/', $vertaald);
    }
}
