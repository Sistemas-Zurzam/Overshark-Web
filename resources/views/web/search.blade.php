@extends('layouts.web')

{{--
    Tienda, igual al prototipo «overshark-web-completa» (02/12/2026, tienda.js catalog/card): título con la marca,
    cantidad de prendas y orden, filtros en una tarjeta a la izquierda (categoría, talla, color, marca, precio y
    promociones), filtros activos como etiquetas que se quitan y tarjetas con la categoría, el descuento y la flecha.
    Los filtros son enlaces GET (cada uno cambia un parámetro y conserva los demás), así que funcionan sin JavaScript.
    Estilos: resources/css/brand-home.css (.bh) · Botón «Filtros» del celular: resources/js/brand-home.js.
--}}
@php
    $bravos = mb_strtoupper($marca) === 'BRAVOS';
    $girls = ! $bravos && session('storefront.line') === 'mujer' && $marca === '';
    $theme = $bravos ? 'bravos' : ($girls ? 'girls' : 'os');
    $brandName = ['os' => 'Overshark', 'girls' => 'Overshark Girls', 'bravos' => 'Bravos'][$theme];
    $title = fn ($text) => \App\Support\ProductName::title((string) $text);
    $url = fn (array $changes = []) => route('web.products.search', array_filter([...$filters, ...$changes], fn ($value) => $value !== null && $value !== ''));
    $money = fn (float $amount) => \App\Support\BrandHome::money($amount);
    // Bravos vende poleras y pantalones; las líneas Overshark y Girls, las categorías de su tienda.
    $categories = $bravos
        ? collect(\App\Support\StorefrontCategories::all('hombre'))->only(['poleras', 'pantalones'])->all()
        : \App\Support\StorefrontCategories::shop();
    $talla = $filters['talla'] ?? '';
    $color = $filters['color'] ?? '';
    $maxPrice = $filters['max'] ?? null;

    // Título compacto: la categoría elegida (o la búsqueda) y, encima, la tienda en la que estás.
    $categoryLabel = $categoria !== '' ? \App\Support\StorefrontCategories::label($categoria, $bravos ? 'hombre' : null) : null;
    $heading = match (true) {
        $search !== '' => 'Resultados para «'.$search.'»',
        $categoryLabel !== null => $categoryLabel,
        ($allBrands ?? false) => 'Todas las marcas',
        default => 'Toda la tienda',
    };
    $eyebrow = 'Tienda · '.(($allBrands ?? false) ? 'Overshark, Girls y Bravos' : $brandName);

    // Filtros activos, cada uno con el enlace que lo quita.
    $active = collect([
        $search !== '' ? ['label' => '«'.$search.'»', 'url' => $url(['q' => null])] : null,
        $categoria !== '' ? ['label' => \App\Support\StorefrontCategories::label($categoria, $bravos ? 'hombre' : null), 'url' => $url(['categoria' => null])] : null,
        $talla !== '' ? ['label' => 'Talla '.$talla, 'url' => $url(['talla' => null])] : null,
        $color !== '' ? ['label' => $title($color), 'url' => $url(['color' => null])] : null,
        $maxPrice !== null ? ['label' => 'Hasta '.$money((float) $maxPrice), 'url' => $url(['min' => null, 'max' => null])] : null,
        ($promo ?? false) ? ['label' => 'Con promoción', 'url' => $url(['promo' => null])] : null,
        $marca !== '' && ! $bravos ? ['label' => $title($marca), 'url' => $url(['marca' => null])] : null,
        ($allBrands ?? false) ? ['label' => 'Todas las marcas', 'url' => $url(['marca' => null])] : null,
        // La marca de la línea también se ve como filtro, como en el prototipo («Overshark ×»): quitarla muestra todas.
        $marca === '' && ! ($allBrands ?? false) ? ['label' => $brandName, 'url' => $url(['marca' => 'todas'])] : null,
        $bravos ? ['label' => 'Bravos', 'url' => $url(['marca' => 'todas'])] : null,
    ])->filter()->values();

    $brandLinks = [
        ['label' => 'Overshark', 'url' => route('web.products.search', ['linea' => 'hombre']), 'on' => $theme === 'os' && ! ($allBrands ?? false)],
        ['label' => 'Overshark Girls', 'url' => route('web.products.search', ['linea' => 'mujer']), 'on' => $girls],
        ['label' => 'Bravos', 'url' => route('web.products.search', ['marca' => 'BRAVOS']), 'on' => $bravos],
    ];
    $sorts = ['' => 'Destacados', 'novedades' => 'Novedades', 'precio-asc' => 'Menor precio', 'precio-desc' => 'Mayor precio'];
    $sizeOrder = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL'];
    $count = $products->total();
    // Sin resultados: las otras categorías que sí tienen prendas.
    $otherCategories = collect($categories)->filter(fn ($category, $slug) => $slug !== $categoria && ($categoryCounts[$slug] ?? 0) > 0);
    $cardBrand = function ($product) {
        $company = mb_strtoupper((string) $product->empresa_nombre.' '.$product->marca);

        return \App\Support\GirlsHome::isGirls($product->name, $product->marca) ? 'Overshark Girls' : (str_contains($company, 'BRAVO') ? 'Bravos' : 'Overshark');
    };
