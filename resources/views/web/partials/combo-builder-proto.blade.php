{{--
    Página de combo, igual al prototipo «overshark-web-completa» (02/12/2026, tienda.js comboPage / comboShowcase): título
    con la marca, las prendas del combo (foto, tela y colores disponibles), una tarjeta por prenda con su color y talla y,
    a la derecha, «Tu combo» con lo elegido, el precio y el botón. Lo usan Overshark, Girls y Bravos.
    Lógica (sin cambios): resources/js/combo-builder.js (data-combo-*): las prendas empiezan sin talla, el botón se activa
    al completar todas, «Usar talla y color de la prenda 1» y el avance se guarda en este equipo.
    Estilos: resources/css/brand-home.css (.bh). Variables: las de web/combo-show.blade.php.
--}}
@php
    $theme = $bravos ? 'bravos' : ($girls ? 'girls' : 'os');
    $brandName = ['os' => 'Overshark', 'girls' => 'Overshark Girls', 'bravos' => 'Bravos'][$theme];
    $money = fn (float $amount) => \App\Support\BrandHome::money($amount);
    $comboPrice = (float) $combo->price;
    $regular = (float) $comboSlots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1)) * (float) ($slot['variants']->min('price') ?? 0));
    $saving = max(0, $regular - $comboPrice);
    $isChoice = $comboSlots->contains(fn (array $slot) => $slot['allow_product_choice']);

    // Prendas del combo (una tarjeta por modelo): foto, categoría, colores con stock y cuántas lleva.
    $showcase = $comboSlots->flatMap(fn (array $slot) => $slot['variants']->groupBy('name')->map(fn ($variants, $name) => [
        'name' => $name,
        'quantity' => $slot['allow_product_choice'] ? null : max(1, (int) ($slot['quantity'] ?? 1)),
        'variants' => $variants,
    ])->values())->groupBy('name')->map(fn ($items, $name) => [
        'name' => $name,
        'quantity' => $items->every(fn ($item) => $item['quantity'] !== null) ? $items->sum('quantity') : null,
        'photo' => $photo($items->first()['variants']->first()),
        'category' => ($slug = \App\Support\StorefrontCategories::slugFor($name)) ? \App\Support\StorefrontCategories::label($slug) : null,
        'colors' => $items->flatMap(fn ($item) => $item['variants'])->pluck('color')->filter()->unique()->values(),
    ])->values()->take(8);
    $single = $showcase->count() === 1;
    $prenda = 0;
@endphp

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;500;600;700;800;900&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/brand-home.css'])
@endpush

