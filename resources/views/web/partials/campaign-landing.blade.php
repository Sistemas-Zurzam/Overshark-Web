{{-- Landing de campaña (diseño DEMO4.0): foto del color, precio, 5 prendas, tarjeta de color y talla, regalo y barra de compra.
     Datos de combo-show.blade.php ($combo, $comboSlots, $units, $photo, $campaignLink). Lógica: resources/js/campaign.js. --}}
@php
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $comboPrice = (float) $combo->price;
    $regular = (float) $comboSlots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1)) * (float) ($slot['variants']->min('price') ?? 0));
    $slotUnits = [];
    foreach ($comboSlots as $slot) {
        $variantData = $slot['variants']->map(fn ($variant): array => [
            'id' => $variant->id,
            'producto' => $variant->name,
            'talla' => $variant->talla,
            'color' => $variant->color,
            'hex' => \App\Support\GarmentSwatch::hex($variant->color),
            'image' => \App\Support\CampaignRemate::colorImage($variant->color) ?? $photo($variant),
        ])->values()->all();
        for ($u = 0; $u < max(1, (int) ($slot['quantity'] ?? 1)); $u++) {
            $slotUnits[] = $variantData;
        }
    }
    $first = $slotUnits[0][0] ?? null;
    $gift = \App\Support\PilotOffers::offer('salida', false);
    $giftActive = \App\Support\CampaignRemate::giftActive() && \App\Support\CampaignRemate::giftSecondsLeft() > 0;
    $giftGone = session()->pull(\App\Support\CampaignRemate::GIFT.'_gone', false);
    $giftData = $gift ? [
        'color' => $gift['color'],
        'colorName' => \App\Support\ProductName::title($gift['color']),
        'sizes' => $gift['sizes'],
        'size' => \App\Support\CampaignRemate::giftSize() ?: $gift['size'],
        'image' => \App\Support\CampaignRemate::colorImage($gift['color']) ?? ($gift['images'][mb_strtoupper($gift['color'])] ?? $gift['card']['image']),
        'name' => \App\Support\ProductName::title($gift['card']['name']),
    ] : null;
@endphp
<div class="cp" data-campaign-landing data-total="{{ count($slotUnits) }}" data-gift='@json($giftData)' data-gift-active="{{ $giftActive ? 1 : 0 }}">
    <div class="cp-hero" style="background-color: {{ $first['hex'] ?? '#ddd' }}">
        <img src="{{ $first['image'] ?? '' }}" alt="" data-cp-hero width="430" height="430">
        <span class="cp-chip" data-cp-chip>{{ $first ? \App\Support\ProductName::title($first['color']) : '' }}</span>
    </div>

    <div class="cp-pad">
        @if ($giftGone)
            <p class="cp-alert" role="status">El regalo venció. Puedes seguir con tu combo al precio de la campaña.</p>
        @endif
        <h1 class="cp-t1">{{ $campaignLink?->headline ?: $combo->name }}</h1>
        <p class="cp-price"><b>{{ $money($comboPrice) }}</b>
            @if ($regular > $comboPrice)<s>{{ $money($regular) }}</s>@endif
            <span>{{ count($slotUnits) }} prendas · S/ {{ number_format($comboPrice / max(1, count($slotUnits)), 2) }} c/u</span>
        </p>
        @if ($campaignLink?->intro)
            <p class="cp-intro">{{ $campaignLink->intro }}</p>
        @endif
        @if ($errors->any())
            <p class="cp-alert" role="alert">{{ $errors->first('selections') ?: $errors->first() }}</p>
        @endif
        <div class="cp-gift-banner" data-cp-banner @unless ($giftActive) hidden @endunless>
            <b>REGALO ACTIVADO</b> · elige la talla de tu prenda {{ count($slotUnits) + 1 }} y completa tu compra antes de que se acabe el tiempo.
        </div>

        <div class="cp-pk"><span>PRENDA <b data-cp-active-n>1</b> DE {{ count($slotUnits) }}</span><span data-cp-ready>0 listas</span></div>
        <div class="cp-slots" role="tablist" aria-label="Tus prendas">
            @foreach ($slotUnits as $i => $variants)
                <button type="button" class="cp-slot os-focus" data-cp-slot="{{ $i }}" role="tab" aria-label="Prenda {{ $i + 1 }}">
                    <i class="cp-dot" data-cp-slot-dot></i>
                    <span>{{ $i + 1 }}</span>
                </button>
            @endforeach
        </div>

        <section class="cp-card" aria-label="Color y talla">
            <p class="cp-lab">COLOR · <b data-cp-color-name></b></p>
            <div class="cp-dots" data-cp-colors role="radiogroup" aria-label="Color"></div>
            <p class="cp-lab">TALLA</p>
            <div class="cp-pills" data-cp-sizes role="radiogroup" aria-label="Talla"></div>
        </section>

        @if ($giftData)
            <section class="cp-card cp-gift" data-cp-gift @unless ($giftActive) hidden @endunless aria-label="Prenda de regalo">
                <p class="cp-lab"><b>PRENDA {{ count($slotUnits) + 1 }} · REGALO</b></p>
                <div class="cp-gift-row">
                    <img src="{{ $giftData['image'] }}" alt="{{ $giftData['name'] }}" width="72" height="72" data-cp-gift-img>
                    <div><p class="cp-gift-name">{{ $giftData['name'] }}</p><p class="cp-gift-color">{{ $giftData['colorName'] }} · gratis</p></div>
                </div>
                <p class="cp-lab">TALLA DEL REGALO</p>
                <div class="cp-pills" data-cp-gift-sizes role="radiogroup" aria-label="Talla del regalo"></div>
            </section>
        @endif

        <ul class="cp-trust">
            <li><b>Envío a todo el Perú</b><span>Lima 24 a 72 h</span></li>
            <li><b>Paga como quieras</b><span>Yape, Plin, tarjeta</span></li>
            <li><b>Cambio por talla</b><span>Sin costo</span></li>
        </ul>
    </div>

    <form id="cp-form" action="{{ route('web.combos.cart.store', $combo) }}" method="POST" data-cp-form novalidate>
        @csrf
        <div data-cp-inputs></div>
        <input type="hidden" name="gift_size" value="" data-cp-gift-input>
    </form>
    <script type="application/json" data-cp-units>@json($slotUnits)</script>

    <div class="cp-bar">
        <div><small>TU COMBO</small><strong>{{ $money($comboPrice) }}</strong></div>
        <button type="submit" form="cp-form" class="cp-buy os-focus" data-cp-submit>ELIGE {{ count($slotUnits) }} PRENDAS</button>
    </div>
</div>
