{{-- Landing de campaña (diseño DEMO4.0): título, precio, 5 prendas, tarjeta de color y talla, regalo y barra de compra.
     Datos de combo-show.blade.php ($combo, $comboSlots, $units, $photo, $campaignLink). Lógica: resources/js/campaign.js. --}}
@php
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $short = fn (float $amount) => 'S/ '.number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
    $shipFrom = \App\Support\Shipping::cheapest();
    $sizeChart = $campaignLink?->sizeChart() ?? [];
    $sizeGuide = $comboSlots->flatMap(fn (array $slot) => $slot['variants'])->map(fn ($variant) => $variant->sizeGuideImageUrl())->filter()->first();
    $comboPrice = (float) $combo->price;
    $regular = (float) $comboSlots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1)) * (float) ($slot['variants']->min('price') ?? 0));
    $slotUnits = [];
    foreach ($comboSlots as $slot) {
        $variantData = $slot['variants']->map(fn ($variant): array => [
            'id' => $variant->id,
            'producto' => $variant->name,
            'talla' => $variant->talla,
            'color' => $variant->color,
            'hex' => \App\Support\CampaignRemate::colorHex($variant->color) ?? \App\Support\GarmentSwatch::hex($variant->color),
            'image' => \App\Support\CampaignRemate::colorImage($variant->color) ?? $photo($variant),
            'swatch' => \App\Support\CampaignRemate::colorSwatch($variant->color),
        ])->values()->all();
        for ($u = 0; $u < max(1, (int) ($slot['quantity'] ?? 1)); $u++) {
            $slotUnits[] = $variantData;
        }
    }
    $first = $slotUnits[0][0] ?? null;
    $gift = \App\Support\PilotOffers::offer('salida', false);
    $giftActive = \App\Support\CampaignRemate::giftActive() && \App\Support\CampaignRemate::giftSecondsLeft() > 0;
    $giftGone = session()->pull(\App\Support\CampaignRemate::GIFT.'_gone', false);
    // El color del regalo es sorpresa: a la página solo llegan las tallas.
    $giftData = $gift ? [
        'sizes' => $gift['sizes'],
        'size' => \App\Support\CampaignRemate::giftSize() ?: $gift['size'],
    ] : null;
