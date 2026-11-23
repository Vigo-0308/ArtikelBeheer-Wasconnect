<?php

// MAX – Epic 1 (US-1.1): tabellen voor het geïmporteerde bestand en de
// artikelen.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // MAX – Epic 1: tabellen aanmaken.
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->string('bestandsnaam');
            // Kolomvolgorde van het geïmporteerde bestand.
            $table->json('kolommen');
            $table->timestamps();
        });

        Schema::create('artikelen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            // Code uit Exact, wordt nooit gewijzigd.
            $table->string('code')->index();
            // De rij zoals hij binnenkwam, en na bewerken.
            $table->json('origineel');
            $table->json('huidig');
            // Kan niet geïmporteerd worden, komt op een apart tabblad.
            $table->string('nieuwe_artikelgroep')->nullable();
            $table->timestamps();
        });
    }


    // MAX – Epic 1: tabellen weghalen.
    public function down(): void
    {
        Schema::dropIfExists('artikelen');
        Schema::dropIfExists('imports');
    }
};
