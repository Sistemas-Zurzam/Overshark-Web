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
        default => $method['name'],
    };
    $campaign = \App\Support\CampaignRemate::active();
    $remate = \App\Support\CampaignRemate::offer();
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
            @foreach ($priceChanges as $change)
                <p class="ckf-alert" role="status">{{ $change }}</p>
            @endforeach
            @foreach ($items as $key => $item)
                @php
                    $isCombo = ($item['kind'] ?? null) === 'combo';
                    $qty = (int) ($item['qty'] ?? 1);
                    $lineNet = (float) ($lineTotals[(string) $key] ?? ((float) ($item['price'] ?? 0) * $qty));
                    $lineName = match (true) {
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
                        <button type="submit" class="ckf-link">Quitar {{ $item['producto'] ?? 'combo' }}</button>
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
                            $sizes = $extra['sizes'];
                            $size = in_array($extra['talla'], $sizes, true) ? $extra['talla'] : ($sizes[0] ?? null);
                            $max = (int) ($extra['free'][$size] ?? 0);
                        @endphp
                        <div class="ckf-extra" data-remate-item data-free='@json($extra['free'])'>
                            <img src="{{ $extra['image'] ?: asset('images/default-hero-banner.png') }}" alt="" loading="lazy" class="ckf-foto">
                            <div style="flex:1;min-width:0">
                                <p style="font-size:13px;font-weight:700">{{ $title($extra['product']) }}</p>
                                <p class="ckf-price">{{ $money($extra['price']) }}</p>
                                @if ($sizes !== [])
                                    <select name="items[{{ $extra['index'] }}][talla]" class="ckf-size" aria-label="Talla de {{ $title($extra['product']) }}" data-remate-talla>
                                        @foreach ($sizes as $option)
                                            <option value="{{ $option }}" @selected($option === $size)>Talla {{ $option }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                            <div class="ckf-step">
                                <button type="button" data-remate-step="-1" aria-label="Quitar una">−</button>
                                <input type="number" name="items[{{ $extra['index'] }}][qty]" value="{{ min($extra['qty'], $max) }}" min="0" max="{{ $max }}" readonly aria-label="Cantidad de {{ $title($extra['product']) }}">
                                <button type="button" class="is-plus" data-remate-step="1" aria-label="Agregar una">+</button>
                            </div>
                        </div>
                    @endforeach
                    <noscript><button type="submit" class="ckf-blk">Actualizar</button></noscript>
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
                        <p class="hidden ckf-err" data-delivery-switch-hint>La dirección está fuera de cobertura. Elige una agencia Shalom o recojo en almacén.</p>
                    </div>

                    {{-- El delivery solo llega dentro del área de cobertura: el punto del mapa se comprueba también en el servidor. --}}
                    <div @class(['ckf-sec', 'hidden' => $delivery !== 'domicilio']) data-delivery-coverage>
                        <button type="button" class="ckf-blk" data-delivery-locate>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12Z"/><circle cx="12" cy="9" r="2.5"/></svg>
                            Usar mi ubicación
                        </button>
                        <p class="ckf-note" data-delivery-coverage-status aria-live="polite">Con un toque llenamos tu ubicación. También puedes mover el pin a tu dirección exacta.</p>
                        <div class="ckf-map" data-delivery-map aria-label="Mapa: mueve el pin a tu dirección exacta"></div>
                        <button type="button" class="ckf-blk" data-delivery-switch-agency hidden>Cambiar a agencia Shalom</button>
                        <input type="hidden" name="delivery_lat" value="{{ $value('delivery_lat') }}" data-delivery-lat>
                        <input type="hidden" name="delivery_lng" value="{{ $value('delivery_lng') }}" data-delivery-lng>
                        @if (auth('customer')->check())
                            <label class="ckf-check"><input type="checkbox" name="save_address" value="1" @checked(old('save_address'))> Guardar esta dirección en mi cuenta</label>
                            <input type="hidden" name="address_alias" value="Casa">
                        @endif
                    </div>

                    <div class="ckf-field hidden" data-ck-agency-field>
                        <label id="ckf-agency-label">Agencia Shalom de recojo</label>
                        <input type="search" class="ckf-fld" placeholder="Distrito, avenida o nombre de la agencia" aria-label="Buscar agencia Shalom" autocomplete="off" data-ck-agency-search>
                        <select name="agency" @class(['ckf-fld ckf-fld--sm', 'is-invalid' => $hasError('agency')]) aria-labelledby="ckf-agency-label" data-ck-agency data-selected="{{ old('agency', $customer['agency_id'] ?? '') }}">
                            <option value="">Elige primero tu distrito</option>
                        </select>
                        <p class="ckf-note" data-ck-agency-detail aria-live="polite"></p>
                        <p class="ckf-note">Recoges con tu DNI. Te enviamos la clave de recojo.</p>
                        @error('agency')<span class="ckf-err">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div @class(['ckf-box', 'hidden' => $delivery !== 'almacen']) data-ckf-pickup>
                    <p class="ckf-bt">Recojo en almacén</p>
                    <p class="ckf-note">No se pide dirección. Recoges con tu DNI{{ $pickupAddress !== '' ? ' en '.$pickupAddress : '' }}.</p>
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
            <section class="ckf-sec">
                <h2 class="ckf-anton ckf-h2">Pago</h2>
                @foreach ($payByDelivery as $payDelivery => $pay)
                    @php
                        $groupOn = $payDelivery === $delivery;
                    @endphp
                    <div class="ckf-sec" data-ckf-pay-for="{{ $payDelivery }}" @unless ($groupOn) hidden @endunless>
                        @foreach ($pay['options'] as $option => $info)
                            <label class="ckf-opt">
                                <input type="radio" name="pay_now" value="{{ $option }}" class="ckf-radio" data-ck-pay-now data-amount="{{ number_format($info['amount'], 2, '.', '') }}"
                                    @checked($groupOn && $selectedPayNow === $option) @disabled(! $groupOn)>
                                <span style="flex:1;min-width:0">
                                    <span class="ckf-opt-title">{{ $info['title'] }}</span>
                                    <span class="ckf-opt-desc">{{ $info['detail'] }}</span>
                                </span>
                                <span class="ckf-opt-right">{{ $info['amount'] > 0 ? $money($info['amount']) : 'Al recibir' }}</span>
                            </label>
                        @endforeach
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
                remate.querySelectorAll('[data-remate-item]').forEach((row) => {
                    const free = JSON.parse(row.dataset.free || '{}');
                    const size = row.querySelector('[data-remate-talla]');
                    const qty = row.querySelector('input[type="number"]');
                    size?.addEventListener('change', () => {
                        qty.max = Number(free[size.value] || 0);
                        qty.value = Math.min(Number(qty.value) || 0, Number(qty.max));
                        if (Number(qty.value) > 0) save();
                    });
                    row.querySelectorAll('[data-remate-step]').forEach((button) => button.addEventListener('click', () => {
                        const max = Number(qty.max) || 0;
                        const next = Math.min(max, Math.max(0, (Number(qty.value) || 0) + Number(button.dataset.remateStep)));
                        if (next !== Number(qty.value)) {
                            qty.value = next;
                            save();
                        }
                    }));
                });
            }
        })();
    </script>
@endsection
