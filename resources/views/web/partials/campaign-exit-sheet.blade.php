{{-- Oferta al salir de la campaña (diseño DEMO4.0): hoja inferior «6 prendas por el mismo precio». resources/js/pilot-offers.js la abre
     (data-exit-offer); resources/js/campaign.js acepta el regalo y arranca los 5 minutos. $offer = PilotOffers::offer('salida', false). --}}
@php
    $units = (int) app(\App\Services\ComboSelectionService::class)->slots(\App\Support\CampaignRemate::active()->combo)->sum(fn ($slot) => max(1, (int) ($slot['quantity'] ?? 1)));
    $color = $offer['color'];
    $giftImage = \App\Support\CampaignRemate::colorImage($color) ?? ($offer['images'][mb_strtoupper($color)] ?? $offer['card']['image']);
    $name = \App\Support\ProductName::title($offer['card']['name']);
@endphp
<div data-exit-offer hidden class="cps-ov" role="dialog" aria-modal="true" aria-label="Oferta antes de irte">
    <div data-exit-close class="cps-back" aria-hidden="true"></div>
    <div class="cps-sheet" data-gift-sheet>
        <span class="cps-tag">ESPERA, ANTES DE IRTE</span>
        <h2 class="cps-title"><span>{{ $units + 1 }} PRENDAS</span><br>POR EL MISMO PRECIO</h2>
        <div class="cps-row">
            @for ($i = 0; $i < $units; $i++)
                <span class="cps-mini" style="background-image:url('{{ $giftImage }}')"></span>
            @endfor
            <span class="cps-mini cps-mini-gift">+1<small>GRATIS</small></span>
        </div>
        <p class="cps-copy">Súmate una prenda más sin costo: te regalamos un <b>{{ $name }}</b> si completas tu compra ahora. Tienes <b>5 minutos</b> desde que lo activas.</p>
        <button type="button" class="cps-cta os-focus" data-gift-accept data-gift-url="{{ route('web.campaign.gift') }}">QUIERO MI PRENDA GRATIS</button>
        <a href="{{ route('web.campaign.exit') }}" class="cps-no os-focus">No, gracias. Salir</a>
        <p class="cps-note">Válido solo en esta visita.</p>
    </div>
</div>
