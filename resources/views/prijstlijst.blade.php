{{-- TIM – Epic 3 (US-3.1 t/m 3.4): scherm Prijslijst. --}}
@extends('layouts.app')
@section('titel', 'Prijslijst')

@section('inhoud')
<div>
    <h1>Prijslijst van een leverancier koppelen</h1>
    <p class="lead">Upload de prijslijst, kies het leveranciersprofiel en vergelijk de inkoop- en adviesprijzen met wat nu in Exact staat. Er wordt pas iets overgenomen als je dat zelf aanvinkt.</p>
</div>

@if (! $lijst)
    <form class="drop" method="post" action="{{ route('prijslijst.store') }}" enctype="multipart/form-data">
        @csrf
        <label for="bestand"><b>Prijslijst uploaden</b></label>
        <div class="lead">Excel (.xlsx, .xls) of CSV, maximaal 20 MB.</div>
        <input type="file" id="bestand" name="bestand" accept=".xlsx,.xls,.csv" required>
        <button class="primary" type="submit">Uploaden</button>
    </form>
@else
    @php
        $inst = $lijst['instelling'];
        $gekoppeld = collect($regels)->whereNotNull('artikel_id');
        $verschillen = $gekoppeld->filter(fn ($r) => $r['inkoop_wijkt_af'] || $r['advies_wijkt_af']);
    @endphp
    <div class="panel">
        <div class="row">
            <h2 class="grow">{{ $lijst['naam'] }}</h2>
            <form method="post" action="{{ route('prijslijst.destroy') }}">@csrf @method('DELETE')
                <button type="submit">Andere prijslijst</button>
            </form>
        </div>
        <form class="row" method="post" action="{{ route('prijslijst.instellen') }}">
            @csrf
            <label class="f">Leveranciersprofiel
                <select name="profiel">
                    @foreach ($profielen as $sleutel => $profiel)
                        <option value="{{ $sleutel }}" @selected($lijst['profiel'] === $sleutel)>{{ $profiel['naam'] }}</option>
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
            <label class="f">Voorvoegsel <input type="text" name="voorvoegsel" value="{{ $inst['voorvoegsel'] }}" style="width:80px"></label>
            <label class="f">Eerste tekens <input type="number" name="eerste_tekens" min="0" value="{{ $inst['eerste_tekens'] }}" style="width:80px"></label>
            <label class="f">is gelijk aan Exact-veld
                <select name="veld">
                    @foreach (['Barcode', 'Code', 'Artikelcode leverancier'] as $veld)
                        <option @selected($inst['veld'] === $veld)>{{ $veld }}</option>
                    @endforeach
                </select>
            </label>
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
            <div class="stat"><b>{{ count($regels) }}</b><span>regels in prijslijst</span></div>
            <div class="stat"><b>{{ $gekoppeld->count() }}</b><span>gekoppeld</span></div>
            <div class="stat"><b>{{ $verschillen->count() }}</b><span>prijsverschillen</span></div>
            <div class="stat"><b>{{ count($regels) - $gekoppeld->count() }}</b><span>niet gevonden</span></div>
        </div>
    </div>

    <form method="post" action="{{ route('prijslijst.overnemen') }}" style="display:flex;flex-direction:column;gap:20px">
        @csrf
        <div class="tablebox">
            <table>
                <thead>
                    <tr><th></th><th>Sleutel</th><th>Code</th><th>Omschrijving</th><th class="num">Inkoop nu</th><th class="num">Inkoop lijst</th><th class="num">Verkoop nu</th><th class="num">Advies lijst</th><th>Status</th></tr>
                </thead>
                <tbody>
                @foreach ($regels as $regel)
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
                            @if ($regel['artikel_id'] === null)
                                <span class="chip info">Niet in Exact</span>
                            @elseif ($wijktAf)
                                <span class="chip warn">Prijs wijkt af</span>
                            @else
                                <span class="chip ok">Gelijk</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="row">
            <button class="primary" type="submit" @disabled($verschillen->isEmpty())>Aangevinkte prijzen overnemen</button>
        </div>
    </form>
@endif
@endsection
