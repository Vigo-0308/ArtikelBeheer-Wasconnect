{{-- TIM – Epic 3: overzicht van nieuwe leveranciersartikelen. --}}
@extends('layouts.app')
@section('titel', 'Nieuwe aangemaakte producten')

@section('inhoud')
@php
    $bedrag = fn ($waarde) => \App\Services\Bedrag::toon($waarde);
    $leveranciers = config('wasconnect.leveranciers', []);
@endphp

@include('partials.prijslijst-tabs')

<div>
    <h1>Nieuwe aangemaakte producten</h1>
    <p class="lead">
        Producten die vanuit een leveranciersbestand zijn aangemaakt.
        Ze blijven in dit overzicht staan totdat je een nieuwe Exact-import
        laadt.
    </p>
</div>

<div class="tablebox">
    <table>
        <thead>
            <tr>
                <th>Artikelcode</th><th>Omschrijving</th>
                <th>Leverancier</th><th>Inkoopeenheid</th>
                <th class="num">Factor</th><th>Verkoopeenheid</th>
                <th class="num">Inkoopprijs</th><th>Aangemaakt</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($artikelen as $artikel)
            @php
                $rij = $artikel->huidig;
            @endphp
            <tr>
                <td class="mono">{{ $artikel->code }}</td>
                <td>{{ $rij['Omschrijving'] ?? '' }}</td>
                <td>
                    {{ $leveranciers[$rij['Leveranciercode'] ?? '']
                        ?? ($rij['Leveranciercode'] ?? '') }}
                </td>
                <td>{{ $rij['Inkoopeenheid'] ?? '' }}</td>
                <td class="num">
                    {{ $rij['Inkoopeenheidsfactor'] ?? '' }}
                </td>
                <td>{{ $rij['Eenheid'] ?? '' }}</td>
                <td class="num">{{ $bedrag($rij['Inkoopprijs'] ?? null) }}</td>
                <td>{{ $artikel->created_at
                    ->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="empty">
                    Er zijn nog geen producten via een leveranciersbestand
                    aangemaakt.
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

@include('partials.pager', ['pagina' => $artikelen, 'wat' => 'producten'])
@endsection
