@extends('web.checkout.layout', ['step' => 3])

{{--
    09 · Pago con QR (Figma «11 · Flujo del cliente», 954:48192): el QR de Yape/Plin (o la cuenta, para transferencia) del
    medio elegido en Admin → Medios de pago, con el monto, la referencia del pedido y cuánto falta para que venza la
    reserva. «Ya pagué» deja el pedido «En verificación» (web.checkout.reported); el equipo confirma en Admin → Pedidos.
--}}

@section('title', 'Paga tu pedido | Overshark')

@push('head')
    @vite('resources/js/checkout.js')
@endpush

@php
    $money = fn ($amount) => 'S/ '.number_format((float) $amount, 2);
    $qr = $method?->qrImageUrl();
    $isDeposit = $order->isCashOnDelivery() && (float) $order->separo > 0;
    $minutes = (int) config('services.payments.wait_minutes', 30);
@endphp

@section('checkout')
    @if (\App\Support\CampaignRemate::active() !== null)<div class="ckf mb-5">@include('web.partials.campaign-trust')</div>@endif
    <div class="grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_400px]">
        <div class="flex min-w-0 flex-col gap-5">
            <h1 class="text-[30px] font-extrabold uppercase leading-none md:text-[36px]">{{ $qr ? 'Paga con Yape, Plin o QR' : 'Paga con transferencia' }}</h1>
            <p class="text-[15px] text-[#5f5c57]">
                {{ $qr ? 'Escanea el código desde tu app de pago.' : 'Transfiere desde tu banco o billetera a esta cuenta.' }} Al terminar, vuelve aquí y toca «Ya pagué».
            </p>

            <section class="flex flex-col gap-6 bg-[#f3f1ec] p-5 sm:flex-row sm:items-center sm:p-8" aria-label="Datos para pagar">
                @if ($qr)
                    <img src="{{ $qr }}" alt="Código QR para pagar a {{ $method->titular ?: 'Overshark' }}" class="size-[240px] shrink-0 self-center border border-[#dedbd3] bg-white object-contain p-3">
                @endif
                <div class="flex min-w-0 flex-col items-start gap-3">
                    <p class="text-[12px] font-bold uppercase tracking-[0.48px] text-[#5f5c57]">{{ $isDeposit ? 'Adelanto para separar tu pedido' : 'Pago de tu pedido' }}</p>
                    <p class="text-[44px] font-extrabold leading-none">{{ $money($order->pago_monto) }}</p>
                    <p class="text-[14px] text-[#5f5c57]">Pedido {{ $order->displayNumber() }}@if ($method?->titular) · A nombre de {{ $method->titular }}@endif</p>
                    @if ($method?->numero)
                        <p class="flex flex-wrap items-center gap-2 text-[15px]">
                            <span>{{ $method->name }}:</span> <strong class="text-[18px] tracking-[0.5px]">{{ $method->numero }}</strong>
                            <button type="button" class="os-focus text-[13px] font-extrabold text-[#9e1610] underline" data-ck-copy="{{ $method->numero }}">Copiar</button>
                        </p>
                        <p class="text-[13px] text-[#5f5c57]">Referencia: <strong>{{ $order->displayNumber() }}</strong></p>
                    @endif
                    @if ($order->pago_qr_expira)
                        <p class="bg-[#fff1d6] px-3.5 py-2.5 text-[14px] font-bold text-[#8a5a00]" role="timer">
                            ⏱ Este código vence en <span data-ck-countdown="{{ $order->pago_qr_expira->toIso8601String() }}">{{ max(0, now()->diffInMinutes($order->pago_qr_expira, false)) }}:00</span>
                        </p>
                    @endif
                    <div class="flex flex-wrap gap-3">
                        @if ($qr)
                            <a href="{{ $qr }}" download="qr-{{ $order->displayNumber() }}" class="os-focus inline-flex h-12 items-center border-[1.5px] border-[#171515] bg-white px-7 text-[13px] font-extrabold uppercase tracking-[0.52px]">Guardar QR</a>
                        @endif
                    </div>
                </div>
            </section>

            <form method="POST" action="{{ route('web.checkout.reported', $order) }}">
                @csrf
                <button type="submit" class="os-focus h-12 w-full bg-[#171515] text-[13px] font-extrabold uppercase tracking-[0.52px] text-white transition hover:bg-[#2e2a2b]">Ya pagué</button>
            </form>

            @if ($whatsappUrl)
                <p class="text-[13px] text-[#5f5c57]">¿Prefieres otro medio o quieres enviarnos la constancia? <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="font-bold text-[#9e1610] underline">Escríbenos por WhatsApp</a>.</p>
            @endif
            <p class="text-[13px] text-[#5f5c57]">El pedido queda separado por {{ $minutes }} minutos mientras pagas. Después de tocar «Ya pagué», validamos tu pago.</p>
        </div>

        @component('web.checkout.partials.summary', ['order' => $order])
        @endcomponent
    </div>
@endsection
