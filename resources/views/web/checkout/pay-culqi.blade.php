@extends('web.checkout.layout', ['step' => 3])

{{--
    Pago con Culqi dentro de la tienda: Culqi Checkout Custom (js.culqi.com/checkout-js) abre su formulario de tarjeta o
    Yape sobre la página y devuelve un token de un solo uso; el navegador nunca manda esos datos a Overshark.
    web.checkout.culqi.charge crea el cargo por el importe del pedido. Si Culqi pide autenticar la tarjeta, Culqi3DS
    (3ds.culqi.com) muestra la pantalla del banco y el mismo token se reenvía con lo que devuelve.
--}}

@section('title', 'Pago | Overshark')

@push('head')
    <script src="https://js.culqi.com/checkout-js"></script>
    <script src="https://3ds.culqi.com"></script>
    {{-- La tienda es color-scheme: dark y los formularios de Culqi son claros: si no coinciden, el navegador pinta el
         iframe de blanco opaco y tapa el fondo oscurecido del modal. Vale también para la pantalla del banco (3DS). --}}
    <style>iframe { color-scheme: light; }</style>
@endpush

@section('checkout')
    @php
        // Campaña: el mismo diseño DEMO4.0 que el pago con Mercado Pago (pay-mercadopago).
        $cp = \App\Support\CampaignRemate::active() !== null;
        $c = fn (string $shop, string $campaign) => $cp ? $campaign : $shop;
        $amount = number_format((float) $order->pago_monto, 2);
    @endphp
    @if ($cp)<div class="ckf ckp">@include('web.partials.campaign-trust')@endif
    <h1 class="{{ $c('text-[30px] font-extrabold leading-[1.45] text-[#0b1015] sm:text-[36px]', 'ckf-anton ckp-title') }}">PAGO</h1>

    <div class="{{ $c('flex max-w-[640px] flex-col gap-6 text-[#0b1015]', 'ckp-body') }}">
        <p class="{{ $c('text-[15px] leading-[1.5]', 'ckp-lead') }}">
            Pedido #{{ $order->displayNumber() }} · Pagas <strong>S/ {{ $amount }}</strong>@if ($order->isCashOnDelivery() && (float) $order->separo > 0) como separo; el saldo de S/ {{ number_format((float) $order->precio_total - (float) $order->separo, 2) }} lo pagas al recibir @endif.
            Tu pedido se reserva hasta las {{ $order->pago_qr_expira?->timezone('America/Lima')->format('H:i') }}.
        </p>

        @if ($testing)
            <p class="{{ $c('border-2 border-dashed border-[#742384] bg-[#faf6fb] px-4 py-3 text-[13px] text-[#3d0a49]', 'ckf-note') }}" role="note"><strong>Culqi en Pruebas:</strong> no se cobra dinero real. Usa una tarjeta de prueba de Culqi.</p>
        @endif

        <p class="hidden {{ $c('bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#a3261c]', 'ckf-alert') }}" role="alert" data-culqi-error></p>

        @if ($publicKey)
            <p class="{{ $c('text-[14px] leading-[1.5]', 'ckp-lead') }}">Paga con <strong>tarjeta</strong> de crédito o débito, o con <strong>Yape</strong> usando el código de aprobación de tu app.</p>
            <button type="button" disabled class="{{ $c('os-checkout-btn os-focus w-full', 'ckf-cta ckp-pay os-focus') }}" data-culqi-pay>PAGAR S/ {{ $amount }}</button>
            <a href="{{ route('web.checkout.done', [$order, 'verificar' => 1]) }}" style="display: none" class="{{ $c('os-checkout-btn os-focus w-full', 'ckf-cta ckp-pay os-focus') }}" data-culqi-check>COMPROBAR MI PAGO</a>
        @else
            <p class="{{ $c('bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#a3261c]', 'ckf-alert') }}" role="alert">El pago con Culqi no está activo en este momento. Escríbenos y te ayudamos a completar tu pedido.</p>
        @endif

        <p class="{{ $c('text-[12px] leading-[1.45] text-[#65717c]', 'ckf-note') }}">Pago seguro procesado por Culqi. Overshark no ve ni guarda los datos de tu tarjeta ni de tu Yape.</p>
        <a href="{{ route('web.checkout.done', $order) }}" class="{{ $c('text-[13px] font-bold underline underline-offset-4', 'ckf-link') }}">Ver el estado de mi pedido</a>
    </div>
    @if ($cp)</div>@endif

    @if ($publicKey)
        @php
            $culqiConfig = [
                'publicKey' => $publicKey,
                'amount' => (int) round((float) $order->pago_monto * 100),
                'email' => (string) $order->email,
                'chargeUrl' => route('web.checkout.culqi.charge', $order),
                'returnUrl' => route('web.checkout.pay', $order),
            ];
        @endphp
        <script>
            (function () {
                const config = {{ \Illuminate\Support\Js::from($culqiConfig) }};
                const errorBox = document.querySelector('[data-culqi-error]');
                const payButton = document.querySelector('[data-culqi-pay]');
                const checkLink = document.querySelector('[data-culqi-check]');
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
                const label = payButton.textContent;

                const showError = (message) => {
                    errorBox.textContent = message;
                    errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                };
                const setBusy = (busy) => {
                    payButton.disabled = busy;
                    payButton.textContent = busy ? 'PROCESANDO…' : label;
                };
                // No se sabe si se cobró: se quita el botón de pagar para no cobrar dos veces y se ofrece comprobarlo.
                const askToCheck = (message, url) => {
                    showError(message);
                    // style y no la clase hidden: los botones del checkout fijan su propio display.
                    payButton.style.display = 'none';
                    if (url) {
                        checkLink.href = url;
                    }
                    checkLink.style.display = 'inline-flex';
                    checkLink.style.alignItems = 'center';
                    checkLink.style.justifyContent = 'center';
                };

                if (typeof window.CulqiCheckout !== 'function' || typeof window.Culqi3DS?.initAuthentication !== 'function') {
                    showError('No pudimos cargar el formulario de Culqi. Revisa tu conexión y recarga la página.');
                    return;
                }

                const culqi3ds = window.Culqi3DS;
                culqi3ds.publicKey = config.publicKey;
                culqi3ds.options = { showModal: false, showLoading: true, showIcon: true, closeModalAction: () => {} };
                // Huella del dispositivo para el motor de fraude; sin ella se puede pagar igual.
                const device = Promise.race([
                    Promise.resolve().then(() => culqi3ds.generateDevice()).catch(() => null),
                    new Promise((resolve) => setTimeout(() => resolve(null), 5000)),
                ]);

                // Cobro en curso ({token, email, device_id}); los dos envíos llevan el mismo token y la misma huella.
                let payment = null;
                let authenticating = false;

                const finish = () => {
                    payment = null;
                    authenticating = false;
                    culqi3ds.reset();
                    setBusy(false);
                };

                const charge = async (authentication = null) => {
                    let response;
                    let data;
                    try {
                        response = await fetch(config.chargeUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                            body: JSON.stringify({ ...payment, authentication }),
                        });
                        data = await response.json();
                    } catch (error) {
                        finish();
                        askToCheck('Se perdió la conexión al pagar. Comprueba el estado de tu pago antes de intentar de nuevo.');
                        return;
                    }

                    if (response.ok && data.redirect) {
                        window.location.href = data.redirect;
                        return;
                    }
                    if (response.ok && data.review) {
                        authenticating = true;
                        culqi3ds.settings = {
                            charge: { totalAmount: config.amount, returnUrl: config.returnUrl, currency: 'PEN' },
                            card: { email: payment.email || config.email },
                        };
                        Promise.resolve(culqi3ds.initAuthentication(payment.token)).catch((error) => {
                            console.error('Culqi 3DS', error);
                            finish();
                            showError('No pudimos abrir la verificación de tu banco. No se hizo ningún cobro; inténtalo de nuevo.');
                        });
                        return;
                    }

                    finish();
                    if (response.status === 409 || response.status >= 500) {
                        askToCheck(data.message && response.status === 409 ? data.message : 'No pudimos confirmar el resultado de tu pago. Compruébalo antes de intentar de nuevo.', data.check);
                        return;
                    }
                    showError({ 419: 'Tu sesión venció. Recarga la página para pagar.', 429: 'Hiciste muchos intentos seguidos. Espera un minuto y vuelve a intentar.' }[response.status]
                        || data.message || 'No pudimos procesar el pago. Inténtalo de nuevo.');
                };

                // Resultado de la autenticación con el banco.
                window.addEventListener('message', (event) => {
                    if (event.origin !== window.location.origin || ! authenticating || ! event.data) {
                        return;
                    }
                    const { parameters3DS, error } = event.data;
                    if (parameters3DS) {
                        authenticating = false;
                        const { eci, xid, cavv, protocolVersion, directoryServerTransactionId } = parameters3DS;
                        charge({ eci, xid, cavv, protocolVersion, directoryServerTransactionId });
                    } else if (error) {
                        console.error('Culqi 3DS', error);
                        finish();
                        showError('Tu banco no pudo verificar la tarjeta. No se hizo ningún cobro; inténtalo de nuevo o usa otra tarjeta.');
                    }
                });

                const methods = { tarjeta: true, yape: true, billetera: false, bancaMovil: false, agente: false, cuotealo: false };
                const checkout = new window.CulqiCheckout(config.publicKey, {
                    settings: { title: 'Overshark', currency: 'PEN', amount: config.amount },
                    client: config.email ? { email: config.email } : {},
                    options: { lang: 'es', installments: false, modal: true, paymentMethods: methods, paymentMethodsSort: ['tarjeta', 'yape'] },
                    appearance: {
                        theme: 'default',
                        menuType: 'sidebar',
                        defaultStyle: { bannerColor: '#171515', buttonBackground: '#171515', menuColor: '#171515', linksColor: '#171515', buttonTextColor: '#ffffff', priceColor: '#171515' },
                    },
                });
                checkout.culqi = async () => {
                    if (checkout.token) {
                        const { id, email } = checkout.token;
                        checkout.close();
                        if (payment) {
                            return;
                        }
                        payment = { token: id, email: email || config.email || null, device_id: null };
                        setBusy(true);
                        payment.device_id = await device;
                        charge();
                    } else if (checkout.error) {
                        // El formulario de Culqi ya muestra el motivo; se repite aquí por si se cierra.
                        console.error('Culqi', checkout.error);
                        showError(checkout.error.user_message || 'No pudimos validar tus datos de pago. Revísalos e inténtalo de nuevo.');
                    }
                };

                payButton.addEventListener('click', () => {
                    errorBox.classList.add('hidden');
                    checkout.open();
                });
                payButton.disabled = false;
            })();
        </script>
    @endif
@endsection
