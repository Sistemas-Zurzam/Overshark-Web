@extends('layouts.web')

{{--
    Nosotros, con el diseño del prototipo «overshark-web-completa» (02/12/2026, tienda.js informationPage «nosotros»):
    cabecera oscura «Somos Overshark», paneles de historia, ADN y «Del hilo a la prenda», y las tres líneas con su foto
    y su botón. Los textos siguen saliendo de Admin → Página Nosotros (App\Support\AboutPage); la foto de cada marca es
    la subida en el panel o, si no hay, la del diseño. Desde Bravos (?marca=bravos) se ve con su color.
    Estilos: resources/css/brand-home.css (.bh, .info-*).
--}}

@section('title', 'Nosotros | Overshark')
@section('meta_description', $c['seo_description'] ?: 'Overshark, tienda online')

@php
    $bravos = ($brandPage ?? null)?->slug === 'bravos';
    $girls = ! $bravos && session('storefront.line') === 'mujer';
    $theme = $bravos ? 'bravos' : ($girls ? 'girls' : 'os');
    // Foto subida en el panel (Admin → Página Nosotros) o la del diseño.
    $photo = function (string $key, string $fallback) use ($c) {
        $url = \App\Support\AboutPage::imageUrl($key, $c);

        return str_contains($url, '/storage/') ? $url : asset('images/inicio/nosotros/'.$fallback);
    };
    $paragraphs = fn (?string $text) => collect(preg_split('/\R\s*\R/', trim((string) $text)))->filter();
    $brands = [
        ['id' => 'os', 'photo' => $photo('marca_overshark', 'editorial.jpg'), 'url' => route('web.home', ['linea' => 'hombre'])] + $c['marcas']['items']['os'],
        ['id' => 'girls', 'photo' => $photo('marca_girls', 'girls.jpg'), 'url' => route('web.home', ['linea' => 'mujer'])] + $c['marcas']['items']['girls'],
        ['id' => 'bravos', 'photo' => $photo('marca_bravos', 'bravos.jpg'), 'url' => $bravosBrand ? route('web.brands.show', $bravosBrand) : route('web.products.search', ['marca' => 'BRAVOS'])] + $c['marcas']['items']['bravos'],
    ];
    $socials = collect(['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook'])
        ->map(fn (string $label, string $key) => ['label' => $label, 'url' => $c['comunidad'][$key] ?? null])
        ->filter(fn (array $social) => filled($social['url']));
@endphp

@section('body-class', ['os' => 'theme-neon', 'girls' => 'theme-neon theme-girls', 'bravos' => 'theme-neon theme-bravos'][$theme])

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700;800;900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/brand-home.css'])
@endpush

@section('content')
    <div class="bh bh-shop" data-theme="{{ $theme }}">
        <div class="wrap section">
            <div class="info-page">
                <header class="info-header">
                    @if (filled($c['hero']['tag']))<p class="eyebrow">{{ $c['hero']['tag'] }}</p>@endif
                    <h1 class="page-title">{{ $c['hero']['title'] }}</h1>
                    <p>{{ $c['hero']['text'] }}</p>
                </header>

                <div class="info-content">
                    <section class="info-panel">
                        <h2>{{ $c['historia']['tag'] ?: 'Nuestra historia' }}</h2>
                        @if (filled($c['historia']['title']))<p class="info-sub"><b>{{ $c['historia']['title'] }}</b></p>@endif
                        @foreach ($paragraphs($c['historia']['text']) as $paragraph)<p>{{ $paragraph }}</p>@endforeach
                        {{-- El origen y el año solo se muestran cuando están completos en el panel. --}}
                        @if (filled($c['historia']['origen'] ?? null))<p>{{ $c['historia']['origen'] }}</p>@endif
                        @if (filled($c['historia']['year'] ?? null))<p class="info-sub"><b>Desde {{ $c['historia']['year'] }}</b></p>@endif
                    </section>

                    <section class="info-panel">
                        <h2>{{ $c['adn']['title'] }}</h2>
                        @if (filled($c['adn']['text']))<p class="info-sub">{{ $c['adn']['text'] }}</p>@endif
                        <ul class="info-dna">
                            @foreach ($c['adn']['items'] as $item)
                                <li><b>{{ $item['title'] }}</b>{{ $item['text'] }}</li>
                            @endforeach
                        </ul>
                    </section>

                    <section class="info-panel">
                        <h2>{{ $c['proceso']['tag'] ?: 'Del hilo a la prenda' }}</h2>
                        @if (filled($c['proceso']['title']))<p class="info-sub">{{ $c['proceso']['title'] }} {{ $c['proceso']['text'] }}</p>@endif
                        <ol class="info-steps">
                            @foreach ($c['proceso']['steps'] as $step)
                                <li><b>{{ $step['title'] }}</b><span>{{ $step['text'] }}</span></li>
                            @endforeach
                        </ol>
                    </section>

                    <h2>{{ $c['marcas']['title'] ?: 'Tres líneas, tres estilos' }}</h2>
                    <div class="info-brands">
                        @foreach ($brands as $brand)
                            <article class="info-panel" data-theme="{{ $brand['id'] }}">
                                <img src="{{ $brand['photo'] }}" alt="" loading="lazy">
                                <h2>{{ $brand['name'] }}</h2>
                                <p>{{ $brand['text'] }}</p>
                                <a class="button primary" href="{{ $brand['url'] }}">{{ $brand['button'] }}</a>
                            </article>
                        @endforeach
                    </div>

                    @if ($socials->isNotEmpty())
                        <section class="info-panel">
                            <h2>{{ $c['comunidad']['title'] }}</h2>
                            @if (filled($c['comunidad']['handle']))<p>{{ $c['comunidad']['handle'] }}</p>@endif
                            <div class="info-social">
                                @foreach ($socials as $social)
                                    <a class="button outline" href="{{ $social['url'] }}" target="_blank" rel="noopener">{{ $social['label'] }}</a>
                                @endforeach
                            </div>
                        </section>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
