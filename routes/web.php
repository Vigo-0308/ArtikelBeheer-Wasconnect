<?php

// Routes van Artikelbeheer Wasconnect.

use App\Http\Controllers\ArtikelController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PrijslijstController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/importeren');

// ===== MAX – Epic 1 (US-1.1, US-1.4): importeren =====
Route::get('/importeren', [ImportController::class, 'create'])->name('import.create');
Route::post('/importeren', [ImportController::class, 'store'])->name('import.store');

// ===== MAX – Epic 1 (US-1.2): exporteren =====
Route::get('/exporteren', [ExportController::class, 'index'])->name('export.index');
Route::get('/exporteren/download', [ExportController::class, 'download'])->name('export.download');
// ===== einde MAX =====

// ===== DENNIS – Epic 2 (US-2.1 t/m 2.3): artikelen controleren en bewerken =====
Route::get('/artikelen', [ArtikelController::class, 'index'])->name('artikelen.index');
Route::post('/artikelen/omschrijvingen-verbeteren', [ArtikelController::class, 'verbeterAlles'])->name('artikelen.verbeter');
Route::get('/artikelen/onbekende-leveranciers', [ArtikelController::class, 'onbekendeLeveranciers'])->name('artikelen.leveranciers'); // MAX
Route::delete('/artikelen/onbekende-leveranciers', [ArtikelController::class, 'verwijderOnbekendeLeveranciers'])->name('artikelen.leveranciers.verwijderen'); // MAX
Route::post('/artikelen/artikelgroepen-overnemen',[ArtikelController::class, 'groepAlles'])->name('artikelen.groepen'); // MAX
Route::put('/artikelen/{artikel}',[ArtikelController::class, 'update'])->name('artikelen.update');
Route::post('/artikelen/{artikel}/voorstel', [ArtikelController::class, 'voorstel'])->name('artikelen.voorstel');
Route::post('/artikelen/{artikel}/groep', [ArtikelController::class, 'groep'])->name('artikelen.groep');
// ===== einde DENNIS =====

// ===== TIM – Epic 3 (US-3.1 t/m 3.4): prijslijst van een leverancier =====
Route::get('/prijslijst', [PrijslijstController::class, 'index'])->name('prijslijst.index');
Route::post('/prijslijst', [PrijslijstController::class, 'store'])->name('prijslijst.store');
Route::post('/prijslijst/instellen', [PrijslijstController::class, 'instellen'])->name('prijslijst.instellen');
Route::post('/prijslijst/overnemen', [PrijslijstController::class, 'overnemen'])->name('prijslijst.overnemen');
Route::delete('/prijslijst', [PrijslijstController::class, 'destroy'])->name('prijslijst.destroy');
// ===== einde TIM =====

// ===== VIGO – Epic 4 (US-4.3): btw-code verkoop overal op VH zetten =====
Route::post('/artikelen/btw-verkoop', [ArtikelController::class, 'btwAlles'])->name('artikelen.btw');
// ===== einde VIGO =====