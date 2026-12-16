{{--
    Banner de Navidad con Papá Noel (diseño «Overshark-Navidad-Final-12-colores»): video corto por marca con su foto de
    cierre, y el titular «Regala Navidad». Las luces, la nieve, los adornos, la música y el botón de pausa los pone
    resources/js/navidad.js; los colores por marca salen de .bh[data-theme] en resources/css/navidad.css.
    Se muestra cuando la temporada está activa (Admin → Tienda online → Portadas) y no hay banners propios.
    Recibe: $brandKey ('os' | 'girls' | 'bravos'), $catalogUrl (a dónde lleva el botón) y $offer (oferta opcional bajo el titular).
--}}
@php
    $santa = [
        'os' => ['file' => 'overshark', 'name' => 'Overshark Hombre'],
        'girls' => ['file' => 'girls', 'name' => 'Overshark Girls'],
        'bravos' => ['file' => 'bravos', 'name' => 'Bravos Urban'],
    ][$brandKey];
    $santaPath = fn (string $file) => asset('images/navidad/papa-noel/'.$file);
@endphp

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Pinyon+Script&family=Barlow+Condensed:ital,wght@0,800;1,900&display=swap" rel="stylesheet">
    @vite(['resources/css/navidad.css', 'resources/js/navidad.js'])
@endpush

<section class="os-xmas-wrap" aria-label="Navidad en {{ $santa['name'] }}" data-music="{{ $santaPath('luces-de-diciembre.mp3') }}">
    <article class="os-xmas santa">
        <div class="santa-film">
            <video muted playsinline loop preload="metadata" poster="{{ $santaPath($santa['file'].'-final.jpg') }}" aria-label="Papá Noel saca una prenda de una caja de regalo" src="{{ $santaPath($santa['file'].'.mp4') }}"></video>
            <img src="{{ $santaPath($santa['file'].'-final.jpg') }}" alt="Papá Noel muestra la prenda">
        </div>
        <div class="santa-info{{ filled($offer ?? null) ? ' santa-oferta' : '' }}">
            <h1><span class="sr-only">{{ $santa['name'] }}: </span>Regala<br><em>Navidad</em></h1>
            @if (filled($offer ?? null))<strong>{{ $offer }}</strong>@endif
            <a href="{{ $catalogUrl }}">Ir a tienda &nbsp; →</a>
        </div>
    </article>
</section>
