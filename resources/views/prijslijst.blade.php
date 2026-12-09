{{-- TIM – Epic 3 (US-3.1 t/m 3.4): scherm Prijslijst. --}}
@extends('layouts.app')
@section('titel', 'Prijslijst')

@section('inhoud')
@php
    $getal = fn ($n) => number_format($n, 0, ',', '.');
    $bedrag = fn ($b) => \App\Services\Bedrag::toon($b);
    $tellingen = ['regels', 'gekoppeld', 'verschillen', 'niet_gevonden'];
@endphp


{{-- TIM – Epic 3: uitleg --}}
<div>
    <h1>Prijslijsten van leveranciers koppelen</h1>
    <p class="lead">
        Upload één of meer prijslijsten, kies per lijst het leveranciersprofiel
        en vergelijk de inkoop- en adviesprijzen met wat nu in Exact staat. Er
        wordt pas iets overgenomen als je dat zelf kiest.
    </p>
</div>

@include('partials.prijslijst-tabs')


{{-- MAX – Epic 3: meerdere prijslijsten tegelijk uploaden --}}
<form class="drop" id="upload" method="post"
    action="{{ route('prijslijst.store') }}" enctype="multipart/form-data">
    @csrf
    <label for="bestanden">
        <b>{{ $lijsten ? 'Nog meer prijslijsten toevoegen'
            : 'Prijslijsten uploaden' }}</b>
    </label>
    <div class="lead">
        Je kunt meerdere bestanden tegelijk kiezen (maximaal 20). Excel (.xlsx,
        .xls) of CSV, maximaal 200 MB per bestand. Grote lijsten lezen als CSV
        het snelst in.
    </div>
    <input type="file" id="bestanden" name="bestanden[]"
        accept=".xlsx,.xls,.csv,.txt" multiple required>
    <button class="primary" type="submit">Uploaden</button>
    <div class="lead" id="bezig" hidden>
        Bezig met uploaden en inlezen. Bij grote bestanden kan dit een paar
        minuten duren; laat dit venster open.
    </div>
</form>
<script>
    document.getElementById('upload').addEventListener('submit', function () {
        this.querySelector('button[type=submit]').disabled = true;
        document.getElementById('bezig').hidden = false;
    });
</script>


{{-- MAX – Epic 3: overzicht van de ingelezen lijsten --}}
@if ($lijsten)
    <div class="tablebox">
        <table>
            <thead>
                <tr>
                    <th>Prijslijst</th><th>Profiel</th>
                    <th class="num">Regels</th><th class="num">Gekoppeld</th>
                    <th class="num">Prijsverschillen</th>
                    <th class="num">Niet gevonden</th><th></th>
                </tr>
            </thead>
            <tbody>
            @foreach ($lijsten as $id => $l)
                @php
                    $actief = $lijst && $lijst['id'] === $id;
                @endphp
                <tr @class(['changed' => $actief])>
                    <td>
                        @if ($actief)
                            <b>{{ $l['naam'] }}</b>
                        @else
                            <a href="{{ route('prijslijst.index',
                                ['lijst' => $id]) }}">{{ $l['naam'] }}</a>
                        @endif
                    </td>
                    <td>
                        {{ $profielen[$l['profiel']]['naam'] ?? $l['profiel'] }}
                    </td>
                    @foreach ($tellingen as $cijfer)
                        <td class="num">
                            {{ $getal($l['cijfers'][$cijfer]) }}
                        </td>
                    @endforeach
                    <td>
                        <form class="inline" method="post"
                            action="{{ route('prijslijst.destroy') }}">
                            @csrf @method('DELETE')
                            <input type="hidden" name="lijst" value="{{ $id }}">
                            <button class="small" type="submit">
                                Verwijderen
                            </button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @if (count($lijsten) > 1)
        <form class="row" method="post"
            action="{{ route('prijslijst.destroy') }}"
            onsubmit="return confirm('Alle prijslijsten verwijderen?')">
            @csrf @method('DELETE')
            <button type="submit">Alle prijslijsten verwijderen</button>
        </form>
    @endif
@endif


