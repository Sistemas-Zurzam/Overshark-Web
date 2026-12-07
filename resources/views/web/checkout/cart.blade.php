@extends('layouts.web')

{{--
    06 · Carrito y 06b · Carrito vacío (Figma «11 · Flujo del cliente», 951:47819 / 951:48080). El precio sale de
    App\Support\CartPricing: combos que se aplican solos, ofertas cruzadas entre las 3 marcas y escalones por monto, todo
    configurable en Admin → Ofertas del carrito. Las ofertas y los avisos «Llevas 1 de 2» abren la hoja rápida para
    agregar sin salir del carrito.
--}}

@section('title', 'Tu pedido | Overshark')

@push('head')
    {{-- Campaña: la barra fija de abajo deja libre el botón de WhatsApp. --}}
    @if (\App\Support\CampaignRemate::active())
        <style>.os-wa { bottom: 96px !important; }</style>
    @endif
@endpush

@php
    // Campaña: el carrito es solo la lista de prendas; el resumen y el pago van en la pantalla siguiente.
    $inCampaign = \App\Support\CampaignRemate::active() !== null;
    $title = fn ($text) => \App\Support\ProductName::title((string) $text);
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $btn = 'os-focus inline-flex h-12 items-center justify-center px-7 text-[13px] font-extrabold uppercase tracking-[0.52px] whitespace-nowrap transition';
    $btnPrimary = $btn.' bg-[#171515] text-white hover:bg-[#2e2a2b]';
    $btnSecondary = $btn.' border-[1.5px] border-[#171515] bg-white text-[#171515] hover:bg-[#f3f1ec]';
    $lineTotals = $pricing['line_totals'] ?? [];
    $crossSell = $items->isEmpty() ? [] : \App\Support\CartPricing::crossSell($pricing);
    $freeFrom = \App\Support\Shipping::freeFrom();
    $freeShipping = $freeFrom > 0 && $net >= $freeFrom;
    $sizeRank = fn (string $size) => array_search(mb_strtoupper($size), ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL'], true) ?: (is_numeric($size) ? 100 + (int) $size : 99);

    // Colores y tallas con stock de cada prenda del carrito, para los selectores de la línea.
    $options = [];
    foreach ($items as $key => $item) {
        if (($item['kind'] ?? null) === 'combo') {
            continue;
        }
        $current = \App\Models\Admin\Producto::query()->find($item['variant_id'] ?? 0);
        if (! $current) {
            continue;
        }
        $options[$key] = \App\Models\Admin\Producto::query()
            ->where('name', $current->name)
            ->when($current->zazu_company_id !== null, fn ($query) => $query->where('zazu_company_id', $current->zazu_company_id))
            ->inStore()->where('price', '>', 0)->where('stock', '>', 0)
            ->get(['color', 'talla'])
            ->groupBy('color')
            ->map(fn ($rows) => $rows->pluck('talla')->filter()->unique()->sortBy($sizeRank)->values())
            ->all();
        $options[$key]['__brand'] = \App\Support\CartPricing::brandLabel($current);
    }
@endphp

@section('content')
    <div class="bg-white font-['Manrope',sans-serif] text-[#171515]">
        @if ($items->isEmpty())
            {{-- 06b · Carrito vacío --}}
            <section class="mx-auto flex max-w-[1240px] flex-col items-center gap-4 px-6 py-24 text-center md:py-[120px]" aria-labelledby="cart-title">
                <h1 id="cart-title" class="text-[28px] font-extrabold uppercase leading-tight md:text-[36px]">Tu carrito está vacío</h1>
                @if ($campaign = \App\Support\CampaignRemate::active())
                    {{-- En la campaña, el carrito vacío solo lleva de vuelta a su combo. --}}
                    <p class="text-[16px] text-[#5f5c57] md:text-[17px]">Arma tu combo para empezar.</p>
                    <div class="flex flex-wrap justify-center gap-3">
                        <a href="{{ route('web.campaign', $campaign->slug) }}" class="{{ $btnPrimary }}">Volver a mi combo</a>
                    </div>
                @else
                    <p class="text-[16px] text-[#5f5c57] md:text-[17px]">Elige tus prendas o arma un combo para empezar.</p>
                    <div class="flex flex-wrap justify-center gap-3">
                        <a href="{{ route('web.combos.index') }}" class="{{ $btnPrimary }}">Ver ofertas</a>
                        <a href="{{ route('web.products.search') }}" class="{{ $btnSecondary }}">Ver catálogo</a>
                    </div>
                @endif
            </section>
        @else
            <div class="mx-auto flex max-w-[1440px] flex-col gap-8 px-4 pb-24 pt-8 sm:px-6 lg:px-[100px] lg:pt-10">
                {{-- En la campaña no hay pasos 01–04: todo el pago va en una sola pantalla. --}}
                @unless (\App\Support\CampaignRemate::active())
                    @include('web.checkout.partials.steps', ['step' => 1])
                @endunless

                @unless ($inCampaign)
                    <h1 class="text-[28px] font-extrabold uppercase leading-none md:text-[36px]">Tu pedido</h1>
                @endunless

                <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_400px] lg:gap-10">
                    <section class="flex min-w-0 flex-col gap-4" aria-label="Prendas de tu pedido">
                        @if ($errors->any())
                            <p class="bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#a3261c]" role="alert">{{ $errors->first() }}</p>
                        @elseif (session('cart_notice'))
                            <p class="bg-[#fff6e0] px-4 py-3 text-[14px] font-bold text-[#8a5a00]" role="status">{{ session('cart_notice') }}</p>
                        @endif
                        @foreach ($priceChanges as $change)
                            <p class="bg-[#fff6e0] px-4 py-3 text-[14px] font-bold text-[#8a5a00]" role="status">{{ $change }}</p>
                        @endforeach

                        {{-- Combos y ofertas que el carrito ya aplicó --}}
                        @foreach (collect($adjustments)->whereIn('type', ['combo', 'oferta']) as $adjustment)
                            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 bg-[#e7f4ec] px-4 py-3.5 text-[14px] font-extrabold text-[#127a4b]">
                                <span class="min-w-0 flex-1">✓ {{ $adjustment['type'] === 'combo' ? 'Combo aplicado' : 'Oferta aplicada' }}: {{ $adjustment['label'] }}</span>
                                <span class="shrink-0">Ahorras {{ $money($adjustment['amount']) }}</span>
                            </p>
                        @endforeach

                        {{-- Líneas --}}
                        @foreach ($items as $key => $item)
                            @php
                                $isCombo = ($item['kind'] ?? null) === 'combo';
                                $qty = (int) ($item['qty'] ?? 1);
                                $unit = (float) ($item['price'] ?? 0);
                                $lineRegular = $unit * $qty;
                                $lineNet = (float) ($lineTotals[(string) $key] ?? $lineRegular);
                                $colorOptions = $options[$key] ?? [];
                                $brand = $colorOptions['__brand'] ?? 'Overshark';
                                unset($colorOptions['__brand']);
                            @endphp
                            <article class="flex gap-4 bg-[#f3f1ec] p-4">
                                <img src="{{ $item['image'] ?? asset('images/default-hero-banner.png') }}" alt="" class="h-[116px] w-[88px] shrink-0 bg-white object-cover">
                                <div class="flex min-w-0 flex-1 flex-col gap-2.5">
                                    <div class="flex items-start gap-2">
                                        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                            <p class="text-[11px] font-bold uppercase tracking-[0.44px] text-[#5f5c57]">{{ $isCombo ? 'Combo' : $brand }}</p>
                                            <h2 class="text-[16px] font-extrabold">{{ $isCombo ? ($item['producto'] ?? 'Combo') : $title($item['producto'] ?? 'Producto') }}</h2>
                                        </div>
                                        <form method="POST" action="{{ $isCombo ? route('web.cart.combo.destroy', $key) : route('web.cart.destroy', $item['variant_id']) }}">
                                            @csrf @method('DELETE')
                                            <input type="hidden" name="stay" value="1">
                                            <button type="submit" class="os-focus text-[13px] font-bold text-[#9e1610] underline hover:text-[#a3261c]">Quitar</button>
                                        </form>
                                    </div>

                                    @if ($isCombo)
                                        <ul class="flex flex-col gap-0.5 text-[13px] text-[#5f5c57]">
                                            @foreach ($item['selections'] ?? [] as $selection)
                                                <li>{{ $title($selection['producto'] ?? '') }} · {{ $title($selection['color'] ?? '') }} · Talla {{ $selection['talla'] ?? '-' }}</li>
                                            @endforeach
                                        </ul>
                                    @elseif ($colorOptions !== [])
                                        {{-- Color y talla: al cambiarlos se cambia la prenda por esa variante (misma cantidad). --}}
                                        <form method="POST" action="{{ route('web.cart.variant', $item['variant_id']) }}" class="flex flex-wrap gap-2" data-cart-variant data-sizes='@json($colorOptions)'>
                                            @csrf @method('PATCH')
                                            <label class="relative">
                                                <span class="sr-only">Color</span>
                                                <select name="color" data-cart-color class="os-focus h-[46px] appearance-none border-[1.5px] border-[#dedbd3] bg-white py-0 pl-3.5 pr-8 text-[14px] font-bold">
                                                    @foreach (array_keys($colorOptions) as $color)
                                                        <option value="{{ $color }}" @selected($color === ($item['color'] ?? null))>{{ $title($color) }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[12px] text-[#5f5c57]" aria-hidden="true">▾</span>
                                            </label>
                                            <label class="relative">
                                                <span class="sr-only">Talla</span>
                                                <select name="talla" data-cart-size class="os-focus h-[46px] appearance-none border-[1.5px] border-[#dedbd3] bg-white py-0 pl-3.5 pr-8 text-[14px] font-bold">
                                                    @foreach ($colorOptions[$item['color']] ?? [] as $size)
                                                        <option value="{{ $size }}" @selected($size === ($item['talla'] ?? null))>Talla {{ $size }}</option>
                                                    @endforeach
                                                </select>
                                                <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[12px] text-[#5f5c57]" aria-hidden="true">▾</span>
                                            </label>
                                            <noscript><button type="submit" class="text-[13px] font-bold underline">Cambiar</button></noscript>
                                        </form>
                                    @else
                                        <p class="text-[13px] text-[#5f5c57]">{{ $title($item['color'] ?? '') }} · Talla {{ $item['talla'] ?? '-' }}</p>
                                    @endif

                                    <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-3">
                                        @if ($isCombo)
                                            <span class="text-[14px] font-bold">{{ $qty }} {{ $qty === 1 ? 'combo' : 'combos' }}</span>
                                        @else
                                            <div class="flex h-12 w-[138px] items-center border-[1.5px] border-[#dedbd3] bg-white">
                                                <form method="POST" action="{{ route('web.cart.update', $item['variant_id']) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="action" value="decrement"><input type="hidden" name="stay" value="1">
                                                    <button type="submit" class="os-focus grid size-[45px] place-items-center text-[20px] font-extrabold hover:bg-[#f3f1ec]" aria-label="Quitar una unidad">−</button>
                                                </form>
                                                <span class="w-10 text-center text-[15px] font-extrabold" aria-label="Cantidad">{{ $qty }}</span>
                                                <form method="POST" action="{{ route('web.cart.update', $item['variant_id']) }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="action" value="increment"><input type="hidden" name="stay" value="1">
                                                    <button type="submit" class="os-focus grid size-[45px] place-items-center text-[20px] font-extrabold hover:bg-[#f3f1ec]" aria-label="Agregar una unidad">+</button>
                                                </form>
                                            </div>
                                        @endif
                                        <div class="flex min-w-[6.5rem] flex-1 flex-col items-end gap-0.5 text-right">
                                            @if (! $isCombo && ! empty($item['regular_price']) && (float) $item['regular_price'] > $unit)
                                                {{-- Promoción por horas (Admin → Promociones): precio regular tachado. --}}
                                                <span class="text-[12px] font-extrabold uppercase text-[#b42318]">Oferta · <s class="font-medium text-[#5f5c57]">{{ $money((float) $item['regular_price']) }}</s></span>
                                            @endif
                                            <span class="text-[13px] text-[#5f5c57]">{{ $money($unit) }} c/u</span>
                                            @if ($lineNet < $lineRegular - 0.009 && ! collect($adjustments)->contains('type', 'combo'))
                                                <span class="text-[13px] text-[#5f5c57] line-through">{{ $money($lineRegular) }}</span>
                                                <span class="text-[17px] font-extrabold text-[#127a4b]">{{ $money($lineNet) }}</span>
                                            @else
                                                <span class="text-[17px] font-extrabold">{{ $money($lineRegular) }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach

                        {{-- «Llevas 1 de 2 Mom Jeans»: completa el combo sin salir del carrito --}}
                        @foreach (\App\Support\CampaignRemate::active() ? [] : $pricing['nudges'] as $nudge)
                            <div class="flex flex-col items-start gap-2.5 border-2 border-[#171515] bg-[#f3f1ec] p-5">
                                <p class="text-[17px] font-extrabold">{{ $nudge['title'] }}</p>
                                <p class="text-[15px]">{{ $nudge['text'] }}</p>
                                <div class="h-1.5 w-full bg-white" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $nudge['size'] }}" aria-valuenow="{{ $nudge['have'] }}" aria-label="{{ $nudge['title'] }}">
                                    <div class="h-full bg-[#cc1f16]" style="width: {{ round($nudge['progress'] * 100) }}%"></div>
                                </div>
                                <button type="button" class="{{ $btnPrimary }}" data-quick-add="{{ $nudge['product_id'] }}" data-quick-reload>Quiero esta oferta</button>
                            </div>
                        @endforeach

                        {{-- Oferta exclusiva por tu compra: ofertas cruzadas y prendas de las 3 marcas --}}
                        @if ($crossSell !== [] && ! \App\Support\CampaignRemate::active())
                            <h2 class="mt-2 text-[20px] font-extrabold uppercase">Oferta exclusiva por tu compra</h2>
                            <div class="grid gap-4 sm:grid-cols-2">
                                @foreach ($crossSell as $card)
                                    <div class="flex items-center justify-between gap-3 rounded-[10px] border border-[#d9e3ed] bg-white px-2.5 py-3">
                                        <button type="button" class="os-focus flex min-w-0 items-center gap-4 text-left" data-quick-add="{{ $card['product']->id }}" data-quick-reload>
                                            <img src="{{ $card['product']->display_image ?? asset('images/default-hero-banner.png') }}" alt="" class="h-[72px] w-14 shrink-0 rounded-lg bg-[#f3f1ec] object-cover">
                                            <span class="flex min-w-0 flex-col gap-1.5 font-bold">
                                                <span class="text-[10px] uppercase text-[#545966]">{{ $card['brand'] }}</span>
                                                <span class="text-[13px]">{{ $title($card['product']->name) }}</span>
                                                <span class="text-[13px]">
                                                    @if ($card['offer_price'] !== null && $card['offer_price'] < $card['price'])
                                                        <span class="text-[#127a4b]">{{ $money($card['offer_price']) }}</span>
                                                        <span class="ml-1 font-medium text-[#5f5c57] line-through">{{ $money($card['price']) }}</span>
                                                    @else
                                                        {{ $money($card['price']) }}
                                                    @endif
                                                </span>
                                                @if ($card['label'])<span class="text-[11px] font-extrabold text-[#9e1610]">{{ $card['label'] }}</span>@endif
                                            </span>
                                        </button>
                                        <button type="button" class="os-focus h-10 shrink-0 rounded-lg bg-[#171515] px-3 text-[13px] font-bold text-white hover:bg-[#2e2a2b]" data-quick-add="{{ $card['product']->id }}" data-quick-reload>Agregar</button>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        {{-- Siguiente meta por monto (Admin → Ofertas del carrito) --}}
                        @if ($pricing['next_tier'])
                            <div class="flex flex-col gap-2 bg-[#f3f1ec] px-4 py-3.5">
                                <p class="text-[14px] font-bold">{{ $pricing['next_tier']['text'] }}</p>
                                <div class="h-1.5 w-full bg-white"><div class="h-full bg-[#cc1f16]" style="width: {{ round($pricing['next_tier']['progress'] * 100) }}%"></div></div>
                            </div>
                        @elseif (! $inCampaign)
                            <p class="bg-[#f3f1ec] px-4 py-3.5 text-[14px] font-bold">{{ $freeShipping ? 'Tu envío es gratis.' : 'Aprovecha tu envío: el costo no cambia si agregas más prendas.' }}</p>
                        @endif
                    </section>

                    {{-- Resumen --}}
                    @unless ($inCampaign)
                    <aside class="flex flex-col gap-3.5 bg-[#f3f1ec] p-6 lg:sticky lg:top-[calc(var(--header-h,108px)+16px)]" aria-label="Resumen del pedido">
                        <h2 class="text-[20px] font-extrabold uppercase">Resumen</h2>
                        <p class="flex gap-2 text-[15px]"><span class="flex-1">Subtotal ({{ $units }} {{ $units === 1 ? 'prenda' : 'prendas' }})</span><span class="font-bold">{{ $money($subtotal) }}</span></p>
                        @foreach ($adjustments as $adjustment)
                            <p class="flex gap-2 text-[15px] text-[#127a4b]"><span class="flex-1">{{ $adjustment['label'] }}</span><span class="whitespace-nowrap font-bold">− {{ $money($adjustment['amount']) }}</span></p>
                        @endforeach
                        <p class="flex gap-2 text-[13px] text-[#5f5c57]">
                            <span class="flex-1">Envío</span>
                            <span class="font-bold">{{ $freeShipping ? 'Gratis' : 'Desde '.\App\Support\SiteContent::money(\App\Support\Shipping::cheapest()).' o recojo gratis' }}</span>
                        </p>
                        <span class="h-px w-full bg-[#dedbd3]"></span>
                        <p class="flex gap-2 text-[20px] font-extrabold"><span class="flex-1">{{ $freeShipping ? 'Total' : 'Total sin envío' }}</span><span>{{ $money($net) }}</span></p>
                        <a href="{{ route('web.checkout.personal') }}" class="{{ $btnPrimary }} w-full">Finalizar mi compra</a>
                        @if ($campaign = \App\Support\CampaignRemate::active())
                            <a href="{{ route('web.campaign', $campaign->slug) }}" class="{{ $btnSecondary }} w-full">Seguir con mi combo</a>
                        @else
                            <a href="{{ route('web.products.search') }}" class="{{ $btnSecondary }} w-full">Seguir comprando</a>
                        @endif
                        <p class="text-[13px] text-[#5f5c57]">Los combos se aplican solos con el mejor precio.</p>
                    </aside>
                    @endunless
                </div>

                {{-- Campaña (celular): total y botón fijos abajo, como el resto del pago. --}}
                @if ($inCampaign)
                    <div class="fixed inset-x-0 bottom-0 z-40 mx-auto flex max-w-[430px] items-center justify-between gap-3 border-t border-[#d8d3c8] bg-[#f6f3ec] px-4 pb-[calc(12px+env(safe-area-inset-bottom))] pt-3">
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-[0.6px] text-[#5e5a52]">Total</p>
                            <p class="font-[Anton,Impact,sans-serif] text-[26px] leading-none">S/ {{ number_format((float) $net, 2) }}</p>
                        </div>
                        <a href="{{ route('web.checkout.personal') }}" class="os-focus inline-flex h-12 min-w-[190px] items-center justify-center bg-[#171515] px-4 text-center text-[12px] font-extrabold uppercase leading-tight tracking-[0.6px] text-white">Finalizar mi compra</a>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
