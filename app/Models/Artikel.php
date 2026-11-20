<?php

// MAX – Epic 1 (US-1.1, US-1.2): één artikel, met de rij zoals hij binnenkwam en zoals hij nu is.

namespace App\Models;

use App\Services\Bedrag;
use Illuminate\Database\Eloquent\Model;

class Artikel extends Model
{
    protected $table = 'artikelen';

    protected $fillable = ['import_id', 'code', 'origineel', 'huidig', 'nieuwe_artikelgroep'];

    protected $casts = ['origineel' => 'array', 'huidig' => 'array'];

    /** Past één veld aan. Code mag nooit gewijzigd worden. */
    public function zet(string $veld, mixed $waarde): void
    {
        if ($veld === 'Code') {
            return;
        }
        $rij = $this->huidig;
        $rij[$veld] = $waarde;
        $this->huidig = $rij;
    }

    /** @return array<int, array{veld: string, oud: mixed, nieuw: mixed}> */
    public function wijzigingen(): array
    {
        $uit = [];
        foreach ($this->huidig as $veld => $nieuw) {
            $oud = $this->origineel[$veld] ?? '';
            $zelfde = str_contains(mb_strtolower($veld), 'prijs') && Bedrag::lees($nieuw) !== null
                ? Bedrag::gelijk($oud, $nieuw)
                : trim((string) $oud) === trim((string) $nieuw);
            if (! $zelfde) {
                $uit[] = ['veld' => $veld, 'oud' => $oud, 'nieuw' => $nieuw];
            }
        }

        return $uit;
    }

    public function isGewijzigd(): bool
    {
        return $this->nieuwe_artikelgroep !== null || $this->wijzigingen() !== [];
    }
}
