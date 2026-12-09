{{-- VIGO – Epic 4 (US-4.1): per leverancier het land en de btw-code
    inkoop. --}}
@extends('layouts.app')
@section('titel', 'Leveranciers en landen')

@section('inhoud')


{{-- VIGO – Epic 4 (US-4.1): uitleg --}}
<div>
    <h1>Leveranciers en landen</h1>
    <p class="lead">
        Uit welk land een leverancier komt, bepaalt welke btw-code bij de
        inkoop hoort: Nederland, een ander EU-land of buiten de EU. Het land
        staat in <span class="mono">config/wasconnect.php</span> en kan
        ook in <span class="mono">.env</span>
        (<span class="mono">WASCONNECT_LAND_*</span>).
    </p>
    <p>
        <a class="btn" href="{{ route('artikelen.index') }}">
            &larr; Terug naar Artikelen
        </a>
    </p>
</div>


{{-- VIGO – Epic 4 (US-4.1): tabel per leverancier --}}
@php
    $landNamen = ['NL' => 'Nederland', 'GB' => 'Verenigd Koninkrijk',
        'CH' => 'Zwitserland', 'NO' => 'Noorwegen', 'TR' => 'Turkije',
        'CN' => 'China'] + $euLanden;
    $herkomstNamen = ['nl' => 'Nederland', 'eu' => 'EU',
        'buiten-eu' => 'Buiten de EU'];
@endphp
@if (! $leveranciers)
    <div class="panel">
        <p>
            Er staan nog geen leveranciers in <span class="mono">.env</span>
            (<span class="mono">WASCONNECT_LEV_*</span>).
        </p>
    </div>
@else
    <div class="tablebox">
        <table>
            <thead>
                <tr>
                    <th>Leverancier</th><th>Code</th><th>Land</th>
                    <th>Herkomst</th><th>Btw-code inkoop</th>
                    <th class="num">Artikelen</th>
                    <th class="num">Foute btw-code</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($leveranciers as $lev)
                @php
                    $link = route('artikelen.index', [
                        'leverancier' => $lev['code'], 'toon' => 'btw_inkoop',
                    ]);
                @endphp
                <tr>
                    <td>{{ $lev['naam'] }}</td>
                    <td class="mono">{{ $lev['code'] }}</td>
                    <td>
                        @if ($lev['land'] !== '')
                            {{ $landNamen[$lev['land']] ?? $lev['land'] }}
                            <span class="mono muted">{{ $lev['land'] }}</span>
                        @else
                            <span class="muted">onbekend</span>
                        @endif
                    </td>
                    <td>{{ $herkomstNamen[$lev['herkomst']] ?? '' }}</td>
                    <td class="mono">{{ $lev['btw'] }}</td>
                    <td class="num">{{ $lev['artikelen'] }}</td>
                    <td class="num">
                        @if ($lev['fout'])
                            <a href="{{ $link }}">{{ $lev['fout'] }}</a>
                        @else
                            0
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
