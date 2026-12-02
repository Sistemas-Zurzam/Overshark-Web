{{--
    Piezas del flujo de compra (Figma «11 · Flujo del cliente»), en todas las páginas de la tienda:
    - Hoja rápida «Agregar» (04): color, talla y cantidad sin salir de la página. La abre cualquier [data-quick-add="{id}"].
    - Aviso «X agregado a tu pedido» (OS / Aviso agregado).
    - Barra de pedido fija (02): el aviso que más empuja la compra y «Ver mi pedido (N) · S/ total». Solo en catálogo,
      inicio, fichas y combos; se actualiza sola al agregar desde la hoja rápida.
    JS: resources/js/shop.js · Datos: App\Support\CartPricing::bar() y la ruta web.products.quick.
--}}
@php
    $orderBar = \App\Support\CartPricing::bar();
    $showBar = request()->routeIs('web.home', 'web.products.search', 'web.products.show', 'web.brands.show', 'web.combos.index', 'web.girls.products', 'web.outfit');
@endphp

<dialog class="os-quick" data-quick-modal aria-labelledby="quick-title">
    <div class="os-quick__panel">
        <button type="button" class="os-quick__close os-focus" data-quick-close aria-label="Cerrar">✕</button>
        <div class="os-quick__photo"><img src="" alt="" data-quick-image></div>
        <form class="os-quick__form" data-quick-form>
            <div class="os-quick__head">
                <p class="os-quick__eyebrow" data-quick-eyebrow></p>
                <h2 id="quick-title" class="os-quick__title" data-quick-name></h2>
                <p class="os-quick__price"><span data-quick-price></span> <span class="os-quick__combo" data-quick-combo></span></p>
            </div>
            <p class="os-quick__label">Color: <span data-quick-color-name></span></p>
            <div class="os-quick__colors" role="radiogroup" aria-label="Color" data-quick-colors></div>
            <p class="os-quick__label">Talla</p>
            <div class="os-quick__sizes" role="radiogroup" aria-label="Talla" data-quick-sizes></div>
            <div class="os-quick__qty-row">
                <span class="os-quick__label">Cantidad</span>
                <div class="os-quick__qty">
                    <button type="button" class="os-focus" data-quick-step="-1" aria-label="Quitar una unidad">−</button>
                    <input type="number" name="qty" value="1" min="1" max="99" data-quick-qty aria-label="Cantidad">
                    <button type="button" class="os-focus" data-quick-step="1" aria-label="Agregar una unidad">+</button>
                </div>
            </div>
            <p class="os-quick__error" data-quick-error role="alert" hidden></p>
            <button type="submit" class="os-quick__submit os-focus" data-quick-submit>Agregar a mi pedido</button>
            <a href="#" class="os-quick__link os-focus" data-quick-link>Ver ficha completa →</a>
        </form>
    </div>
</dialog>

<div class="os-added" data-added-toast role="status" aria-live="polite" hidden>
    <img src="{{ asset('images/tienda/icono-agregado.svg') }}" alt="" width="18" height="18">
    <span data-added-text></span>
</div>

@if ($showBar)
    <a href="{{ $orderBar['url'] }}" class="os-orderbar os-focus" data-order-bar @if ($orderBar['count'] === 0) hidden @endif>
        <span class="os-orderbar__info">
            <span class="os-orderbar__text" data-order-text>{{ $orderBar['text'] ?? 'Tu pedido está listo para finalizar.' }}</span>
            <span class="os-orderbar__track" data-order-track @if ($orderBar['progress'] === null) hidden @endif><span data-order-fill style="width: {{ round(($orderBar['progress'] ?? 0) * 100) }}%"></span></span>
        </span>
        <span class="os-orderbar__btn">Ver mi pedido (<span data-order-count>{{ $orderBar['count'] }}</span>) · <span data-order-total>{{ $orderBar['total_label'] }}</span></span>
    </a>
@endif
