{{-- DENNIS – Epic 2 (US-2.1 t/m 2.3): scherm Artikelen. --}}
@extends('layouts.app')
@section('titel', 'Artikelen')

@section('inhoud')


{{-- DENNIS – Epic 2: uitleg --}}
<div>
    <h1>Artikelen controleren</h1>
    <p class="lead">
        Elke regel is getoetst aan de spelregels van Wasconnect. Pas velden
        aan en sla de regel op, of neem een voorstel over. De Code blijft
        altijd zoals hij is.
    </p>
</div>


{{-- DENNIS – Epic 2: cijfers --}}
@php
    $stats = [
        'artikelen' => 'artikelen', 'meldingen' => 'met meldingen',
        'omschrijving' => 'omschrijving', 'btw' => 'btw-code',
        'btw_inkoop' => 'btw inkoop',
        'leverancier' => 'leverancier', 'gewijzigd' => 'gewijzigd',
        'leeg' => 'met lege velden',
    ];
@endphp
<div class="panel">
    <div class="stats">
        @foreach ($stats as $sleutel => $label)
            <div class="stat">
                <b>{{ $cijfers[$sleutel] }}</b><span>{{ $label }}</span>
            </div>
        @endforeach
    </div>
    <div class="row">
        {{-- DENNIS – Epic 2 (US-2.2): alle omschrijvingen verbeteren --}}
        <form method="post" action="{{ route('artikelen.verbeter') }}">
            @csrf
            <button type="submit" @disabled(! $cijfers['te_verbeteren'])>
                Alle omschrijvingen verbeteren
                ({{ $cijfers['te_verbeteren'] }})
            </button>
        </form>

        {{-- VIGO – Epic 4 (US-4.2): btw-code verkoop overal VH --}}
        <form method="post" action="{{ route('artikelen.btw') }}">
            @csrf
            <button type="submit" @disabled(! $cijfers['btw'])>
                Btw-code verkoop overal VH ({{ $cijfers['btw'] }})
            </button>
        </form>

        {{-- VIGO – Epic 4 (US-4.2): btw-code inkoop op het land --}}
        <form method="post" action="{{ route('artikelen.btw-inkoop') }}">
            @csrf
            <button type="submit" @disabled(! $cijfers['btw_inkoop'])>
                Btw-code inkoop op herkomst ({{ $cijfers['btw_inkoop'] }})
            </button>
        </form>

        {{-- MAX – Epic 3: naar de onbekende leverancierscodes --}}
        <a class="btn" href="{{ route('artikelen.leveranciers') }}">
            Onbekende leverancierscodes bekijken
        </a>

        {{-- VIGO – Epic 4 (US-4.1): naar het land per leverancier --}}
        <a class="btn" href="{{ route('artikelen.landen') }}">
            Leveranciers en landen
        </a>
    </div>
</div>


{{-- VIGO – Epic 4 (US-4.3, US-4.4): prijzen procentueel aanpassen. Vink
    artikelen aan in de tabel en/of kies een artikelgroep of leverancier.
    Je ziet eerst oud en nieuw. --}}
<form id="prijzen-procent" class="panel" method="post"
    action="{{ route('artikelen.procent.voorbeeld') }}">
    @csrf
    <div>
        <h2>Prijzen procentueel aanpassen</h2>
        <p class="muted">
            Vink artikelen aan in de tabel en/of kies een artikelgroep of
            leverancier. Je ziet eerst de oude en de nieuwe prijzen.
        </p>
    </div>
    <div class="row">
        <label class="f">Percentage
            <input type="text" inputmode="decimal" name="procent"
                placeholder="bijv. 5 of -2,5" value="{{ old('procent') }}">
        </label>
        <label class="f">Prijs
            <select name="prijs">
                <option value="beide">Inkoop en verkoop</option>
                <option value="inkoop">Alleen inkoop</option>
                <option value="verkoop">Alleen verkoop</option>
            </select>
        </label>
        <label class="f">Artikelgroep
            <select name="artikelgroep">
                <option value="">Alle</option>
                @foreach ($artikelgroepen as $groepNaam)
                    <option value="{{ $groepNaam }}">{{ $groepNaam }}</option>
                @endforeach
            </select>
        </label>
        <label class="f">Leverancier
            <select name="leverancier">
                <option value="">Alle</option>
                @foreach ($leverancierCodes as $code)
                    <option value="{{ $code }}">
                        {{ $leveranciers[$code] ?? 'Onbekend' }} ({{ $code }})
                    </option>
                @endforeach
            </select>
        </label>
        <label class="f">&nbsp;
            <button type="submit">Bekijk oud en nieuw</button>
        </label>
    </div>
