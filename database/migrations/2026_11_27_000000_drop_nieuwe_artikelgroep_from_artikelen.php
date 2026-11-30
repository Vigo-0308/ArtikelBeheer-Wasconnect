<?php

// MAX – Epic 1: kolom nieuwe_artikelgroep weghalen. Exact kan de
// artikelgroep niet via import wijzigen, dus de tool bewaart hem niet meer.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // MAX – Epic 1: kolom weghalen.
    public function up(): void
    {
        Schema::table('artikelen', function (Blueprint $table) {
            $table->dropColumn('nieuwe_artikelgroep');
        });
    }


    // MAX – Epic 1: kolom terugzetten.
    public function down(): void
    {
        Schema::table('artikelen', function (Blueprint $table) {
            $table->string('nieuwe_artikelgroep')->nullable()
                ->after('huidig');
        });
    }
};
