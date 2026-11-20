{{-- TIM – Epic 3 (US-3.1 t/m 3.4): scherm Prijslijst. MAX: meerdere (grote) prijslijsten tegelijk. --}}
@extends('layouts.app')
@section('titel', 'Prijslijst')

@section('inhoud')
<div>
    <h1>Prijslijsten van leveranciers koppelen</h1>
    <p class="lead">Upload één of meer prijslijsten, kies per lijst het leveranciersprofiel en vergelijk de inkoop- en adviesprijzen met wat nu in Exact staat. Er wordt pas iets overgenomen als je dat zelf kiest.</p>
</div>

{{-- ===== MAX – Epic 3: meerdere prijslijsten tegelijk uploaden ===== --}}
<form class="drop" id="upload" method="post" action="{{ route('prijslijst.store') }}" enctype="multipart/form-data">
    @csrf
    <label for="bestanden"><b>{{ $lijsten ? 'Nog meer prijslijsten toevoegen' : 'Prijslijsten uploaden' }}</b></label>
    <div class="lead">Je kunt meerdere bestanden tegelijk kiezen (maximaal 20). Excel (.xlsx, .xls) of CSV, maximaal 200 MB per bestand. Grote lijsten lezen als CSV het snelst in.</div>
    <input type="file" id="bestanden" name="bestanden[]" accept=".xlsx,.xls,.csv,.txt" multiple required>
    <button class="primary" type="submit">Uploaden</button>
    <div class="lead" id="bezig" hidden>Bezig met uploaden en inlezen. Bij grote bestanden kan dit een paar minuten duren; laat dit venster open.</div>
</form>
<script>
    document.getElementById('upload').addEventListener('submit', function () {
        this.querySelector('button[type=submit]').disabled = true;
        document.getElementById('bezig').hidden = false;
    });
</script>

@if ($lijsten)
    <div class="tablebox">
        <table>
            <thead>
                <tr><th>Prijslijst</th><th>Profiel</th><th class="num">Regels</th><th class="num">Gekoppeld</th><th class="num">Prijsverschillen</th><th class="num">Niet gevonden</th><th></th></tr>
            </thead>
            <tbody>
                @foreach ($lijsten as $id => $l)
                    <tr @class(['changed' => $lijst && $lijst['id'] === $id])>
                        <td>
                            @if ($lijst && $lijst['id'] === $id)
                                <b>{{ $l['naam'] }}</b>
                            @else
                                <a href="{{ route('prijslijst.index', ['lijst' => $id]) }}">{{ $l['naam'] }}</a>
                            @endif
                        </td>
                        <td>{{ $profielen[$l['profiel']]['naam'] ?? $l['profiel'] }}</td>
                        <td class="num">{{ number_format($l['cijfers']['regels'], 0, ',', '.') }}</td>
                        <td class="num">{{ number_format($l['cijfers']['gekoppeld'], 0, ',', '.') }}</td>
                        <td class="num">{{ number_format($l['cijfers']['verschillen'], 0, ',', '.') }}</td>
                        <td class="num">{{ number_format($l['cijfers']['niet_gevonden'], 0, ',', '.') }}</td>
                        <td>
                            <form class="inline" method="post" action="{{ route('prijslijst.destroy') }}">@csrf @method('DELETE')
                                <input type="hidden" name="lijst" value="{{ $id }}">
                                <button class="small" type="submit">Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (count($lijsten) > 1)
        <form class="row" method="post" action="{{ route('prijslijst.destroy') }}" onsubmit="return confirm('Alle prijslijsten verwijderen?')">@csrf @method('DELETE')
            <button type="submit">Alle prijslijsten verwijderen</button>
        </form>
    @endif
@endif
{{-- ===== einde MAX ===== --}}

