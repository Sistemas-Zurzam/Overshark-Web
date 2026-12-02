@extends('layouts.web')

{{--
    Arma tu outfit, igual al prototipo «overshark-web-completa» (02/12/2026, tienda.js outfitPage/bindOutfit): carrusel
    de looks de cuerpo entero (rota solo cada 3,2 s, flechas, pausa y deslizar) y, a la derecha, el panel del look con
    sus dos prendas: talla de cada una (y color cuando el de la foto no está), precio del outfit y «Comprar outfit».
    Las prendas se agregan sueltas a la bolsa (POST web.cart.store, como la hoja rápida).
    Datos: App\Support\OutfitLooks (looks editables en Admin → Tienda online → Arma tu outfit) · JS: resources/js/outfit-proto.js · Estilos: resources/css/brand-home.css (.bh).
    Recibe: $looks y $theme ('os' | 'girls' | 'bravos').
--}}

@section('title', 'Arma tu outfit | '.['os' => 'Overshark', 'girls' => 'Overshark Girls', 'bravos' => 'Bravos'][$theme])
@section('body-class', ['os' => 'theme-neon', 'girls' => 'theme-neon theme-girls', 'bravos' => 'theme-neon theme-bravos'][$theme])

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,400;0,500;0,600;0,700;0,800;0,900;1,900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/brand-home.css', 'resources/js/outfit-proto.js'])
@endpush

@php
    // Título de la página (Admin → Tienda online → Arma tu outfit).
    $outfitTexts = \App\Support\StorePages::content('outfit-'.['os' => 'hombre', 'girls' => 'girls', 'bravos' => 'bravos'][$theme])['textos'];
@endphp

@section('content')
    <div class="bh bh-outfit" data-theme="{{ $theme }}">
        @if ($looks->isEmpty())
            <div class="wrap section">
                <div class="catalog-empty">
                    <p class="catalog-empty-title">Los looks vuelven pronto</p>
                    <p>Por ahora no hay stock para armar un outfit completo.</p>
                    <div class="catalog-empty-links"><a class="button primary" href="{{ route('web.products.search') }}">Ver la tienda</a></div>
                </div>
            </div>
        @else
            <section class="outfit-page" aria-labelledby="outfit-title" data-outfit
                data-looks="{{ json_encode($looks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" data-cart="{{ route('web.cart.store') }}" data-bag="{{ route('web.cart.index') }}">
                <div class="outfit-layout">
                    <div class="outfit-stage">
                        <header class="outfit-head"><h1 id="outfit-title">{{ $outfitTexts['titulo'] }}<br><em>{{ $outfitTexts['destacado'] }}</em></h1><span data-outfit-count></span></header>
                        <button type="button" class="button outline outfit-back" hidden>‹ Ver todos</button>
                        <div class="outfit-models">
                            @foreach ($looks as $look)
                                <button type="button" class="outfit-model" aria-label="Look {{ $look['name'] }}">
                                    <picture>
                                        <source media="(min-width:1024px)" srcset="{{ $look['image'] }}">
                                        <img src="{{ $look['image_sm'] }}" alt="" width="480" height="640" decoding="async" @unless ($loop->first) loading="lazy" @endunless>
                                    </picture>
                                    <span>Ver look</span>
                                </button>
                            @endforeach
                        </div>
                        <div class="outfit-pins" aria-hidden="true"></div>
                        <div class="outfit-arrows">
                            <button type="button" aria-label="Look anterior">‹</button>
                            <button type="button" aria-label="Siguiente look">›</button>
                            <button type="button" aria-label="Pausar carrusel" data-outfit-pause>Ⅱ</button>
                        </div>
                        <div class="outfit-progress" aria-hidden="true"><span></span></div>
                    </div>
                    <form class="outfit-selection" novalidate>
                        <div class="outfit-panel-head">
                            <p class="outfit-step" aria-live="polite"><b data-outfit-step></b> <span data-outfit-step-label></span></p>
                            <button type="button" class="outfit-link" data-outfit-all>Ver todos</button>
                        </div>
                        <h2 data-outfit-name></h2>
                        <div class="outfit-meter" aria-hidden="true"></div>
                        <ol class="outfit-rows"></ol>
                        <section class="outfit-ticket" aria-label="Precio del outfit">
                            <p class="outfit-ticket-label">Outfit completo · <span data-outfit-count-items></span></p>
                            <p class="outfit-ticket-price"><strong data-outfit-total></strong> <s data-outfit-regular hidden></s></p>
                            <span class="outfit-ticket-off" data-outfit-off hidden></span>
                            <p class="outfit-ticket-note" data-outfit-note></p>
                        </section>
                        <p class="combo-alert hidden" role="alert" data-outfit-error></p>
                        <button class="button primary outfit-buy" type="submit" data-outfit-buy></button>
                    </form>
                </div>
            </section>
        @endif
    </div>
@endsection
