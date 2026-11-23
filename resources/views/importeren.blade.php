{{-- MAX – Epic 1 (US-1.1, US-1.4): scherm Importeren. --}}
@extends('layouts.app')
@section('titel', 'Importeren')

@section('inhoud')


{{-- MAX – Epic 1 (US-1.1): uitleg en uploaden --}}
<div>
    <h1>Artikelbestand importeren</h1>
    <p class="lead">
        Upload de artikelexport uit Exact Online. De tool herkent de kolommen
        aan de veldnaam, niet aan de kolomletter. Een nieuw bestand vervangt
        het bestand waar je nu mee werkt.
    </p>
</div>

<form class="drop" method="post" action="{{ route('import.store') }}"
    enctype="multipart/form-data">
    @csrf
    <label for="bestand"><b>Exact-export uploaden</b></label>
    <div class="lead">Excel (.xlsx, .xls) of CSV, maximaal 20 MB.</div>
    <input type="file" id="bestand" name="bestand"
        accept=".xlsx,.xls,.csv" required>
    <button class="primary" type="submit">Importeren</button>
</form>


{{-- MAX – Epic 1 (US-1.4): controlerapport na het importeren --}}
@if ($rapport = session('rapport'))
    <div class="panel">
        <h2>Controle van {{ $rapport['bestand'] }}</h2>
        <div class="stats">
            <div class="stat">
                <b>{{ $rapport['aantal'] }}</b><span>artikelen</span>
            </div>
            @php
                $herkend = count($kolommen) - count($rapport['ontbreekt']);
            @endphp
            <div class="stat">
                <b>{{ $herkend }}/{{ count($kolommen) }}</b>
                <span>kolommen herkend</span>
            </div>
            <div class="stat">
                <b>{{ $rapport['dubbel'] }}</b><span>dubbele codes</span>
            </div>
            <div class="stat">
                <b>{{ $rapport['zonder_code'] }}</b><span>zonder code</span>
            </div>
        </div>
        @if ($rapport['ontbreekt'])
            <p>
                <span class="chip warn">Ontbreekt</span>
                {{ implode(', ', $rapport['ontbreekt']) }}
            </p>
        @else
            <p><span class="chip ok">Alle kolommen aanwezig</span></p>
        @endif
        @if ($rapport['onbekend'])
            <p>
                <span class="chip info">Onbekende kolommen</span>
                {{ implode(', ', $rapport['onbekend']) }}.
                Deze blijven ongewijzigd in de export staan.
            </p>
        @endif
        <div>
            <a class="btn" href="{{ route('artikelen.index') }}">
                Naar de artikelen
            </a>
        </div>
    </div>
@endif


{{-- MAX – Epic 1 (US-1.1): welke kolommen de tool verwacht --}}
<div class="panel">
    <details>
        <summary>
            Welke kolommen verwacht de tool? ({{ count($kolommen) }})
        </summary>
        <div class="cols">
            @foreach ($kolommen as $kolom)
                <div>{{ $kolom }}</div>
            @endforeach
        </div>
    </details>
</div>
@endsection