@if ($lijst)
    @php
        $inst = $lijst['instelling'];
        $c = $lijst['cijfers'];
    @endphp
    <div class="panel">
        <h2>{{ $lijst['naam'] }}</h2>
        <form class="row" method="post" action="{{ route('prijslijst.instellen') }}">
            @csrf
            <input type="hidden" name="lijst" value="{{ $lijst['id'] }}">
            <label class="f">Leveranciersprofiel
                <select name="profiel">
                    @foreach ($profielen as $sleutel => $profiel)
                        <option value="{{ $sleutel }}" @selected($lijst['profiel'] === $sleutel)>{{ $profiel['naam'] }}</option>
                    @endforeach
                </select>
            </label>
            {{-- ===== MAX – Epic 3: koppelmethode, leverancier, maat en kleur ===== --}}
            <label class="f">Alleen artikelen van
                <select name="leverancier">
                    <option value="">Alle leveranciers</option>
                    @foreach (config('wasconnect.leveranciers', []) as $code => $levNaam)
                        <option value="{{ $code }}" @selected(($inst['leverancier'] ?? '') === (string) $code)>{{ $levNaam }} ({{ $code }})</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Koppelmethode
                <select name="methode">
                    @foreach (['gelijk' => 'Code is gelijk', 'begin' => 'Cijfers Exact = begin lijstcode', 'model' => 'Model + maat + kleur', 'kopje' => 'Model uit kopje + kleur'] as $waarde => $label)
                        <option value="{{ $waarde }}" @selected(($inst['methode'] ?? 'gelijk') === $waarde)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Koppelkolom prijslijst
                <select name="sleutel">
                    @foreach ($lijst['kolommen'] as $kolom)
                        <option @selected($inst['sleutel'] === $kolom)>{{ $kolom }}</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Exact-veld
                <select name="veld">
                    @foreach (\App\Http\Controllers\PrijslijstController::VELDEN as $veld)
                        <option @selected($inst['veld'] === $veld)>{{ $veld }}</option>
                    @endforeach
                </select>
            </label>
            @if (($inst['methode'] ?? 'gelijk') === 'model')
                @foreach (['maat' => 'Maat uit', 'kleur' => 'Kleur uit'] as $veldnaam => $label)
                    <label class="f">{{ $label }}
                        <select name="{{ $veldnaam }}">
                            <option value="">Kies kolom</option>
                            @foreach ($lijst['kolommen'] as $kolom)
                                <option @selected(($inst[$veldnaam] ?? '') === $kolom)>{{ $kolom }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            @else
                <input type="hidden" name="maat" value="{{ $inst['maat'] ?? '' }}">
                <input type="hidden" name="kleur" value="{{ $inst['kleur'] ?? '' }}">
            @endif
            @if (($inst['methode'] ?? 'gelijk') === 'gelijk')
                <label class="f">Voorvoegsel <input type="text" name="voorvoegsel" value="{{ $inst['voorvoegsel'] }}" style="width:80px"></label>
                <label class="f">Eerste tekens <input type="number" name="eerste_tekens" min="0" value="{{ $inst['eerste_tekens'] }}" style="width:80px"></label>
            @else
                <input type="hidden" name="voorvoegsel" value="{{ $inst['voorvoegsel'] }}">
                <input type="hidden" name="eerste_tekens" value="{{ $inst['eerste_tekens'] }}">
            @endif
            {{-- ===== einde MAX ===== --}}
            <label class="f">Inkoopprijs uit
                <select name="inkoop">
                    <option value="">Niet overnemen</option>
                    @foreach ($lijst['kolommen'] as $kolom)
                        <option @selected($inst['inkoop'] === $kolom)>{{ $kolom }}</option>
                    @endforeach
                </select>
            </label>
            <label class="f">Adviesprijs uit
                <select name="advies">
                    <option value="">Niet overnemen</option>
                    @foreach ($lijst['kolommen'] as $kolom)
                        <option @selected($inst['advies'] === $kolom)>{{ $kolom }}</option>
                    @endforeach
                </select>
            </label>
            <label class="f">&nbsp;<button type="submit">Opnieuw vergelijken</button></label>
        </form>
        <div class="stats">
            <div class="stat"><b>{{ number_format($c['regels'], 0, ',', '.') }}</b><span>regels in prijslijst</span></div>
            <div class="stat"><b>{{ number_format($c['gekoppeld'], 0, ',', '.') }}</b><span>gekoppeld</span></div>
            <div class="stat"><b>{{ number_format($c['verschillen'], 0, ',', '.') }}</b><span>prijsverschillen</span></div>
            <div class="stat"><b>{{ number_format($c['niet_gevonden'], 0, ',', '.') }}</b><span>niet gevonden</span></div>
            @if ($c['al_gekoppeld'] ?? 0)
                <div class="stat"><b>{{ number_format($c['al_gekoppeld'], 0, ',', '.') }}</b><span>andere maat/kleur van al gekoppeld artikel</span></div>
            @endif
        </div>
        <div class="row">
            @foreach (['verschillen' => 'Prijsverschillen', 'gelijk' => 'Gelijk', 'niet-gevonden' => 'Niet gevonden', 'alle' => 'Alle regels'] as $waarde => $label)
                @if ($toon === $waarde)
                    <button type="button" class="primary" aria-current="true">{{ $label }}</button>
                @else
                    <a class="btn" href="{{ route('prijslijst.index', ['lijst' => $lijst['id'], 'toon' => $waarde]) }}">{{ $label }}</a>
                @endif
            @endforeach
        </div>
    </div>

    <form method="post" action="{{ route('prijslijst.overnemen') }}" style="display:flex;flex-direction:column;gap:20px">
        @csrf
        <input type="hidden" name="lijst" value="{{ $lijst['id'] }}">
        <div class="tablebox">
            <table>
                <thead>
                    <tr><th></th><th>Sleutel</th><th>Code</th><th>Omschrijving</th><th class="num">Inkoop nu</th><th class="num">Inkoop lijst</th><th class="num">Verkoop nu</th><th class="num">Advies lijst</th><th>Status</th></tr>
                </thead>
                <tbody>
                @forelse ($regels as $regel)
                    @php
                        $wijktAf = $regel['inkoop_wijkt_af'] || $regel['advies_wijkt_af'];
                    @endphp
                    <tr>
                        <td>
                            @if ($wijktAf)
                                <input type="checkbox" name="artikelen[]" value="{{ $regel['artikel_id'] }}" aria-label="Prijzen van {{ $regel['code'] }} overnemen" checked>
                            @endif
                        </td>
                        <td class="mono">{{ $regel['sleutel'] }}</td>
                        <td class="mono">{{ $regel['code'] }}</td>
                        <td>{{ $regel['omschrijving'] }}</td>
                        <td class="num">{{ \App\Services\Bedrag::toon($regel['inkoop_nu']) }}</td>
                        <td class="num">@if ($regel['inkoop_wijkt_af'])<b>{{ \App\Services\Bedrag::toon($regel['inkoop_lijst']) }}</b>@else{{ \App\Services\Bedrag::toon($regel['inkoop_lijst']) }}@endif</td>
                        <td class="num">{{ \App\Services\Bedrag::toon($regel['verkoop_nu']) }}</td>
                        <td class="num">@if ($regel['advies_wijkt_af'])<b>{{ \App\Services\Bedrag::toon($regel['advies_lijst']) }}</b>@else{{ \App\Services\Bedrag::toon($regel['advies_lijst']) }}@endif</td>
                        <td>
                            @if ($regel['artikel_id'] === null && ($regel['dubbel'] ?? false))
                                <span class="chip info">Artikel al gekoppeld</span>
                            @elseif ($regel['artikel_id'] === null)
                                <span class="chip info">Niet in Exact</span>
                            @elseif ($wijktAf)
                                <span class="chip warn">Prijs wijkt af</span>
                            @else
                                <span class="chip ok">Gelijk</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="empty">Geen regels met dit filter.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="pager">
            <span>{{ number_format($regels->total(), 0, ',', '.') }} regels · pagina {{ $regels->currentPage() }} van {{ $regels->lastPage() }}</span>
            @if ($regels->onFirstPage())
                <button type="button" disabled>Vorige</button>
            @else
                <a class="btn" href="{{ $regels->previousPageUrl() }}">Vorige</a>
            @endif
            @if ($regels->hasMorePages())
                <a class="btn" href="{{ $regels->nextPageUrl() }}">Volgende</a>
            @else
                <button type="button" disabled>Volgende</button>
            @endif
        </div>

        <div class="row">
            <button class="primary" type="submit" @disabled(! $regels->getCollection()->contains(fn ($r) => $r['inkoop_wijkt_af'] || $r['advies_wijkt_af']))>Aangevinkte prijzen op deze pagina overnemen</button>
            <button type="submit" name="alles" value="1" @disabled(! $c['verschillen'])
                onclick="return confirm('Alle {{ $c['verschillen'] }} prijsverschillen van deze lijst overnemen?')">Alle {{ number_format($c['verschillen'], 0, ',', '.') }} prijsverschillen van deze lijst overnemen</button>
        </div>
    </form>
@endif
@endsection
