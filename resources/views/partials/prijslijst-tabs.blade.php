{{-- TIM – Epic 3: wisselen tussen lijsten en aangemaakte producten. --}}
<nav class="row" aria-label="Prijslijstonderdelen">
    @if (request()->routeIs('prijslijst.index'))
        <span class="btn primary" aria-current="page">Prijslijsten</span>
    @else
        <a class="btn" href="{{ route('prijslijst.index') }}">
            Prijslijsten
        </a>
    @endif
    @if (request()->routeIs('prijslijst.nieuwe'))
        <span class="btn primary" aria-current="page">
            Nieuwe aangemaakte producten
        </span>
    @else
        <a class="btn" href="{{ route('prijslijst.nieuwe') }}">
            Nieuwe aangemaakte producten
        </a>
    @endif
</nav>
