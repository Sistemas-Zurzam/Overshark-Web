{{--
    03 · Ficha de producto · Overshark Hombre (Figma «11 · Flujo del cliente», 948:46838): galería con miniaturas,
    promociones con esta prenda (combos que se aplican solos → su armador), color, talla con stock, cantidad, comprar,
    «Armar mi combo», detalles en acordeón y «Completa tu outfit» (prendas de otras categorías y marcas).
    Usa los mismos ganchos data-pdp-* de resources/js/product-page.js. Girls y Bravos siguen con su ficha.
--}}
@php
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $upper = mb_strtoupper(trim($producto->name));
    // Combos automáticos (Admin → Combos) que incluyen esta prenda, del mejor precio por prenda al peor.
    $pdpCombos = collect(\App\Support\CartPricing::autoCombos())
        ->filter(fn (array $combo) => in_array($upper, $combo['pool'], true))
        ->map(fn (array $combo) => $combo + [
            'unit' => $combo['price'] / $combo['size'],
            'saving' => max(0, $combo['size'] * $price - $combo['price']),
        ])
        ->filter(fn (array $combo) => $combo['saving'] > 0)
        ->unique(fn (array $combo) => $combo['size'].'|'.$combo['price'])
        ->take(3)->values();
    $bestCombo = $pdpCombos->first();
    // Para armar en la ficha: combos solo de esta prenda (sin composición fija de varias prendas), del más chico al más grande.
    $pickCombos = collect(\App\Support\CartPricing::autoCombos())
        ->filter(fn (array $combo) => empty($combo['composition']) && $combo['pool'] === [$upper] && $combo['price'] < $combo['size'] * $price)
        ->sortBy('price')->unique('size')
        ->map(fn (array $combo) => ['size' => $combo['size'], 'price' => $combo['price'], 'label' => $combo['size'].' × '.\App\Support\SiteContent::money($combo['price'])])
        ->sortBy('size')->values();
    $categoryLabel = $categorySlug ? \App\Support\StorefrontCategories::label($categorySlug) : null;
    $accordions = array_filter([
        'Composición y tela' => trim(implode(' ', array_filter([
            $producto->material ? 'Tela: '.$producto->material.'.' : null,
            $producto->composicion ? 'Composición: '.$producto->composicion.'.' : null,
        ]))),
        'Beneficios y corte' => trim(implode(' ', array_filter([$producto->descripcion, $producto->fit ? 'Corte: '.$producto->fit.'.' : null, $producto->sensacion ? 'Sensación: '.$producto->sensacion.'.' : null]))),
        'Cuidados' => (string) $producto->cuidados,
        'Envío' => \App\Support\SiteContent::t('Lima: delivery {lima}. Agencia Shalom {agencia} a todo el Perú. Recojo en almacén gratis.'),
        'Cambios' => 'Tienes 7 días para cambiar tu prenda por otra talla o color, sin uso y con etiqueta.',
    ], fn ($text) => $text !== '');

    // Completa tu outfit: arriba, prendas de otras categorías (si es polo, pantalones y jeans) de cualquiera de las marcas;
    // abajo, más prendas de la misma categoría.
    $complementOf = ['polos' => ['pantalones', 'jeans'], 'camisas' => ['jeans', 'pantalones'], 'jeans' => ['polos', 'camisas'], 'pantalones' => ['polos', 'camisas'], 'poleras' => ['pantalones', 'jeans']];
    $wanted = $complementOf[$categorySlug] ?? ['pantalones', 'jeans'];
    $complements = \App\Support\ProductCards::make(
        \App\Models\Admin\Producto::query()
            ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
            ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->withColorPhoto()
            ->where('name', '!=', $producto->name)
            // Mezcla Overshark y Bravos, pero nunca prendas de Girls en la ficha de un polo de hombre.
            ->tap(fn ($query) => \App\Support\GirlsHome::exceptGirls($query))
            ->groupBy('zazu_company_id', 'name')->orderByDesc('total_stock')->limit(40)->get()
            ->filter(fn ($product) => in_array(\App\Support\StorefrontCategories::slugFor($product->name, null, 'hombre'), $wanted, true))
            ->take(2)->values(),
        asset('images/default-hero-banner.png'),
    );
    $outfitGrid = $recommendedProducts->take(4);
