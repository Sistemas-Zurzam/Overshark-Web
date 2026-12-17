{{--
    Portada de una marca, igual al prototipo «overshark-web-completa» (02/12/2026, tienda.js oversharkHome / girlsHome /
    bravosHome): carrusel de temporada, franja de beneficios, perchero, categorías, «Arma tu combo», outfit, prendas
    destacadas, «Compra con confianza» y otras tiendas de la familia.
    Todo se edita en Admin → Tienda online → Portadas (App\Support\StorePages); precios, stock y combos salen de la tienda
    (App\Support\BrandHome). Estilos: resources/css/brand-home.css (acotados a .bh) · Animaciones: resources/js/brand-home.js.
    Recibe: $brand ('Overshark' | 'Girls' | 'Bravos') y $banners (Admin → Banners: si hay activos, reemplazan al carrusel).
--}}
@php
    $bh = \App\Support\BrandHome::for($brand);
    $bhMoney = fn (float $amount) => \App\Support\BrandHome::money($amount);
    $bhXmas = \App\Support\XmasCampaign::active($brand);
    $bhIcons = [
        'truck' => '<path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'cash' => '<rect x="3" y="7" width="18" height="11" rx="1.5"/><circle cx="12" cy="12.5" r="2.6"/>',
        'chat' => '<path d="M5 5h14v10H10l-4 4v-4H5z"/>',
    ];
    $bhHome = ['os' => '', 'girls' => ' girls-home', 'bravos' => ' bravos-home'][$bh['key']];
    // Con dos looks se repiten para que siempre haya una modelo a cada lado.
    $bhModels = $bh['looks']->count() === 2 ? $bh['looks']->concat($bh['looks'])->values() : $bh['looks'];
    $bhOutfit = $bh['outfit'];
@endphp

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,400;0,500;0,600;0,700;0,800;0,900;1,900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/brand-home.css', 'resources/js/brand-home.js'])
@endpush

{{-- Los banners del panel van fuera de .bh: usan Tailwind y los estilos base de la portada los alterarían. --}}
@if (($banners ?? collect())->isNotEmpty())
    @include('web.partials.banner-carousel', ['banners' => $banners, 'label' => $bh['name'], 'catalogUrl' => $bh['catalogUrl']])
@endif