@endphp

@section('title', ($search !== '' ? 'Resultados' : $brandName).' | Tienda')
@section('body-class', ['os' => 'theme-neon', 'girls' => 'theme-neon theme-girls', 'bravos' => 'theme-neon theme-bravos'][$theme])

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700;800;900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/brand-home.css', 'resources/js/brand-home.js'])
@endpush

@section('content')
    <div class="bh bh-shop" data-theme="{{ $theme }}">
        <div class="wrap section">
            <header class="catalog-head">
                <div>
                    <p class="eyebrow catalog-eyebrow">{{ $eyebrow }}</p>
                    <h1 class="catalog-title">{{ $heading }} <span class="catalog-total" role="status">{{ $count }} {{ $count === 1 ? 'prenda' : 'prendas' }}</span></h1>
                </div>
                <button class="button outline catalog-toggle" type="button" aria-expanded="false" aria-controls="catalog-filters" data-catalog-toggle><span>Filtros</span>@if ($active->isNotEmpty())<span>&nbsp;({{ $active->count() }})</span>@endif</button>
                <form class="catalog-sort" method="GET" action="{{ route('web.products.search') }}">
                    @foreach (\Illuminate\Support\Arr::except($filters, ['orden']) as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <label>Ordenar por <select name="orden" data-auto-submit>
                        @foreach ($sorts as $value => $label)
                            <option value="{{ $value }}" @selected($orden === $value)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                </form>
            </header>

            <div class="catalog-layout">
                <div class="catalog-filters" id="catalog-filters" aria-label="Filtros de productos">
                    <div class="catalog-filter-head"><h2>Filtros</h2><a class="plain" href="{{ route('web.products.search', $bravos ? ['marca' => 'BRAVOS'] : []) }}">Limpiar</a></div>

                    <details class="catalog-group" open>
                        <summary>Categoría</summary>
                        <div class="catalog-options">
                            @foreach ($categories as $slug => $category)
                                <a class="catalog-option" href="{{ $url(['categoria' => $categoria === $slug ? null : $slug, 'page' => null]) }}" @if ($categoria === $slug) aria-current="true" @endif>
                                    <span class="catalog-check" aria-hidden="true"></span>{{ $category['label'] }} <span class="catalog-count">{{ $categoryCounts[$slug] ?? 0 }}</span>
                                </a>
                            @endforeach
                        </div>
                    </details>

                    @if ($sizes->isNotEmpty())
                        <details class="catalog-group" @if ($talla !== '') open @endif>
                            <summary>Talla</summary>
                            <div class="catalog-options">
                                @foreach ($sizes as $size)
                                    <a class="catalog-option" href="{{ $url(['talla' => $talla === $size ? null : $size, 'page' => null]) }}" @if ($talla === $size) aria-current="true" @endif><span class="catalog-check" aria-hidden="true"></span>{{ $size }}</a>
                                @endforeach
                            </div>
                        </details>
                    @endif

                    @if ($colors->isNotEmpty())
                        <details class="catalog-group" @if ($color !== '') open @endif>
                            <summary>Color</summary>
                            <div class="catalog-options">
                                @foreach ($colors as $option)
                                    <a class="catalog-option" href="{{ $url(['color' => $color === $option ? null : $option, 'page' => null]) }}" @if ($color === $option) aria-current="true" @endif>
                                        <span class="catalog-check" aria-hidden="true"></span><span class="catalog-swatch" style="background: {{ \App\Support\GarmentSwatch::hex($option) }}" aria-hidden="true"></span>{{ $title($option) }}
                                    </a>
                                @endforeach
                            </div>
                        </details>
                    @endif

                    <details class="catalog-group">
                        <summary>Marca</summary>
                        <div class="catalog-options">
                            @foreach ($brandLinks as $link)
                                <a class="catalog-option" href="{{ $link['url'] }}" @if ($link['on']) aria-current="true" @endif><span class="catalog-check" aria-hidden="true"></span>{{ $link['label'] }}</a>
                            @endforeach
                        </div>
                    </details>

                    <details class="catalog-group" @if ($maxPrice !== null) open @endif>
                        <summary>Precio</summary>
                        <form method="GET" action="{{ route('web.products.search') }}">
                            @foreach (\Illuminate\Support\Arr::except($filters, ['min', 'max']) as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <label>Precio máximo (S/)<input name="max" type="number" min="{{ $priceFloor }}" max="{{ $priceCeil }}" step="1" value="{{ $maxPrice }}" placeholder="Hasta {{ $priceCeil }}" data-auto-submit></label>
                        </form>
                    </details>

                    <details class="catalog-group" @if ($promo ?? false) open @endif>
                        <summary>Promociones</summary>
                        <div class="catalog-options">
                            <a class="catalog-option" href="{{ $url(['promo' => ($promo ?? false) ? null : 1, 'page' => null]) }}" @if ($promo ?? false) aria-current="true" @endif><span class="catalog-check" aria-hidden="true"></span>Con promoción</a>
                        </div>
                    </details>

                    <button class="button primary catalog-toggle" type="button" data-show-results>Ver resultados</button>
                </div>

                <section class="catalog-results" aria-label="Productos">
                    @if ($active->isNotEmpty())
                        <div class="catalog-chips">
                            @foreach ($active as $chip)
                                <a href="{{ $chip['url'] }}" aria-label="Quitar filtro {{ $chip['label'] }}">{{ $chip['label'] }} ×</a>
                            @endforeach
                        </div>
                    @endif

                    <div class="grid">
                        @forelse ($products as $product)
                            @php
                                $slug = \App\Support\StorefrontCategories::slugFor($product->name);
                                $deal = $product->promo;
                            @endphp
                            <a class="card" href="{{ route('web.products.show', $product->urlKey()) }}">
                                <div class="card-img">
                                    <img src="{{ $product->display_image }}" alt="{{ $title($product->name) }}{{ $product->card_color ? ' · '.$title($product->card_color) : '' }}" loading="lazy">
                                    @if ($slug)<span class="card-stamp">{{ \App\Support\StorefrontCategories::label($slug) }}</span>@endif
                                    @if ($deal)<span class="card-discount">{{ $deal['label'] ?: '-'.$deal['percent'].'%' }}</span>@endif
                                    <span class="card-arrow" aria-hidden="true">↗</span>
                                </div>
                                <div class="card-copy">
                                    <p class="meta">{{ $cardBrand($product) }}</p>
                                    {{-- Con un color elegido en los filtros, la tarjeta muestra la foto y el nombre de ese color. --}}
                                    <p class="card-name">{{ $title($product->name) }}{{ $product->card_color ? ' · '.$title($product->card_color) : '' }}</p>
                                    <p class="price">@if ($deal)<s>{{ $money((float) $deal['regular']) }}</s> <strong>{{ $money((float) $deal['price']) }}</strong>@else{{ $money((float) $product->min_price) }}@endif</p>
                                </div>
                            </a>
                        @empty
                            <div class="catalog-empty">
                                <p class="catalog-empty-title">No hay prendas{{ $categoryLabel ? ' de '.mb_strtolower($categoryLabel) : '' }} con estos filtros</p>
                                <p>Quita un filtro o prueba con otra categoría.</p>
                                @if ($otherCategories->isNotEmpty())
                                    <div class="catalog-empty-links">
                                        @foreach ($otherCategories as $slug => $category)
                                            <a class="button outline" href="{{ $url(['categoria' => $slug, 'page' => null]) }}">{{ $category['label'] }} ({{ $categoryCounts[$slug] }})</a>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="catalog-empty-links">
                                    <a class="button primary" href="{{ route('web.products.search', $bravos ? ['marca' => 'BRAVOS'] : []) }}">Ver toda la tienda</a>
                                    <a class="button outline" href="{{ route('web.combos.index', ['marca' => ['os' => 'Overshark', 'girls' => 'Girls', 'bravos' => 'Bravos'][$theme]]) }}">Ver combos</a>
                                </div>
                            </div>
                        @endforelse
                    </div>

                    @if ($products->hasPages())
                        <nav class="catalog-pages" aria-label="Paginación">
                            @if (! $products->onFirstPage())<a href="{{ $products->previousPageUrl() }}" rel="prev" aria-label="Página anterior">‹</a>@endif
                            @foreach (range(1, $products->lastPage()) as $page)
                                <a href="{{ $products->url($page) }}" @if ($page === $products->currentPage()) aria-current="page" @endif>{{ $page }}</a>
                            @endforeach
                            @if ($products->hasMorePages())<a href="{{ $products->nextPageUrl() }}" rel="next" aria-label="Página siguiente">›</a>@endif
                        </nav>
                    @endif
                </section>
            </div>
        </div>
    </div>
@endsection
