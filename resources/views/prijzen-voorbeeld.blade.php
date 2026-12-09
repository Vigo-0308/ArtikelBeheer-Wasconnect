{{-- VIGO – Epic 4 (US-4.4): oude en nieuwe prijzen vergelijken voordat je
    ze opslaat. --}}
@extends('layouts.app')
@section('titel', 'Prijzen vergelijken')

@section('inhoud')


{{-- VIGO – Epic 4 (US-4.4): uitleg --}}
<div>
    <h1>Prijzen {{ $procentTekst }}: oud en nieuw</h1>
    <p class="lead">
        Controleer de nieuwe prijzen. Er is nog niets opgeslagen. Klik op
        <b>Doorvoeren</b> om ze op te slaan, of op <b>Annuleren</b> om
        terug te gaan.
    </p>
</div>


{{-- VIGO – Epic 4 (US-4.4): cijfers en de knoppen Doorvoeren en
    Annuleren. De keuze gaat onzichtbaar (hidden) opnieuw mee. --}}
<div class="panel">
    <div class="stats">
        <div class="stat"><b>{{ $aantal }}</b><span>artikelen</span></div>
        <div class="stat">
            <b>{{ $procentTekst }}</b>
            <span>{{ strtolower(implode(' en ', $velden)) }}</span>
        </div>
    </div>
    <div class="row">
        <form method="post" action="{{ route('artikelen.procent') }}">
            @csrf
            @foreach ($invoer as $naam => $waarde)
                <input type="hidden" name="{{ $naam }}" value="{{ $waarde }}">
            @endforeach
            @foreach ($ids as $id)
                <input type="hidden" name="artikelen[]" value="{{ $id }}">
            @endforeach
            <button type="submit" class="primary" @disabled(! $aantal)>
                Doorvoeren
            </button>
        </form>
        <a class="btn" href="{{ route('artikelen.index') }}">Annuleren</a>
    </div>
</div>


{{-- VIGO – Epic 4 (US-4.4): tabel met per artikel oud en nieuw --}}
@php
    $bedrag = fn ($b) => \App\Services\Bedrag::toon($b);
@endphp
<div class="tablebox">
    <table>
        <thead>
            <tr>
                <th>Code</th><th>Omschrijving</th>
                @foreach ($velden as $veld)
                    <th class="num">{{ $veld }} oud</th>
                    <th class="num">{{ $veld }} nieuw</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
        @forelse ($rijen as $rij)
            <tr>
                <td class="mono">{{ $rij['code'] }}</td>
                <td>{{ $rij['omschrijving'] }}</td>
                @foreach ($velden as $veld)
                    @php
                        $prijs = $rij['prijzen'][$veld] ?? null;
                    @endphp
                    <td class="num muted">
                        {{ $prijs ? $bedrag($prijs['oud']) : '' }}
                    </td>
                    <td class="num vet">
                        {{ $prijs ? $bedrag($prijs['nieuw']) : '' }}
                    </td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ 2 + 2 * count($velden) }}" class="empty">
                    Geen artikelen met een prijs in je keuze.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($aantal > count($rijen))
    <p class="muted">
        Je ziet de eerste {{ count($rijen) }} van {{ $aantal }} artikelen.
        Doorvoeren past ze allemaal aan.
    </p>
@endif
@endsection
