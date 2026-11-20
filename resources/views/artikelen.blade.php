{{-- DENNIS – Epic 2 (US-2.1 t/m 2.3): scherm Artikelen. Vigo vult het aan; elk deel staat tussen comments met de naam. --}}
@extends('layouts.app')
@section('titel', 'Artikelen')

@section('inhoud')
<div>
    <h1>Artikelen controleren</h1>
    <p class="lead">Elke regel is getoetst aan de spelregels van Wasconnect. Pas velden aan en sla de regel op, of neem een voorstel over. De Code blijft altijd zoals hij is.</p>
</div>

<div class="panel">
    <div class="stats">
        <div class="stat"><b>{{ $cijfers['artikelen'] }}</b><span>artikelen</span></div>
        <div class="stat"><b>{{ $cijfers['meldingen'] }}</b><span>met meldingen</span></div>
        <div class="stat"><b>{{ $cijfers['omschrijving'] }}</b><span>omschrijving</span></div>
        <div class="stat"><b>{{ $cijfers['btw'] }}</b><span>btw-code</span></div>
        <div class="stat"><b>{{ $cijfers['leverancier'] }}</b><span>leverancier</span></div>
        <div class="stat"><b>{{ $cijfers['gewijzigd'] }}</b><span>gewijzigd</span></div>
    </div>
    <div class="row">
        <form method="post" action="{{ route('artikelen.verbeter') }}">@csrf
            <button type="submit" @disabled(! $cijfers['te_verbeteren'])>Alle omschrijvingen verbeteren ({{ $cijfers['te_verbeteren'] }})</button>
        </form>
        {{-- ===== MAX – Epic 2 (US-2.3): knop alle artikelgroepen overnemen ===== --}}
        <form method="post" action="{{ route('artikelen.groepen') }}">@csrf
            <button type="submit" @disabled(! $cijfers['artikelgroep'])>Alle artikelgroepen overnemen ({{ $cijfers['artikelgroep'] }})</button>
        </form>
        {{-- ===== einde MAX ===== --}}
        {{-- ===== VIGO – Epic 4 (US-4.3): knop btw-code overal VH ===== --}}
        <form method="post" action="{{ route('artikelen.btw') }}">@csrf
            <button type="submit" @disabled(! $cijfers['btw'])>Btw-code verkoop overal VH ({{ $cijfers['btw'] }})</button>
        </form>
        {{-- ===== einde VIGO ===== --}}
        {{-- ===== MAX – Epic 3: naar de lijst met onbekende leverancierscodes ===== --}}
        <a class="btn" href="{{ route('artikelen.leveranciers') }}">Onbekende leverancierscodes bekijken</a>
        {{-- ===== einde MAX ===== --}}
    </div>
</div>

<form class="row" method="get" action="{{ route('artikelen.index') }}">
    <label class="f grow">Zoeken
        <input type="search" name="q" placeholder="Code, omschrijving, zoekcode of barcode" value="{{ request('q') }}">
    </label>
    <label class="f">Toon
        <select name="toon">
            @foreach (['alle' => 'Alle artikelen', 'meldingen' => 'Met meldingen', 'omschrijving' => 'Omschrijving', 'btw' => 'Btw-code', 'leverancier' => 'Leverancier', 'artikelgroep' => 'Artikelgroep', 'gewijzigd' => 'Gewijzigd'] as $waarde => $label)
                <option value="{{ $waarde }}" @selected(request('toon', 'alle') === $waarde)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label class="f">Leverancier
        <select name="leverancier">
            <option value="">Alle</option>
            @foreach ($leverancierCodes as $code)
                <option value="{{ $code }}" @selected(request('leverancier') === (string) $code)>{{ $leveranciers[$code] ?? 'Onbekend' }} ({{ $code }})</option>
            @endforeach
        </select>
    </label>
    <label class="f">&nbsp;<button type="submit">Filteren</button></label>
</form>

