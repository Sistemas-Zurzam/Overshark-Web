@extends('web.checkout.layout', ['step' => 3])

{{--
    08 · Pagar y confirmar (Figma «11 · Flujo del cliente», 952:48237):
    - ¿Cuánto pagas ahora? Pago completo, adelanto (Admin → Contenido → Envío) o contraentrega (Checkout::payNowOptions).
    - Método de pago: los medios en línea (Checkout::onlineMethods): Yape/Plin o billetera con QR y transferencia
      (Admin → Medios de pago, se pagan en la pantalla del QR y el equipo confirma), tarjeta con Izipay, Culqi o Mercado Pago.
    El pedido se crea en web.checkout.place (token contra doble envío y total confirmado). JS: resources/js/checkout.js.
--}}

@section('title', 'Pagar y confirmar | Overshark')

@push('head')
    @vite('resources/js/checkout.js')
    {{-- Campaña (celular): la barra fija de abajo deja libre el botón de WhatsApp. --}}
    @if (\App\Support\CampaignRemate::active())
        <style>.os-wa { bottom: 96px !important; }</style>
    @endif
@endpush

@php
    $inCampaign = \App\Support\CampaignRemate::active() !== null;
    $money = fn ($amount) => 'S/ '.number_format((float) $amount, 2);
    $selectedPayNow = old('pay_now', array_key_first($payNow));
    $selectedMethod = old('method', $onlineMethods->firstWhere('available', true)['id'] ?? null);
    $methodInfo = fn (array $method) => match ($method['kind']) {
        'card' => ['Tarjeta de crédito o débito', 'Se paga en la pasarela segura de Izipay'],
        'culqi' => [$method['name'], 'Pagas aquí mismo, en el formulario seguro de Culqi'],
        'mercadopago' => [$method['name'], 'Tarjeta en la pasarela de Mercado Pago'],
        default => [$method['name'], $method['qr'] ? 'Escaneas o guardas el QR y pagas desde tu app' : 'Te mostramos la cuenta y la referencia del pedido'],
    };
    // Texto del botón según el medio (resources/js/checkout.js lo actualiza al cambiar de opción).
    $action = fn (array $method) => match (true) {
        $method['kind'] === 'card' => 'Pagar {monto} con tarjeta',
        $method['kind'] === 'culqi' => 'Pagar {monto} con Culqi',
        $method['kind'] === 'mercadopago' => 'Pagar {monto} con Mercado Pago',
        (bool) $method['qr'] => 'Generar QR para {monto}',
        default => 'Ver datos para transferir {monto}',
    };
@endphp

