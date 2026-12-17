{{-- Cabecera de la campaña (App\Support\CampaignRemate), diseño DEMO4.0: barra negra de 56 px (flecha, logo, candado o reloj del regalo)
     más la franja roja de envíos y pagos de 33 px. Alto total 89 px. La flecha (fuera de la landing) vuelve a la landing;
     nada en la campaña lleva a la tienda. El reloj lo mueve resources/js/campaign.js. --}}
@vite('resources/css/campaign.css')
@php
    // El regalo no vence: el reloj sigue visible aunque llegue a 0 (resources/js/campaign.js).
    $giftOn = \App\Support\CampaignRemate::giftActive();
    $giftLeft = \App\Support\CampaignRemate::giftSecondsLeft();
@endphp
<div class="cph" data-cp-header data-gift-on="{{ $giftOn ? 1 : 0 }}" data-gift-left="{{ $giftLeft }}" data-gift-locked="{{ $giftOn && \App\Support\CampaignRemate::giftLocked() ? 1 : 0 }}" data-gift-extra="{{ \App\Support\CampaignRemate::GIFT_EXTRA_SECONDS }}">
    <div class="cph-bar">
        @if (request()->routeIs('web.campaign'))
            {{-- En la landing la flecha abre la oferta de salida (6.ª prenda gratis); si ya se vio, retrocede a donde vino
                 la clienta (el anuncio), nunca a la tienda. resources/js/pilot-offers.js. --}}
            <button type="button" data-campaign-leave class="cph-ic os-focus" aria-label="Atrás">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
            </button>
        @else
            {{-- El enlace es solo para comprar la campaña: la flecha vuelve al paso anterior (del pago, a «Finaliza tu pedido»; del resto, al selector de colores y tallas), nunca a la tienda. --}}
            @php($cphToPay = request()->routeIs('web.checkout.pay', 'web.checkout.qr'))
            <a href="{{ $cphToPay ? route('web.checkout.personal') : route('web.campaign', ['slug' => \App\Support\CampaignRemate::active()?->slug]) }}" class="cph-ic os-focus" aria-label="{{ $cphToPay ? 'Volver a finalizar mi pedido' : 'Volver a elegir mis prendas' }}">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
            </a>
        @endif
        <a href="{{ route('web.campaign', ['slug' => \App\Support\CampaignRemate::active()?->slug]) }}" class="os-focus" aria-label="Overshark, volver a mi combo">
            <img src="{{ asset('images/landing-hombre/v5-logo-overshark-blanco.svg') }}" alt="Overshark" width="120" height="20" class="cph-logo">
        </a>
        <div class="cph-right">
            <span class="cph-safe" data-cp-safe @if ($giftOn) hidden @endif>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 10V7a5 5 0 0 1 10 0v3h1a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h1Zm2 0h6V7a3 3 0 0 0-6 0v3Z"/></svg>
                COMPRA SEGURA
            </span>
            <span class="cph-chip" data-gift-chip role="timer" aria-live="off" @unless ($giftOn) hidden @endunless>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path class="cph-hand" d="M12 7v5l3 2"/></svg>
                <span data-gift-text>REGALO 05:00</span>
            </span>
        </div>
    </div>
    <p class="cph-strip">ENVÍOS A TODO EL PERÚ · YAPE, PLIN O TARJETA</p>
</div>
