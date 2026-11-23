<?php

// MAX – Epic 1 (US-1.1): één geïmporteerd Exact-bestand.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Import extends Model
{
    protected $fillable = ['bestandsnaam', 'kolommen'];

    protected $casts = ['kolommen' => 'array'];


    // MAX – Epic 1: de artikelen uit dit bestand.
    public function artikelen(): HasMany
    {
        return $this->hasMany(Artikel::class);
    }


    // MAX – Epic 1: de tool werkt altijd met het laatst geïmporteerde bestand.
    public static function huidige(): ?self
    {
        return static::latest('id')->first();
    }
}
