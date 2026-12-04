{{-- Oferta al salir (resources/js/pilot-offers.js la abre cuando la clienta se va del sitio, una vez por visita). --}}
<div data-exit-offer hidden class="fixed inset-0 z-[90] grid place-items-center p-4" role="dialog" aria-modal="true" aria-label="Oferta antes de irte">
    <div data-exit-close class="absolute inset-0 bg-[#171515]/60" aria-hidden="true"></div>
    <div class="relative w-full max-w-[520px] bg-white p-5 shadow-2xl">
        <button type="button" data-exit-close class="os-focus absolute right-2 top-2 grid h-10 w-10 place-items-center hover:bg-[#f4f1ea]" aria-label="Cerrar">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
        @include('web.partials.pilot-offer', ['offer' => $offer])
        {{-- En la landing de campaña, «Salir» lleva a la tienda (no hay otra salida desde ahí). --}}
        @if (! empty($exitHref))
            <a href="{{ $exitHref }}" class="os-focus mt-4 block text-center text-[13px] font-extrabold uppercase tracking-[1.2px] text-[#171515] underline-offset-4 hover:underline">No, gracias. Salir</a>
        @endif
    </div>
</div>
