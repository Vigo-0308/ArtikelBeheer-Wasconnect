{{-- MAX – basis: layout met header en menu, gebruikt door alle schermen. --}}
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titel') · Artikelbeheer Wasconnect</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>


{{-- MAX – basis: welk bestand er nu geladen is --}}
@php
    $import = \App\Models\Import::huidige();
@endphp
<header class="top"><div class="wrap">
    <div class="brand">Artikelbeheer <span>Wasconnect</span></div>
    <div class="filestate">
        @if ($import)
            <b>{{ $import->bestandsnaam }}</b>
            · {{ $import->artikelen()->count() }} artikelen
        @else
            Geen bestand geladen
        @endif
    </div>
</div></header>


{{-- MAX – basis: de vier stappen --}}
@php
    $stappen = [
        'import.create' => 'Importeren',
        'artikelen.index' => 'Artikelen',
        'prijslijst.index' => 'Prijslijst',
        'export.index' => 'Exporteren',
    ];
@endphp
<nav class="steps" aria-label="Stappen"><div class="wrap">
    @foreach ($stappen as $route => $label)
        <a href="{{ route($route) }}"
            @if (request()->routeIs($route)) aria-current="page" @endif>
            <span class="n">{{ $loop->iteration }}</span>{{ $label }}
        </a>
    @endforeach
</div></nav>


{{-- MAX – basis: meldingen en de inhoud van het scherm --}}
<main><div class="wrap">
    @if (session('melding'))
        <div class="notice" role="status">{{ session('melding') }}</div>
    @endif
    @foreach ($errors->all() as $fout)
        <div class="notice warn" role="alert">{{ $fout }}</div>
    @endforeach

    @yield('inhoud')
</div></main>
</body>
</html>
