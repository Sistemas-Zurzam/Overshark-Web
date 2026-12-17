@extends('web.checkout.layout', ['step' => ($paid || $depositPaid || $order->statusName() === \App\Support\Checkout::STATUS_COD) ? 4 : 3])

{{--
    Estado del pedido (Figma «11 · Flujo del cliente»):
    - 09b · Pendiente de verificación: la clienta avisó «Ya pagué» por Yape/Plin o transferencia; el equipo confirma.
    - 10 · Pedido confirmado: pagado, adelanto pagado o contraentrega, con «¿Te faltó algo?».
    - Falta tu pago (tarjeta / Mercado Pago / QR sin avisar) y Cancelado.
    Pendiente no es aprobado: solo el estado del servidor lo cambia.
--}}

@section('title', ($paid || $depositPaid ? 'Pedido confirmado' : ($verifying ? 'Verificando tu pago' : ($awaitingPayment ? 'Falta tu pago' : 'Tu pedido'))).' | Overshark')

@php
    $money = fn ($amount) => 'S/ '.number_format((float) $amount, 2);
    $cashOnDelivery = $order->isCashOnDelivery();
    $cod = $order->statusName() === \App\Support\Checkout::STATUS_COD;
    $confirmed = $paid || $depositPaid || $cod;
    $wallet = ! in_array($order->payment_gateway, \App\Models\Admin\PaymentGateway::PROVIDERS, true);
    $whatsappUrl = \App\Models\BrandSetting::current()->whatsappUrl();
    $paidNow = (float) $order->pago_monto;
    $balance = max(0, (float) $order->precio_total - ($confirmed && ! $cod ? $paidNow : 0));
    $firstName = \Illuminate\Support\Str::of((string) $order->cliente_name)->explode(' ')->first();
    $methodName = \Illuminate\Support\Str::of((string) $order->metodo_pago_nombre)->afterLast('con ')->trim();
    $phone = preg_replace('/(\d{3})(\d{3})(\d{3})/', '$1 $2 $3', (string) $order->cliente_cel);
    $btn = 'os-focus inline-flex h-12 items-center justify-center px-7 text-[13px] font-extrabold uppercase tracking-[0.52px] whitespace-nowrap transition';
    $btnPrimary = $btn.' bg-[#171515] text-white hover:bg-[#2e2a2b]';
    $btnSecondary = $btn.' border-[1.5px] border-[#171515] bg-white text-[#171515] hover:bg-[#f3f1ec]';
    $deliveryTitle = match ($order->entrega) {
        'agencia' => 'Agencia Shalom · 2 a 4 días hábiles',
        \App\Support\Shipping::PICKUP => 'Recojo en almacén',
        default => 'Lima · 2 a 3 días hábiles',
    };
    $deliveryDetail = match ($order->entrega) {
        'agencia' => (string) $order->agencia,
        \App\Support\Shipping::PICKUP => trim(\App\Support\Shipping::pickupAddress().' · Te avisamos por WhatsApp cuando esté listo para recoger.', ' ·'),
        default => (string) $order->direccion,
    };
@endphp

