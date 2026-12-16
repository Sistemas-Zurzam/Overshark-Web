{{-- Landing de campaña (diseño «Combo a la vista»): portada con precio, 5 prendas, tela + modelo de frente y espalda,
     color y talla, regalo, resumen «Tu combo» y barra de compra.
     Datos de combo-show.blade.php ($combo, $comboSlots, $units, $photo, $campaignLink). Lógica: resources/js/campaign.js. --}}
@php
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $short = fn (float $amount) => 'S/ '.number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
    $shipFrom = \App\Support\Shipping::cheapest();
    $sizeChart = $campaignLink?->sizeChart() ?? [];
    $sizeGuide = $comboSlots->flatMap(fn (array $slot) => $slot['variants'])->map(fn ($variant) => $variant->sizeGuideImageUrl())->filter()->first();
    $femalePhoto = function (?string $color, string $side): ?string {
        $words = preg_split('/\s+/', \Illuminate\Support\Str::slug((string) $color, ' ')) ?: [];
        foreach (array_reverse($words) as $word) {
            $path = "images/campana/waffle/mujer/{$side}/{$word}.jpg";
            if ($word !== '' && is_file(public_path($path))) {
                return asset($path);
            }
        }
        return null;
    };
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
            'front' => \App\Support\CampaignRemate::colorFront($variant->color) ?? $photo($variant),
            'back' => \App\Support\CampaignRemate::colorBackStyle($variant->color),
            'femaleFront' => $femalePhoto($variant->color, 'frente'),
            'femaleBack' => ($back = $femalePhoto($variant->color, 'espalda')) ? "background-image:url('{$back}');background-size:cover;background-position:50% 30%" : null,
        ])->values()->all();
        for ($u = 0; $u < max(1, (int) ($slot['quantity'] ?? 1)); $u++) {
            $slotUnits[] = $variantData;
        }
    }
    $first = $slotUnits[0][0] ?? null;
    $hasFemaleViews = collect($slotUnits)->flatMap(fn (array $variants) => $variants)->contains(fn (array $variant) => ! empty($variant['femaleFront']));
    $gift = \App\Support\PilotOffers::offer('salida', false);
    // El regalo aceptado no vence (el reloj es solo presión).
    $giftActive = \App\Support\CampaignRemate::giftActive();
    // El color del regalo es sorpresa: a la página solo llegan las tallas.
    $giftData = $gift ? [
        'sizes' => $gift['sizes'],
        'size' => \App\Support\CampaignRemate::giftSize() ?: $gift['size'],
    ] : null;
