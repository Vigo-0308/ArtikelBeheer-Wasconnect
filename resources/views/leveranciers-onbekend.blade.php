{{-- MAX – Epic 3: overzicht van leverancierscodes die niet in de lijst (.env) staan. Elke code staat er één keer in. --}}
@extends('layouts.app')
@section('titel', 'Onbekende leveranciers')

@section('inhoud')
<div>
    <h1>Onbekende leverancierscodes</h1>
    <p class="lead">Deze leverancierscodes komen voor in het artikelbestand, maar staan niet in de lijst met bekende leveranciers (de <span class="mono">WASCONNECT_LEV_*</span>-regels in <span class="mono">.env</span>). Elke code staat er één keer in.</p>
    <p><a class="btn" href="{{ route('artikelen.index') }}">&larr; Terug naar Artikelen</a></p>
</div>

<div class="panel">
    <div class="stats">
        <div class="stat"><b>{{ count($codes) }}</b><span>onbekende codes</span></div>
        <div class="stat"><b>{{ array_sum($codes) }}</b><span>artikelen</span></div>
        <div class="stat"><b>{{ count($bekend) }}</b><span>bekende leveranciers</span></div>
        <div class="stat"><b>{{ $zonderCode }}</b><span>zonder leveranciercode</span></div>
    </div>
    @if ($codes !== [])
        <form class="row" method="post" action="{{ route('artikelen.leveranciers.verwijderen') }}"
            onsubmit="return confirm('Alle {{ array_sum($codes) }} artikelen van {{ count($codes) }} onbekende leverancierscodes verwijderen? Dit kan alleen ongedaan worden door opnieuw te importeren.')">
            @csrf @method('DELETE')
            <button type="submit" @disabled($bekend === [])>Alle {{ array_sum($codes) }} artikelen van onbekende leveranciers verwijderen</button>
        </form>
    @endif
</div>

@if ($codes === [])
    <div class="panel"><p>Alle leverancierscodes in het bestand zijn bekend.</p></div>
@else
    @if ($bekend === [])
        <div class="panel"><p>Let op: er staan nog geen leverancierscodes in <span class="mono">.env</span>, dus elke code telt nu als onbekend. Verwijderen staat daarom uit.</p></div>
    @endif

    <div class="tablebox">
        <table>
            <thead>
                <tr><th>Leveranciercode</th><th class="num">Artikelen</th><th></th></tr>
            </thead>
            <tbody>
                @foreach ($codes as $code => $aantal)
                    <tr>
                        <td class="mono">{{ $code }}</td>
                        <td class="num">{{ $aantal }}</td>
                        <td>
                            <a href="{{ route('artikelen.index', ['leverancier' => $code]) }}">Bekijk artikelen</a>
                            <form class="inline" method="post" action="{{ route('artikelen.leveranciers.verwijderen') }}"
                                onsubmit="return confirm('De {{ $aantal }} artikelen met leveranciercode {{ $code }} verwijderen?')">
                                @csrf @method('DELETE')
                                <input type="hidden" name="code" value="{{ $code }}">
                                <button class="small" type="submit" @disabled($bekend === [])>Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="panel">
        <label class="f">Alleen de codes, om te kopiëren
            <textarea readonly rows="{{ min(count($codes), 12) }}" onfocus="this.select()">{{ implode("\n", array_keys($codes)) }}</textarea>
        </label>
    </div>
@endif
@endsection
