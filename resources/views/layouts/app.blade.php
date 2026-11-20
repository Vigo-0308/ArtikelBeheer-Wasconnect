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
@php
    $huidigeImport = \App\Models\Import::huidige();
@endphp
<header class="top"><div class="wrap">
    <div class="brand">Artikelbeheer <span>Wasconnect</span></div>
    <div class="filestate">
        @if ($huidigeImport)
            <b>{{ $huidigeImport->bestandsnaam }}</b> · {{ $huidigeImport->artikelen()->count() }} artikelen
        @else
            Geen bestand geladen
        @endif
    </div>
</div></header>

<nav class="steps" aria-label="Stappen"><div class="wrap">
    {{-- Een stap staat pas in het menu als de route bestaat, dus als die persoon zijn deel erin heeft gezet. --}}
    @foreach ([['import.create', 'Importeren'], ['artikelen.index', 'Artikelen'], ['prijslijst.index', 'Prijslijst'], ['export.index', 'Exporteren']] as $i => [$route, $label])
        @if (\Illuminate\Support\Facades\Route::has($route))
            <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif><span class="n">{{ $i + 1 }}</span>{{ $label }}</a>
        @endif
    @endforeach
</div></nav>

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
