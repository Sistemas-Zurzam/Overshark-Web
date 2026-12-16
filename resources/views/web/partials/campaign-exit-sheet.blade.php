{{-- Hoja visual de salida de la campaña. Los mismos data-* conservan las acciones existentes. --}}
@php
    $combo = \App\Support\CampaignRemate::active()->combo;
    $slots = app(\App\Services\ComboSelectionService::class)->slots($combo);
    $units = (int) $slots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1)));
    $swatches = collect(['azul', 'beige', 'botella', 'denim', 'vino', 'melange', 'negro', 'rosa'])
        ->map(fn (string $color) => \App\Support\CampaignRemate::colorSwatch($color))->filter()->values();
    $name = \App\Support\ProductName::title($offer['card']['name']);
    $comboPrice = (float) $combo->price;
    $regular = (float) $slots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1)) * (float) ($slot['variants']->min('price') ?? 0));
    $totalRegular = $regular + (float) ($offer['price'] ?? 0);
    $money = fn (float $amount) => 'S/ '.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
@endphp
<div data-exit-offer hidden class="cps-ov" role="dialog" aria-modal="true" aria-label="Oferta antes de irte">
    <div data-exit-close class="cps-back" aria-hidden="true"></div>
    <div class="cps-sheet" data-gift-sheet>
        <div class="cps-ribbon"><strong>SOLO EN ESTA VISITA</strong><span>REGALO POR TIEMPO LIMITADO</span></div>
        <div class="cps-inner">
            <p class="cps-kicker">¡ESPERA! NO TE VAYAS SIN TU REGALO</p>
            <h2 class="cps-title"><span>LLEVA {{ $units + 1 }},</span> PAGA {{ $units }}</h2>
            <p class="cps-lead">Tu {{ $units + 1 }}.ª prenda sale <b>GRATIS.</b> Pagas el mismo {{ $money($comboPrice) }}.</p>
            <div class="cps-row">
                @for ($i = 0; $i < $units; $i++)
                    <span class="cps-mini" @if ($swatches->isNotEmpty()) style="background-image:url('{{ $swatches[$i % $swatches->count()] }}')" @endif><small>{{ $i + 1 }}</small></span>
                @endfor
                <span class="cps-mini cps-mini-gift">+1<small>GRATIS</small></span>
            </div>
            <div class="cps-pricebox">
                <div><small>VALOR DE TUS {{ $units + 1 }} PRENDAS</small><s>{{ $money($totalRegular) }}</s><strong>AHORRAS {{ $money(max(0, $totalRegular - $comboPrice)) }}</strong></div>
                <div><small>AHORA LAS {{ $units + 1 }} POR</small><b>{{ $money($comboPrice) }}</b><span>{{ $money($comboPrice / max(1, $units + 1)) }} c/u <s>{{ $money($comboPrice / max(1, $units)) }} c/u</s></span></div>
            </div>
            <p class="cps-copy">Tú eliges la talla de tu <b>{{ $name }}</b>. Al aceptar, te lo reservamos 5 minutos. El color es sorpresa.</p>
            <button type="button" class="cps-cta os-focus" data-gift-accept data-gift-url="{{ route('web.campaign.gift') }}">SÍ, QUIERO MI POLO GRATIS</button>
            <button type="button" data-exit-close class="cps-no os-focus">No quiero mi polo gratis</button>
            <p class="cps-note">Si sales, esta oferta no vuelve a aparecer.</p>
        </div>
    </div>
</div>