</form>


{{-- DENNIS – Epic 2 (US-2.1): zoeken en filteren --}}
@php
    $filters = [
        'alle' => 'Alle artikelen', 'meldingen' => 'Met meldingen',
        'omschrijving' => 'Omschrijving', 'btw' => 'Btw-code',
        'btw_inkoop' => 'Btw-code inkoop', 'leverancier' => 'Leverancier',
        'artikelgroep' => 'Artikelgroep',
        'gewijzigd' => 'Gewijzigd',
    ];
@endphp
<form class="row" method="get" action="{{ route('artikelen.index') }}">
    <label class="f grow">Zoeken
        <input type="search" name="q" value="{{ request('q') }}"
            placeholder="Code, omschrijving, zoekcode of barcode">
    </label>
    <label class="f">Toon
        <select name="toon">
            @foreach ($filters as $waarde => $label)
                <option value="{{ $waarde }}"
                    @selected(request('toon', 'alle') === $waarde)
                >{{ $label }}</option>
            @endforeach
        </select>
    </label>
    {{-- VIGO – Epic 4 (US-4.5): filter op een leeg veld --}}
    <label class="f">Leeg veld
        <select name="leeg">
            <option value="">Niet filteren</option>
            <option value="*" @selected(request('leeg') === '*')>
                Een of meer lege velden
            </option>
            @foreach ($legeVelden as $veld)
                <option value="{{ $veld }}"
                    @selected(request('leeg') === $veld)>{{ $veld }}</option>
            @endforeach
        </select>
    </label>
    <label class="f">Leverancier
        <select name="leverancier">
            <option value="">Alle</option>
            @foreach ($leverancierCodes as $code)
                <option value="{{ $code }}"
                    @selected(request('leverancier') === (string) $code)
                >{{ $leveranciers[$code] ?? 'Onbekend' }} ({{ $code }})</option>
            @endforeach
        </select>
    </label>
    <label class="f">&nbsp;<button type="submit">Filteren</button></label>
    {{-- VIGO – Epic 4 (US-4.6): lijst met lege velden downloaden --}}
    @php
        $download = route('artikelen.leeg.download', [
            'leeg' => request('leeg'),
        ]);
    @endphp
    <label class="f">&nbsp;
        <a class="btn" href="{{ $download }}">Lege velden downloaden</a>
    </label>
</form>


{{-- DENNIS – Epic 2 (US-2.1 t/m 2.3): tabel met artikelen --}}
@php
    $bedrag = fn ($b) => \App\Services\Bedrag::toon($b);
