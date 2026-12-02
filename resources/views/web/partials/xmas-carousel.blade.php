{{--
    Carrusel de temporada del inicio (diseño «overshark-web-completa» 02/12/2026, tienda.js · xmasCarousel): foto de
    fondo (escritorio 1600×533, celular 1080×1080) y el texto en HTML con su animación de entrada. Cambia solo cada 6 s
    (resources/js/xmas-carousel.js). Diapositivas: App\Support\XmasCampaign (Admin → Tienda online → Portadas).
    Recibe: $slides, $label, $heading (h1 oculto) y $modifier ('' | 'os-xmas--light' | 'os-xmas--bravos').
--}}
@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Pinyon+Script&family=Barlow+Condensed:ital,wght@0,800;1,900&display=swap" rel="stylesheet">
@endpush

<section class="os-xmas-wrap" aria-label="{{ $label }}">
    <h1 class="sr-only">{{ $heading }}</h1>
    <article class="os-xmas {{ $modifier ?? '' }}" aria-roledescription="carrusel" aria-label="{{ $label }}" data-xmas>
        @foreach ($slides as $slide)
            <div class="os-xmas-slide" @if ($loop->first) data-active @endif data-xmas-slide role="group" aria-roledescription="diapositiva" aria-label="{{ $loop->iteration }} de {{ $loop->count }}">
                <picture class="os-xmas-bg">
                    <source media="(min-width: 1024px)" srcset="{{ $slide['desktop'] }}" width="1600" height="533">
                    <img src="{{ $slide['mobile'] }}" width="1080" height="1080" alt="" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                </picture>
                <div class="os-xmas-copy" style="--fit: {{ $slide['fit'] }}">
                    <h2 class="os-xmas-title">
                        <span class="os-xmas-big">@if (filled($slide['greeting']))<span class="os-xmas-kicker" aria-hidden="true">{{ $slide['greeting'] }} <span class="os-xmas-star">✦</span></span>@endif{{ $slide['big'] }}</span>
                        <span class="os-xmas-tag"><span>{{ $slide['tag'] }}</span></span>
                    </h2>
                    <div class="os-xmas-buy">
                        <p class="os-xmas-desc">{{ $slide['desc'] }}</p>
                        @if ($slide['price'] !== null)<p class="os-xmas-price">S/ {{ number_format($slide['price'], 2) }}</p>@endif
                        <a class="os-xmas-btn" href="{{ $slide['url'] }}">{{ $slide['cta'] }}</a>
                    </div>
                </div>
            </div>
        @endforeach
        @if (count($slides) > 1)
            <div class="os-xmas-dots" role="group" aria-label="Elegir combo">
                @foreach ($slides as $slide)
                    <button type="button" data-xmas-show="{{ $loop->index }}" aria-label="{{ $slide['desc'] }}{{ $slide['price'] !== null ? ' S/ '.number_format($slide['price'], 2) : '' }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"></button>
                @endforeach
            </div>
        @endif
    </article>
</section>
