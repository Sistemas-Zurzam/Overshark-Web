@extends('web.checkout.layout', ['step' => 2])

{{--
    07 · Datos y entrega (Figma «11 · Flujo del cliente», 952:48091): nombre completo, celular, documento y correo
    opcional; entrega (delivery en Lima, agencia Shalom o recojo en almacén) con su dirección; comprobante y la casilla de
    recordatorios por WhatsApp. Se guarda en sesión (web.checkout.personal.store) y, en el celular de la clienta, para su
    próxima compra. Selects en cascada, agencias, mapa de cobertura y factura: resources/js/checkout.js.
--}}

@section('title', 'Tus datos | Overshark')

@push('head')
    @vite('resources/js/checkout.js')
@endpush

@php
    $value = fn (string $field, $default = '') => old($field, $customer[$field] ?? $default);
    $fullName = old('nombre_completo', trim(($customer['nombres'] ?? '').' '.($customer['apellidos'] ?? '')));
    $distritoId = (int) $value('distrito_id', 0);
    $delivery = $value('delivery', 'domicilio');
    $invoice = $value('invoice', 'boleta');
    // Costo de cada entrega con el monto ya con ofertas (S/ 15 delivery, S/ 14 agencia, almacén gratis; 0 con envío gratis).
    $shippingCosts = \App\Support\Shipping::costsFor($net);
    $costLabel = fn (string $delivery) => $shippingCosts[$delivery] > 0 ? 'S/ '.number_format($shippingCosts[$delivery], 2) : 'Gratis';
    $pickupAddress = \App\Support\Shipping::pickupAddress();
    $hasError = fn (string $field) => $errors->has($field);
    $deliveries = [
        'domicilio' => ['Lima · Delivery', 'Entrega a domicilio'],
        'agencia' => ['Provincia · Shalom', 'Agencia de destino (también en Lima)'],
        'almacen' => ['Recojo en almacén', ($pickupAddress !== '' ? $pickupAddress.' · ' : '').'Pagas el total ahora y recoges con tu documento'],
    ];
@endphp

