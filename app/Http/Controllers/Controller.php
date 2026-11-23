<?php

// MAX – basis: gedeeld door alle controllers.

namespace App\Http\Controllers;

use App\Models\Import;
use App\Services\ArtikelControle;

abstract class Controller
{
    // MAX – Epic 1: huidige import; zonder import terug naar Importeren.
    protected function import(): Import
    {
        return Import::huidige() ?? abort(redirect()->route('import.create'));
    }


    // DENNIS – Epic 2: de controle met de spelregels van Wasconnect.
    protected function controle(): ArtikelControle
    {
        return new ArtikelControle(config('wasconnect'));
    }
}