@if ($lijst)
    @php
        $inst = $lijst['instelling'];
        $methode = $inst['methode'] ?? 'gelijk';
        $c = $lijst['cijfers'];
        $methodes = [
            'gelijk' => 'Code is gelijk',
            'begin' => 'Cijfers Exact = begin lijstcode',
            'model' => 'Model + maat + kleur',
            'kopje' => 'Model uit kopje + kleur',
        ];
        $filters = [
            'verschillen' => 'Prijsverschillen', 'gelijk' => 'Gelijk',
            'niet-gevonden' => 'Niet gevonden', 'alle' => 'Alle regels',
            'eenheid' => 'Eenheidsafwijkingen',
            'ontbreekt' => 'Ontbreekt bij leverancier',
        ];
        $leveranciers = config('wasconnect.leveranciers', []);
        $velden = \App\Http\Controllers\PrijslijstController::VELDEN;
        // Extra kolommen per methode; de rest gaat verborgen mee.
        $extraKolommen = match ($methode) {
            'model' => ['maat' => 'Maat uit', 'kleur' => 'Kleur uit'],
            'begin' => [
                'kleur' => 'Kleur uit', 'kleurnr' => 'Kleurnummer uit',
                'product' => 'Productnaam uit',
            ],
            default => [],
        };
        $extraKolommen['eenheid'] = 'Inkoopeenheid uit';
        $extraKolommen['factor'] = 'Omrekenfactor uit';
        $extraKolommen['verkoopeenheid'] = 'Verkoopeenheid uit';
        $prijsKolommen = [
            'inkoop' => 'Inkoopprijs uit', 'advies' => 'Adviesprijs uit',
        ];
    @endphp


    {{-- TIM / MAX – Epic 3 (US-3.2): profiel en koppeling instellen --}}
    <div class="panel">
        <h2>{{ $lijst['naam'] }}</h2>
        <form class="row" method="post"
            action="{{ route('prijslijst.instellen') }}">
            @csrf
            <input type="hidden" name="lijst" value="{{ $lijst['id'] }}">
            <label class="f">Leveranciersprofiel
                <select name="profiel">
                    @foreach ($profielen as $sleutel => $profiel)
                        <option value="{{ $sleutel }}"
                            @selected($lijst['profiel'] === $sleutel)
                        >{{ $profiel['naam'] }}</option>
                    @endforeach
                </select>
            </label>

            {{-- MAX – Epic 3: leverancier, methode, maat en kleur --}}
            <label class="f">Alleen artikelen van
                <select name="leverancier">
                    <option value="">Alle leveranciers</option>
                    @foreach ($leveranciers as $code => $levNaam)
                        <option value="{{ $code }}" @selected(
                            ($inst['leverancier'] ?? '') === (string) $code
                        )>{{ $levNaam }} ({{ $code }})</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Koppelmethode
                <select name="methode">
                    @foreach ($methodes as $waarde => $label)
                        <option value="{{ $waarde }}"
                            @selected($methode === $waarde)
                        >{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Koppelkolom prijslijst
                <select name="sleutel">
                    @foreach ($lijst['kolommen'] as $kolom)
                        <option @selected($inst['sleutel'] === $kolom)
                        >{{ $kolom }}</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Exact-veld
                <select name="veld">
                    @foreach ($velden as $veld)
                        <option @selected($inst['veld'] === $veld)
                        >{{ $veld }}</option>
                    @endforeach
                </select>
            </label>
            @foreach ([
                'maat', 'kleur', 'kleurnr', 'product', 'eenheid', 'factor',
                'verkoopeenheid',
            ] as $veldnaam)
                @if (isset($extraKolommen[$veldnaam]))
                    <label class="f">{{ $extraKolommen[$veldnaam] }}
                        <select name="{{ $veldnaam }}">
                            <option value="">Kies kolom</option>
                            @foreach ($lijst['kolommen'] as $kolom)
                                <option @selected(
                                    ($inst[$veldnaam] ?? '') === $kolom
                                )>{{ $kolom }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <input type="hidden" name="{{ $veldnaam }}"
                        value="{{ $inst[$veldnaam] ?? '' }}">
                @endif
            @endforeach
            @if ($methode === 'gelijk')
                <label class="f">Voorvoegsel
                    <input type="text" name="voorvoegsel" class="smal"
                        value="{{ $inst['voorvoegsel'] }}">
                </label>
                <label class="f">Eerste tekens
                    <input type="number" name="eerste_tekens" min="0"
                        class="smal" value="{{ $inst['eerste_tekens'] }}">
                </label>
            @else
                <input type="hidden" name="voorvoegsel"
                    value="{{ $inst['voorvoegsel'] }}">
                <input type="hidden" name="eerste_tekens"
                    value="{{ $inst['eerste_tekens'] }}">
            @endif

            {{-- TIM – Epic 3: welke kolommen de prijzen zijn --}}
            @foreach ($prijsKolommen as $veldnaam => $label)
                <label class="f">{{ $label }}
                    <select name="{{ $veldnaam }}">
                        <option value="">Niet overnemen</option>
                        @foreach ($lijst['kolommen'] as $kolom)
                            <option @selected($inst[$veldnaam] === $kolom)
                            >{{ $kolom }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <label class="f">&nbsp;
                <button type="submit">Opnieuw vergelijken</button>
            </label>
        </form>

        {{-- TIM – Epic 3 (US-3.3): cijfers en filter --}}
        <div class="stats">
            <div class="stat">
                <b>{{ $getal($c['regels']) }}</b>
                <span>regels in prijslijst</span>
            </div>
            <div class="stat">
                <b>{{ $getal($c['gekoppeld']) }}</b><span>gekoppeld</span>
            </div>
            <div class="stat">
                <b>{{ $getal($c['verschillen']) }}</b>
                <span>prijsverschillen</span>
            </div>
            <div class="stat">
                <b>{{ $getal($c['niet_gevonden']) }}</b>
                <span>niet gevonden</span>
            </div>
            <div class="stat">
                <b>{{ $getal($c['eenheid_afwijkingen']) }}</b>
                <span>eenheidsafwijkingen</span>
            </div>
            <div class="stat">
                <b>{{ $getal($c['ontbreekt_in_lijst']) }}</b>
                <span>ontbreekt in leveranciersbestand</span>
            </div>
            @if ($c['al_gekoppeld'] ?? 0)
                <div class="stat">
                    <b>{{ $getal($c['al_gekoppeld']) }}</b>
                    <span>andere maat/kleur van al gekoppeld artikel</span>
                </div>
            @endif
        </div>
        <div class="row">
            @foreach ($filters as $waarde => $label)
                @if ($toon === $waarde)
                    <button type="button" class="primary" aria-current="true">
                        {{ $label }}
                    </button>
                @else
                    <a class="btn" href="{{ route('prijslijst.index',
                        ['lijst' => $lijst['id'], 'toon' => $waarde]) }}"
                    >{{ $label }}</a>
                @endif
            @endforeach
        </div>
    </div>


    {{-- TIM / MAX – Epic 3 (US-3.3, US-3.4): regels en prijzen overnemen --}}
    <form class="kolom" method="post"
        action="{{ route('prijslijst.overnemen') }}">
        @csrf
        <input type="hidden" name="lijst" value="{{ $lijst['id'] }}">
        <div class="tablebox">
            <table>
                <thead>
                    <tr>
                        <th></th><th>Sleutel</th><th>Code</th>
                        <th>Omschrijving</th>
                        <th>Inkoopeenheid</th>
                        <th class="num">Inkoop nu</th>
                        <th class="num">Inkoop lijst</th>
                        <th class="num">Verkoop nu</th>
                        <th class="num">Advies lijst</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($regels as $regel)
                    @php
                        $wijktAf = $regel['inkoop_wijkt_af']
                            || $regel['advies_wijkt_af'];
                        $gekoppeld = $regel['artikel_id'] !== null;
                    @endphp
                    <tr>
                        <td>
                            @if ($wijktAf)
                                <input type="checkbox" name="artikelen[]"
                                    value="{{ $regel['artikel_id'] }}" checked
                                    aria-label="Prijzen van {{ $regel['code']
                                        }} overnemen">
                            @endif
                        </td>
                        <td class="mono">{{ $regel['sleutel'] }}</td>
                        <td class="mono">{{ $regel['code'] }}</td>
                        <td>{{ $regel['omschrijving'] }}</td>
                        <td>
                            @if ($regel['eenheid_wijkt_af'])
                                <span class="chip warn">
                                    {{ $regel['eenheid_nu'] ?: 'leeg' }} →
                                    {{ $regel['eenheid_lijst'] }}
                                </span>
                                @if (isset($regel['bron']))
                                    @if (($inst['leverancier'] ?? '') === '')
                                        @if ($leveranciers)
                                            <select name="leverancier" required>
                                                <option value="">Kies leverancier</option>
                                                @foreach ($leveranciers as $levCode => $levNaam)
                                                    <option value="{{ $levCode }}">
                                                        {{ $levNaam }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @else
                                            <input name="leverancier"
                                                placeholder="Leverancierscode"
                                                aria-label="Leverancierscode"
                                                required maxlength="50">
                                        @endif
                                    @endif
                                    <button class="small" type="submit"
                                        name="bron" value="{{ $regel['bron'] }}"
                                        formnovalidate
                                        formaction="{{ route('prijslijst.aanmaken') }}">
                                        Nieuw artikel maken
                                    </button>
                                @endif
                            @else
                                {{ $regel['eenheid_nu'] }}
                            @endif
                        </td>
                        <td class="num">{{ $bedrag($regel['inkoop_nu']) }}</td>
                        <td @class(['num', 'vet' => $regel['inkoop_wijkt_af']])
                        >{{ $bedrag($regel['inkoop_lijst']) }}</td>
                        <td class="num">{{ $bedrag($regel['verkoop_nu']) }}</td>
                        <td @class(['num', 'vet' => $regel['advies_wijkt_af']])
                        >{{ $bedrag($regel['advies_lijst']) }}</td>
                        <td>
                            @if ($regel['ontbreekt_in_lijst'] ?? false)
                                <span class="chip warn">
                                    Ontbreekt in leveranciersbestand
                                </span>
                            @elseif (! $gekoppeld && ($regel['dubbel'] ?? false))
                                <span class="chip info">
                                    Artikel al gekoppeld
                                </span>
                            @elseif (! $gekoppeld)
                                <span class="chip info">Niet in Exact</span>
                                @if (isset($regel['bron']))
                                    @if (($inst['leverancier'] ?? '') === '')
                                        @if ($leveranciers)
                                            <select name="leverancier" required>
                                                <option value="">Kies leverancier</option>
                                                @foreach ($leveranciers as $levCode => $levNaam)
                                                    <option value="{{ $levCode }}">
                                                        {{ $levNaam }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @else
                                            <input name="leverancier"
                                                placeholder="Leverancierscode"
                                                aria-label="Leverancierscode"
                                                required maxlength="50">
                                        @endif
                                    @endif
                                    <button class="small" type="submit"
                                        name="bron" value="{{ $regel['bron'] }}"
                                        formnovalidate
                                        formaction="{{ route('prijslijst.aanmaken') }}">
                                        Artikel aanmaken
                                    </button>
                                @endif
                            @elseif ($wijktAf)
                                <span class="chip warn">Prijs wijkt af</span>
                            @else
                                <span class="chip ok">Gelijk</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="empty">
                            Geen regels met dit filter.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pager', ['pagina' => $regels, 'wat' => 'regels'])

        @php
            $opPagina = $regels->getCollection()->contains(
                fn ($r) => $r['inkoop_wijkt_af'] || $r['advies_wijkt_af']
            );
            $vraag = "Alle {$c['verschillen']} prijsverschillen van deze "
                .'lijst overnemen?';
        @endphp
        <div class="row">
            <button class="primary" type="submit" @disabled(! $opPagina)>
                Aangevinkte prijzen op deze pagina overnemen
            </button>
            <button type="submit" name="alles" value="1"
                @disabled(! $c['verschillen'])
                onclick="return confirm(@js($vraag))">
                Alle {{ $getal($c['verschillen']) }} prijsverschillen van deze
                lijst overnemen
            </button>
        </div>
    </form>
@endif
@endsection
