{{-- MAX – Epic 1 (US-1.2): scherm Exporteren. --}}
@extends('layouts.app')
@section('titel', 'Exporteren')

@section('inhoud')


{{-- MAX – Epic 1 (US-1.2): uitleg --}}
<div>
    <h1>Exporteren naar Exact</h1>
    <p class="lead">
        Het exportbestand heeft dezelfde kolommen en volgorde als de import,
        zodat het zo terug kan naar Exact. Op een tweede tabblad staat wat er
        gewijzigd is.
    </p>
</div>


{{-- DENNIS – Epic 2: waarschuwing voor artikelen met een fout --}}
@if ($open)
    <div class="notice warn">
        <div>
            <b>{{ $open }} artikelen</b> hebben nog een melding die opgelost
            moet worden (omschrijving te lang of btw-code verkoop).
            Exporteren kan wel.
        </div>
        <a class="btn"
            href="{{ route('artikelen.index', ['toon' => 'meldingen']) }}">
            Bekijken
        </a>
    </div>
@endif


{{-- MAX – Epic 1 (US-1.2): cijfers en de exportknop --}}
<div class="panel">
    <div class="stats">
        <div class="stat">
            <b>{{ $gewijzigd }}</b><span>artikelen gewijzigd</span>
        </div>
        <div class="stat">
            <b>{{ count($wijzigingen) }}</b><span>veldwijzigingen</span>
        </div>
        @foreach ($perVeld as $veld => $aantal)
            <div class="stat"><b>{{ $aantal }}</b><span>{{ $veld }}</span></div>
        @endforeach
    </div>
    @if ($groepen)
        <p>
            <span class="chip info">Artikelgroep</span>
            {{ $groepen }} nieuwe artikelgroepen staan op een apart tabblad.
            Die kunnen niet geïmporteerd worden en moeten in Exact met de
            hand worden aangepast.
        </p>
    @endif
    <form class="row" method="get" action="{{ route('export.download') }}">
        <label class="row" for="alleen_gewijzigd">
            <input type="checkbox" id="alleen_gewijzigd"
                name="alleen_gewijzigd" value="1">
            Alleen gewijzigde artikelen exporteren
        </label>
        <button class="primary" type="submit">
            Exporteren als Excel (.xlsx)
        </button>
    </form>
</div>


{{-- MAX – Epic 1 (US-1.2): de eerste 200 wijzigingen --}}
@php
    $bedrag = fn ($w) => is_int($w) || is_float($w)
        ? \App\Services\Bedrag::toon($w)
        : $w;
@endphp
<h2>Wijzigingen</h2>
<div class="tablebox">
    <table>
        <thead>
            <tr><th>Code</th><th>Veld</th><th>Oud</th><th>Nieuw</th></tr>
        </thead>
        <tbody>
        @forelse (array_slice($wijzigingen, 0, 200) as $w)
            <tr>
                <td class="mono">{{ $w['code'] }}</td>
                <td>{{ $w['veld'] }}</td>
                <td class="del">{{ $bedrag($w['oud']) }}</td>
                <td>{{ $bedrag($w['nieuw']) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="empty">
                    Nog niets gewijzigd. Pas artikelen aan onder Artikelen of
                    neem prijzen over uit een prijslijst.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>
@if (count($wijzigingen) > 200)
    <p class="lead">
        De eerste 200 van {{ count($wijzigingen) }} wijzigingen. Het volledige
        overzicht staat in de export.
    </p>
@endif
@endsection
