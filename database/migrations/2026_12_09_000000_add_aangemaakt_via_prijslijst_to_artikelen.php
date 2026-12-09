<?php

// TIM – Epic 3: bewaar welke artikelen via een leverancierslijst zijn gemaakt.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // TIM – Epic 3: markeer nieuw aangemaakte leveranciersartikelen.
    public function up(): void
    {
        Schema::table('artikelen', function (Blueprint $table) {
            $table->boolean('aangemaakt_via_prijslijst')->default(false);
        });
    }


    // TIM – Epic 3: haal het herkenningsveld weer weg.
    public function down(): void
    {
        Schema::table('artikelen', function (Blueprint $table) {
            $table->dropColumn('aangemaakt_via_prijslijst');
        });
    }
};