<div class="bh bh-shop bh-combo" data-theme="{{ $theme }}">
    <div class="wrap section">
        @unless ($campaign ?? false)
            <a class="text-link" href="{{ $comboList }}">← Todos los combos</a>
        @endunless
        <header class="catalog-head combo-head">
            <div>
                <p class="eyebrow catalog-eyebrow">{{ $brandName }}</p>
                <h1 class="catalog-title">{{ ($campaignLink ?? null)?->headline ?: $combo->name }}</h1>
                @if (($campaignLink ?? null)?->intro)
                    <p class="mt-2 max-w-[560px] text-[15px] text-[#5f5c57]">{{ $campaignLink->intro }}</p>
                @endif
            </div>
            <p class="combo-head-price"><strong>{{ $money($comboPrice) }}</strong>
                <span>{{ $units }} prendas · sale a {{ $money($comboPrice / $units) }} c/u</span>
                @if ($saving > 0)<span class="combo-head-saving">Ahorras {{ $money($saving) }}</span>@endif
            </p>
        </header>

        <section @class(['combo-show', 'is-single' => $single, 'is-many' => $showcase->count() > 3]) aria-label="Prendas del combo">
            @foreach ($showcase as $item)
                <article class="combo-show-card">
                    <div class="combo-show-photo"><img src="{{ $item['photo'] }}" alt="{{ $title($item['name']) }}" loading="lazy"></div>
                    <div class="combo-show-copy">
                        <p class="eyebrow">{{ $single ? $units.' prendas iguales' : ($item['quantity'] ? $item['quantity'].' en este combo' : 'A elección') }}</p>
                        <h2>{{ $title($item['name']) }}</h2>
                        @if ($item['category'])<p class="meta">{{ $item['category'] }}</p>@endif
                        @if ($item['colors']->isNotEmpty())
                            <p class="combo-show-label">Colores disponibles</p>
                            <ul class="combo-show-colors">
                                @foreach ($item['colors'] as $color)
                                    <li title="{{ $title($color) }}"><span style="background: {{ \App\Support\GarmentSwatch::hex($color) }}"></span><em class="combo-show-colorname">{{ $title($color) }}</em></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($single)<p class="combo-show-hint">Elige el color y la talla de cada prenda. Puedes mezclar colores.</p>@endif
                    </div>
                </article>
            @endforeach
        </section>

        @if ($errors->any())
            <p class="combo-alert" role="alert">{{ $errors->first('selections') }}</p>
        @endif

        @if ($hasUnavailableSlot)
            <div class="catalog-empty">
                <p class="catalog-empty-title">Este combo está agotado por ahora</p>
                <p>Alguna de sus prendas no tiene stock. Mira otros combos o arma tu pedido en la tienda.</p>
                <div class="catalog-empty-links"><a class="button primary" href="{{ $comboList }}">Ver otros combos</a></div>
            </div>
        @else
            <div class="order-layout">
                <div class="combo-main">
                    @if ($units > 1)
                        <p class="combo-fill"><span>¿Misma talla y color para todas?</span><button type="button" class="plain" data-combo-fill>Usar los de la prenda 1 en las vacías</button></p>
                    @endif
                    <form id="combo-form" action="{{ route('web.combos.cart.store', $combo) }}" method="POST" data-combo-builder data-combo-v2 data-combo-key="combo-{{ $combo->id }}" novalidate @class(['flow-form combo-form', 'is-single' => $single && ! $isChoice])>
                        @csrf
                        @foreach ($comboSlots as $slot)
                            @php
                                $variantData = $slot['variants']->map(fn ($variant): array => [
                                    'id' => $variant->id,
                                    'producto' => $variant->name,
                                    'talla' => $variant->talla,
                                    'color' => $variant->color,
                                    'hex' => \App\Support\GarmentSwatch::hex($variant->color),
                                    'image' => $photo($variant),
                                ])->values();
                            @endphp
                            @for ($unit = 0; $unit < max(1, (int) ($slot['quantity'] ?? 1)); $unit++)
                                @php
                                    $prenda++;
                                    $selectionIndex = $selectionOffset + $unit;
                                    $old = $slot['variants']->firstWhere('id', (int) old("selections.{$selectionIndex}"));
                                    $initial = $old ?? $slot['variants']->first();
                                @endphp
                                <fieldset data-combo-unit data-variants='@json($variantData)' @if ($old) data-chosen @endif>
                                    <legend>Prenda {{ $prenda }} <span class="slot-status" data-combo-status></span></legend>
                                    <div class="slot-row">
                                        <div class="slot-photo"><img src="{{ $photo($initial) }}" alt="" data-combo-photo></div>
                                        <div class="slot-body">
                                            <p class="slot-name" data-combo-name>{{ $title($initial->name) }}</p>
                                            @if ($slot['allow_product_choice'])
                                                <label class="slot-model">Modelo
                                                    <select aria-label="Modelo de la prenda {{ $prenda }}" data-combo-product>
                                                        @foreach ($slot['variants']->pluck('name')->unique()->values() as $productName)
                                                            <option value="{{ $productName }}" @selected($initial->name === $productName)>{{ $title($productName) }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                            @endif
                                            <div class="slot-picks">
                                                <div><p>Color</p><div class="rack-swatches" role="radiogroup" aria-label="Color de la prenda {{ $prenda }}" data-combo-colors></div></div>
                                                <div><p>Talla</p><div class="rack-size-list" role="radiogroup" aria-label="Talla de la prenda {{ $prenda }}" data-combo-sizes></div></div>
                                            </div>
                                            <span class="slot-choice" data-combo-choice></span>
                                            <input type="hidden" name="selections[]" value="{{ $old?->id }}" data-combo-variant>
                                        </div>
                                    </div>
                                </fieldset>
                            @endfor
                            @php
                                $selectionOffset += max(1, (int) ($slot['quantity'] ?? 1));
                            @endphp
                        @endforeach
                        <p class="combo-alert hidden" role="alert" data-combo-error></p>
                    </form>
                </div>

                <aside class="combo-sidebar" aria-label="Tu combo">
                    <section class="summary">
                        <h2>Tu combo</h2>
                        <p><span>Prendas</span><strong>{{ $units }}</strong></p>
                        <ul class="combo-summary-list" data-combo-summary></ul>
                        <p class="total"><span>Precio del combo</span><strong>{{ $money($comboPrice) }}</strong></p>
                        @if ($saving > 0)<p class="summary-saving"><span>Ahorras</span><strong>{{ $money($saving) }}</strong></p>@endif
                        <p class="combo-progress-text" data-combo-progress-text>Llevas 0 de {{ $units }} prendas</p>
                        <div class="combo-progress"><span data-combo-progress-fill style="width: 0%"></span></div>
                        <button type="submit" form="combo-form" class="button primary" data-combo-submit data-combo-total="{{ $units }}">Agregar combo a mi bolsa</button>
                        <p class="combo-note">{{ \App\Support\SiteContent::t('Envío desde {desde} a todo el Perú.') }} Pago con Yape, Plin, tarjeta o contraentrega.</p>
                    </section>
                </aside>
            </div>

            {{-- Celular: avance y compra siempre a mano. --}}
            <div class="combo-mobilebar">
                <p><span data-combo-progress-text>Llevas 0 de {{ $units }} prendas</span><strong>{{ $money($comboPrice) }}</strong></p>
                <button type="submit" form="combo-form" class="button primary" data-combo-submit data-combo-total="{{ $units }}">Agregar combo</button>
            </div>
        @endif
    </div>
</div>
