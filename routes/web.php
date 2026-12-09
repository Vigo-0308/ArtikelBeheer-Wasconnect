<?php

// MAX – basis: routes van Artikelbeheer Wasconnect.

use App\Http\Controllers\ArtikelController as Artikel;
use App\Http\Controllers\BtwPrijsController as BtwPrijs;
use App\Http\Controllers\ExportController as Export;
use App\Http\Controllers\ImportController as Import;
use App\Http\Controllers\LegeVeldenController as LegeVelden;
use App\Http\Controllers\PrijslijstController as Prijslijst;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/importeren');


// MAX – Epic 1 (US-1.1, US-1.2, US-1.4): importeren en exporteren
Route::get('/importeren', [Import::class, 'create'])->name('import.create');
Route::post('/importeren', [Import::class, 'store'])->name('import.store');
Route::get('/exporteren', [Export::class, 'index'])->name('export.index');
Route::get('/exporteren/download', [Export::class, 'download'])
    ->name('export.download');


// DENNIS – Epic 2 (US-2.1 t/m 2.3): artikelen controleren en bewerken
Route::prefix('artikelen')->name('artikelen.')->group(function () {
    Route::get('/', [Artikel::class, 'index'])->name('index');
    Route::post('/omschrijvingen-verbeteren', [Artikel::class, 'verbeterAlles'])
        ->name('verbeter');
    Route::put('/{artikel}', [Artikel::class, 'update'])->name('update');
    Route::post('/{artikel}/voorstel', [Artikel::class, 'voorstel'])
        ->name('voorstel');
});


// MAX – Epic 3: onbekende leverancierscodes bekijken
Route::get('/artikelen/onbekende-leveranciers', [
    Artikel::class, 'onbekendeLeveranciers',
])->name('artikelen.leveranciers');


// VIGO – Epic 4 (US-4.2): btw-code verkoop overal op VH zetten
Route::post('/artikelen/btw-verkoop', [Artikel::class, 'btwAlles'])
    ->name('artikelen.btw');


// VIGO – Epic 4 (US-4.1): per leverancier het land en de btw-code inkoop
Route::get('/artikelen/leveranciers-landen', [BtwPrijs::class, 'landen'])
    ->name('artikelen.landen');


// VIGO – Epic 4 (US-4.2): btw-code inkoop op het land van de leverancier
Route::post('/artikelen/btw-inkoop', [BtwPrijs::class, 'btwInkoop'])
    ->name('artikelen.btw-inkoop');


// VIGO – Epic 4 (US-4.4): prijzen in %: eerst oud en nieuw bekijken, dan
// doorvoeren
Route::post('/artikelen/prijzen-procent/voorbeeld', [
    BtwPrijs::class, 'voorbeeld',
])->name('artikelen.procent.voorbeeld');
Route::post('/artikelen/prijzen-procent', [BtwPrijs::class, 'procent'])
    ->name('artikelen.procent');


// VIGO – Epic 4 (US-4.6): artikelen met lege velden downloaden
Route::get('/artikelen/lege-velden/download', [LegeVelden::class, 'download'])
    ->name('artikelen.leeg.download');


// TIM – Epic 3 (US-3.1 t/m 3.4): prijslijsten van leveranciers
Route::prefix('prijslijst')->name('prijslijst.')->group(function () {
    Route::get('/', [Prijslijst::class, 'index'])->name('index');
    Route::get('/nieuw', [Prijslijst::class, 'nieuweProducten'])
        ->name('nieuwe');
    Route::post('/', [Prijslijst::class, 'store'])->name('store');
    Route::delete('/', [Prijslijst::class, 'destroy'])->name('destroy');
    Route::post('/instellen', [Prijslijst::class, 'instellen'])
        ->name('instellen');
    Route::post('/overnemen', [Prijslijst::class, 'overnemen'])
        ->name('overnemen');
    Route::post('/aanmaken', [Prijslijst::class, 'aanmaken'])
        ->name('aanmaken');
});
