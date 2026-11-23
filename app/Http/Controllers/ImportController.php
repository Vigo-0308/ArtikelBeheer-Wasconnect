<?php

// MAX – Epic 1 (US-1.1, US-1.4): artikelbestand uit Exact importeren.

namespace App\Http\Controllers;

use App\Models\Import;
use App\Services\Bestand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ImportController extends Controller
{
    // MAX – Epic 1 (US-1.1): scherm Importeren.
    public function create()
    {
        return view('importeren', [
            'kolommen' => config('wasconnect.kolommen'),
        ]);
    }


    // MAX – Epic 1 (US-1.1, US-1.4): bestand inlezen en controlerapport.
    public function store(Request $request)
    {
        $request->validate(
            ['bestand' => 'required|file|mimes:xlsx,xls,csv,txt|max:20480'],
            ['bestand.*' => 'Kies een Excel- of CSV-bestand van maximaal '
                .'20 MB.']
        );
        $upload = $request->file('bestand');
        $naam = $upload->getClientOriginalName();

        try {
            $data = Bestand::lees(
                $upload->getRealPath(), ['Code', 'Omschrijving']
            );
        } catch (\Throwable) {
            return back()->withErrors(['bestand' => 'Het bestand kon niet '
                .'gelezen worden. Controleer of het een Excel- of '
                .'CSV-bestand is.']);
        }

        if (array_diff(['Code', 'Omschrijving'], $data['kolommen'])) {
            return back()->withErrors(['bestand' => 'De kolommen Code en '
                .'Omschrijving zijn niet gevonden. Exporteer de artikelen '
                .'opnieuw uit Exact met de kolomkoppen erbij.']);
        }

        DB::transaction(function () use ($data, $naam) {
            // Eén werkbestand tegelijk; het oude vervalt.
            Import::query()->delete();
            $import = Import::create([
                'bestandsnaam' => $naam,
                'kolommen' => $data['kolommen'],
            ]);
            $nu = now();
            foreach (array_chunk($data['rijen'], 500) as $blok) {
                $regels = [];
                foreach ($blok as $rij) {
                    $json = json_encode($rij, JSON_UNESCAPED_UNICODE);
                    $regels[] = [
                        'import_id' => $import->id,
                        'code' => trim((string) $rij['Code']),
                        'origineel' => $json,
                        'huidig' => $json,
                        'created_at' => $nu,
                        'updated_at' => $nu,
                    ];
                }
                $import->artikelen()->insert($regels);
            }
        });

        $verwacht = config('wasconnect.kolommen');
        $kolommen = $data['kolommen'];
        $codes = array_map(
            fn ($rij) => trim((string) $rij['Code']), $data['rijen']
        );

        return redirect()->route('import.create')->with('rapport', [
            'bestand' => $naam,
            'aantal' => count($codes),
            'ontbreekt' => array_values(array_diff($verwacht, $kolommen)),
            'onbekend' => array_values(array_diff($kolommen, $verwacht)),
            'dubbel' => count($codes) - count(array_unique($codes)),
            'zonder_code' => count(array_keys($codes, '', true)),
        ]);
    }
}