@endphp
<div class="cp" data-campaign-landing data-total="{{ count($slotUnits) }}" data-gift='@json($giftData)' data-gift-active="{{ $giftActive ? 1 : 0 }}">
    <div class="cp-pad">
        {{-- Portada oscura con la tela de fondo: nombre, calificación, precio y ahorro (diseño «Combo a la vista»). --}}
        <header class="cp-hero">
            <img class="cp-hero-bg" src="{{ asset('images/campana/waffle/portada.jpg') }}" alt="" width="960" height="768">
            <h1 class="cp-t1">{{ $campaignLink?->headline ?: $combo->name }}</h1>
            @if ($campaignLink?->rating)
                <p class="cp-rating">
                    <span class="cp-stars" style="--fill: {{ round(100 - $campaignLink->rating / 5 * 100, 1) }}%" role="img" aria-label="Calificación de clientes: {{ number_format($campaignLink->rating, 1) }} de 5">★★★★★</span>
                    <span><b>{{ number_format($campaignLink->rating, 1) }} de 5 estrellas</b>@if ($campaignLink->sold) · {{ number_format($campaignLink->sold) }} combos vendidos @endif</span>
                </p>
            @endif
            <p class="cp-price"><b>{{ $money($comboPrice) }}</b>
                @if ($regular > $comboPrice)
                    <s><span class="sr-only">Precio regular </span>{{ $money($regular) }}</s>
                    <em class="cp-tag">Ahorras {{ $money($regular - $comboPrice) }}</em>
                @endif
            </p>
            <p class="cp-each">{{ count($slotUnits) }} prendas · S/ {{ number_format($comboPrice / max(1, count($slotUnits)), 2) }} c/u</p>
        </header>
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

        <div class="cp-head">
            <h2 class="cp-t2">Arma tu combo</h2>
            <p class="cp-ready" aria-live="polite" data-cp-ready>0 de {{ count($slotUnits) }} listas</p>
            <button type="button" class="cp-guide os-focus" data-cp-guide-open aria-haspopup="dialog">Tabla de medidas</button>
        </div>
        @if ($hasFemaleViews)
            <div class="cp-genders" role="group" aria-label="Ver el polo en modelo hombre o mujer">
                <span>VER EN</span>
                <button type="button" class="cp-gender os-focus" data-cp-gender="h" aria-pressed="true">HOMBRE</button>
                <button type="button" class="cp-gender os-focus" data-cp-gender="m" aria-pressed="false">MUJER</button>
            </div>
        @endif
        <div class="cp-slots" role="tablist" aria-label="Tus prendas">
            @foreach ($slotUnits as $i => $variants)
                <button type="button" class="cp-slot os-focus" data-cp-slot="{{ $i }}" role="tab" aria-label="Prenda {{ $i + 1 }}">
                    <i class="cp-dot" data-cp-slot-dot></i>
                    <span data-cp-slot-label>{{ $i + 1 }}</span>
                </button>
            @endforeach
        </div>

        <section class="cp-card" aria-label="Color y talla">
            {{-- Tres vistas del color elegido: tela, modelo de frente y espalda (referencial). Tocar el modelo lo amplía. --}}
            <div class="cp-media">
                <div class="cp-fabric" style="background-color: {{ $first['hex'] ?? '#ddd' }}">
                    <img src="{{ $first['image'] ?? '' }}" alt="" data-cp-hero width="400" height="400">
                    <span class="cp-cap" aria-hidden="true">Textura</span>
                </div>
                <button type="button" class="cp-view os-focus" data-cp-zoom aria-haspopup="dialog" aria-label="Ampliar foto del modelo de frente">
                    <img src="{{ $first['front'] ?? '' }}" alt="" data-cp-front width="300" height="400">
                    <span class="cp-cap" aria-hidden="true">Frente</span>
                </button>
                <button type="button" class="cp-view os-focus" data-cp-zoom aria-haspopup="dialog" aria-label="Ampliar espalda referencial">
                    <i class="cp-back" data-cp-back style="{{ $first['back'] ?? '' }}"></i>
                    <span class="cp-cap" aria-hidden="true">Espalda <small>Referencial</small></span>
                </button>
            </div>
            <div class="cp-card-in">
                <div class="cp-pk"><span class="cp-bt">Prenda <span data-cp-active-n>1</span></span><span class="cp-pkh" data-cp-hint>Por elegir</span></div>
                <div class="cp-dots" data-cp-colors role="radiogroup" aria-label="Color"></div>
                <p class="cp-lab">TALLA</p>
                <div class="cp-pills" data-cp-sizes role="radiogroup" aria-label="Talla"></div>
            </div>
        </section>

        @if ($giftData)
            <section class="cp-card cp-gift" data-cp-gift @unless ($giftActive) hidden @endunless aria-label="Prenda de regalo">
                <div class="cp-gift-row">
                    <span class="cp-gift-pattern" aria-hidden="true"></span>
                    <div><p class="cp-bt">Prenda {{ count($slotUnits) + 1 }} · Regalo</p><p class="cp-gift-copy">Elige la talla de tu regalo. El color es sorpresa.</p></div>
                </div>
                <div class="cp-pills" data-cp-gift-sizes role="radiogroup" aria-label="Talla del regalo"></div>
            </section>
        @endif

        <section class="cp-sum" aria-label="Tu combo">
            <h2>Tu combo</h2>
            <ol data-cp-summary>
                @foreach ($slotUnits as $i => $variants)
                    <li><i></i><span>Prenda {{ $i + 1 }}</span><span>Por elegir</span></li>
                @endforeach
            </ol>
        </section>
    </div>

    {{-- Fotos ampliadas del modelo: frente y espalda del color de la prenda activa. --}}
    <div class="cp-ov" data-cp-model hidden>
        <div class="cp-sheet cp-model" role="dialog" aria-modal="true" aria-labelledby="cp-model-title">
            <div class="cp-sheet-top">
                <h2 class="cp-model-t" id="cp-model-title" data-cp-model-title>Modelo</h2>
                <button type="button" class="cp-x os-focus" data-cp-model-close aria-label="Cerrar fotos del modelo">
                    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="cp-model-grid">
                <figure><div class="cp-model-art"><img alt="Vista frontal del modelo" data-cp-model-front></div><figcaption>Frente</figcaption></figure>
                <figure><div class="cp-model-art"><i class="cp-back" role="img" aria-label="Vista de espalda referencial" data-cp-model-back></i></div><figcaption>Espalda <small>Imagen referencial</small></figcaption></figure>
            </div>
        </div>
    </div>

    {{-- La guía sale siempre. Medidas del enlace (Admin → Enlaces de campaña); si no hay, la imagen de guía del producto;
         si tampoco hay, el dibujo con ayuda por WhatsApp. --}}
        @php
            $cm = fn (float $value) => rtrim(rtrim(number_format($value, 1), '0'), '.');
            $badge = fn (int $x, int $y, string $t) => '<circle cx="'.$x.'" cy="'.$y.'" r="9" fill="#C8141B"/><text x="'.$x.'" y="'.($y + 4).'" font-size="11" font-weight="800" text-anchor="middle" fill="#fff">'.$t.'</text>';
            $letters = ['largo' => 'A', 'ancho' => 'B', 'manga' => 'C', 'cuello' => 'D', 'abertura' => 'E'];
            // Polo con las cinco medidas de la tabla: A largo, B ancho, C largo de manga, D cuello y E abertura de manga.
            $shirt = '<svg role="img" aria-label="Polo con las medidas marcadas: largo, ancho, manga, cuello y abertura" viewBox="0 0 320 214" class="cp-guide-svg">'
                .'<path d="M135 30 L95 40 L50 80 L72 104 L100 86 L100 202 L220 202 L220 86 L248 104 L270 80 L225 40 L185 30 Q160 50 135 30 Z" fill="#E6E1D8" stroke="#141414" stroke-width="2" stroke-linejoin="round"/>'
                .'<path d="M160 42 L160 78" stroke="#141414" stroke-width="2" fill="none"/>'
                .'<path d="M128 48 L128 198 M122 48 L134 48 M122 198 L134 198 M104 120 L216 120 M104 114 L104 126 M216 114 L216 126'
                .' M231 46 L263 85 M135 20 L185 20 M135 14 L135 26 M185 14 L185 26 M42 86 L64 110" stroke="#C8141B" stroke-width="2" fill="none" stroke-linecap="round"/>'
                .$badge(128, 165, 'A').$badge(182, 120, 'B').$badge(258, 60, 'C').$badge(160, 20, 'D').$badge(40, 106, 'E')
                .'</svg>';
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
                    {!! $shirt !!}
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
                    <p class="cp-guide-note">Medidas de la prenda en cm. Pueden variar 1 cm de diferencia.</p>
                @elseif ($sizeGuide)
                    <img src="{{ $sizeGuide }}" alt="Guía de tallas" class="cp-guide-img">
                @else
                    @php
                        $helpUrl = \App\Models\BrandSetting::current()->whatsappUrl();
                    @endphp
                    {!! $shirt !!}
                    <p class="cp-guide-help">Mide un polo que te quede bien: <b>A</b> largo, <b>B</b> ancho, <b>C</b> largo de manga, <b>D</b> cuello y <b>E</b> abertura de manga. Envíanos tus medidas y te decimos tu talla.</p>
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
        <div><small data-cp-count>0 de {{ count($slotUnits) }} prendas listas</small><strong>{{ $money($comboPrice) }}</strong></div>
        <button type="submit" form="cp-form" class="cp-buy os-focus" data-cp-submit>COMPLETAR PRENDA</button>
    </div>
</div>