<div class="bh" data-theme="{{ $bh['key'] }}">
    <div class="os-home{{ $bhHome }}">
        @if (($banners ?? collect())->isNotEmpty())
        @elseif ($bhXmas)
            {{-- Navidad: Papá Noel con video por marca (resources/css/navidad.css · resources/js/navidad.js). --}}
            <div class="os-banner">
                @include('web.partials.xmas-santa', ['brandKey' => $bh['key'], 'catalogUrl' => $bh['catalogUrl'], 'offer' => \App\Support\XmasCampaign::offer($brand)])
            </div>
        @else
            <h1 class="sr-only">{{ $bh['name'] }}</h1>
        @endif

        @if ($bh['benefits'])
            <aside class="os-benefits" aria-label="Beneficios">
                @foreach ($bh['benefits'] as $benefit)
                    @unless ($loop->first)<i aria-hidden="true">·</i>@endunless<span>{{ $benefit }}</span>
                @endforeach
            </aside>
        @endif

        @if ($bh['rackOn'])
            {{-- Perchero: al pasar el cursor la prenda gira de lado a de frente; al tocarla se abre su ficha de talla y color. --}}
            <section class="os-rack" aria-label="Perchero {{ $bh['name'] }}" data-os-rack="{{ $bh['key'] === 'os' ? 'polo' : $bh['key'] }}">
                <p class="demo-price">Mockup · Descuentos y precios tachados de ejemplo, pendientes de validación.</p>
                <ul class="os-rack-list">
                    @foreach ($bh['rack'] as $item)
                        <li class="os-rack-item{{ $item['sold_out'] ? ' is-soldout' : '' }}">
                            <button class="os-rack-piece" type="button" aria-haspopup="dialog" @if ($item['product_id']) data-rack-info="{{ json_encode(['id' => $item['product_id'], 'name' => $item['name'], 'eyebrow' => $bh['rackEyebrow'], 'photo' => $item['front'], 'tag' => $item['tag'], 'regular_price' => $bhXmas ? $item['regular_price'] : null, 'regular_price_example' => $item['regular_price_example'], 'color' => $item['color'], 'fabric' => $item['fabric'], 'fit' => $item['fit'], 'text' => $item['text']]) }}" @else disabled @endif aria-label="Ver {{ $item['name'] }}{{ $item['sold_out'] ? ', sin stock' : '' }}">
                                <span class="os-rack-hanging">
                                    <span class="os-rack-tag{{ $item['sold_out'] ? ' is-soldout' : '' }}">
                                        @if ($item['regular_price'])<del @if ($item['regular_price_example']) title="Precio de ejemplo del diseño, pendiente de validación" @endif>{{ $item['regular_price'] }}</del>@endif
                                        <b>{{ $item['current_price'] ?? $item['tag'] }}</b>
                                    </span>
                                    <span class="os-rack-garment">
                                        <img class="os-rack-side" src="{{ $item['side'] }}" alt="" width="320" height="340" loading="lazy">
                                        <img class="os-rack-front" src="{{ $item['front'] }}" alt="" width="320" height="340" loading="lazy">
                                    </span>
                                </span>
                                <span class="os-rack-name">{{ $item['name'] }}</span>
                                @unless ($item['sold_out'])<span class="os-rack-cta" aria-hidden="true">Ver</span>@endunless
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
            {{-- Ficha del perchero (diseño del prototipo, tienda.js openRackInfo): la arma resources/js/brand-home.js con los
                 colores, tallas y stock de /productos/{id}/rapido y agrega al carrito como la hoja rápida. --}}
            <dialog class="rack-info" aria-labelledby="rack-info-title" data-rack-dialog></dialog>
        @endif

        @if ($bh['categories']->isNotEmpty())
            <section class="os-categories" aria-labelledby="bh-categories-title">
                <div class="wrap section">
                    <div class="section-head"><h2 id="bh-categories-title">{{ $bh['categoriesTitle'] }}</h2></div>
                    <div class="os-cat-grid">
                        @foreach ($bh['categories'] as $category)
                            <a class="os-cat" href="{{ $category['url'] }}">
                                <span @class(['os-cat-image', 'jeans-cristal' => str_contains((string) $category['image'], 'os-jeans-azul-cristal')])><img src="{{ $category['image'] }}" alt="" loading="lazy"></span>
                                <span class="os-cat-copy"><strong>{{ $category['title'] }}</strong><span>{{ $category['text'] }}</span>@if (filled($category['button']))<span class="button">{{ $category['button'] }}</span>@endif</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($bh['combos']->isNotEmpty())
            <section class="os-campaign{{ $bh['key'] === 'os' ? '' : ' girls-combos' }}" aria-labelledby="bh-combos-title">
                <div class="wrap section">
                    <div class="section-head"><h2 id="bh-combos-title">{{ $bh['combosTitle'] }}</h2>@if (filled($bh['combosLink']))<a href="{{ $bh['combosUrl'] }}" class="text-link">{{ $bh['combosLink'] }}</a>@endif</div>
                    <div class="os-offers">
                        @foreach ($bh['combos'] as $combo)
                            <article class="os-offer">
                                <a class="os-offer-image" href="{{ $combo['url'] }}" aria-label="Armar {{ $combo['title'] }}">
                                    @if ($combo['image'])<img src="{{ $combo['image'] }}" alt="{{ $combo['alt'] }}" loading="lazy">@endif
                                </a>
                                <div class="os-offer-copy"><h3>{{ $combo['title'] }}</h3><p>{{ $bhMoney($combo['price']) }}</p>
                                    @if (filled($bh['combosButton']))<a href="{{ $combo['url'] }}" class="button{{ $bh['key'] === 'os' ? ' outline' : '' }}">{{ $bh['combosButton'] }}</a>@endif</div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($bh['looks']->isNotEmpty())
            <section class="girls-outfit-teaser" data-outfit-teaser data-looks='@json($bh['looks']->pluck('pins'))' aria-labelledby="bh-outfit-title">
                <div class="girls-outfit-word" aria-hidden="true">{{ $bhOutfit['destacado'] ?: 'Outfit' }}</div>
                <div class="wrap girls-outfit-layout">
                    <div class="girls-outfit-stage">
                        <div class="girls-outfit-models" aria-hidden="true">
                            @foreach ($bhModels as $look)
                                <img class="girls-outfit-model" data-slot="{{ $loop->first ? 'center' : ($loop->index === 1 ? 'right' : ($loop->last ? 'left' : 'off')) }}" src="{{ $look['image'] }}" srcset="{{ $look['image_sm'] }} 480w, {{ $look['image'] }} 720w" sizes="(max-width:760px) 70vw, 40vw" width="720" height="960" alt="" loading="lazy">
                            @endforeach
                        </div>
                        <div class="girls-outfit-pins">
                            @foreach ($bh['looks']->first()['pins'] as $pin)
                                <div class="girls-outfit-pin">
                                    <button type="button" aria-labelledby="bh-outfit-pin-{{ $loop->index }}">{{ $loop->iteration }}</button>
                                    <span id="bh-outfit-pin-{{ $loop->index }}">{{ $pin }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="girls-outfit-text">
                        @if (filled($bhOutfit['etiqueta']))<p class="eyebrow">{{ $bhOutfit['etiqueta'] }}</p>@endif
                        <h2 id="bh-outfit-title">{{ $bhOutfit['titulo_1'] }}<br><em>{{ $bhOutfit['destacado'] }}</em>@if (filled($bhOutfit['titulo_2']))<br>{{ $bhOutfit['titulo_2'] }}@endif</h2>
                        <ol class="girls-outfit-steps">
                            @foreach (array_values(array_filter([$bhOutfit['paso_1'] ?? '', $bhOutfit['paso_2'] ?? '', $bhOutfit['paso_3'] ?? ''])) as $step)
                                <li><b>{{ sprintf('%02d', $loop->iteration) }}</b> {{ $step }}</li>
                            @endforeach
                        </ol>
                        <p class="girls-outfit-sticker">{{ count($bh['looks']->first()['pins']) }} prendas · desde <strong>{{ $bhMoney($bh['looks']->min('total')) }}</strong></p>
                        <a href="{{ $bh['outfitUrl'] }}" class="button primary girls-outfit-button">{{ $bhOutfit['boton'] }} <span aria-hidden="true">→</span></a>
                    </div>
                </div>
            </section>
        @endif

        @if ($bh['featured']->isNotEmpty())
            <section class="os-featured">
                <div class="wrap section">
                    <div class="section-head"><h2>{{ $bh['featuredTitle'] }}</h2>@if (filled($bh['featuredLink']))<a href="{{ $bh['catalogUrl'] }}" class="text-link">{{ $bh['featuredLink'] }}</a>@endif</div>
                    <div class="feat-grid">
                        @foreach ($bh['featured'] as $card)
                            @if ($bh['key'] === 'os' && $card['sku'] === 'WAFFLE CAMISERO')
                                {{-- Camisero Waffle: un solo cuadrante de la lámina 2 × 2 por vez; los 12 tonos se eligen sin salir de la portada. --}}
                                @include('web.partials.camisero-waffle-card', ['card' => $card, 'bhMoney' => $bhMoney])
                                @continue
                            @endif
                            <a class="feat-card" href="{{ $card['url'] }}">
                                <span class="feat-media">
                                    <img src="{{ $card['photos'][0] }}" alt="{{ $card['name'] }}" loading="lazy" width="720" height="960">
                                    @isset($card['photos'][1])<img class="feat-alt" src="{{ $card['photos'][1] }}" alt="" loading="lazy" width="720" height="960">@endisset
                                    @if ($card['tag'])
                                        <span class="feat-tag">{{ $card['tag'] }}</span>
                                    @elseif ($bh['featuredTag'])
                                        <span class="feat-tag feat-tag-combo">{{ $bh['featuredTag'] }}</span>
                                    @endif
                                </span>
                                <span class="feat-copy"><span class="feat-name">{{ $card['name'] }}</span>
                                    <span class="feat-colors">{{ $card['colors'] }}</span>
                                    <span class="feat-price">@if ($card['sale'] !== null)<s>{{ $bhMoney($card['price']) }}</s><strong>{{ $bhMoney($card['sale']) }}</strong>@else<strong>{{ $bhMoney($card['price']) }}</strong>@endif</span></span>
                            </a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($bh['trust']->isNotEmpty())
            <section class="trust" aria-labelledby="bh-trust-title">
                <div class="wrap section">
                    <div class="trust-head"><h2 id="bh-trust-title">{{ $bh['trustTitle'] }}</h2></div>
                    <div class="trust-grid">
                        @foreach ($bh['trust'] as $card)
                            <article class="trust-card">
                                <div class="trust-body"><span class="trust-icon"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $bhIcons[$card['icon']] ?? $bhIcons['truck'] !!}</svg></span>
                                    <h3>{{ $card['title'] }}</h3><p>{{ $card['text'] }}</p>@if (filled($card['cta']))<a href="{{ $card['url'] }}">{{ $card['cta'] }} →</a>@endif</div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    </div>

    @if ($bh['family'])
        <section class="brand-family" aria-labelledby="bh-family-title">
            <div class="wrap section">
                <header class="brand-family-heading">
                    <div>@if (filled($bh['familyEyebrow']))<p class="eyebrow">{{ $bh['familyEyebrow'] }}</p>@endif<h2 id="bh-family-title">{{ $bh['familyTitle'] }}</h2></div>
                    @if (filled($bh['familyText']))<p>{{ $bh['familyText'] }}</p>@endif
                </header>
                <div class="brand-family-grid">
                    @foreach ($bh['family'] as $store)
                        <a class="brand-family-card" data-theme="{{ $store['id'] }}" href="{{ $store['url'] }}" aria-label="Ver tienda {{ $store['name'] }} — {{ $store['category'] }}">
                            @if ($store['photo'])<img class="brand-family-photo" src="{{ $store['photo'] }}" alt="" loading="lazy">@endif
                            <div class="brand-family-copy">
                                @if ($store['logo'])<img class="brand-family-logo" src="{{ $store['logo'] }}" alt="" height="44" loading="lazy">@endif
                                <h3>{{ $store['category'] }}</h3><p>{{ $store['text'] }}</p>
                                <span class="brand-family-cta">Ver tienda <span aria-hidden="true">→</span></span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</div>