@section('checkout')
    @if ($thanks ?? false)
        {{-- Gracias (/checkout/pedido/{numero}/gracias): la misma página de estado, con el saludo de compra. --}}
        <p class="text-center text-[12px] font-extrabold uppercase tracking-[1.4px] text-[#127a4b]">Pedido {{ $order->displayNumber() }}</p>
        <h1 class="text-center text-[28px] font-extrabold uppercase leading-tight md:text-[36px]">¡Gracias por tu compra!</h1>
    @endif
    <div class="grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_400px]">
        <div class="flex min-w-0 flex-col gap-5">
            @if ($awaitingPayment)
                {{-- Falta el pago: QR sin avisar, o tarjeta / Mercado Pago sin terminar --}}
                <section class="flex flex-col items-start gap-4 bg-[#f3f1ec] p-6 sm:p-10">
                    <p class="bg-[#fff1d6] px-3 py-1.5 text-[12px] font-extrabold uppercase text-[#8a5a00]">Falta tu pago</p>
                    <h1 class="text-[28px] font-extrabold uppercase leading-tight md:text-[36px]">Paga {{ $money($paidNow) }} para confirmar</h1>
                    <p class="text-[15px] text-[#5f5c57]">Tu pedido {{ $order->displayNumber() }} queda separado hasta las {{ $order->pago_qr_expira?->timezone('America/Lima')->format('H:i') }}. Si el tiempo termina sin pago, se cancela y puedes volver a comprar.</p>
                    @error('payment')<p class="bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#b42318]" role="alert">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-3">
                        @if ($wallet)
                            <a href="{{ route('web.checkout.qr', $order) }}" class="{{ $btnPrimary }}">Ver el QR para pagar</a>
                        @else
                            <a href="{{ route('web.checkout.pay', $order) }}" class="{{ $btnPrimary }}">{{ $order->payment_gateway === 'mercadopago' ? 'Pagar con Mercado Pago' : 'Continuar con el pago' }}</a>
                            <a href="{{ in_array($order->payment_gateway, ['culqi', 'mercadopago'], true) ? route('web.checkout.done', [$order, 'verificar' => 1]) : route('web.checkout.done', $order) }}" class="{{ $btnSecondary }}">Ya pagué · actualizar</a>
                        @endif
                    </div>
                </section>
            @elseif ($cancelled)
                <section class="flex flex-col items-start gap-4 bg-[#f3f1ec] p-6 sm:p-10">
                    <h1 class="text-[28px] font-extrabold uppercase md:text-[36px]">Pedido cancelado</h1>
                    <p class="text-[15px] text-[#5f5c57]">El pedido {{ $order->displayNumber() }} se canceló{{ $order->pago_qr_expira ? ' porque el tiempo para pagar terminó' : '' }}. Si ya te cobraron, escríbenos y lo resolvemos.</p>
                    <div class="flex flex-wrap gap-3">
                        @if ($statusCampaign = \App\Support\CampaignRemate::active())
                            <a href="{{ route('web.campaign', $statusCampaign->slug) }}" class="{{ $btnPrimary }}">Volver a mi combo</a>
                        @else
                            <a href="{{ route('web.home') }}" class="{{ $btnPrimary }}">Volver a la tienda</a>
                        @endif
                        @if ($whatsappUrl)<a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">Escribir por WhatsApp</a>@endif
                    </div>
                </section>
            @elseif ($confirmed)
                {{-- 10 · Pedido confirmado --}}
                <section class="flex flex-col items-start gap-4 bg-[#171515] p-6 text-white sm:p-10">
                    <p class="bg-[#127a4b] px-3 py-1.5 text-[12px] font-extrabold uppercase">✓ Pedido confirmado</p>
                    <h1 class="text-[28px] font-extrabold uppercase leading-tight md:text-[36px]">¡Gracias, {{ $firstName }}! Ya estamos preparando tu pedido</h1>
                    <p class="text-[15px] text-[#dedbd3]">Pedido {{ $order->displayNumber() }} · Te enviamos el detalle {{ $order->email ? 'por correo' : 'por WhatsApp' }}.</p>
                </section>
                <div class="grid gap-6 sm:grid-cols-3">
                    <div class="flex flex-col gap-1.5 bg-[#f3f1ec] p-5">
                        <p class="text-[12px] font-bold uppercase text-[#5f5c57]">Entrega</p>
                        <p class="text-[17px] font-extrabold">{{ $deliveryTitle }}</p>
                        <p class="text-[13px] text-[#5f5c57]">{{ $deliveryDetail }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5 bg-[#f3f1ec] p-5">
                        <p class="text-[12px] font-bold uppercase text-[#5f5c57]">{{ $cod ? 'Pagas' : 'Pagaste' }}</p>
                        <p class="text-[17px] font-extrabold">{{ $cod ? 'Al recibir' : $money($paidNow).($depositPaid ? ' de adelanto' : '') }}</p>
                        <p class="text-[13px] text-[#5f5c57]">{{ $cod ? 'Efectivo, Yape o Plin al recibir' : $methodName.' · verificado' }}</p>
                    </div>
                    <div class="flex flex-col gap-1.5 bg-[#f3f1ec] p-5">
                        <p class="text-[12px] font-bold uppercase text-[#5f5c57]">Pagas al recibir</p>
                        <p class="text-[17px] font-extrabold">{{ $balance > 0 ? $money($balance) : 'Nada' }}</p>
                        <p class="text-[13px] text-[#5f5c57]">{{ $balance > 0 ? 'Efectivo, Yape o Plin al motorizado' : 'Tu pedido ya está pagado' }}</p>
                    </div>
                </div>

                {{-- ¿Te faltó algo?: prendas con stock de la tienda que no están en el pedido (hoja rápida para un nuevo pedido) --}}
                @php
                    $ordered = collect($order->productos_json ?? [])->pluck('producto')->filter()->map(fn ($name) => mb_strtoupper(trim((string) $name)))->all();
                    $upsell = \App\Support\ProductCards::make(
                        \App\Models\Admin\Producto::query()
                            ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
                            ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->withColorPhoto()
                            ->when($ordered !== [], fn ($query) => $query->whereNotIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(name))'), $ordered))
                            ->groupBy('zazu_company_id', 'name')->orderByDesc('total_stock')->limit(3)->get(),
                        asset('images/default-hero-banner.png'),
                    );
                @endphp
                {{-- En la campaña no se ofrecen prendas de la tienda: el enlace es solo para comprar la campaña. --}}
                @if ($upsell->isNotEmpty() && ! \App\Support\CampaignRemate::active())
                    <h2 class="mt-2 text-[24px] font-extrabold uppercase md:text-[28px]">¿Te faltó algo?</h2>
                    <p class="-mt-2 text-[15px] text-[#5f5c57]">Agrégalo a un nuevo pedido; si va a la misma dirección, te escribimos para coordinar el envío.</p>
                    <div class="grid grid-cols-2 gap-6 sm:grid-cols-3">
                        @foreach ($upsell as $product)
                            @include('web.partials.hh-product-card', ['product' => $product, 'photoClass' => 'aspect-[250/390]'])
                        @endforeach
                    </div>
                @endif
                <div class="flex flex-wrap gap-3">
                    @if ($statusCampaign = \App\Support\CampaignRemate::active())
                        <a href="{{ route('web.campaign', $statusCampaign->slug) }}" class="{{ $btnPrimary }}">Comprar otro combo</a>
                    @else
                        <a href="{{ route('web.home') }}" class="{{ $btnPrimary }}">Seguir comprando</a>
                    @endif
                    @if ($whatsappUrl)<a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">Seguir mi pedido por WhatsApp</a>@endif
                </div>
            @else
                {{-- 09b · Pendiente de verificación (o pedido recibido a la espera de revisión) --}}
                <section class="flex flex-col items-start gap-4 bg-[#f3f1ec] p-6 sm:p-10">
                    <p class="bg-[#fff1d6] px-3 py-1.5 text-[12px] font-extrabold uppercase text-[#8a5a00]">En verificación</p>
                    <h1 class="text-[28px] font-extrabold uppercase leading-tight md:text-[36px]">Recibimos tu aviso de pago</h1>
                    <p class="max-w-[720px] text-[16px] text-[#5f5c57]">Estamos verificando tu {{ $cashOnDelivery ? 'adelanto' : 'pago' }} de {{ $money($paidNow) }}. Te escribimos por WhatsApp al {{ $phone }} en menos de 30 minutos, en horario de {{ \App\Support\SiteContent::get('contacto.horario') ?: '9 a. m. a 8 p. m.' }}.</p>
                    <ol class="flex flex-col gap-4">
                        <li class="flex items-start gap-3"><span class="mt-0.5 size-6 shrink-0 rounded-full bg-[#127a4b]"></span><span><strong class="block text-[16px]">Pedido creado</strong><span class="text-[13px] text-[#5f5c57]">{{ $order->displayNumber() }} · {{ $order->created_at->timezone('America/Lima')->isToday() ? 'hoy' : $order->created_at->timezone('America/Lima')->format('d/m') }} {{ $order->created_at->timezone('America/Lima')->format('g:i a') }}</span></span></li>
                        <li class="flex items-start gap-3"><span class="mt-0.5 size-6 shrink-0 rounded-full bg-[#e8a73a]"></span><span><strong class="block text-[16px]">Pago en verificación</strong><span class="text-[13px] text-[#5f5c57]">{{ $cashOnDelivery ? 'Adelanto' : 'Pago' }} {{ $money($paidNow) }} con {{ $methodName ?: 'tu billetera' }}</span></span></li>
                        <li class="flex items-start gap-3"><span class="mt-0.5 size-6 shrink-0 rounded-full bg-[#dedbd3]"></span><span><strong class="block text-[16px]">Pedido confirmado</strong><span class="text-[13px] text-[#5f5c57]">Te avisamos y preparamos tu envío</span></span></li>
                    </ol>
                </section>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('web.checkout.done', $order) }}" class="{{ $btnPrimary }}">Ver estado del pedido</a>
                    @if ($whatsappUrl)<a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="{{ $btnSecondary }}">Escribir por WhatsApp</a>@endif
                </div>
                <p class="text-[13px] text-[#5f5c57]">No vuelvas a pagar. Si el pago no aparece, te escribimos para ayudarte.</p>
            @endif
        </div>

        @component('web.checkout.partials.summary', ['order' => $order])
            @if ($confirmed && $depositPaid)
                <p class="bg-[#fff1d6] px-3.5 py-3 text-[13px] font-bold text-[#8a5a00]">Adelanto {{ $money($paidNow) }} pagado · saldo {{ $money($balance) }} contra entrega</p>
            @elseif ($cod)
                <p class="bg-[#fff1d6] px-3.5 py-3 text-[13px] font-bold text-[#8a5a00]">Pagas {{ $money($order->precio_total) }} al recibir</p>
            @endif
        @endcomponent
    </div>
@endsection
