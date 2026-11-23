<?php

// MAX – Epic 1 (US-1.1, US-1.2): één artikel, zoals het binnenkwam en nu is.

namespace App\Models;

use App\Services\Bedrag;
use Illuminate\Database\Eloquent\Model;

class Artikel extends Model
{
    protected $table = 'artikelen';

    protected $fillable = [
        'import_id', 'code', 'origineel', 'huidig', 'nieuwe_artikelgroep',
    ];

    protected $casts = ['origineel' => 'array', 'huidig' => 'array'];


    // MAX – Epic 1: huidige waarde van een veld als nette tekst.
    public function veld(string $naam): string
    {
        return trim((string) ($this->huidig[$naam] ?? ''));
    }


    // MAX – Epic 1: past één veld aan. Code mag nooit gewijzigd worden.
    public function zet(string $veld, mixed $waarde): void
    {
        if ($veld === 'Code') {
            return;
        }
        $rij = $this->huidig;
        $rij[$veld] = $waarde;
        $this->huidig = $rij;
    }


    /**
     * MAX – Epic 1 (US-1.2): velden die anders zijn dan bij het importeren.
     *
     * @return array<int, array{veld: string, oud: mixed, nieuw: mixed}>
     */
    public function wijzigingen(): array
    {
        $uit = [];
        foreach ($this->huidig as $veld => $nieuw) {
            $oud = $this->origineel[$veld] ?? '';
            $isPrijs = str_contains(mb_strtolower($veld), 'prijs')
                && Bedrag::lees($nieuw) !== null;
            $zelfde = $isPrijs
                ? Bedrag::gelijk($oud, $nieuw)
                : trim((string) $oud) === trim((string) $nieuw);
            if (! $zelfde) {
                $uit[] = ['veld' => $veld, 'oud' => $oud, 'nieuw' => $nieuw];
            }
        }

        return $uit;
    }


    // MAX – Epic 1: gewijzigd veld of nieuwe artikelgroep.
    public function isGewijzigd(): bool
    {
        return $this->nieuwe_artikelgroep !== null
            || $this->wijzigingen() !== [];
    }
}
