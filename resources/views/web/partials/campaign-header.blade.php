{{-- Cabecera de la campaña (App\Support\CampaignRemate): igual a la de compra segura (barra oscura con flecha, logo y candado)
     más la franja roja de envíos y pagos. Sin menú, búsqueda, cuenta ni tienda. Alto total: 61 px + 28 px = 89 px.
     La flecha muestra la oferta de salida si hay una (resources/js/pilot-offers.js); si no, va a la tienda. --}}
<div class="font-['Manrope',sans-serif]">
    <div class="bg-[#171515]">
        <div class="mx-auto flex h-[61px] max-w-[1440px] items-center justify-between px-4 sm:px-6 lg:px-[100px]">
            <a href="{{ route('web.campaign.exit') }}" data-campaign-leave class="os-focus grid h-10 w-10 place-items-center text-white" aria-label="Salir de mi combo">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>
            </a>

            <a href="{{ route('web.campaign', ['slug' => \App\Support\CampaignRemate::active()?->slug]) }}" class="os-focus" aria-label="Overshark, volver a mi combo">
                <img src="{{ asset('images/landing-hombre/v5-logo-overshark-blanco.svg') }}" alt="Overshark" width="120" height="20" class="h-5 w-[120px]">
            </a>

            <p class="flex items-center gap-2 text-[12px] font-bold uppercase tracking-[0.52px] text-white sm:text-[13px]">
                <svg class="h-4 w-4 text-[#e8b54a]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 10V7a5 5 0 0 1 10 0v3h1a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h1Zm2 0h6V7a3 3 0 0 0-6 0v3Z"/></svg>
                Compra segura
            </p>
        </div>
    </div>
    <div class="bg-[#cc1f16] px-4 text-center">
        <p class="flex h-7 items-center justify-center text-[11px] font-bold uppercase tracking-[0.6px] text-white sm:text-[12px]">
            Envíos a todo el Perú · Yape, Plin o tarjeta
        </p>
    </div>
</div>
