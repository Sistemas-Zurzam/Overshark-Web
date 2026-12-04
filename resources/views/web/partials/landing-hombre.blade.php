{{--
    Portada de Overshark Hombre · Figma "Overshark — 31/10", «Inicio Overshark Hombre · Desktop (v5 + telas sin tiburón)» (883:44963).
    Estilos: resources/css/landing-hombre.css · Animaciones: resources/js/landing-hombre.js · Fotos: public/images/landing-hombre (v5-*).
    Lo que se maneja desde el panel sigue funcionando aquí:
    - Admin → Banners (Overshark): con banners activos, su carrusel reemplaza al hero.
    - Admin → Banners → «hero_hombre»: la foto subida reemplaza al modelo del hero.
    - Hero: campaña Black Friday (fija); su botón lleva a Combos de Overshark.
    - Admin → Contenido de la tienda: textos de «Compra con confianza» (home.benefits) y fotos de «Elige tu básico».
    - Admin → Arma tu outfit: «Looks completos». Novedades: lo último que llegó a la tienda.
    - Admin → Combos: el carrusel muestra los combos activos que se pueden comprar.
    - Admin → Promociones: «Ofertas relámpago» con cuenta regresiva mientras haya una promoción por horas vigente.
    Productos (las dos prendas del hero y los favoritos) y costos de envío salen de la tienda.
--}}
@php
    $lh = fn (string $file) => asset('images/landing-hombre/'.$file);
    $home = fn (string $path) => \App\Support\SiteContent::text($path);
    $lhCatalog = route('web.products.search', ['orden' => 'populares']);
    $lhSearch = fn (string $category) => route('web.products.search', ['categoria' => $category]);
    $lhMoney = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $lhTitle = fn ($text) => \App\Support\ProductName::title((string) $text);
    // Foto propia de una sección (subida en el panel) o la del diseño.
    $lhCustom = function (string $path, string $fallback) {
        $url = \App\Support\SiteContent::asset($path);

        return str_contains($url, '/storage/') ? $url : $fallback;
    };

    $lhHeroUpload = \App\Support\SiteContent::asset('images/home/hero-model-hombre.webp');
    $lhHeroCustom = str_contains($lhHeroUpload, '/storage/') ? $lhHeroUpload : null;

    // Carrusel: los combos de Overshark activos y a la venta (Admin → Combos), primero los que tienen imagen propia.
    // Un banner horizontal subido se muestra tal cual (con su versión para celular); los demás se arman con el diseño
    // del banner: nombre, prendas × precio, precio anterior, ahorro y las fotos de sus prendas.
    $lhCombosList = \App\Support\ComboCatalog::forStore('Overshark')
        ->sortByDesc(fn (array $card) => $card['flyer'] ? 1 : 0)
        ->take(12)
        ->map(fn (array $card) => $card + ['label' => $card['title'].': '.$card['quantity'].' prendas por '.\App\Support\SiteContent::money($card['price'])])
        ->values();

    $lhPicks = [
        ['label' => 'Camisas', 'text' => 'Frescas y con caída natural.', 'image' => $lhCustom('images/home-hombre/categoria-camisas.webp', $lh('v5-basico-camisas.webp')), 'alt' => 'Hombre con camisa waffle lila', 'url' => $lhSearch('camisas')],
        ['label' => 'Polos', 'text' => 'El básico de todos los días.', 'image' => $lhCustom('images/home-hombre/categoria-polos.webp', $lh('v5-basico-polos.webp')), 'alt' => 'Hombre con polo azul marino', 'url' => $lhSearch('polos')],
        ['label' => 'Jeans', 'text' => 'Para combinar con todo.', 'image' => $lhCustom('images/home-hombre/categoria-jeans.webp', $lh('v5-basico-jeans.webp')), 'alt' => 'Hombre con jean celeste', 'url' => $lhSearch('jeans')],
    ];

    $lhWhatsapp = \App\Models\BrandSetting::current()->whatsappUrl() ?: config('services.storefront.chat_url') ?: route('web.contact');
    $lhBenefits = collect([
        ['photo' => 'v5-confianza-envios.webp', 'icon' => 'v5-icon-envios.svg', 'url' => route('web.contact').'#faq'],
        ['photo' => 'v5-confianza-pago.webp', 'icon' => 'v5-icon-pago.svg', 'url' => route('web.contact').'#faq'],
        ['photo' => 'v5-confianza-atencion.webp', 'icon' => 'v5-icon-atencion.svg', 'url' => $lhWhatsapp],
    ])->map(fn (array $benefit, int $i) => $benefit + ['title' => $home("home.benefits.$i.title"), 'text' => $home("home.benefits.$i.text"), 'cta' => $home("home.benefits.$i.cta")]);
    // Solo en celular (Figma «12 · Flujo del cliente · Móvil», 01 · Inicio): calidad, telas y familia de tiendas.
    $lhQualities = collect(['v5-icon-no-destine.svg', 'v5-icon-no-encoge.svg', 'v5-icon-no-bolitas.svg'])
        ->map(fn (string $icon, int $i) => ['icon' => $icon, 'title' => $home("home.qualities.$i.title"), 'text' => $home("home.qualities.$i.text")]);
    $lhFabrics = collect(['pique', 'waffle', 'jersey'])
        ->map(fn (string $key, int $i) => ['key' => $key, 'name' => $home("home.fabrics.$i.name"), 'text' => $home("home.fabrics.$i.text")]);
    $lhBravosUrl = $bravosBrand ? route('web.brands.show', $bravosBrand) : route('web.products.search', ['marca' => 'BRAVOS']);
    $lhStores = [
        ['logo' => 'v5-logo-overshark.svg', 'logo_w' => 238, 'logo_h' => 40, 'alt' => 'Overshark', 'name' => 'Hombre', 'text' => 'Polos, camisas, joggers y básicos', 'cta' => 'Ver tienda hombre', 'url' => route('web.home', ['linea' => 'hombre'])],
        ['logo' => 'v5-logo-girls.svg', 'logo_w' => 238, 'logo_h' => 70, 'alt' => 'Overshark Girls', 'name' => 'Mujer', 'text' => 'Baby tees, tops, joggers y básicos', 'cta' => 'Ver tienda mujer', 'url' => route('web.home', ['linea' => 'mujer'])],
        ['logo' => 'v5-logo-bravos.svg', 'logo_w' => 221, 'logo_h' => 71, 'alt' => 'Bravos', 'name' => 'Urbano', 'text' => 'Casacas, poleras y ropa urbana', 'cta' => 'Ver tienda Bravos', 'url' => $lhBravosUrl],
    ];

    // Looks completos: los outfits activos de Admin → Arma tu outfit (con stock en todas sus prendas).
    $lhLooks = app(\App\Support\OutfitBuilder::class)->combos('hombre')
        ->filter(fn (array $look) => $look['available'] && count($look['photos']) >= 2)
        ->take(2)->values();
    // Novedades: lo último que llegó a la tienda de Overshark hombre (con foto y stock).
    $lhNew = \App\Support\ProductCards::make(
        \App\Models\Admin\Producto::query()
            ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen, MAX(created_at) as newest')
            ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->withColorPhoto()
            ->tap(fn ($query) => \App\Support\GirlsHome::exceptGirls($query)->exceptBrand('BRAVOS'))
            ->groupBy('zazu_company_id', 'name')->orderByDesc('newest')->limit(4)->get(),
        asset('images/default-hero-banner.png'),
    );

    $lhCard = function ($product) use ($lhTitle) {
        $color = $product->card_color ?? (collect($product->display_colors ?? [])->first()['name'] ?? null);
        $category = \App\Support\StorefrontCategories::slugFor($product->name);

        return [
            'name' => $lhTitle($product->name).($color ? ' · '.$lhTitle($color) : ''),
            'category' => $category ? \App\Support\StorefrontCategories::label($category) : null,
        ];
    };
