@extends('web.checkout.layout')

{{--
    «Finaliza tu pedido» de la campaña (/c/{slug}), diseño DEMO4.0: tu pedido, súmale a tu pedido (remate), tus datos,
    entrega y pago en una sola pantalla. Solo se muestra con un enlace de campaña (ruta web.checkout.personal); la tienda
    sigue con web.checkout.details. Al enviar, web.checkout.personal.store guarda los datos y crea el pedido en la misma
    petición; después solo queda la pantalla del QR o de la tarjeta. Los ganchos data-* son los de resources/js/checkout.js.
    Estilos: resources/css/campaign.css (.ckf).
--}}

@section('title', 'Finaliza tu pedido | Overshark')

@push('head')
    @vite('resources/js/checkout.js')
    {{-- La barra fija de abajo deja libre el botón de WhatsApp. --}}
    <style>.os-wa { bottom: 96px !important; }</style>
@endpush

@php
    $money = fn ($amount) => 'S/ '.number_format((float) $amount, 2);
    $title = fn ($text) => \App\Support\ProductName::title((string) $text);
    $value = fn (string $field, $default = '') => old($field, $customer[$field] ?? $default);
    $fullName = old('nombre_completo', trim(($customer['nombres'] ?? '').' '.($customer['apellidos'] ?? '')));
    $distritoId = (int) $value('distrito_id', 0);
    $delivery = $value('delivery', 'domicilio');
    $invoice = $value('invoice', 'boleta');
    $shippingCosts = \App\Support\Shipping::costsFor($net);
    $costLabel = fn (string $option) => $shippingCosts[$option] > 0 ? $money($shippingCosts[$option]) : 'Gratis';
    $pickupAddress = \App\Support\Shipping::pickupAddress();
    $hasError = fn (string $field) => $errors->has($field);
    $deliveries = [
        'domicilio' => ['Lima · Delivery', 'Entrega a domicilio'],
        'agencia' => ['Provincia · Shalom', 'Agencia de destino'],
        'almacen' => ['Recojo en almacén', 'Con tu documento'],
    ];
    $shippingLabels = ['domicilio' => 'Envío · Lima · Delivery', 'agencia' => 'Envío · Agencia Shalom', 'almacen' => 'Recojo en almacén'];
    $lineTotals = $pricing['line_totals'] ?? [];
    // «Perla M · Vino L · …»: las prendas de los combos.
    $picks = $items->filter(fn ($item) => ($item['kind'] ?? null) === 'combo')
        ->flatMap(fn ($item) => collect($item['selections'] ?? [])->map(fn ($pick) => trim($title($pick['color'] ?? '').' '.($pick['talla'] ?? ''))))
        ->filter()->implode(' · ');
    $totals = collect($payByDelivery)->map(fn ($pay) => $pay['total'])->all();
    $activePay = $payByDelivery[$delivery] ?? reset($payByDelivery);
    $selectedPayNow = old('pay_now', array_key_first($activePay['options']));
    if (! isset($activePay['options'][$selectedPayNow])) {
        $selectedPayNow = array_key_first($activePay['options']);
    }
    $selectedMethod = old('method', $onlineMethods->firstWhere('available', true)['id'] ?? null);
    $methodLabel = fn (array $method) => match ($method['kind']) {
        'card' => 'Tarjeta',
        'culqi' => 'Tarjeta o Yape',
        default => $method['name'],
    };
    $campaign = \App\Support\CampaignRemate::active();
    $remate = \App\Support\CampaignRemate::offer();
    // Remate de pack (Admin → Ventas → Ofertas del checkout): sale como hoja al tocar «Pagar», una vez por visita.
    $packOffer = \App\Support\PackOffers::offer();
@endphp

