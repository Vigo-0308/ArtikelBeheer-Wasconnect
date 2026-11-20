<?php

// MAX – Epic 1 (US-1.1, US-1.4): importeren en het controlerapport.

namespace App\Http\Controllers;

use App\Models\Import;
use App\Services\Bestand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Epic 1: artikelbestand uit Exact importeren. */
class ImportController extends Controller
{
    public function create()
    {
        return view('importeren', ['import' => Import::huidige(), 'kolommen' => config('wasconnect.kolommen')]);
    }

    public function store(Request $request)
    {
        $request->validate(
            ['bestand' => 'required|file|mimes:xlsx,xls,csv,txt|max:20480'],
            ['bestand.*' => 'Kies een Excel- of CSV-bestand van maximaal 20 MB.']
        );
        $upload = $request->file('bestand');

        try {
            $data = Bestand::lees($upload->getRealPath(), ['Code', 'Omschrijving']);
        } catch (\Throwable $e) {
            return back()->withErrors(['bestand' => 'Het bestand kon niet gelezen worden. Controleer of het een Excel- of CSV-bestand is.']);
        }

        if (! in_array('Code', $data['kolommen'], true) || ! in_array('Omschrijving', $data['kolommen'], true)) {
            return back()->withErrors(['bestand' => 'De kolommen Code en Omschrijving zijn niet gevonden. Exporteer de artikelen opnieuw uit Exact met de kolomkoppen erbij.']);
        }

        $verwacht = config('wasconnect.kolommen');
        $codes = array_map(fn ($rij) => trim((string) $rij['Code']), $data['rijen']);

        DB::transaction(function () use ($data, $upload) {
            Import::query()->delete();      // één werkbestand tegelijk; het oude vervalt
            $import = Import::create(['bestandsnaam' => $upload->getClientOriginalName(), 'kolommen' => $data['kolommen']]);
            $nu = now();
            foreach (array_chunk($data['rijen'], 500) as $blok) {
                $import->artikelen()->insert(array_map(fn ($rij) => [
                    'import_id' => $import->id,
                    'code' => trim((string) $rij['Code']),
                    'origineel' => json_encode($rij, JSON_UNESCAPED_UNICODE),
                    'huidig' => json_encode($rij, JSON_UNESCAPED_UNICODE),
                    'created_at' => $nu,
                    'updated_at' => $nu,
                ], $blok));
            }
        });

        return redirect()->route('import.create')->with('rapport', [
            'bestand' => $upload->getClientOriginalName(),
            'aantal' => count($data['rijen']),
            'ontbreekt' => array_values(array_diff($verwacht, $data['kolommen'])),
            'onbekend' => array_values(array_diff($data['kolommen'], $verwacht)),
            'dubbel' => count($codes) - count(array_unique($codes)),
            'zonder_code' => count(array_filter($codes, fn ($c) => $c === '')),
        ]);
    }
}