@endphp

<div class="bg-white font-['Manrope',sans-serif] text-[#171515]" data-pdp data-pdp-stock='@json($stockByColor)' data-pdp-prices='@json($priceMap)' data-pdp-combos='@json($pickCombos)'>
    <div class="mx-auto flex max-w-[1440px] flex-col gap-6 px-4 pb-16 pt-0 sm:px-6 sm:pt-6 lg:px-[100px] lg:pb-24 lg:pt-10">
        @if (session('status'))
            <p class="bg-[#f3f1ec] px-4 py-3 text-[14px] font-bold" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any() && ! session('cart_open'))
            <p class="bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#b42318]" role="alert">{{ $errors->first() }}</p>
        @endif

        <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,664px)_minmax(0,1fr)] lg:gap-16">
            {{-- Galería: miniaturas a la izquierda y foto principal --}}
            {{-- Celular (Figma 03 · Móvil): foto a todo el ancho, sin flechas, y miniaturas debajo. --}}
            <div class="-mx-4 flex flex-col-reverse gap-2 sm:mx-0 sm:flex-row sm:gap-4">
                <div class="flex gap-2 overflow-x-auto px-4 sm:w-[88px] sm:gap-3 sm:px-0 sm:shrink-0 sm:flex-col" data-pdp-thumbs data-pdp-thumbs-photos>
                    @foreach (array_slice($mainImages, 0, 5) as $image)
                        <button type="button" data-pdp-thumb data-image="{{ $image }}" @class(['os-pdp-thumb', 'is-active' => $loop->first]) aria-label="Ver foto {{ $loop->iteration }}"><img src="{{ $image }}" alt=""></button>
                    @endforeach
                </div>
                <div class="relative aspect-[560/720] min-w-0 flex-1 bg-[#f3f1ec]">
                    <img data-product-card-image src="{{ $mainImages[0] }}" alt="{{ $title($producto->name) }}" class="h-full w-full object-cover" fetchpriority="high">
                    <button type="button" data-pdp-step="-1" class="os-bpdp-arrow left-0 max-sm:!hidden" aria-label="Foto anterior"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>
                    <button type="button" data-pdp-step="1" class="os-bpdp-arrow right-0 max-sm:!hidden" aria-label="Foto siguiente"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></button>
                </div>
            </div>

            {{-- Información y compra --}}
            <div class="flex min-w-0 flex-col gap-6">
                <div class="flex flex-col gap-2">
                    <p class="text-[12px] font-bold uppercase tracking-[0.48px] text-[#5f5c57]">{{ $brandLabel }}@if ($categoryLabel) · {{ $categoryLabel }}@endif</p>
                    <h1 class="text-[30px] font-extrabold uppercase leading-[1.1] md:text-[40px]">{{ $title($producto->name) }}</h1>
                    <p class="flex flex-wrap items-baseline gap-2">
                        <span data-pdp-price-now @class(['text-[26px] font-extrabold', 'text-[#b42318]' => $onSale])>{{ $money($shown['now']) }}</span>
                        <span data-pdp-price-regular @class(['text-[16px] text-[#5f5c57] line-through', 'hidden' => ! $onSale])>{{ $money($shown['regular']) }}</span>
                        <span data-pdp-price-badge data-label="{{ $promo['label'] ?? '' }}" @class(['bg-[#b42318] px-2 py-1 text-[12px] font-extrabold text-white', 'hidden' => ! $onSale])>{{ ($promo['label'] ?? '') ?: '-'.round((1 - $shown['now'] / max($shown['regular'], 0.01)) * 100).'%' }}</span>
                        <span class="text-[14px] text-[#5f5c57]">por unidad</span>
                    </p>
                    @if ($promo)
                        @include('web.partials.promo-countdown', ['promo' => $promo, 'prefix' => 'Oferta termina en ', 'class' => 'text-[13px] font-extrabold uppercase text-[#b42318]'])
                    @endif
                </div>

                @if ($pdpCombos->isNotEmpty())
                    <div class="flex flex-col gap-2.5 bg-[#f3f1ec] p-4">
                        <p class="text-[13px] font-extrabold uppercase tracking-[0.52px]">Promociones con esta prenda</p>
                        @foreach ($pdpCombos as $combo)
                            <a href="{{ route('web.combos.show', $combo['id']) }}" class="os-focus flex items-center gap-3 bg-white px-4 py-3 transition hover:bg-[#f3f7fb]">
                                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="text-[15px] font-extrabold">{{ $combo['label'] }}</span>
                                    <span class="text-[13px] font-bold text-[#127a4b]">Sale a {{ $money($combo['unit']) }} c/u · ahorras {{ \App\Support\SiteContent::money($combo['saving']) }}</span>
                                </span>
                                <span class="shrink-0 text-[13px] font-extrabold text-[#9e1610]">Armar →</span>
                            </a>
                        @endforeach
                    </div>
                @endif

                <div class="flex flex-col gap-3">
                    <p class="text-[14px]"><strong class="font-extrabold">Color:</strong> <span data-pdp-color-name class="capitalize">{{ $title($firstColor ?? '') }}</span></p>
                    <div class="flex flex-wrap gap-1" role="radiogroup" aria-label="Color">
                        @foreach ($colorOptions as $color)
                            <button type="button" role="radio" aria-checked="{{ $loop->first ? 'true' : 'false' }}"
                                data-pdp-color="{{ $color['name'] }}" data-images='@json($color['images'])'
                                class="os-pdp-swatch os-focus" aria-label="Color {{ $title($color['name']) }}" title="{{ $title($color['name']) }}"><span style="background: {{ \App\Support\GarmentSwatch::hex($color['name']) }}"></span></button>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <div class="flex items-center gap-2">
                        <p class="flex-1 text-[14px] font-extrabold">Talla <span class="sr-only" data-pdp-size-name>{{ $firstSize }}</span></p>
                        @if ($producto->sizeGuideImageUrl())
                            <button type="button" data-size-guide-open class="os-focus text-[13px] font-extrabold text-[#9e1610] underline">Guía de tallas</button>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Talla">
                        @foreach ($allSizes as $size)
                            <button type="button" role="radio" aria-checked="{{ $size === $firstSize ? 'true' : 'false' }}" data-pdp-size="{{ $size }}" class="os-pdp-size os-focus">{{ $size }}</button>
                        @endforeach
                    </div>
                    <p data-pdp-stock-note data-format="Solo quedan {n} en {color} talla {size}" class="hidden text-[13px] font-bold text-[#8a4b00]"></p>
                </div>

                <form action="{{ route('web.cart.store') }}" method="POST" data-cart-form class="flex flex-col gap-4">
                    @csrf
                    <input type="hidden" name="producto_id" value="{{ $producto->id }}">
                    <input type="hidden" name="color" value="{{ $firstColor }}" data-pdp-input-color>
                    <input type="hidden" name="talla" value="{{ $firstSize }}" data-pdp-input-size>
                    <input type="hidden" name="qty" value="1" data-pdp-input-qty>
                    <input type="hidden" name="picks" value="" data-pdp-input-picks disabled>
                    <div class="flex items-center gap-4">
                        <span class="text-[14px] font-extrabold">Cantidad</span>
                        <div class="flex h-12 w-[138px] items-center border-[1.5px] border-[#dedbd3] bg-white">
                            <button type="button" data-pdp-qty="-1" class="os-focus grid size-[45px] place-items-center text-[20px] font-extrabold" aria-label="Quitar una unidad">−</button>
                            <span data-pdp-qty-value class="w-10 text-center text-[15px] font-extrabold" aria-live="polite">1</span>
                            <button type="button" data-pdp-qty="1" class="os-focus grid size-[45px] place-items-center text-[20px] font-extrabold" aria-label="Agregar una unidad">+</button>
                        </div>
                    </div>
                    {{-- Armar: una prenda por color y talla; al llegar a la cantidad del combo, se aplica su precio. --}}
                    <button type="button" data-pdp-pick class="os-focus h-11 border-[1.5px] border-dashed border-[#171515] bg-white px-4 text-[13px] font-extrabold uppercase tracking-[0.52px] transition hover:bg-[#f3f1ec] disabled:cursor-not-allowed disabled:opacity-40">+ Sumar este color y talla a mi selección</button>
                    <div data-pdp-picks class="hidden flex-col gap-2 bg-[#f3f1ec] p-4" aria-live="polite">
                        <p class="flex items-baseline justify-between gap-2 text-[14px]"><strong class="font-extrabold" data-pdp-picks-count></strong><span class="font-extrabold" data-pdp-picks-total></span></p>
                        <ul data-pdp-picks-list class="flex flex-wrap gap-2"></ul>
                        <p data-pdp-picks-combo class="hidden bg-[#127a4b] px-3 py-2 text-[13px] font-extrabold text-white"></p>
                        <p data-pdp-picks-next class="hidden text-[13px] font-bold text-[#127a4b]"></p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <button type="submit" data-pdp-submit class="os-focus h-12 bg-[#171515] px-6 text-[13px] font-extrabold uppercase tracking-[0.52px] text-white transition hover:bg-[#2e2a2b] disabled:cursor-not-allowed disabled:opacity-40">Agregar al carrito</button>
                        <button type="submit" name="checkout" value="1" data-pdp-submit class="os-focus h-12 border-[1.5px] border-[#171515] bg-white px-6 text-[13px] font-extrabold uppercase tracking-[0.52px] transition hover:bg-[#f3f1ec] disabled:cursor-not-allowed disabled:opacity-40">Comprar ahora</button>
                    </div>
                    <p class="text-[13px] text-[#5f5c57]">{{ \App\Support\SiteContent::t('Envío a todo el Perú desde {desde}') }} · Pago con Yape, Plin, tarjeta o contraentrega.</p>
                    @if ($bestCombo)
                        <a href="{{ route('web.combos.show', $bestCombo['id']) }}" class="os-focus flex h-12 items-center justify-center border-[1.5px] border-[#171515] bg-white px-6 text-[13px] font-extrabold uppercase tracking-[0.52px] transition hover:bg-[#f3f1ec]">Armar mi combo · {{ $bestCombo['size'] }} × {{ \App\Support\SiteContent::money($bestCombo['price']) }}</a>
                    @endif
                </form>

                @if ($accordions !== [])
                    <div class="flex flex-col">
                        @foreach ($accordions as $label => $text)
                            <details class="os-pdp-acc" @if ($loop->first) open @endif>
                                <summary>{{ $label }}</summary>
                                <p>{!! nl2br(e($text)) !!}</p>
                            </details>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Completa tu outfit --}}
    @if ($complements->isNotEmpty() || $outfitGrid->isNotEmpty())
        <section class="bg-[#f3f1ec]" aria-labelledby="pdp-outfit">
            <div class="mx-auto flex max-w-[1440px] flex-col gap-8 px-4 py-14 sm:px-6 lg:px-[100px] lg:py-20">
                <h2 id="pdp-outfit" class="text-[28px] font-extrabold uppercase md:text-[36px]">Completa tu outfit</h2>
                @if ($complements->isNotEmpty())
                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-[repeat(auto-fill,170px)]">
                        @foreach ($complements as $complement)
                            <div class="flex flex-col overflow-hidden rounded-[10px] bg-white">
                                <a href="{{ route('web.products.show', $complement->urlKey()) }}" class="block aspect-[170/164] bg-[#dcdcdc]"><img src="{{ $complement->display_image }}" alt="{{ $title($complement->name) }}" class="h-full w-full object-cover" loading="lazy"></a>
                                <div class="flex flex-col gap-1.5 p-3">
                                    <p class="text-[10px] font-bold uppercase text-[#545966]">{{ \App\Support\CartPricing::brandLabel($complement) }}</p>
                                    <p class="text-[14px] font-bold">{{ $title($complement->name) }}</p>
                                    <p class="text-[13px] font-bold">{{ $money((float) $complement->min_price) }}</p>
                                    <button type="button" class="os-focus mt-1 h-10 rounded-lg bg-[#171515] text-[13px] font-bold text-white hover:bg-[#2e2a2b]" data-quick-add="{{ $complement->id }}">Agregar</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($outfitGrid->isNotEmpty())
                    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4 lg:gap-6">
                        @foreach ($outfitGrid as $product)
                            @include('web.partials.hh-product-card', ['photoClass' => 'aspect-[292/390]'])
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif
</div>