@endphp
<div class="cp" data-campaign-landing data-total="{{ count($slotUnits) }}" data-gift='@json($giftData)' data-gift-active="{{ $giftActive ? 1 : 0 }}">
    <div class="cp-pad">
        @if ($giftGone)
            <p class="cp-alert" role="status">El regalo venció. Puedes seguir con tu combo al precio de la campaña.</p>
        @endif
        <h1 class="cp-t1">{{ $campaignLink?->headline ?: $combo->name }}</h1>
        @if ($campaignLink?->rating)
            <p class="cp-rating">
                <svg role="img" aria-label="Calificación de clientes: {{ number_format($campaignLink->rating, 1) }} de 5" width="86" height="16" viewBox="0 0 86 16" fill="#B7791F">
                    @for ($i = 0; $i < 5; $i++)<polygon transform="translate({{ $i * 17.5 }} 0)" points="8,1 10.1,5.6 15,6.2 11.4,9.6 12.4,14.5 8,12 3.6,14.5 4.6,9.6 1,6.2 5.9,5.6"/>@endfor
                </svg>
                <span><b>{{ number_format($campaignLink->rating, 1) }}</b>@if ($campaignLink->sold) · {{ number_format($campaignLink->sold) }} combos vendidos @endif</span>
            </p>
        @endif
        <p class="cp-price"><b>{{ $short($comboPrice) }}</b>
            @if ($regular > $comboPrice)
                <s>{{ $short($regular) }}</s>
                <em class="cp-tag">AHORRAS {{ $short($regular - $comboPrice) }}</em>
            @endif
            <button type="button" class="cp-guide os-focus" data-cp-guide-open>Guía de tallas</button>
        </p>
        <p class="cp-each">{{ count($slotUnits) }} prendas · sale a S/ {{ number_format($comboPrice / max(1, count($slotUnits)), 2) }} c/u</p>
        @if ($campaignLink?->intro)
            <p class="cp-intro">{{ $campaignLink->intro }}</p>
        @endif
        @if ($errors->any())
            <p class="cp-alert" role="alert">{{ $errors->first('selections') ?: $errors->first() }}</p>
        @endif
        <div class="cp-gift-banner" data-cp-banner @unless ($giftActive) hidden @endunless>
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4"/><path d="M12 8v13M19 12v9H5v-9M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>
            Regalo activado: 1 prenda extra, gratis
        </div>

        <div class="cp-head"><h2 class="cp-t2">ELIGE TUS {{ count($slotUnits) }} PRENDAS</h2><span data-cp-ready>Llevas 0 de {{ count($slotUnits) }}</span></div>
        <div class="cp-slots" role="tablist" aria-label="Tus prendas">
            @foreach ($slotUnits as $i => $variants)
                <button type="button" class="cp-slot os-focus" data-cp-slot="{{ $i }}" role="tab" aria-label="Prenda {{ $i + 1 }}">
                    <i class="cp-dot" data-cp-slot-dot></i>
                    <span data-cp-slot-label>{{ $i + 1 }}</span>
                </button>
            @endforeach
        </div>

        <section class="cp-card" aria-label="Color y talla">
            <div class="cp-pk"><span class="cp-bt">PRENDA <span data-cp-active-n>1</span></span><span class="cp-pkc">COLOR: <b data-cp-color-name>elige uno</b></span><span class="cp-pkh" data-cp-hint>Por elegir</span></div>
            <div class="cp-fabric" style="background-color: {{ $first['hex'] ?? '#ddd' }}">
                <img src="{{ $first['image'] ?? '' }}" alt="" data-cp-hero width="400" height="150">
                <span class="cp-chip" data-cp-chip>{{ $first ? mb_strtoupper($first['color']) : '' }}</span>
            </div>
            <div class="cp-dots" data-cp-colors role="radiogroup" aria-label="Color"></div>
            <p class="cp-lab">TALLA</p>
            <div class="cp-pills" data-cp-sizes role="radiogroup" aria-label="Talla"></div>
        </section>

        @if ($giftData)
            <section class="cp-card cp-gift" data-cp-gift @unless ($giftActive) hidden @endunless aria-label="Prenda de regalo">
                <div class="cp-gift-row">
                    <span class="cp-gift-pattern" aria-hidden="true"></span>
                    <div><p class="cp-bt">PRENDA {{ count($slotUnits) + 1 }} · REGALO</p><p class="cp-gift-copy">Elige la talla de tu regalo. El color es sorpresa.</p></div>
                </div>
                <div class="cp-pills" data-cp-gift-sizes role="radiogroup" aria-label="Talla del regalo"></div>
            </section>
        @endif

        <ul class="cp-trust">
            <li>CAMBIO<br>EN 7 DÍAS</li>
            <li>ENVÍO<br>{{ $shipFrom > 0 ? 'DESDE '.$short($shipFrom) : 'A TODO EL PERÚ' }}</li>
            <li>PAGO<br>SEGURO</li>
        </ul>
    </div>

    {{-- La guía sale siempre. Medidas del enlace (Admin → Enlaces de campaña); si no hay, la imagen de guía del producto;
         si tampoco hay, el dibujo con ayuda por WhatsApp. --}}
        @php
            $cm = fn (float $value) => rtrim(rtrim(number_format($value, 1), '0'), '.');
            $badge = fn (int $x, int $y, string $t) => '<circle cx="'.$x.'" cy="'.$y.'" r="9" fill="#C8141B"/><text x="'.$x.'" y="'.($y + 4).'" font-size="11" font-weight="800" text-anchor="middle" fill="#fff">'.$t.'</text>';
            $letters = ['largo' => 'A', 'ancho' => 'B', 'manga' => 'C', 'hombros' => 'D'];
        @endphp
        <div class="cp-ov" data-cp-guide hidden>
            <div class="cp-sheet" role="dialog" aria-modal="true" aria-labelledby="cp-guide-title">
                <div class="cp-sheet-top">
                    <h2 class="cp-t1 cp-sheet-t" id="cp-guide-title">GUÍA DE TALLAS</h2>
                    <button type="button" class="cp-x os-focus" data-cp-guide-close aria-label="Cerrar guía de tallas">
                        <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>
                @if ($sizeChart)
                    <svg role="img" aria-label="Polo con las cuatro medidas marcadas" viewBox="0 0 320 214" class="cp-guide-svg"><path d="M135 30 L95 40 L50 80 L72 104 L100 86 L100 202 L220 202 L220 86 L248 104 L270 80 L225 40 L185 30 Q160 50 135 30 Z" fill="#E6E1D8" stroke="#141414" stroke-width="2" stroke-linejoin="round"/><path d="M160 42 L160 78" stroke="#141414" stroke-width="2" fill="none"/><path d="M128 48 L128 198 M122 48 L134 48 M122 198 L134 198 M104 120 L216 120 M104 114 L104 126 M216 114 L216 126 M231 46 L263 85 M95 20 L225 20 M95 14 L95 26 M225 14 L225 26" stroke="#C8141B" stroke-width="2" fill="none" stroke-linecap="round"/>{!! $badge(128, 165, 'A').$badge(182, 120, 'B').$badge(258, 60, 'C').$badge(160, 20, 'D') !!}</svg>
                    <div class="cp-legend">
                        @foreach (\App\Models\CampaignLink::MEASURES as $key => $measureLabel)
                            <div><i>{{ $letters[$key] }}</i><span>{{ $measureLabel }}</span><b><span data-cp-guide-value="{{ $key }}"></span> cm</b></div>
                        @endforeach
                    </div>
                    <div class="cp-gt" role="radiogroup" aria-label="Talla">
                        <div class="cp-gt-row cp-gt-head" aria-hidden="true"><span>TALLA</span>@foreach (\App\Models\CampaignLink::MEASURES as $measureLabel)<span>{{ mb_strtoupper($measureLabel) }}</span>@endforeach</div>
                        @foreach ($sizeChart as $size => $values)
                            <button type="button" class="cp-gt-row os-focus" role="radio" aria-checked="false" data-cp-guide-size="{{ $size }}" data-values='@json(array_map($cm, $values))'>
                                <b>{{ $size }}</b>@foreach ($values as $value)<span>{{ $cm($value) }}</span>@endforeach
                            </button>
                        @endforeach
                    </div>
                    <button type="button" class="cp-big os-focus" data-cp-guide-use></button>
                    <p class="cp-guide-note">Medidas de la prenda en cm. Pueden variar ±1 cm.</p>
                @elseif ($sizeGuide)
                    <img src="{{ $sizeGuide }}" alt="Guía de tallas" class="cp-guide-img">
                @else
                    @php
                        $helpUrl = \App\Models\BrandSetting::current()->whatsappUrl();
                    @endphp
                    <svg role="img" aria-label="Polo con las cuatro medidas marcadas" viewBox="0 0 320 214" class="cp-guide-svg"><path d="M135 30 L95 40 L50 80 L72 104 L100 86 L100 202 L220 202 L220 86 L248 104 L270 80 L225 40 L185 30 Q160 50 135 30 Z" fill="#E6E1D8" stroke="#141414" stroke-width="2" stroke-linejoin="round"/><path d="M160 42 L160 78" stroke="#141414" stroke-width="2" fill="none"/><path d="M128 48 L128 198 M122 48 L134 48 M122 198 L134 198 M104 120 L216 120 M104 114 L104 126 M216 114 L216 126 M231 46 L263 85 M95 20 L225 20 M95 14 L95 26 M225 14 L225 26" stroke="#C8141B" stroke-width="2" fill="none" stroke-linecap="round"/>{!! $badge(128, 165, 'A').$badge(182, 120, 'B').$badge(258, 60, 'C').$badge(160, 20, 'D') !!}</svg>
                    <p class="cp-guide-help">Mide un polo que te quede bien: <b>A</b> largo, <b>B</b> ancho de pecho, <b>C</b> manga y <b>D</b> hombros. Envíanos tus medidas y te decimos tu talla.</p>
                    @if ($helpUrl)
                        <a href="{{ $helpUrl }}" target="_blank" rel="noopener" class="cp-big cp-big-link os-focus">CONSULTAR MI TALLA POR WHATSAPP</a>
                    @endif
                    <p class="cp-guide-note">Si tu talla no te queda, la cambias en 7 días.</p>
                @endif
            </div>
        </div>

    <form id="cp-form" action="{{ route('web.combos.cart.store', $combo) }}" method="POST" data-cp-form novalidate>
        @csrf
        <div data-cp-inputs></div>
        <input type="hidden" name="gift_size" value="" data-cp-gift-input>
    </form>
    <script type="application/json" data-cp-units>@json($slotUnits)</script>

    <div class="cp-bar">
        <div><small data-cp-count>Llevas 0 de {{ count($slotUnits) }}</small><strong>{{ $money($comboPrice) }}</strong></div>
        <button type="submit" form="cp-form" class="cp-buy os-focus" data-cp-submit>ELIGE {{ count($slotUnits) }} MÁS</button>
    </div>
</div>