<div class="tablebox">
    <table>
        <thead>
            <tr>
                <th>Code</th><th>Omschrijving</th><th>Leverancier</th><th>Artikelgroep</th>
                {{-- ===== VIGO – Epic 4: kolomkoppen prijzen en btw ===== --}}
                <th class="num">Inkoop</th><th class="num">Verkoop</th><th>Btw vk</th>
                {{-- ===== einde VIGO ===== --}}
                <th>Meldingen</th><th></th>
            </tr>
        </thead>
        <tbody>
        @forelse ($artikelen as $artikel)
            @php
                $rij = $artikel->huidig;
                $omschrijving = trim((string) ($rij['Omschrijving'] ?? ''));
                $lev = trim((string) ($rij['Leveranciercode'] ?? ''));
                $formulier = 'artikel-'.$artikel->id;
            @endphp
            <tr class="{{ $artikel->isGewijzigd() ? 'changed' : '' }}">
                <td class="mono" title="Code mag niet gewijzigd worden">{{ $artikel->code }}</td>
                <td class="desc">
                    <input type="text" form="{{ $formulier }}" name="omschrijving" aria-label="Omschrijving {{ $artikel->code }}" value="{{ $omschrijving }}">
                    <div class="sub">
                        <span class="{{ mb_strlen($omschrijving) > $max ? 'over60' : '' }}">{{ mb_strlen($omschrijving) }}/{{ $max }}</span>
                        @if ($artikel->controle['voorstel'] !== $omschrijving)
                            <span>Voorstel: <span class="new">{{ $artikel->controle['voorstel'] }}</span> ({{ mb_strlen($artikel->controle['voorstel']) }})</span>
                            <form class="inline" method="post" action="{{ route('artikelen.voorstel', $artikel) }}">@csrf
                                <button class="small" type="submit">Overnemen</button>
                            </form>
                        @endif
                    </div>
                </td>
                <td>
                    @if ($lev !== '')
                        {{ $leveranciers[$lev] ?? 'Onbekend' }} <span class="mono">{{ $lev }}</span>
                    @else
                        <span style="color:var(--muted)">geen</span>
                    @endif
                </td>
                <td>
                    @if ($artikel->nieuwe_artikelgroep)
                        <span class="del">{{ $rij['Artikelgroep'] ?? '' }}</span>
                        <div class="sub">
                            <span class="new">{{ $artikel->nieuwe_artikelgroep }}</span>
                            <form class="inline" method="post" action="{{ route('artikelen.groep', $artikel) }}">@csrf
                                <input type="hidden" name="ongedaan" value="1">
                                <button class="small" type="submit">Ongedaan</button>
                            </form>
                        </div>
                    @else
                        {{ $rij['Artikelgroep'] ?? '' }}
                        @if ($artikel->controle['groep'] !== '')
                            <div class="sub">Voorstel: <span class="new">{{ $artikel->controle['groep'] }}</span>
                                <form class="inline" method="post" action="{{ route('artikelen.groep', $artikel) }}">@csrf
                                    <button class="small" type="submit">Overnemen</button>
                                </form>
                            </div>
                        @endif
                    @endif
                </td>
                {{-- ===== VIGO – Epic 4 (US-4.2, US-4.3): prijzen en btw-code aanpassen ===== --}}
                <td class="price num"><input type="text" inputmode="decimal" form="{{ $formulier }}" name="inkoopprijs" aria-label="Inkoopprijs" value="{{ \App\Services\Bedrag::toon($rij['Inkoopprijs'] ?? '') }}"></td>
                <td class="price num"><input type="text" inputmode="decimal" form="{{ $formulier }}" name="verkoopprijs" aria-label="Verkoopprijs" value="{{ \App\Services\Bedrag::toon($rij['Verkoopprijs'] ?? '') }}"></td>
                <td class="btw"><input type="text" form="{{ $formulier }}" name="btw_verkoop" aria-label="Btw-code verkoop" value="{{ $rij['Btw-code: Verkoop'] ?? '' }}"></td>
                {{-- ===== einde VIGO ===== --}}
                <td>
                    <div class="chips">
                        @forelse ($artikel->controle['meldingen'] as $melding)
                            <span class="chip {{ ['fout' => 'err', 'let-op' => 'warn', 'info' => 'info'][$melding['soort']] }}">{{ $melding['tekst'] }}</span>
                        @empty
                            <span class="chip ok">In orde</span>
                        @endforelse
                    </div>
                </td>
                <td>
                    <form id="{{ $formulier }}" method="post" action="{{ route('artikelen.update', $artikel) }}">@csrf @method('PUT')
                        <button class="small" type="submit">Opslaan</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="empty">Geen artikelen met dit filter.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="pager">
    <span>{{ $artikelen->total() }} artikelen · pagina {{ $artikelen->currentPage() }} van {{ $artikelen->lastPage() }}</span>
    @if ($artikelen->onFirstPage())
        <button type="button" disabled>Vorige</button>
    @else
        <a class="btn" href="{{ $artikelen->previousPageUrl() }}">Vorige</a>
    @endif
    @if ($artikelen->hasMorePages())
        <a class="btn" href="{{ $artikelen->nextPageUrl() }}">Volgende</a>
    @else
        <button type="button" disabled>Volgende</button>
    @endif
</div>
@endsection