@section('checkout')
    <div class="ckf">
        <h1 class="ckf-anton ckf-h1">Finaliza tu pedido</h1>

        {{-- Tu pedido: el envío y el total cambian con la entrega (resources/js/checkout.js, data-ck-summary). --}}
        <section class="ckf-card" aria-label="Tu pedido" data-ck-summary data-subtotal="{{ number_format($net, 2, '.', '') }}" data-shipping-costs='@json($shippingCosts)'>
            <p class="ckf-bt">Tu pedido</p>
            @if ($picks !== '')
                <p class="ckf-muted" style="font-size:12px;line-height:1.4">{{ $picks }}</p>
            @endif
            @if (session('gift_notice'))
                <p class="ckf-alert" role="status">{{ session('gift_notice') }}</p>
            @endif
            @foreach ($priceChanges as $change)
                <p class="ckf-alert" role="status">{{ $change }}</p>
            @endforeach
            @foreach ($items as $key => $item)
                @php
                    $isCombo = ($item['kind'] ?? null) === 'combo';
                    $qty = (int) ($item['qty'] ?? 1);
                    $lineNet = (float) ($lineTotals[(string) $key] ?? ((float) ($item['price'] ?? 0) * $qty));
                    $lineName = match (true) {
                        // Remate de pack («3 por S/ 20»): «3 Polo Clásico Jersey · talla M».
                        $isCombo && str_starts_with((string) $key, 'pack-') => count($item['selections'] ?? []).' '.$title($item['selections'][0]['producto'] ?? 'Prenda').' · talla '.($item['selections'][0]['talla'] ?? ''),
                        $isCombo && ($item['pack'] ?? false) => $title($item['producto'] ?? 'Prenda'),
                        $isCombo => ($qty > 1 ? $qty.' × ' : '').($item['producto'] ?? 'Combo').' · combo',
                        \App\Support\CampaignRemate::isSurpriseGift($item) => \App\Support\CampaignRemate::surpriseGiftLabel($item),
                        default => ($qty > 1 ? $qty.' × ' : '').$title($item['producto'] ?? 'Prenda').' · '.$title($item['color'] ?? '').' '.($item['talla'] ?? ''),
                    };
                @endphp
                <div class="ckf-line">
                    <span>{{ $lineName }}</span>
                    <b>{{ $lineNet > 0 ? $money($lineNet) : 'GRATIS' }}</b>
                </div>
            @endforeach
            <div class="ckf-line">
                <span data-ck-shipping-label>{{ $shippingLabels[$delivery] ?? 'Envío' }}</span>
                <b data-ck-shipping>{{ $costLabel($delivery) }}</b>
            </div>
            <div class="ckf-line ckf-line--total">
                <span>Total</span>
                <b data-ck-total>{{ $money($totals[$delivery] ?? $total) }}</b>
            </div>
            @foreach ($items as $key => $item)
                @if (($item['kind'] ?? null) === 'combo')
                    <form method="POST" action="{{ route('web.cart.combo.destroy', $key) }}" class="self-start">
                        @csrf @method('DELETE')
                        <input type="hidden" name="stay" value="1">
                        <button type="submit" class="ckf-link">Quitar {{ str_starts_with((string) $key, 'pack-')
                            ? count($item['selections'] ?? []).' '.$title($item['selections'][0]['producto'] ?? 'prendas')
                            : ($item['producto'] ?? 'combo') }}</button>
                    </form>
                @endif
            @endforeach
        </section>

        {{-- Súmale a tu pedido: el remate de esta campaña (Admin → Enlaces de campaña). Formulario aparte: al cambiar se guarda solo. --}}
        @if ($remate)
            <section class="ckf-sec" data-ckf-remate>
                <h2 class="ckf-anton ckf-h2">Súmale a tu pedido</h2>
                <span class="ckf-tag ckf-tag--red">Oferta exclusiva para ti</span>
                @error('remate')<p class="ckf-alert" role="alert">{{ $message }}</p>@enderror
                <form method="POST" action="{{ route('web.campaign.remate') }}" class="ckf-sec" data-ckf-remate-form>
                    @csrf
                    @foreach ($remate as $extra)
                        @php
                            $max = (int) collect($extra['variants'])->sum('free');
                        @endphp
                        {{-- Cada unidad sumada elige su color y su talla (diseño DEMO4.0). La lógica está en el script de abajo:
                             las unidades completas se guardan solas; las pendientes se recuerdan en el navegador. --}}
                        <div class="ckf-extra-wrap" data-remate-item data-index="{{ $extra['index'] }}" data-name="{{ $title($extra['product']) }}"
                            data-variants='@json($extra['variants'])' data-units='@json($extra['units'])'>
                        <div class="ckf-extra">
                            <img src="{{ $extra['image'] ?: asset('images/default-hero-banner.png') }}" alt="" loading="lazy" class="ckf-foto">
                            <div style="flex:1;min-width:0">
                                <p style="font-size:13px;font-weight:700">{{ $title($extra['product']) }}</p>
                                @php
                                    $short = fn (float $amount) => 'S/ '.number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
                                    $saves = ($extra['regular'] ?? 0) > $extra['price'];
                                @endphp
                                <p class="ckf-remate-price">
                                    @if ($saves)<s>{{ $short($extra['regular']) }}</s>@endif
                                    <span class="ckf-price">{{ $short($extra['price']) }}</span>
                                </p>
                                @if ($saves)
                                    <span class="ckf-tag ckf-tag--red ckf-save">Ahorras {{ $short($extra['regular'] - $extra['price']) }}</span>
                                @endif
                            </div>
                            <div class="ckf-step">
                                <button type="button" data-remate-step="-1" aria-label="Quitar una">−</button>
                                <output data-remate-count aria-label="Cantidad de {{ $title($extra['product']) }}">{{ count($extra['units']) }}</output>
                                <button type="button" class="is-plus" data-remate-step="1" data-max="{{ $max }}" aria-label="Agregar una">+</button>
                            </div>
                        </div>
                        <div class="ckf-units" data-remate-units hidden></div>
                        <div data-remate-inputs></div>
                        </div>
                    @endforeach
                </form>
            </section>
        @endif

        <form id="ck-details" method="POST" action="{{ route('web.checkout.personal.store') }}" class="ckf" novalidate
            data-checkout-details data-checkout-payment data-remember-checkout data-total="{{ number_format($activePay['total'], 2, '.', '') }}"
            data-totals='@json($totals)' data-ubigeo='@json($ubigeo)' data-distrito="{{ $distritoId }}"
            data-agencies-url="{{ route('web.checkout.courier-agencies') }}" data-google-maps-key="{{ config('services.google_maps.key') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="expected_total" value="{{ number_format($activePay['total'], 2, '.', '') }}" data-ck-expected>

            @if ($errors->any())
                <p class="ckf-alert" role="alert">{{ $errors->has('method') || $errors->has('terms') || $errors->has('expected_total') ? $errors->first() : 'Revisa los datos marcados en rojo.' }}</p>
            @endif

            {{-- Tus datos --}}
            <section class="ckf-sec ckf-sec--form">
                <h2 class="ckf-anton ckf-h2">Tus datos</h2>
                <p class="ckf-note">Necesarios para enviarte tu boleta y el resumen de tu compra.</p>

                <div class="ckf-field">
                    <label for="ckf-name">Nombre completo</label>
                    <input id="ckf-name" type="text" name="nombre_completo" value="{{ $fullName }}" required autocomplete="name" placeholder="Nombre y apellido" @class(['ckf-fld', 'is-invalid' => $hasError('nombres') || $hasError('apellidos')]) data-remember>
                    @if ($hasError('nombres') || $hasError('apellidos'))<span class="ckf-err">{{ $errors->first('nombres') ?: $errors->first('apellidos') }}</span>@endif
                </div>
                <div class="ckf-field">
                    <label for="ckf-phone">Celular (WhatsApp)</label>
                    <input id="ckf-phone" type="tel" name="phone" value="{{ $value('phone') }}" required autocomplete="tel-national" inputmode="numeric" minlength="9" maxlength="9" pattern="9\d{8}" placeholder="9XX XXX XXX" @class(['ckf-fld', 'is-invalid' => $hasError('phone')]) data-digits-only data-remember>
                    @error('phone')<span class="ckf-err">{{ $message }}</span>@enderror
                </div>
                <div class="ckf-field">
                    <label for="ckf-doc">Documento</label>
                    <div class="ckf-doc">
                        <select name="doc_type" class="ckf-fld ckf-fld--sm" aria-label="Tipo de documento" data-remember>
                            @foreach (['DNI', 'CE'] as $docType)
                                <option value="{{ $docType }}" @selected($value('doc_type', 'DNI') === $docType)>{{ $docType }}</option>
                            @endforeach
                        </select>
                        <input id="ckf-doc" type="text" name="doc_number" value="{{ $value('doc_number') }}" required inputmode="numeric" maxlength="8" placeholder="8 dígitos" @class(['ckf-fld', 'is-invalid' => $hasError('doc_number')]) data-doc-number="doc_type" data-remember>
                    </div>
                    @error('doc_number')<span class="ckf-err">{{ $message }}</span>@enderror
                </div>
                <div class="ckf-field">
                    <label for="ckf-email">Correo <span class="ckf-muted" style="font-weight:400">(opcional)</span></label>
                    <input id="ckf-email" type="email" name="email" value="{{ $value('email') }}" autocomplete="email" placeholder="Para enviarte el resumen de tu compra" @class(['ckf-fld', 'is-invalid' => $hasError('email')]) data-remember>
                    @error('email')<span class="ckf-err">{{ $message }}</span>@enderror
                </div>
            </section>

            {{-- Entrega --}}
            <section class="ckf-sec">
                <h2 class="ckf-anton ckf-h2">Entrega</h2>
                @foreach ($deliveries as $option => [$optionTitle, $optionDetail])
                    <label class="ckf-opt" @if ($option === 'domicilio') data-ck-home @endif>
                        <input type="radio" name="delivery" value="{{ $option }}" @checked($delivery === $option) class="ckf-radio">
                        <span style="flex:1;min-width:0">
                            <span class="ckf-opt-title">{{ $optionTitle }}</span>
                            <span class="ckf-opt-desc" @if ($option === 'domicilio') data-ck-home-note @endif>{{ $optionDetail }}</span>
                        </span>
                        <span class="ckf-opt-right">{{ $costLabel($option) }}</span>
                    </label>
                @endforeach
                @error('delivery')<span class="ckf-err">{{ $message }}</span>@enderror

                <div @class(['ckf-box', 'hidden' => $delivery === 'almacen']) aria-label="Dirección de entrega" data-ck-address>
                    <p class="ckf-bt" data-ckf-address-title>{{ $delivery === 'agencia' ? '¿De dónde eres?' : 'Dirección de entrega en Lima' }}</p>
                    @if (($savedAddresses ?? collect())->isNotEmpty())
                        <div class="ckf-sec" aria-label="Tus direcciones guardadas">
                            @foreach ($savedAddresses as $saved)
                                <a href="{{ route('web.checkout.personal', ['direccion' => $saved->id]) }}" class="ckf-opt" @if ($selectedAddressId === $saved->id) aria-current="true" style="border:2px solid #141414" @endif>
                                    <span style="flex:1;min-width:0">
                                        <span class="ckf-opt-title">{{ $saved->alias }}@if ($saved->is_default) · Principal @endif</span>
                                        <span class="ckf-opt-desc">{{ $saved->address }} · {{ $saved->placeLabel() }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                    <div class="ckf-three">
                        <div class="ckf-field"><label>Departamento</label>
                            <select class="ckf-fld ckf-fld--sm" data-ck-departamento required aria-label="Departamento"><option value="">Elige</option></select>
                        </div>
                        <div class="ckf-field"><label>Provincia</label>
                            <select class="ckf-fld ckf-fld--sm" data-ck-provincia required disabled aria-label="Provincia"><option value="">Elige</option></select>
                        </div>
                        <div class="ckf-field"><label>Distrito</label>
                            <select name="distrito_id" @class(['ckf-fld ckf-fld--sm', 'is-invalid' => $hasError('distrito_id')]) data-ck-distrito required disabled aria-label="Distrito"><option value="">Elige</option></select>
                        </div>
                    </div>
                    @error('distrito_id')<span class="ckf-err">{{ $message }}</span>@enderror

                    <div @class(['ckf-sec ckf-sec--form', 'hidden' => $delivery === 'agencia']) data-ck-address-fields>
                        <div class="ckf-field">
                            <label for="ckf-address">Dirección</label>
                            <input id="ckf-address" type="text" name="address" value="{{ $value('address') }}" autocomplete="street-address" placeholder="Calle, número, dpto. o interior" @class(['ckf-fld', 'is-invalid' => $hasError('address')])>
                            @error('address')<span class="ckf-err">{{ $message }}</span>@enderror
                        </div>
                        <div class="ckf-field">
                            <label for="ckf-reference">Referencia <span class="ckf-muted" style="font-weight:400">(opcional)</span></label>
                            <input id="ckf-reference" type="text" name="reference" value="{{ $value('reference') }}" placeholder="Ej.: frente al parque" class="ckf-fld">
                        </div>
                        <button type="button" @class(['ckf-link self-start', 'hidden' => $delivery !== 'domicilio']) data-delivery-address-search>Buscar mi dirección en el mapa</button>
                        <p class="hidden ckf-err" data-delivery-switch-hint>Tu dirección está fuera de la cobertura de delivery. Te lo enviamos por courier: elige una agencia Shalom cerca de ti.</p>
                    </div>

                    {{-- El delivery solo llega dentro del área de cobertura: el punto del mapa se comprueba también en el servidor. --}}
                    <div @class(['ckf-sec', 'hidden' => $delivery !== 'domicilio']) data-delivery-coverage>
                        <button type="button" class="ckf-blk" data-delivery-locate>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12Z"/><circle cx="12" cy="9" r="2.5"/></svg>
                            Usar mi ubicación
                        </button>
                        <p class="ckf-note" data-delivery-coverage-status aria-live="polite">Con un toque llenamos tu ubicación. ¿Lo recibes en otro lugar? Escribe la dirección arriba y búscala en el mapa. Solo llegamos dentro del área verde.</p>
                        <div class="ckf-map" data-delivery-map aria-label="Mapa: mueve el pin a tu dirección exacta"></div>
                        <button type="button" class="ckf-blk" data-delivery-switch-agency hidden>Enviar por courier (agencia Shalom)</button>
                        <input type="hidden" name="delivery_lat" value="{{ $value('delivery_lat') }}" data-delivery-lat>
                        <input type="hidden" name="delivery_lng" value="{{ $value('delivery_lng') }}" data-delivery-lng>
                        @if (auth('customer')->check())
                            <label class="ckf-check"><input type="checkbox" name="save_address" value="1" @checked(old('save_address'))> Guardar esta dirección en mi cuenta</label>
                            <input type="hidden" name="address_alias" value="Casa">
                        @endif
                    </div>

                    <div class="ckf-field hidden" data-ck-agency-field>
                        <p class="ckf-bt">3 agencias Shalom cerca de ti</p>
                        <label for="ckf-agency-search">Buscar agencia</label>
                        <input id="ckf-agency-search" type="search" class="ckf-fld" placeholder="Distrito, avenida o nombre de la agencia" autocomplete="off" data-ck-agency-search>
                        <div class="ckf-agency-options" role="radiogroup" aria-label="Agencias Shalom sugeridas" data-ck-agency-options aria-live="polite"></div>
                        <select name="agency" hidden @class(['ckf-fld ckf-fld--sm', 'is-invalid' => $hasError('agency')]) aria-label="Agencia Shalom de recojo" data-ck-agency data-selected="{{ old('agency', $customer['agency_id'] ?? '') }}">
                            <option value="">Elige primero tu distrito</option>
                        </select>
                        <p class="ckf-note" data-ck-agency-detail aria-live="polite"></p>
                        <p class="ckf-note">Recoges con tu DNI. Te enviamos la clave de recojo.</p>
                        @error('agency')<span class="ckf-err">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div @class(['ckf-box', 'hidden' => $delivery !== 'almacen']) data-ckf-pickup>
                    <p class="ckf-bt">Recojo en almacén</p>
                    <p class="ckf-note">No se pide dirección. Recoges con tu DNI en <strong>{{ $pickupAddress !== '' ? $pickupAddress : 'Akapana 1261, Lima 15427' }}</strong>.</p>
                    @php
                        // Almacén Overshark, Akapana 1261. Mapa armado con teselas de OpenStreetMap (imágenes): sin iframe ni scripts,
                        // así no lo cortan los bloqueadores. 3×3 teselas con el almacén justo en el centro.
                        $pp = '-12.013053594513304,-76.9848763734444';
                        [$wLat, $wLng, $zoom] = [-12.013053594513304, -76.9848763734444, 17];
                        $n = 2 ** $zoom;
                        $tx = ($wLng + 180) / 360 * $n;
                        $ty = (1 - log(tan(deg2rad($wLat)) + 1 / cos(deg2rad($wLat))) / M_PI) / 2 * $n;
                        [$x0, $y0] = [(int) floor($tx), (int) floor($ty)];
                        [$offX, $offY] = [(1 + $tx - $x0) * 256, (1 + $ty - $y0) * 256];
                    @endphp
                    <div class="ckf-pmap" role="img" aria-label="Mapa: almacén Overshark, Akapana 1261">
                        <div class="ckf-pmap__tiles" style="left: calc(50% - {{ round($offX, 1) }}px); top: calc(50% - {{ round($offY, 1) }}px);">
                            @for ($row = -1; $row <= 1; $row++)
                                @for ($col = -1; $col <= 1; $col++)
                                    <img src="https://tile.openstreetmap.org/{{ $zoom }}/{{ $x0 + $col }}/{{ $y0 + $row }}.png" alt="" width="256" height="256" loading="lazy" referrerpolicy="origin">
                                @endfor
                            @endfor
                        </div>
                        <svg class="ckf-pmap__pin" width="34" height="42" viewBox="0 0 24 30" aria-hidden="true"><path d="M12 0C5.9 0 1 4.9 1 11c0 8 11 19 11 19s11-11 11-19C23 4.9 18.1 0 12 0z" fill="#c8141b" stroke="#fff" stroke-width="1.5"/><circle cx="12" cy="11" r="4" fill="#fff"/></svg>
                        <span class="ckf-pmap__credit">© OpenStreetMap</span>
                    </div>
                    <a class="ckf-link" href="https://www.google.com/maps/search/?api=1&amp;query={{ $pp }}" target="_blank" rel="noopener">Abrir en Google Maps</a>
                </div>
            </section>

            {{-- Comprobante --}}
            <section class="ckf-sec">
                <p class="ckf-label">Comprobante</p>
                <div class="ckf-two">
                    @foreach (['boleta' => 'Boleta', 'factura' => 'Factura'] as $invoiceValue => $invoiceLabel)
                        <label class="ckf-pill"><input type="radio" name="invoice" value="{{ $invoiceValue }}" @checked($invoice === $invoiceValue) data-ck-invoice>{{ $invoiceLabel }}</label>
                    @endforeach
                </div>
                <div @class(['ckf-two', 'hidden' => $invoice !== 'factura']) data-ck-company>
                    <div class="ckf-field"><label for="ckf-ruc">RUC</label>
                        <input id="ckf-ruc" type="text" name="ruc" value="{{ $value('ruc') }}" inputmode="numeric" minlength="11" maxlength="11" pattern="(10|20)\d{9}" data-digits-only data-ck-ruc @required($invoice === 'factura') placeholder="20XXXXXXXXX" @class(['ckf-fld', 'is-invalid' => $hasError('ruc')])>
                        @error('ruc')<span class="ckf-err">{{ $message }}</span>@enderror
                    </div>
                    <div class="ckf-field"><label for="ckf-razon">Razón social</label>
                        <input id="ckf-razon" type="text" name="razon_social" value="{{ $value('razon_social') }}" data-ck-razon @required($invoice === 'factura') placeholder="Empresa" @class(['ckf-fld', 'is-invalid' => $hasError('razon_social')])>
                        @error('razon_social')<span class="ckf-err">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            {{-- Pago: las formas de pago dependen de la entrega (se muestra el grupo de la entrega elegida). --}}
            <section class="ckf-sec ckf-payment">
                <h2 class="ckf-anton ckf-h2">Pago</h2>
                @foreach ($payByDelivery as $payDelivery => $pay)
                    @php
                        $groupOn = $payDelivery === $delivery;
                    @endphp
                    <div class="ckf-sec" data-ckf-pay-for="{{ $payDelivery }}" @unless ($groupOn) hidden @endunless>
                        @foreach ($pay['options'] as $option => $info)
                            <label class="ckf-opt ckf-pay-opt">
                                <input type="radio" name="pay_now" value="{{ $option }}" class="ckf-radio" data-ck-pay-now data-amount="{{ number_format($info['amount'], 2, '.', '') }}"
                                    @checked($groupOn && $selectedPayNow === $option) @disabled(! $groupOn)>
                                <span style="flex:1;min-width:0">
                                    <span class="ckf-opt-title">{{ $option === \App\Support\Checkout::PAY_DEPOSIT ? 'Contraentrega' : $info['title'] }}</span>
                                    <span class="ckf-opt-desc">{{ $option === \App\Support\Checkout::PAY_DEPOSIT ? 'Pagas un adelanto ahora y el saldo al recibir' : $info['detail'] }}</span>
                                </span>
                                <span class="ckf-pay-end"><span class="ckf-opt-right">{{ $info['amount'] > 0 ? $money($info['amount']) : 'Al recibir' }}</span><small>{{ $option === \App\Support\Checkout::PAY_FULL ? 'PRIORIDAD 24 H' : '24 A 72 H' }}</small></span>
                            </label>
                        @endforeach
                        @if (isset($pay['options'][\App\Support\Checkout::PAY_DEPOSIT]))
                            @php $deposit = (float) $pay['options'][\App\Support\Checkout::PAY_DEPOSIT]['amount']; @endphp
                            <div class="ckf-cod-info">
                                <p class="ckf-bt">Así funciona contraentrega</p>
                                <div><span>Pagas ahora (adelanto)</span><b>{{ $money($deposit) }}</b></div>
                                <div><span>Pagas al recibir</span><b>{{ $money(max(0, $pay['total'] - $deposit)) }}</b></div>
                                <p class="ckf-note">Te enviamos la confirmación por WhatsApp. La agencia te avisará cuando tu pedido esté listo para recoger.</p>
                            </div>
                        @endif
                    </div>
                @endforeach

                <div class="ckf-sec" data-ck-methods>
                    <p class="ckf-label">¿Con qué pagas?</p>
                    @if ($onlineMethods->isEmpty())
                        <p class="ckf-alert">Aún no hay medios de pago en línea activos. Escríbenos por WhatsApp.</p>
                    @else
                        <div class="{{ $onlineMethods->count() === 3 ? 'ckf-three' : 'ckf-two' }}">
                            @foreach ($onlineMethods as $method)
                                <label @class(['ckf-pill', 'is-disabled' => ! $method['available']])>
                                    <input type="radio" name="method" value="{{ $method['id'] }}" @checked($selectedMethod === $method['id']) @disabled(! $method['available'])
                                        data-ck-method data-kind="{{ $method['kind'] }}" data-action="Pagar {monto}">
                                    {{ $methodLabel($method) }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @error('method')<span class="ckf-err">{{ $message }}</span>@enderror
                </div>
                <span data-ck-now hidden>{{ $money($activePay['options'][$selectedPayNow]['amount'] ?? $activePay['total']) }}</span>

                <label class="ckf-check">
                    <input type="checkbox" name="terms" value="1" @checked(old('terms')) data-ck-terms>
                    <span>Acepto los <a href="{{ route('web.terms') }}" data-legal-open="terms">Términos y condiciones</a> y la <a href="{{ route('web.privacy') }}" data-legal-open="privacy">Política de privacidad</a>.</span>
                </label>
                @error('terms')<span class="ckf-err">{{ $message }}</span>@enderror
                <label class="ckf-check">
                    <input type="hidden" name="whatsapp_optin" value="0">
                    <input type="checkbox" name="whatsapp_optin" value="1" @checked($value('whatsapp_optin', false))>
                    <span>Acepto recibir la confirmación y novedades por WhatsApp.</span>
                </label>
            </section>

            <button type="submit" class="hidden" data-ck-submit>Pagar</button>
        </form>
    </div>

    {{-- Total y botón fijos abajo (resources/js/checkout.js los actualiza con la forma y el medio de pago). --}}
    <div class="ckf-bar">
        <div>
            <p class="ckf-muted" style="font-size:12px;margin:0" data-ckf-bar-label>{{ $selectedPayNow === \App\Support\Checkout::PAY_FULL ? 'Total' : 'Pagas ahora' }}</p>
            <p class="ckf-bar-amount" style="margin:0" data-ck-bar-now>{{ $money($activePay['options'][$selectedPayNow]['amount'] ?? $activePay['total']) }}</p>
        </div>
        <button type="submit" form="ck-details" class="ckf-cta" data-ck-bar-submit>Pagar</button>
    </div>

    {{-- «Oferta exclusiva para ti» (DEMO4.0): al tocar «Pagar» se ofrece el remate de pack. «Sí» lo agrega y vuelve aquí
         con el total nuevo; «No, gracias» sigue al pago. --}}
    @if ($packOffer)
        @php
            $packShort = fn (float $amount) => 'S/ '.number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2);
            $packName = \App\Support\ProductName::title($packOffer['product']);
        @endphp
        <div class="cps-ov" data-pack-sheet hidden role="dialog" aria-modal="true" aria-labelledby="pack-sheet-title">
            <div class="cps-back" data-pack-no aria-hidden="true"></div>
            <form method="POST" action="{{ route('web.cart.pack') }}" class="cps-sheet" data-pack-form>
                @csrf
                <span class="cps-tag">OFERTA EXCLUSIVA PARA TI</span>
                <h2 class="cps-title cps-title--sm" id="pack-sheet-title">{{ $packOffer['qty'] }} {{ mb_strtoupper($packName) }} POR {{ $packShort($packOffer['price']) }}</h2>
                <div class="cps-row">
                    @foreach ($packOffer['colors'] as $hex)
                        <span class="cps-mini" style="background-color: {{ $hex }}; height: 56px"></span>
                    @endforeach
                </div>
                <p class="ckf-remate-price">
                    @if ($packOffer['regular'] > $packOffer['price'])<s>{{ $packShort($packOffer['regular']) }}</s>@endif
                    <span class="ckf-price" style="font-size:30px">{{ $packShort($packOffer['price']) }}</span>
                    @if ($packOffer['regular'] > $packOffer['price'])
                        <span class="ckf-tag ckf-tag--red">Ahorras {{ $packShort($packOffer['regular'] - $packOffer['price']) }}</span>
                    @endif
                </p>
                <p class="cps-copy">Sale a S/ {{ number_format($packOffer['unit_price'], 2) }} cada uno. Elige tu talla. Los colores van surtidos.</p>
                <div class="ckf-upills" role="radiogroup" aria-label="Talla">
                    @foreach ($packOffer['sizes'] as $i => $size)
                        <label class="ckf-pz">
                            <input type="radio" name="talla" value="{{ $size }}" @checked($size === 'M' || ($i === 0 && ! in_array('M', $packOffer['sizes'], true))) required>
                            <span>{{ $size }}</span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="cps-cta cps-cta--red os-focus">SÍ, AGREGAR POR {{ $packShort($packOffer['price']) }}</button>
                <button type="button" class="cps-no os-focus" data-pack-no style="background:none;border:0;cursor:pointer">No, gracias. Continuar</button>
            </form>
        </div>
    @endif

    <script>
        (() => {
            const form = document.getElementById('ck-details');
            if (!form) return;
            const totals = JSON.parse(form.dataset.totals || '{}');
            const expected = form.querySelector('[data-ck-expected]');
            const barLabel = document.querySelector('[data-ckf-bar-label]');
            const addressTitle = form.querySelector('[data-ckf-address-title]');
            const pickupBox = form.querySelector('[data-ckf-pickup]');
            const FULL = @json(\App\Support\Checkout::PAY_FULL);

            const syncLabel = () => {
                const chosen = form.querySelector('[data-ck-pay-now]:checked');
                if (barLabel) barLabel.textContent = !chosen || chosen.value === FULL ? 'Total' : 'Pagas ahora';
            };

            // La entrega cambia el total y las formas de pago: se muestra solo el grupo de esa entrega.
            const syncDelivery = () => {
                const delivery = form.querySelector('input[name="delivery"]:checked')?.value || 'domicilio';
                let picked = null;
                const previous = form.querySelector('[data-ck-pay-now]:checked')?.value;
                form.querySelectorAll('[data-ckf-pay-for]').forEach((group) => {
                    const on = group.dataset.ckfPayFor === delivery;
                    group.hidden = !on;
                    group.querySelectorAll('input').forEach((input) => { input.disabled = !on; });
                    if (on) {
                        picked = (previous && group.querySelector(`input[value="${previous}"]`)) || group.querySelector('input:checked') || group.querySelector('input');
                    }
                });
                if (picked) {
                    picked.checked = true;
                    picked.dispatchEvent(new Event('change', { bubbles: true }));
                }
                if (totals[delivery] !== undefined) {
                    expected.value = Number(totals[delivery]).toFixed(2);
                    form.dataset.total = expected.value;
                }
                if (addressTitle) addressTitle.textContent = delivery === 'agencia' ? '¿De dónde eres?' : 'Dirección de entrega en Lima';
                pickupBox?.classList.toggle('hidden', delivery !== 'almacen');
                syncLabel();
            };

            form.querySelectorAll('input[name="delivery"]').forEach((radio) => radio.addEventListener('change', syncDelivery));
            form.querySelectorAll('[data-ck-pay-now]').forEach((radio) => radio.addEventListener('change', syncLabel));
            syncLabel();

            // Súmale a tu pedido: cada cambio se guarda solo. Antes se recuerdan los datos escritos para no perderlos.
            const remate = document.querySelector('[data-ckf-remate-form]');
            if (remate) {
                const save = () => {
                    try {
                        const data = JSON.parse(localStorage.getItem('os-checkout-datos') || '{}');
                        form.querySelectorAll('[data-remember]').forEach((field) => { if (field.value) data[field.name] = field.value; });
                        localStorage.setItem('os-checkout-datos', JSON.stringify(data));
                    } catch { /* sin almacenamiento: no se recuerda */ }
                    remate.requestSubmit();
                };
                // Cada unidad sumada elige color y talla (DEMO4.0). Solo las completas van al carrito (se guardan solas);
                // las pendientes se recuerdan en el navegador mientras se recarga la página.
                const KEY = 'os-remate-unidades';
                const esc = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                const order = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];
                const bySize = (a, b) => ((order.indexOf(a) + 1) || 99) - ((order.indexOf(b) + 1) || 99);
                // Fotos de cada color: se bajan en segundo plano y se cambian cuando ya están listas (cambio inmediato).
                const loaded = new Map();
                const warm = (url) => {
                    if (!url) return Promise.resolve();
                    if (!loaded.has(url)) {
                        const img = new Image();
                        img.decoding = 'async';
                        img.src = url;
                        loaded.set(url, (img.decode ? img.decode() : Promise.resolve()).catch(() => {}));
                    }
                    return loaded.get(url);
                };
                const swap = (img, url) => {
                    img.dataset.want = url || '';
                    if (!url || img.getAttribute('src') === url) return;
                    warm(url).then(() => { if (img.dataset.want === url) img.src = url; });
                };
                const warmAll = (variants) => {
                    const urls = [...new Set(variants.flatMap((v) => [v.fabric, v.front, v.image, v.back_image, /url\(['"]?([^'")]+)/.exec(v.back || '')?.[1]]).filter(Boolean))];
                    const go = () => urls.forEach(warm);
                    'requestIdleCallback' in window ? requestIdleCallback(go, { timeout: 1500 }) : setTimeout(go, 300);
                };
                let stored = {};
                try { stored = JSON.parse(sessionStorage.getItem(KEY) || '{}') || {}; } catch { stored = {}; }

                const items = [...remate.querySelectorAll('[data-remate-item]')].map((row) => {
                    const variants = JSON.parse(row.dataset.variants || '[]');
                    const fromServer = JSON.parse(row.dataset.units || '[]')
                        .map((id) => variants.find((v) => v.id === id)).filter(Boolean)
                        .map((v) => ({ color: v.color, size: v.talla }));
                    const saved = stored[row.dataset.index];
                    const savedDone = (saved?.units || []).filter((u) => u.color && u.size);
                    // Lo guardado en el navegador vale si sus unidades completas son las mismas que tiene el carrito.
                    const same = saved && savedDone.length === fromServer.length
                        && savedDone.every((u, i) => u.color === fromServer[i]?.color && u.size === fromServer[i]?.size);
                    return { row, variants, units: same ? saved.units : fromServer, active: same ? (saved.active || 0) : 0, bad: false };
                });

                const variantOf = (item, unit) => item.variants.find((v) => v.color === unit.color && v.talla === unit.size);
                const isDone = (item, unit) => Boolean(variantOf(item, unit));
                // Unidades libres de un color y talla, descontando las otras unidades de esta prenda que ya lo usan.
                const freeFor = (item, color, size, skip) => {
                    const variant = item.variants.find((v) => v.color === color && v.talla === size);
                    const taken = item.units.filter((u, i) => i !== skip && u.color === color && u.size === size).length;
                    return variant ? variant.free - taken : 0;
                };
                const signature = () => items.map((item) => item.units.filter((u) => isDone(item, u)).map((u) => variantOf(item, u).id).join(',')).join('|');
                let savedSignature = signature();

                const persist = () => {
                    const data = {};
                    items.forEach((item) => { data[item.row.dataset.index] = { units: item.units, active: item.active }; });
                    try { sessionStorage.setItem(KEY, JSON.stringify(data)); } catch { /* sin almacenamiento */ }
                };

                const render = (item) => {
                    const box = item.row.querySelector('[data-remate-units]');
                    item.row.querySelector('[data-remate-count]').textContent = String(item.units.length);
                    item.row.querySelector('[data-remate-inputs]').innerHTML = item.units.filter((u) => isDone(item, u))
                        .map((u) => `<input type="hidden" name="items[${esc(item.row.dataset.index)}][units][]" value="${variantOf(item, u).id}">`).join('');
                    box.hidden = item.units.length === 0;
                    if (box.hidden) {
                        box.innerHTML = '';
                        return;
                    }
                    item.active = Math.min(item.active, item.units.length - 1);
                    const unit = item.units[item.active];
                    const colors = [...new Map(item.variants.map((v) => [v.color, v])).values()];
                    const sizes = [...new Set(item.variants.map((v) => v.talla))].sort(bySize);
                    // Sin color elegido se muestra el primero de muestra (como en la landing).
                    const shown = colors.find((v) => v.color === unit.color) ?? colors[0];
                    const done = isDone(item, unit);
                    const hint = done ? 'Lista' : !unit.color && !unit.size ? 'Por elegir' : !unit.color ? 'Falta color' : 'Falta talla';
                    const name = item.row.dataset.name;
                    const dot = (v) => `${esc(v.hex)}${v.swatch ? ` url('${esc(v.swatch)}') center/cover` : ''}`;

                    // Las tres vistas (tela, frente y espalda, como en la landing) se crean una vez: al cambiar de color solo
                    // cambia la foto, ya descargada, así no parpadea.
                    if (!box.querySelector('[data-remate-media]')) {
                        box.innerHTML = `<div data-remate-top class="ckf-units-part"></div>
                            <div class="cp-media ckf-media" data-remate-media>
                                <div class="cp-fabric" data-m-fabric-box><img alt="" data-m-fabric width="400" height="400"><span class="cp-cap" aria-hidden="true" data-m-fabric-cap>Textura</span></div>
                                <div class="cp-view" data-m-view><img alt="" data-m-front width="300" height="400"><span class="cp-cap" aria-hidden="true">Frente</span></div>
                                <div class="cp-view" data-m-back-box><i class="cp-back" data-m-back></i><img alt="" data-m-back-img width="300" height="400"><span class="cp-cap" aria-hidden="true">Espalda<small data-m-back-ref> Referencial</small></span></div>
                            </div>
                            <div data-remate-body class="ckf-units-part"></div>`;
                        warmAll(item.variants);
                    }
                    // Tela: la foto de la tela (waffle) o, si no hay, la foto de frente ampliada. Espalda: la hoja de
                    // espaldas (waffle) o la segunda foto del color; sin espalda quedan dos vistas.
                    const media = box.querySelector('[data-remate-media]');
                    const color = shown.color.toLowerCase();
                    const front = shown.front || shown.image;
                    const hasBack = Boolean(shown.back || shown.back_image);
                    media.classList.toggle('is-single', !front);
                    media.classList.toggle('is-two', Boolean(front) && !hasBack);
                    media.querySelectorAll('[data-m-view]').forEach((view) => { view.hidden = !front; });
                    media.querySelector('[data-m-back-box]').hidden = !front || !hasBack;
                    media.querySelector('[data-m-fabric-box]').style.backgroundColor = shown.hex;
                    const fabric = media.querySelector('[data-m-fabric]');
                    fabric.classList.toggle('is-zoom', !shown.fabric);
                    swap(fabric, shown.fabric || front);
                    fabric.alt = `Textura en ${color}`;
                    const frontImg = media.querySelector('[data-m-front]');
                    swap(frontImg, front);
                    frontImg.alt = `${name} de frente en ${color}`;
                    const back = media.querySelector('[data-m-back]');
                    back.hidden = !shown.back;
                    back.setAttribute('style', shown.back || '');
                    const backImg = media.querySelector('[data-m-back-img]');
                    backImg.hidden = !shown.back_image;
                    swap(backImg, shown.back_image);
                    backImg.alt = `${name} de espalda en ${color}`;
                    media.querySelector('[data-m-back-ref]').hidden = !shown.back;

                    box.querySelector('[data-remate-top]').innerHTML = `
                        <div class="ckf-uslots" role="tablist" aria-label="Prendas de ${esc(name)}">${item.units.map((u, i) => {
                            const picked = colors.find((v) => v.color === u.color);
                            return `
                            <button type="button" class="ckf-uslot os-focus${item.bad && !isDone(item, u) ? ' is-bad' : ''}${isDone(item, u) ? ' is-done' : ''}" role="tab" aria-selected="${i === item.active}" data-unit="${i}" aria-label="Prenda ${i + 1}">
                                <i class="ckf-udot" style="background:${picked ? dot(picked) : '#e9e5dc'}"></i>
                                <span>${i + 1}${isDone(item, u) ? ` · ${esc(u.size)} ✓` : ''}</span>
                            </button>`;
                        }).join('')}
                        </div>
                        <div class="ckf-upk"><span class="bt">PRENDA ${item.active + 1}</span><span class="pkc">COLOR: <b>${unit.color ? esc(unit.color) : 'elige uno'}</b></span><span class="pkh${done ? ' is-done' : ''}">${hint}</span></div>`;
                    box.querySelector('[data-remate-body]').innerHTML = `
                        <div class="ckf-udots" role="radiogroup" aria-label="Color">${colors.map((v) => `
                            <button type="button" class="ckf-udbtn os-focus" role="radio" aria-checked="${v.color === unit.color}" data-ucolor="${esc(v.color)}" aria-label="${esc(v.color)}" title="${esc(v.color)}">
                                <i class="ckf-udot" style="background:${dot(v)}"></i></button>`).join('')}
                        </div>
                        <p class="ckf-label">TALLA</p>
                        <div class="ckf-upills" role="radiogroup" aria-label="Talla">${sizes.map((size) => `
                            <button type="button" class="ckf-upill os-focus" role="radio" aria-checked="${size === unit.size}" data-usize="${esc(size)}"
                                ${unit.color && freeFor(item, unit.color, size, item.active) <= 0 ? 'disabled' : ''}>${esc(size)}</button>`).join('')}
                        </div>`;
                };

                // Guarda en el carrito solo si cambiaron las unidades completas; si no, solo se redibuja.
                const commit = (item) => {
                    persist();
                    if (signature() === savedSignature) {
                        render(item);
                        return;
                    }
                    savedSignature = signature();
                    items.forEach(render);
                    try { sessionStorage.setItem(KEY + ':scroll', String(item.row.getBoundingClientRect().top)); } catch { /* nada */ }
                    save();
                };

                items.forEach((item) => {
                    render(item);
                    item.row.addEventListener('click', (event) => {
                        const step = event.target.closest('[data-remate-step]');
                        const slot = event.target.closest('[data-unit]');
                        const color = event.target.closest('[data-ucolor]');
                        const size = event.target.closest('[data-usize]');
                        if (step) {
                            if (Number(step.dataset.remateStep) > 0) {
                                if (item.units.length >= Number(item.row.querySelector('[data-remate-step="1"]').dataset.max || 0)) {
                                    return;
                                }
                                item.units.push({ color: null, size: null });
                                item.active = item.units.length - 1;
                            } else if (item.units.length > 0) {
                                item.units.pop();
                            }
                        } else if (slot) {
                            item.active = Number(slot.dataset.unit);
                        } else if (color) {
                            const unit = item.units[item.active];
                            unit.color = color.dataset.ucolor;
                            if (unit.size && freeFor(item, unit.color, unit.size, item.active) <= 0) {
                                unit.size = null;
                            }
                        } else if (size && !size.disabled) {
                            item.units[item.active].size = size.dataset.usize;
                            // Lista: pasa a la siguiente unidad pendiente de esta prenda.
                            if (isDone(item, item.units[item.active])) {
                                const next = item.units.findIndex((u) => !isDone(item, u));
                                item.active = next >= 0 ? next : item.active;
                            }
                        } else {
                            return;
                        }
                        commit(item);
                    });
                });

                // Tras guardar, la página vuelve a la misma altura de la sección.
                try {
                    const top = sessionStorage.getItem(KEY + ':scroll');
                    if (top !== null) {
                        sessionStorage.removeItem(KEY + ':scroll');
                        const row = items.find((item) => item.units.length > 0)?.row ?? remate;
                        window.scrollTo({ top: row.getBoundingClientRect().top + window.scrollY - Number(top) });
                    }
                } catch { /* nada */ }

                // No se puede pagar con prendas sumadas a medias: se lleva a la que falta.
                form.addEventListener('submit', (event) => {
                    const item = items.find((it) => it.units.some((u) => !isDone(it, u)));
                    if (!item) {
                        return;
                    }
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    item.bad = true;
                    item.active = item.units.findIndex((u) => !isDone(item, u));
                    render(item);
                    item.row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, true);
            }

            // «Oferta exclusiva para ti»: al tocar «Pagar» sale una vez por visita. «No, gracias» sigue al pago.
            const packSheet = document.querySelector('[data-pack-sheet]');
            if (packSheet) {
                const SEEN = 'os-pack-visto';
                const seen = () => { try { return sessionStorage.getItem(SEEN) === '1'; } catch { return false; } };
                const markSeen = () => { try { sessionStorage.setItem(SEEN, '1'); } catch { /* nada */ } };
                const close = () => {
                    packSheet.hidden = true;
                    document.body.style.overflow = '';
                };
                form.addEventListener('submit', (event) => {
                    if (event.defaultPrevented || seen()) {
                        return;
                    }
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    packSheet.hidden = false;
                    document.body.style.overflow = 'hidden';
                    packSheet.querySelector('input[name="talla"]:checked')?.focus();
                }, true);
                packSheet.querySelectorAll('[data-pack-no]').forEach((button) => button.addEventListener('click', () => {
                    markSeen();
                    close();
                    form.requestSubmit();
                }));
                // «Sí»: guarda lo escrito (vuelve al recargar) y agrega el pack; la página vuelve con el total nuevo.
                packSheet.querySelector('[data-pack-form]').addEventListener('submit', () => {
                    markSeen();
                    try {
                        const data = JSON.parse(localStorage.getItem('os-checkout-datos') || '{}');
                        form.querySelectorAll('[data-remember]').forEach((field) => { if (field.value) data[field.name] = field.value; });
                        localStorage.setItem('os-checkout-datos', JSON.stringify(data));
                    } catch { /* sin almacenamiento */ }
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !packSheet.hidden) {
                        close();
                    }
                });
            }
        })();
    </script>
@endsection