@endphp

@push('head')
    <link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@700;800;900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="preload" as="image" href="{{ $lh('bf-oceano-aleta.webp') }}">
    @vite(['resources/css/landing-hombre.css', 'resources/js/landing-hombre.js'])
@endpush

{{-- Intro: el logo emerge del océano (se quita sola; una vez por sesión) --}}
@if ($banners->isEmpty())
    <div class="lh-intro" data-lh-intro hidden aria-hidden="true" style="background-image: url('{{ $lh('oceano.jpg') }}')">
        <div class="lh-intro__stage">
            <img class="lh-intro__logo" src="{{ $lh('logo-overshark-blanco.png') }}" alt="">
            <div class="lh-intro__wave"></div>
        </div>
        <p class="lh-intro__tag">COLECCIÓN HOMBRE</p>
    </div>
@endif

<div class="os-lh max-md:flex max-md:flex-col" data-landing-hombre style="--ocean: url('{{ $lh('oceano.jpg') }}')">
    @if ($banners->isNotEmpty())
        {{-- Banners propios (Admin → Banners · Overshark): reemplazan al hero mientras haya al menos uno activo. --}}
        @include('web.partials.banner-carousel', ['banners' => $banners, 'label' => 'Overshark Hombre', 'catalogUrl' => $lhCatalog])
    @elseif (($lhXmas = \App\Support\XmasCampaign::slides('Overshark'))->isNotEmpty())
        {{-- HERO · Campaña de Navidad: un combo por diapositiva (App\Support\XmasCampaign). --}}
        @include('web.partials.xmas-carousel', ['slides' => $lhXmas, 'label' => 'Combos navideños de Overshark', 'heading' => 'Overshark Hombre'])
    @else
        {{-- HERO · Campaña Black Friday (overshark-black-friday-dev-v10/hero-black-friday.html, solo la portada):
             océano con aleta, dos cintas animadas BLACK FRIDAY · OVERSHARK y el modelo de frente. El botón lleva a los combos.
             Una foto subida en Admin → Banners («hero_hombre») reemplaza al modelo. --}}
        <section class="lh-bf" aria-labelledby="lh-title" data-lh-bf>
            <div class="lh-bf__bg" style="background-image: url('{{ $lh('bf-oceano-aleta.webp') }}')" aria-hidden="true"></div>
            @foreach (['top', 'bottom'] as $lhRibbon)
                <div class="lh-bf__ribbon lh-bf__ribbon--{{ $lhRibbon }}" aria-hidden="true">
                    <div class="lh-bf__track">
                        @for ($set = 0; $set < 2; $set++)
                            <div class="lh-bf__set">
                                @for ($i = 0; $i < 16; $i++)<span>{{ $i % 2 ? 'OVERSHARK' : 'BLACK FRIDAY' }}</span>@endfor
                            </div>
                        @endfor
                    </div>
                </div>
            @endforeach
            <button class="lh-bf__pause" type="button" data-lh-bf-pause aria-label="Pausar animación" title="Pausar animación">
                <svg class="is-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14M16 5v14"/></svg>
                <svg class="is-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l10.5-6.5z"/></svg>
            </button>
            @if ($lhHeroCustom)
                <img class="lh-bf__model lh-bf__model--custom" src="{{ $lhHeroCustom }}" alt="Modelo de la colección hombre" fetchpriority="high">
            @else
                {{-- El filtro erosiona 5 px el borde del recorte para quitarle el halo claro (como en el diseño). --}}
                <svg class="lh-bf__model" viewBox="155 0 785 1338" role="img" aria-labelledby="lh-bf-model" focusable="false">
                    <title id="lh-bf-model">Modelo Overshark de frente con polo azul y jeans claros</title>
                    <defs>
                        <filter id="lh-bf-edge" color-interpolation-filters="sRGB">
                            <feMorphology in="SourceAlpha" operator="erode" radius="5" />
                            <feGaussianBlur stdDeviation="0.8" result="edge" />
                            <feComposite in="SourceGraphic" in2="edge" operator="in" />
                        </filter>
                    </defs>
                    <image href="{{ $lh('bf-modelo-frente.webp') }}" width="1086" height="1448" filter="url(#lh-bf-edge)" />
                </svg>
            @endif
            <div class="lh-bf__copy">
                <h1 id="lh-title" class="lh-bf__title" data-in>Black <span>Friday</span></h1>
                <p class="lh-bf__tagline" data-in>Una marea de descuentos</p>
                <a class="lh-bf__btn" href="{{ route('web.combos.index', ['marca' => 'Overshark']) }}" data-in>
                    <span>Ver combos</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </a>
            </div>
        </section>
    @endif

    {{-- OFERTAS RELÁMPAGO: promociones por horas vigentes (Admin → Promociones), con su cuenta regresiva --}}
    @if (! empty($flashDeals) && $flashDeals->isNotEmpty())
        <section class="lh-sec lh-sec--flash max-md:order-1" aria-labelledby="lh-flash">
            <div class="lh-head">
                <div>
                    <h2 id="lh-flash" class="lh-h2 rv">Ofertas relámpago</h2>
                    <p class="lh-countdown rv">@include('web.partials.promo-countdown', ['promo' => ['ends_at' => $flashDeals->map(fn ($product) => $product->promo['ends_at'])->min()], 'prefix' => 'Termina en '])</p>
                </div>
                <a class="lh-btn-dark rv" href="{{ $lhCatalog }}">Ver la tienda →</a>
            </div>
            <div class="lh-grid4">
                @foreach ($flashDeals->take(4) as $product)
                    @php($card = $lhCard($product))
                    <article class="lh-card rv" style="--d:{{ $loop->index * 0.08 }}s">
                        <a class="lh-card__media" href="{{ route('web.products.show', $product->urlKey()) }}">
                            <span class="lh-card__badge">{{ $product->promo['label'] ?: '-'.$product->promo['percent'].'%' }}</span>
                            <img src="{{ $product->display_image }}" alt="{{ $card['name'] }}" loading="lazy">
                        </a>
                        <div class="lh-card__row"><span>{{ $card['name'] }}</span><span class="lh-card__price"><s>{{ $lhMoney((float) $product->promo['regular']) }}</s> {{ $lhMoney((float) $product->promo['price']) }}</span></div>
                        @if ($card['category'])<p class="lh-card__cat">{{ $card['category'] }}</p>@endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ELIGE TU BÁSICO + ARMA TU OUTFIT (883:45110) --}}
    <section class="lh-sec max-md:order-5" aria-labelledby="lh-picks">
        <div class="lh-head">
            <h2 id="lh-picks" class="lh-h2 rv">Sigue la corriente.<br>Marca tu estilo.</h2>
        </div>
        <div class="lh-grid3">
            @foreach ($lhPicks as $pick)
                <article class="lh-pick rv" style="--d:{{ $loop->index * 0.12 }}s">
                    <a class="lh-pick__media" href="{{ $pick['url'] }}" tabindex="-1"><img src="{{ $pick['image'] }}" alt="{{ $pick['alt'] }}" loading="lazy"></a>
                    <div class="lh-pick__body">
                        <h3>{{ $pick['label'] }}</h3>
                        <p>{{ $pick['text'] }}</p>
                        <a class="lh-btn-dark" href="{{ $pick['url'] }}">Ver {{ \Illuminate\Support\Str::lower($pick['label']) }} →</a>
                    </div>
                </article>
            @endforeach
        </div>
        <div class="lh-outfit rv">
            <div class="lh-outfit__items" aria-hidden="true">
                @foreach ($lhPicks as $pick)
                    <img src="{{ $pick['image'] }}" alt="" loading="lazy">@unless ($loop->last)<span>+</span>@endunless
                @endforeach
            </div>
            <div class="lh-outfit__text">
                <p class="lh-eyebrow">Arma tu outfit</p>
                <h3>Combina tu look en un clic</h3>
                <p>Un top, un bottom y un básico extra. Elige las prendas y te armamos el combo.</p>
            </div>
            <a class="lh-btn-dark" href="{{ route('web.outfit') }}">Armar mi outfit →</a>
        </div>
    </section>

    {{-- CARRUSEL DE COMBOS (883:45003): los activos del panel --}}
    @if ($lhCombosList->isNotEmpty())
        <section class="lh-combos max-md:order-3" id="combos" aria-label="Combos">
            <div class="lh-slider rv" data-lh-slider aria-roledescription="carrusel">
                <div class="lh-slides" data-lh-slides tabindex="0">
                    @foreach ($lhCombosList as $lhCombo)
                        @if ($lhCombo['flyer_wide'])
                            <a class="lh-slide {{ $lhCombo['flyer_mobile'] ? 'has-mobile' : '' }}" href="{{ $lhCombo['url'] }}" aria-label="{{ $lhCombo['label'] }}">
                                <picture>
                                    @if ($lhCombo['flyer_mobile'])<source media="(max-width: 900px)" srcset="{{ $lhCombo['flyer_mobile'] }}">@endif
                                    <img src="{{ $lhCombo['flyer'] }}" alt="{{ $lhCombo['label'] }}" @unless ($loop->first) loading="lazy" @endunless>
                                </picture>
                            </a>
                        @else
                            <a class="lh-slide lh-banner" href="{{ $lhCombo['url'] }}" aria-label="{{ $lhCombo['label'] }}">
                                <span class="lh-banner__copy">
                                    <img class="lh-banner__logo" src="{{ $lh('v5-logo-overshark-blanco.svg') }}" alt="" width="137" height="23">
                                    <span class="lh-banner__tag">{{ $lhCombo['title'] }}</span>
                                    <span class="lh-banner__qty">{{ $lhCombo['quantity'] }} prendas ×</span>
                                    <span class="lh-banner__price"><span>S/</span> {{ trim(\Illuminate\Support\Str::after(\App\Support\SiteContent::money($lhCombo['price']), 'S/')) }}</span>
                                    @if ($lhCombo['compare_at'])
                                        <span class="lh-banner__was">Antes <s>{{ \App\Support\SiteContent::money($lhCombo['compare_at']) }}</s>
                                            <span class="lh-banner__save">Ahorras {{ \App\Support\SiteContent::money($lhCombo['compare_at'] - $lhCombo['price']) }}</span>
                                        </span>
                                    @endif
                                    <span class="lh-banner__detail">{{ $lhCombo['detail'] }}</span>
                                    <span class="lh-banner__cta">Arma tu combo &nbsp;→</span>
                                </span>
                                <span class="lh-banner__photos">
                                    @forelse ($lhCombo['pieces'] as $piece)
                                        <span class="lh-banner__photo">
                                            <img src="{{ $piece['image'] }}" alt="" loading="lazy">
                                            <span>{{ $piece['label'] }}</span>
                                        </span>
                                    @empty
                                        @if ($lhCombo['flyer'])
                                            <span class="lh-banner__photo lh-banner__photo--flyer">
                                                <picture>
                                                    @if ($lhCombo['flyer_mobile'])<source media="(max-width: 900px)" srcset="{{ $lhCombo['flyer_mobile'] }}">@endif
                                                    <img src="{{ $lhCombo['flyer'] }}" alt="" loading="lazy">
                                                </picture>
                                            </span>
                                        @endif
                                    @endforelse
                                </span>
                            </a>
                        @endif
                    @endforeach
                </div>
                <div class="lh-dots" data-lh-dots></div>
            </div>
        </section>
    @endif

    {{-- LOS FAVORITOS DEL OCÉANO (883:44993): los más vendidos de la tienda --}}
    @if ($bestSellers->isNotEmpty())
        <section class="lh-sec max-md:order-2" id="favoritos" aria-labelledby="lh-fav">
            <div class="lh-head">
                <h2 id="lh-fav" class="lh-h2 rv">Los favoritos<br>del océano</h2>
                <a class="lh-btn-dark rv" href="{{ $lhCatalog }}">Ver los más vendidos →</a>
            </div>
            <div class="lh-grid4">
                @foreach ($bestSellers->take(4) as $product)
                    @php($card = $lhCard($product))
                    <article class="lh-card rv" style="--d:{{ $loop->index * 0.08 }}s">
                        <a class="lh-card__media" href="{{ route('web.products.show', $product->urlKey()) }}">
                            <span class="lh-card__num">{{ sprintf('%02d', $loop->iteration) }}</span>
                            <img src="{{ $product->display_image }}" alt="{{ $card['name'] }}" loading="lazy">
                        </a>
                        <div class="lh-card__row"><span>{{ $card['name'] }}</span><span>{{ $lhMoney((float) ($product->promo['price'] ?? $product->min_price)) }}</span></div>
                        @if ($card['category'])<p class="lh-card__cat">{{ $card['category'] }}</p>@endif
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- LOOKS COMPLETOS (946:46493): los outfits de Admin → Arma tu outfit, con las fotos de sus prendas --}}
    @if ($lhLooks->isNotEmpty())
        <section class="lh-sec lh-desk-only" aria-labelledby="lh-looks">
            <div class="lh-head">
                <h2 id="lh-looks" class="lh-h2 rv">Looks completos</h2>
            </div>
            <div class="lh-looks">
                @foreach ($lhLooks as $look)
                    <article class="lh-look rv" style="--d:{{ $loop->index * 0.1 }}s">
                        <a href="{{ route('web.outfit') }}" class="lh-look__photos" tabindex="-1" aria-hidden="true">
                            @foreach (array_slice($look['photos'], 0, 2) as $photo)
                                <img src="{{ $photo }}" alt="" loading="lazy">
                            @endforeach
                        </a>
                        <div class="lh-look__info">
                            <div class="min-w-0">
                                <h3>{{ $look['detail'] }}</h3>
                                <p>{{ count($look['steps']) }} prendas · {{ \App\Support\SiteContent::money($look['price']) }}</p>
                            </div>
                            <a href="{{ route('web.outfit') }}" class="lh-btn-dark">Completa tu outfit</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- NOVEDADES (946:46519): lo último que llegó a la tienda, con «Agregar» (hoja rápida) --}}
    @if ($lhNew->isNotEmpty())
        <section class="lh-sec lh-desk-only" aria-labelledby="lh-new">
            <div class="lh-head">
                <h2 id="lh-new" class="lh-h2 rv">Novedades</h2>
                <a href="{{ route('web.products.search', ['orden' => 'nuevos']) }}" class="lh-link-text rv">Ver catálogo →</a>
            </div>
            <div class="lh-grid4">
                @foreach ($lhNew as $product)
                    <div class="rv" style="--d:{{ $loop->index * 0.08 }}s">@include('web.partials.hh-product-card', ['product' => $product, 'photoClass' => 'aspect-[292/390]'])</div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- OPINIONES VERIFICADAS (946:46595): se muestra cuando haya reseñas de pedidos entregados; mientras tanto, oculta. --}}

    {{-- COMPRA CON CONFIANZA (897:45260): textos editables en el panel --}}
    <section class="lh-trust max-md:order-7" aria-labelledby="lh-trust">
        <h2 id="lh-trust" class="rv">Compra con confianza</h2>
        <p class="lh-trust__sub rv">Todo lo que necesitas para disfrutar tu experiencia Overshark</p>
        <div class="lh-trust__grid">
            @foreach ($lhBenefits as $benefit)
                <article class="rv" style="--d:{{ $loop->index * 0.1 }}s">
                    <img class="lh-trust__photo" src="{{ $lh($benefit['photo']) }}" alt="" loading="lazy">
                    <span class="lh-trust__icon"><img src="{{ $lh($benefit['icon']) }}" alt="" width="22" height="22"></span>
                    <h3>{{ $benefit['title'] }}</h3>
                    <p>{{ $benefit['text'] }}</p>
                    @if ($benefit['cta'])
                        <a href="{{ $benefit['url'] }}" @if (str_starts_with($benefit['url'], 'http') && ! str_contains($benefit['url'], request()->getHost())) target="_blank" rel="noopener" @endif>{{ $benefit['cta'] }} →</a>
                    @endif
                </article>
            @endforeach
        </div>
    </section>


    {{-- Solo en celular (Figma 12 · Móvil · 01 · Inicio): el escritorio sigue el Figma 11 sin estas secciones. El orden en
         celular (favoritos, combos, editorial, básicos, calidad, confianza, familia) va con order-* en .os-lh. --}}
    {{-- EDITORIAL · Texturas que respiran (883:45102) --}}
    <section class="lh-editorial order-4 lh-m-only" aria-labelledby="lh-fresh">
        <div class="lh-editorial__copy">
            <p class="lh-kicker rv">La tela habla por ti</p>
            <h2 id="lh-fresh" class="rv" style="--d:.08s">Más fresco.<br>Más fuerte.</h2>
            <p class="rv" style="--d:.16s">Piqué y waffle: texturas que respiran y mantienen la forma lavado tras lavado.</p>
            <div class="rv" style="--d:.24s"><a class="lh-btn-white" href="{{ $lhSearch('polos') }}">Descubrir polos →</a></div>
        </div>
        <div class="lh-editorial__media rv-mask"><img data-lh-parallax src="{{ $lhCustom('images/home-hombre/outfit-principal.webp', $lh('v5-editorial-camisa.webp')) }}" alt="Hombre con camisa waffle lila" loading="lazy"></div>
    </section>

    {{-- POR QUÉ ELEGIR + TELAS + OVERSHARK GIRLS (883:45322) --}}
    <section class="lh-sec lh-sec--top0 order-6 lh-m-only" aria-labelledby="lh-quality">
        <div class="lh-quality rv">
            <div class="lh-quality__text">
                <p class="lh-kicker">Por qué elegir Overshark</p>
                <h2 id="lh-quality">Calidad que se nota,<br><span>comodidad que se siente</span></h2>
                <i aria-hidden="true"></i>
                <p>Básicos diseñados para el uso diario con materiales que garantizan durabilidad, frescura y confort.</p>
            </div>
            <ul class="lh-quality__list">
                @foreach ($lhQualities as $quality)
                    <li>
                        <span class="lh-quality__icon"><img src="{{ $lh($quality['icon']) }}" alt="" width="26" height="26"></span>
                        <strong>{{ $quality['title'] }}</strong>
                        <span>{{ $quality['text'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
        <div class="lh-fabrics" aria-label="Nuestras telas">
            @foreach ($lhFabrics as $fabric)
                <article class="lh-fabric lh-fabric--{{ $fabric['key'] }} rv" style="--d:{{ $loop->index * 0.1 }}s">
                    <div class="lh-fabric__text">
                        <p>Tela</p>
                        <h3>{{ $fabric['name'] }}</h3>
                        <span>{{ $fabric['text'] }}</span>
                    </div>
                    <div class="lh-fabric__photo"><img src="{{ $lh('v5-tela-'.$fabric['key'].'.webp') }}" alt="" loading="lazy"></div>
                </article>
            @endforeach
        </div>
        <div class="lh-girls rv">
            <div>
                <h2>Mismo océano. Tu propio estilo.</h2>
                <p>Overshark también tiene su línea para mujer: Overshark Girls.</p>
            </div>
            <a class="lh-btn-dark" href="{{ route('web.home', ['linea' => 'mujer']) }}">Explorar Overshark Girls →</a>
        </div>
    </section>

    {{-- FAMILIA OVERSHARK (894:45160) --}}
    <section class="lh-sec order-8 lh-m-only" aria-labelledby="lh-family">
        <div class="lh-head lh-head--family">
            <div>
                <p class="lh-eyebrow rv">Familia Overshark</p>
                <h2 id="lh-family" class="lh-h2 rv">Otras tiendas de nuestra familia</h2>
            </div>
            <p class="lh-family__text rv">Overshark reúne tiendas para hombre, para mujer y la línea urbana Bravos, que comparten la misma visión: básicos bien hechos, a precio justo y con envío a todo el Perú.</p>
        </div>
        <div class="lh-grid3">
            @foreach ($lhStores as $store)
                <a class="lh-store rv" style="--d:{{ $loop->index * 0.1 }}s" href="{{ $store['url'] }}">
                    <img src="{{ $lh($store['logo']) }}" alt="{{ $store['alt'] }}" width="{{ $store['logo_w'] }}" height="{{ $store['logo_h'] }}" loading="lazy">
                    <h3>{{ $store['name'] }}</h3>
                    <p>{{ $store['text'] }}</p>
                    <span>{{ $store['cta'] }} →</span>
                </a>
            @endforeach
        </div>
    </section>

</div>