@section('checkout')
    {{-- Remate de pack (Ofertas del checkout): la clienta solo elige la talla. --}}
    @if (! $inCampaign && ($packOffer = \App\Support\PackOffers::offer()))
        <div class="mb-6 max-w-[640px]">@include('web.partials.pack-offer', ['pack' => $packOffer])</div>
    @endif
    <div class="grid items-start gap-10 {{ $inCampaign ? '' : 'lg:grid-cols-[minmax(0,1fr)_400px]' }}">
        <form method="POST" action="{{ route('web.checkout.place') }}" id="ck-payment" class="flex min-w-0 flex-col gap-5" novalidate
            data-checkout-payment data-total="{{ number_format($total, 2, '.', '') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="expected_total" value="{{ number_format($total, 2, '.', '') }}">

            <a href="{{ route('web.checkout.personal') }}" class="os-focus self-start py-3 text-[13px] font-extrabold text-[#9e1610] underline">← Cambiar datos de entrega</a>
            <h1 class="text-[30px] font-extrabold uppercase leading-none md:text-[36px]">Pagar y confirmar</h1>
            <p class="text-[14px] text-[#5f5c57]">{{ \App\Support\Shipping::deliveryLabel($customer['delivery'] ?? null, $customer['agency'] ?? null, trim(($customer['address'] ?? '').($place ? ', '.$place : ''))) }}</p>

            @if ($simulating)
                <p class="border-2 border-dashed border-[#742384] bg-[#faf6fb] px-4 py-3 text-[13px] text-[#3d0a49]" role="note"><strong>Modo simulación:</strong> no se cobra dinero real.</p>
            @endif
            @if ($errors->any())
                <p class="bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#b42318]" role="alert">{{ $errors->first() }}</p>
            @endif

            <fieldset class="flex flex-col gap-2.5">
                <legend class="mb-3.5 text-[20px] font-extrabold uppercase">¿Cuánto pagas ahora?</legend>
                @foreach ($payNow as $option => $info)
                    <label class="os-form__option">
                        <input type="radio" name="pay_now" value="{{ $option }}" @checked($selectedPayNow === $option) class="os-form__radio" data-ck-pay-now data-amount="{{ number_format($info['amount'], 2, '.', '') }}">
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="text-[15px] font-extrabold">{{ $info['title'] }}</span>
                            <span class="text-[13px] text-[#5f5c57]">{{ $info['detail'] }}</span>
                        </span>
                        <span class="shrink-0 text-[15px] font-extrabold">{{ $money($info['amount']) }}</span>
                    </label>
                @endforeach
            </fieldset>

            <p class="flex items-center justify-between gap-4 bg-[#f3f1ec] px-5 py-5">
                <span class="text-[20px] font-bold">Pagas ahora</span>
                <span class="text-[26px] font-extrabold" data-ck-now>{{ $money($payNow[$selectedPayNow]['amount'] ?? $total) }}</span>
            </p>

            <fieldset class="flex flex-col gap-2.5" data-ck-methods>
                <legend class="mb-3.5 text-[20px] font-extrabold uppercase">Método de pago</legend>
                @forelse ($onlineMethods as $method)
                    @php
                        [$methodTitle, $methodDetail] = $methodInfo($method);
                    @endphp
                    <label @class(['os-form__option', 'is-disabled' => ! $method['available']])>
                        <input type="radio" name="method" value="{{ $method['id'] }}" @checked($selectedMethod === $method['id']) @disabled(! $method['available']) class="os-form__radio" data-ck-method data-kind="{{ $method['kind'] }}" data-action="{{ $action($method) }}">
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="text-[15px] font-extrabold">{{ $methodTitle }}</span>
                            <span class="text-[13px] text-[#5f5c57]">{{ $methodDetail }}</span>
                        </span>
                        @if ($method['logo'])<img src="{{ $method['logo'] }}" alt="" class="h-7 w-auto shrink-0">@endif
                    </label>
                @empty
                    <p class="bg-[#fff6e0] px-4 py-3 text-[14px] font-bold text-[#8a5a00]">Aún no hay medios de pago en línea activos. Elige contraentrega o escríbenos por WhatsApp.</p>
                @endforelse
            </fieldset>

            <label class="flex cursor-pointer items-start gap-2.5 text-[14px]">
                <input type="checkbox" name="terms" value="1" @checked(old('terms')) class="os-form__check mt-0.5" data-ck-terms>
                <span>Acepto los <a href="{{ route('web.terms') }}" data-legal-open="terms" class="font-bold underline">Términos y condiciones</a> y la <a href="{{ route('web.privacy') }}" data-legal-open="privacy" class="font-bold underline">Política de privacidad</a>.</span>
            </label>

            <button type="submit" class="os-focus h-12 w-full bg-[#171515] text-[13px] font-extrabold uppercase tracking-[0.52px] text-white transition hover:bg-[#2e2a2b] disabled:cursor-not-allowed disabled:bg-[#8c867e] {{ $inCampaign ? 'hidden' : '' }}" data-ck-submit>Confirmar pedido</button>
            <p class="text-[13px] text-[#5f5c57]">Con contraentrega el botón cambia a «Separar mi pedido» y lleva directo a la confirmación.</p>
            <p class="text-[13px] text-[#5f5c57]">El pedido se confirma cuando validamos el pago. Nunca pedimos datos de tarjeta en esta página.</p>
        </form>

        <div class="{{ $inCampaign ? 'order-first' : '' }}">
            @component('web.checkout.partials.summary', compact('items', 'pricing', 'adjustments', 'net', 'subtotal', 'shipping', 'total', 'priceChanges'))
            @endcomponent
        </div>
    </div>

    {{-- Campaña (celular): «Pagas ahora» y botón fijos abajo, como en DEMO4.0. Envían el formulario de arriba (form="ck-payment"). --}}
    @if ($inCampaign)
        <div class="fixed inset-x-0 bottom-0 z-40 mx-auto flex max-w-[430px] items-center justify-between gap-3 border-t border-[#d8d3c8] bg-[#f6f3ec] px-4 pb-[calc(12px+env(safe-area-inset-bottom))] pt-3">
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.6px] text-[#5e5a52]">Pagas ahora</p>
                <p class="font-[Anton,Impact,sans-serif] text-[26px] leading-none" data-ck-bar-now>{{ $money($payNow[$selectedPayNow]['amount'] ?? $total) }}</p>
            </div>
            <button type="submit" form="ck-payment" data-ck-bar-submit class="os-focus h-12 min-w-[190px] bg-[#171515] px-4 text-center text-[12px] font-extrabold uppercase leading-tight tracking-[0.6px] text-white disabled:cursor-not-allowed disabled:bg-[#8c867e]">Confirmar pedido</button>
        </div>
    @endif
@endsection
