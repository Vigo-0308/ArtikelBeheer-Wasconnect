<?php

// MAX – Epic 1 (US-1.1): tabellen voor het geïmporteerde bestand en de artikelen.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->string('bestandsnaam');
            $table->json('kolommen');           // kolomvolgorde van het geïmporteerde bestand
            $table->timestamps();
        });

        Schema::create('artikelen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            $table->string('code')->index();   // Code uit Exact, wordt nooit gewijzigd
            $table->json('origineel');          // de rij zoals hij binnenkwam
            $table->json('huidig');             // de rij na bewerken
            $table->string('nieuwe_artikelgroep')->nullable();  // kan niet geïmporteerd worden, komt op een apart tabblad
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artikelen');
        Schema::dropIfExists('imports');
    }
};
