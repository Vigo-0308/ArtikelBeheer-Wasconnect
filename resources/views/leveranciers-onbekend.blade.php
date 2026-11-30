{{-- MAX – Epic 3: leverancierscodes die niet in .env staan, elk één keer. --}}
@extends('layouts.app')
@section('titel', 'Onbekende leveranciers')

@section('inhoud')
@php
    $totaal = array_sum($codes);
@endphp


{{-- MAX – Epic 3: uitleg --}}
<div>
    <h1>Onbekende leverancierscodes</h1>
    <p class="lead">
        Deze leverancierscodes komen voor in het artikelbestand, maar staan
        niet in de lijst met bekende leveranciers (de
        <span class="mono">WASCONNECT_LEV_*</span>-regels in
        <span class="mono">.env</span>). Elke code staat er één keer in.
    </p>
    <p>
        <a class="btn" href="{{ route('artikelen.index') }}">
            &larr; Terug naar Artikelen
        </a>
    </p>
</div>


{{-- MAX – Epic 3: cijfers --}}
<div class="panel">
    <div class="stats">
        <div class="stat">
            <b>{{ count($codes) }}</b><span>onbekende codes</span>
        </div>
        <div class="stat"><b>{{ $totaal }}</b><span>artikelen</span></div>
        <div class="stat">
            <b>{{ count($bekend) }}</b><span>bekende leveranciers</span>
        </div>
        <div class="stat">
            <b>{{ $zonderCode }}</b><span>zonder leveranciercode</span>
        </div>
    </div>
</div>


{{-- MAX – Epic 3: tabel per code --}}
@if (! $codes)
    <div class="panel">
        <p>Alle leverancierscodes in het bestand zijn bekend.</p>
    </div>
@else
    <div class="tablebox">
        <table>
            <thead>
                <tr>
                    <th>Leveranciercode</th><th class="num">Artikelen</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @foreach ($codes as $code => $aantal)
                @php
                    $link = route('artikelen.index', ['leverancier' => $code]);
                @endphp
                <tr>
                    <td class="mono">{{ $code }}</td>
                    <td class="num">{{ $aantal }}</td>
                    <td><a href="{{ $link }}">Bekijk artikelen</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>


    {{-- MAX – Epic 3: alleen de codes, om te kopiëren --}}
    <div class="panel">
        <label class="f">Alleen de codes, om te kopiëren
            <textarea readonly rows="{{ min(count($codes), 12) }}"
                onfocus="this.select()"
            >{{ implode("\n", array_keys($codes)) }}</textarea>
        </label>
    </div>
@endif
@endsection