@endphp
<div class="tablebox">
    <table>
        <thead>
            <tr>
                {{-- VIGO – Epic 4 (US-4.3): vinkje om alles op deze pagina
                    te kiezen --}}
                <th>
                    <input type="checkbox" onclick="kiesAlles(this)"
                        aria-label="Alles op deze pagina kiezen">
                </th>
                <th>Code</th><th>Omschrijving</th><th>Leverancier</th>
                <th>Artikelgroep</th>
                {{-- VIGO – Epic 4: prijzen en btw --}}
                <th class="num">Inkoop</th><th class="num">Verkoop</th>
                <th>Btw vk</th><th>Btw ink</th>
                <th>Meldingen</th><th></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($artikelen as $artikel)
            @php
                $rij = $artikel->huidig;
                $controle = $artikel->controle;
                $omschrijving = $artikel->veld('Omschrijving');
                $lengte = mb_strlen($omschrijving);
                $voorstel = $controle['voorstel'];
                $lev = $artikel->veld('Leveranciercode');
                $formulier = 'artikel-'.$artikel->id;
                $kleur = [
                    'fout' => 'err', 'let-op' => 'warn', 'info' => 'info',
                ];
                $groep = $rij['Artikelgroep'] ?? '';
                $voorstelUrl = route('artikelen.voorstel', $artikel);
            @endphp
            <tr @class(['changed' => $artikel->isGewijzigd()])>
                {{-- VIGO – Epic 4 (US-4.3): artikel kiezen voor prijs in % --}}
                <td>
                    <input type="checkbox" form="prijzen-procent"
                        name="artikelen[]" value="{{ $artikel->id }}"
                        aria-label="Kies {{ $artikel->code }}">
                </td>
                <td class="mono" title="Code mag niet gewijzigd worden">
                    {{ $artikel->code }}
                </td>

                {{-- DENNIS – Epic 2 (US-2.1, US-2.2): omschrijving --}}
                <td class="desc">
                    <input type="text" form="{{ $formulier }}"
                        name="omschrijving" value="{{ $omschrijving }}"
                        aria-label="Omschrijving {{ $artikel->code }}">
                    <div class="sub">
                        <span @class(['over60' => $lengte > $max])>
                            {{ $lengte }}/{{ $max }}
                        </span>
                        @if ($voorstel !== $omschrijving)
                            <span>
                                Voorstel:
                                <span class="new">{{ $voorstel }}</span>
                                ({{ mb_strlen($voorstel) }})
                            </span>
                            <form class="inline" method="post"
                                action="{{ $voorstelUrl }}">
                                @csrf
                                <button class="small" type="submit">
                                    Overnemen
                                </button>
                            </form>
                        @endif
                    </div>
                </td>

                {{-- TIM – Epic 3: leverancier --}}
                <td>
                    @if ($lev !== '')
                        {{ $leveranciers[$lev] ?? 'Onbekend' }}
                        <span class="mono">{{ $lev }}</span>
                    @else
                        <span class="muted">geen</span>
                    @endif
                </td>

                {{-- DENNIS – Epic 2 (US-2.3): artikelgroep met voorstel,
                    alleen ter info (Exact kan de groep niet via import
                    wijzigen) --}}
                <td>
                    {{ $groep }}
                    @if ($controle['groep'] !== '')
                        <div class="sub">
                            Voorstel:
                            <span class="new">{{ $controle['groep'] }}</span>
                        </div>
                    @endif
                </td>

                {{-- VIGO – Epic 4 (US-4.2): prijzen en btw-codes --}}
                @foreach (['inkoopprijs' => 'Inkoopprijs',
                    'verkoopprijs' => 'Verkoopprijs'] as $naam => $veld)
                    <td class="price num">
                        <input type="text" inputmode="decimal"
                            form="{{ $formulier }}" name="{{ $naam }}"
                            aria-label="{{ $veld }}"
                            value="{{ $bedrag($rij[$veld] ?? '') }}">
                    </td>
                @endforeach
                <td class="btw">
                    <input type="text" form="{{ $formulier }}"
                        name="btw_verkoop" aria-label="Btw-code verkoop"
                        value="{{ $rij['Btw-code: Verkoop'] ?? '' }}">
                </td>
                <td class="btw">
                    <input type="text" form="{{ $formulier }}"
                        name="btw_inkoop" aria-label="Btw-code inkoop"
                        value="{{ $rij['Btw-code inkoop'] ?? '' }}">
                </td>

                {{-- DENNIS – Epic 2: meldingen en opslaan --}}
                <td>
                    <div class="chips">
                        @forelse ($controle['meldingen'] as $melding)
                            <span class="chip {{ $kleur[$melding['soort']] }}">
                                {{ $melding['tekst'] }}
                            </span>
                        @empty
                            <span class="chip ok">In orde</span>
                        @endforelse
                    </div>
                    {{-- VIGO – Epic 4 (US-4.5): welke velden leeg zijn, als
                        je op lege velden filtert --}}
                    @if (request('leeg') && $artikel->leeg)
                        <div class="sub">
                            Leeg: {{ implode(', ', $artikel->leeg) }}
                        </div>
                    @endif
                </td>
                <td>
                    <form id="{{ $formulier }}" method="post"
                        action="{{ route('artikelen.update', $artikel) }}">
                        @csrf @method('PUT')
                        <button class="small" type="submit">Opslaan</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="11" class="empty">
                    Geen artikelen met dit filter.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>


{{-- DENNIS – Epic 2: bladeren --}}
@include('partials.pager', ['pagina' => $artikelen, 'wat' => 'artikelen'])


{{-- VIGO – Epic 4 (US-4.3): alle vinkjes op deze pagina aan of uit --}}
<script>
    function kiesAlles(vak) {
        document.querySelectorAll('input[name="artikelen[]"]')
            .forEach((vinkje) => { vinkje.checked = vak.checked; });
    }
</script>
@endsection