@section('checkout')
    {{-- Oferta especial antes de pagar (piloto): va en esta página, y el pago solo muestra el remate. --}}
    @if (! \App\Support\CampaignRemate::active() && ($pilotOffer = \App\Support\PilotOffers::offer('pago')))
        <div class="mb-6 max-w-[640px]">@include('web.partials.pilot-offer', ['offer' => $pilotOffer])</div>
    @endif
    {{-- Remate de la campaña por la que llegó la clienta (App\Support\CampaignRemate): solo aparece con ese enlace. Va fuera del formulario de datos. --}}
    @if ($campaignRemate = \App\Support\CampaignRemate::offer())
        <div class="mb-6 max-w-[640px]">@include('web.partials.campaign-remate', ['items' => $campaignRemate])</div>
    @endif
    <div class="grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_400px]">
        <form method="POST" action="{{ route('web.checkout.personal.store') }}" class="os-form flex min-w-0 flex-col gap-5" novalidate
            data-checkout-details data-remember-checkout data-ubigeo='@json($ubigeo)' data-distrito="{{ $distritoId }}" data-agencies-url="{{ route('web.checkout.courier-agencies') }}" data-google-maps-key="{{ config('services.google_maps.key') }}">
            @csrf

            <a href="{{ route('web.cart.index') }}" class="os-focus self-start py-3 text-[13px] font-extrabold text-[#9e1610] underline">← Volver al carrito</a>

            <div class="flex flex-col gap-1.5">
                <h1 class="text-[30px] font-extrabold uppercase leading-none md:text-[36px]">Tus datos</h1>
                <p class="text-[15px] text-[#5f5c57]">
                    @if (auth('customer')->check())
                        Comprando como {{ auth('customer')->user()->email }}. Puedes cambiar los datos de este pedido sin modificar tu perfil.
                    @else
                        Sin crear cuenta. Guardamos estos datos en tu celular para tu próxima compra.
                        <a href="{{ route('login') }}" class="font-bold text-[#9e1610] underline">¿Ya tienes cuenta? Inicia sesión</a>
                    @endif
                </p>
            </div>

            @if ($errors->any())
                <p class="bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#b42318]" role="alert">Revisa los datos marcados en rojo.</p>
            @endif

            <label class="os-form__field">
                <span class="os-form__label">Nombre completo</span>
                <input type="text" name="nombre_completo" value="{{ $fullName }}" required autocomplete="name" placeholder="Nombre y apellido" @class(['os-form__input', 'is-invalid' => $hasError('nombres') || $hasError('apellidos')]) data-remember>
                @if ($hasError('nombres') || $hasError('apellidos'))<span class="os-form__error">{{ $errors->first('nombres') ?: $errors->first('apellidos') }}</span>@endif
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="os-form__field">
                    <span class="os-form__label">Celular (WhatsApp)</span>
                    <input type="tel" name="phone" value="{{ $value('phone') }}" required autocomplete="tel-national" inputmode="numeric" minlength="9" maxlength="9" pattern="9\d{8}" title="Celular de 9 dígitos que empieza con 9" placeholder="9XX XXX XXX" @class(['os-form__input', 'is-invalid' => $hasError('phone')]) data-digits-only data-remember>
                    @error('phone')<span class="os-form__error">{{ $message }}</span>@enderror
                </label>
                <div class="os-form__field">
                    <span class="os-form__label" id="ck-doc">Documento</span>
                    <div class="grid grid-cols-[110px_minmax(0,1fr)] gap-2" role="group" aria-labelledby="ck-doc">
                        <select name="doc_type" class="os-form__input" aria-label="Tipo de documento" data-remember>
                            @foreach (['DNI', 'CE'] as $docType)
                                <option value="{{ $docType }}" @selected($value('doc_type', 'DNI') === $docType)>{{ $docType }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="doc_number" value="{{ $value('doc_number') }}" required inputmode="numeric" maxlength="8" placeholder="Número de documento" @class(['os-form__input', 'is-invalid' => $hasError('doc_number')]) aria-label="Número de documento" data-doc-number="doc_type" data-remember>
                    </div>
                    @error('doc_number')<span class="os-form__error">{{ $message }}</span>@enderror
                </div>
            </div>

            <label class="os-form__field">
                <span class="os-form__label">Correo <span class="font-normal text-[#5f5c57]">(opcional)</span></span>
                <input type="email" name="email" value="{{ $value('email') }}" autocomplete="email" placeholder="nombre@correo.com" @class(['os-form__input', 'is-invalid' => $hasError('email')]) data-remember>
                @error('email')<span class="os-form__error">{{ $message }}</span>@enderror
            </label>

            <fieldset class="flex flex-col gap-2.5">
                <legend class="mb-3.5 text-[20px] font-extrabold uppercase">Entrega</legend>
                @foreach ($deliveries as $option => [$optionTitle, $optionDetail])
                    <label class="os-form__option" @if ($option === 'domicilio') data-ck-home @endif>
                        <input type="radio" name="delivery" value="{{ $option }}" @checked($delivery === $option) class="os-form__radio">
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="text-[15px] font-extrabold">{{ $optionTitle }}</span>
                            <span class="text-[13px] text-[#5f5c57]" @if ($option === 'domicilio') data-ck-home-note @endif>{{ $optionDetail }}</span>
                        </span>
                        <span class="shrink-0 text-[15px] font-extrabold">{{ $costLabel($option) }}</span>
                    </label>
                @endforeach
                @error('delivery')<span class="os-form__error">{{ $message }}</span>@enderror
            </fieldset>

            <section @class(['flex flex-col gap-4', 'hidden' => $delivery === 'almacen']) aria-label="Dirección de entrega" data-ck-address>
                @if (($savedAddresses ?? collect())->isNotEmpty())
                    <div class="flex flex-col gap-2" aria-label="Tus direcciones guardadas">
                        <p class="os-form__label">Tus direcciones guardadas</p>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($savedAddresses as $saved)
                                <a href="{{ route('web.checkout.personal', ['direccion' => $saved->id]) }}" @class(['os-focus flex flex-col gap-0.5 bg-[#f3f1ec] p-3 text-[13px] border-2', 'border-[#171515]' => $selectedAddressId === $saved->id, 'border-transparent' => $selectedAddressId !== $saved->id]) @if ($selectedAddressId === $saved->id) aria-current="true" @endif>
                                    <span class="font-extrabold">{{ $saved->alias }}@if ($saved->is_default) <span class="font-bold text-[#5f5c57]">· Principal</span>@endif</span>
                                    <span>{{ $saved->address }}</span>
                                    <span class="text-[#5f5c57]">{{ $saved->placeLabel() }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="grid gap-4 sm:grid-cols-3">
                    <label class="os-form__field"><span class="os-form__label">Departamento</span>
                        <select class="os-form__input" data-ck-departamento required><option value="">Elige</option></select>
                    </label>
                    <label class="os-form__field"><span class="os-form__label">Provincia</span>
                        <select class="os-form__input" data-ck-provincia required disabled><option value="">Elige</option></select>
                    </label>
                    <label class="os-form__field"><span class="os-form__label">Distrito</span>
                        <select name="distrito_id" @class(['os-form__input', 'is-invalid' => $hasError('distrito_id')]) data-ck-distrito required disabled><option value="">Elige tu distrito</option></select>
                        @error('distrito_id')<span class="os-form__error">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div @class(['flex flex-col gap-4', 'hidden' => $delivery === 'agencia']) data-ck-address-fields>
                    <label class="os-form__field"><span class="os-form__label">Dirección</span>
                        <input type="text" name="address" value="{{ $value('address') }}" autocomplete="street-address" placeholder="Calle, número, dpto." @class(['os-form__input', 'is-invalid' => $hasError('address')])>
                        @error('address')<span class="os-form__error">{{ $message }}</span>@enderror
                    </label>
                    <label class="os-form__field"><span class="os-form__label">Referencia <span class="font-normal text-[#5f5c57]">(opcional)</span></span>
                        <input type="text" name="reference" value="{{ $value('reference') }}" placeholder="Cerca de…" class="os-form__input">
                    </label>
                    <button type="button" @class(['os-focus self-start py-3 text-[13px] font-extrabold text-[#9e1610] underline', 'hidden' => $delivery !== 'domicilio']) data-delivery-address-search>Marcar mi ubicación en el mapa</button>
                    <p class="hidden text-[13px] font-bold text-[#b42318]" data-delivery-switch-hint>Tu dirección está fuera de la cobertura de delivery. Te lo enviamos por courier: elige una agencia Shalom cerca de ti.</p>
                </div>
                {{-- El delivery solo llega dentro del área de cobertura: el punto del mapa se comprueba también en el servidor. --}}
                <section @class(['flex flex-col gap-3 bg-[#f3f1ec] p-4', 'hidden' => $delivery !== 'domicilio']) data-delivery-coverage>
                    <div>
                        <h2 class="text-[15px] font-extrabold">Confirma el punto de entrega</h2>
                        <p class="text-[13px] text-[#5f5c57]">Mueve el pin a tu dirección exacta. El delivery llega dentro del área marcada.</p>
                    </div>
                    <div class="h-[300px] overflow-hidden" data-delivery-map aria-label="Mapa de cobertura de delivery"></div>
                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" class="os-focus border-[1.5px] border-[#171515] bg-white px-4 py-2 text-[12px] font-extrabold uppercase" data-delivery-locate>Usar mi ubicación</button>
                        <button type="button" class="os-focus bg-[#171515] px-4 py-2 text-[12px] font-extrabold uppercase text-white" data-delivery-switch-agency hidden>Enviar por courier (agencia Shalom)</button>
                        <p class="text-[13px] font-bold text-[#5f5c57]" data-delivery-coverage-status aria-live="polite">Ubica tu dirección: toca el punto en el mapa o usa «Marcar mi ubicación en el mapa». Solo llegamos dentro del área verde.</p>
                    </div>
                    <input type="hidden" name="delivery_lat" value="{{ $value('delivery_lat') }}" data-delivery-lat>
                    <input type="hidden" name="delivery_lng" value="{{ $value('delivery_lng') }}" data-delivery-lng>
                    @if (auth('customer')->check())
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[13px]">
                            <label class="flex cursor-pointer items-center gap-2"><input type="checkbox" name="save_address" value="1" class="os-form__check" @checked(old('save_address'))> Guardar esta dirección en mi cuenta</label>
                            <label class="flex items-center gap-2">como
                                <select name="address_alias" class="os-form__input !w-auto !py-2" aria-label="Nombre de la dirección guardada">
                                    @foreach (['Casa', 'Trabajo', 'Otro'] as $alias)<option value="{{ $alias }}" @selected(old('address_alias') === $alias)>{{ $alias }}</option>@endforeach
                                </select>
                            </label>
                        </div>
                    @endif
                </section>
                <div class="os-form__field hidden" data-ck-agency-field>
                    <span class="os-form__label" id="ck-agency-label">Agencia Shalom de recojo</span>
                    <input type="search" class="os-form__input" placeholder="Busca por distrito, avenida o nombre de la agencia" aria-label="Buscar agencia Shalom" autocomplete="off" data-ck-agency-search>
                    <select name="agency" @class(['os-form__input', 'is-invalid' => $hasError('agency')]) aria-labelledby="ck-agency-label" data-ck-agency data-selected="{{ old('agency', $customer['agency_id'] ?? '') }}">
                        <option value="">Elige primero tu distrito</option>
                    </select>
                    <p class="text-[13px] text-[#5f5c57]" data-ck-agency-detail aria-live="polite"></p>
                    @error('agency')<span class="os-form__error">{{ $message }}</span>@enderror
                </div>
            </section>
            <p class="text-[13px] text-[#5f5c57]">Si eliges Provincia se piden departamento, provincia y agencia Shalom. Si eliges Recojo no se pide dirección y pagas el total del pedido en el siguiente paso.</p>

            <fieldset class="flex flex-col gap-3">
                <legend class="mb-3 text-[20px] font-extrabold uppercase">Comprobante</legend>
                <div class="flex gap-2">
                    @foreach (['boleta' => 'Boleta', 'factura' => 'Factura'] as $invoiceValue => $invoiceLabel)
                        <label class="os-form__chip"><input type="radio" name="invoice" value="{{ $invoiceValue }}" @checked($invoice === $invoiceValue) class="sr-only" data-ck-invoice><span>{{ $invoiceLabel }}</span></label>
                    @endforeach
                </div>
                <p class="text-[13px] text-[#5f5c57]">Con factura se piden RUC (11 dígitos) y razón social.</p>
                <div @class(['grid gap-4 sm:grid-cols-2', 'hidden' => $invoice !== 'factura']) data-ck-company>
                    <label class="os-form__field"><span class="os-form__label">RUC</span>
                        <input type="text" name="ruc" value="{{ $value('ruc') }}" inputmode="numeric" minlength="11" maxlength="11" pattern="(10|20)\d{9}" title="RUC de 11 dígitos que empieza con 10 o 20" data-digits-only data-ck-ruc @required($invoice === 'factura') placeholder="20XXXXXXXXX" @class(['os-form__input', 'is-invalid' => $hasError('ruc')])>
                        @error('ruc')<span class="os-form__error">{{ $message }}</span>@enderror
                    </label>
                    <label class="os-form__field"><span class="os-form__label">Razón social</span>
                        <input type="text" name="razon_social" value="{{ $value('razon_social') }}" data-ck-razon @required($invoice === 'factura') placeholder="Nombre de la empresa" @class(['os-form__input', 'is-invalid' => $hasError('razon_social')])>
                        @error('razon_social')<span class="os-form__error">{{ $message }}</span>@enderror
                    </label>
                </div>
            </fieldset>

            <label class="flex cursor-pointer items-start gap-2.5 text-[14px]">
                <input type="hidden" name="whatsapp_optin" value="0">
                <input type="checkbox" name="whatsapp_optin" value="1" @checked($value('whatsapp_optin', false)) class="os-form__check mt-0.5">
                <span>Acepto recibir recordatorios y novedades por WhatsApp (opcional).</span>
            </label>

            <button type="submit" class="os-focus h-12 w-full bg-[#171515] text-[13px] font-extrabold uppercase tracking-[0.52px] text-white transition hover:bg-[#2e2a2b]">Continuar al pago</button>
        </form>

        @component('web.checkout.partials.summary', compact('items', 'pricing', 'adjustments', 'net', 'subtotal', 'shipping', 'total', 'shippingCosts', 'priceChanges'))
        @endcomponent
    </div>
@endsection
