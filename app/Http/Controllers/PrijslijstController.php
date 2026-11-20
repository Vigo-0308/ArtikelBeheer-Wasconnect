<?php

// TIM – Epic 3 (US-3.1 t/m 3.4): prijslijst uploaden, profiel kiezen, prijzen overnemen.

namespace App\Http\Controllers;

use App\Models\Artikel;
use App\Models\Import;
use App\Services\Bestand;
use App\Services\PrijslijstKoppeling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Epic 3: prijslijst van een leverancier koppelen en prijzen overnemen. */
class PrijslijstController extends Controller
{
    public function index()
    {
        $import = Import::huidige();
        if (! $import) {
            return redirect()->route('import.create');
        }

        $lijst = session('prijslijst');
        $regels = [];
        if ($lijst && Storage::exists($lijst['pad'])) {
            $regels = $this->vergelijk($lijst, $import);
        } else {
            $lijst = null;
        }

        return view('prijslijst', ['lijst' => $lijst, 'regels' => $regels, 'profielen' => config('wasconnect.profielen')]);
    }

    public function store(Request $request)
    {
        $request->validate(
            ['bestand' => 'required|file|mimes:xlsx,xls,csv,txt|max:20480'],
            ['bestand.*' => 'Kies een Excel- of CSV-bestand van maximaal 20 MB.']
        );
        $pad = $request->file('bestand')->store('prijslijsten');

        try {
            $data = Bestand::lees(Storage::path($pad));
        } catch (\Throwable $e) {
            Storage::delete($pad);

            return back()->withErrors(['bestand' => 'De prijslijst kon niet gelezen worden. Controleer of het een Excel- of CSV-bestand is.']);
        }

        $kolommen = $data['kolommen'];
        $profiel = in_array('Nettoprijs', $kolommen, true) && in_array('Kleur', $kolommen, true) ? 'tricorp'
            : (in_array('EANnummer', $kolommen, true) ? 'lijst2' : 'vrij');

        session(['prijslijst' => [
            'pad' => $pad,
            'naam' => $request->file('bestand')->getClientOriginalName(),
            'kolommen' => $kolommen,
            'profiel' => $profiel,
            'instelling' => $this->instellingVan($profiel, $kolommen),
        ]]);

        return redirect()->route('prijslijst.index');
    }

    /** Ander profiel kiezen of de koppeling met de hand bijstellen. */
    public function instellen(Request $request)
    {
        $lijst = session('prijslijst');
        if (! $lijst) {
            return redirect()->route('prijslijst.index');
        }

        if ($request->input('profiel') !== $lijst['profiel']) {
            $lijst['profiel'] = array_key_exists($request->input('profiel'), config('wasconnect.profielen')) ? $request->input('profiel') : 'vrij';
            $lijst['instelling'] = $this->instellingVan($lijst['profiel'], $lijst['kolommen']);
        } else {
            $kolom = fn ($naam) => in_array($request->input($naam), $lijst['kolommen'], true) ? $request->input($naam) : '';
            $lijst['instelling'] = [
                'sleutel' => $kolom('sleutel') ?: ($lijst['kolommen'][0] ?? ''),
                'veld' => in_array($request->input('veld'), ['Barcode', 'Code', 'Artikelcode leverancier'], true) ? $request->input('veld') : 'Barcode',
                'voorvoegsel' => (string) $request->input('voorvoegsel', ''),
                'eerste_tekens' => max(0, (int) $request->input('eerste_tekens', 0)),
                'inkoop' => $kolom('inkoop'),
                'advies' => $kolom('advies'),
            ];
        }
        session(['prijslijst' => $lijst]);

        return redirect()->route('prijslijst.index');
    }

    public function overnemen(Request $request)
    {
        $lijst = session('prijslijst');
        $import = Import::huidige();
        if (! $lijst || ! $import) {
            return redirect()->route('prijslijst.index');
        }

        $gekozen = array_map('intval', (array) $request->input('artikelen', []));
        $aantal = 0;
        foreach ($this->vergelijk($lijst, $import) as $regel) {
            if ($regel['artikel_id'] === null || ! in_array($regel['artikel_id'], $gekozen, true)) {
                continue;
            }
            $artikel = Artikel::find($regel['artikel_id']);
            if ($regel['inkoop_wijkt_af']) {
                $artikel->zet('Inkoopprijs', $regel['inkoop_lijst']);
            }
            if ($regel['advies_wijkt_af']) {
                $artikel->zet('Verkoopprijs', $regel['advies_lijst']);
            }
            $artikel->save();
            $aantal++;
        }

        return redirect()->route('prijslijst.index')->with('melding', "Prijzen overgenomen bij $aantal artikelen.");
    }

    public function destroy()
    {
        if ($lijst = session('prijslijst')) {
            Storage::delete($lijst['pad']);
        }
        session()->forget('prijslijst');

        return redirect()->route('prijslijst.index');
    }

    private function vergelijk(array $lijst, Import $import): array
    {
        $prijsregels = Bestand::lees(Storage::path($lijst['pad']))['rijen'];
        $artikelen = $import->artikelen()->get()->mapWithKeys(fn (Artikel $a) => [$a->id => $a->huidig])->all();

        return (new PrijslijstKoppeling())->vergelijk($prijsregels, $artikelen, $lijst['instelling']);
    }

    private function instellingVan(string $profiel, array $kolommen): array
    {
        $p = config("wasconnect.profielen.$profiel");
        $bestaat = fn ($kolom) => in_array($kolom, $kolommen, true) ? $kolom : '';

        return [
            'sleutel' => $bestaat($p['sleutel']) ?: ($kolommen[0] ?? ''),
            'veld' => $p['veld'],
            'voorvoegsel' => $p['voorvoegsel'],
            'eerste_tekens' => $p['eerste_tekens'],
            'inkoop' => $bestaat($p['inkoop']),
            'advies' => $bestaat($p['advies']),
        ];
    }
}
