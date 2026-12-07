{{--
    «TU PEDIDO» del checkout (Figma «07–10»): prendas con su foto y precio final, combos y ofertas aplicados, envío y total.
    Con $order (QR, verificación, confirmado) sale del pedido guardado; si no, del carrito (Checkout::summary(): $items,
    $pricing, $net, $shipping, $total). Con $shippingCosts (Datos y entrega), checkout.js recalcula envío y total al
    cambiar la entrega. $slot (opcional): nota bajo el total.
--}}
@php
    $title = fn ($text) => \App\Support\ProductName::title((string) $text);
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $order ??= null;
    if ($order) {
        $summaryLines = collect($order->productos_json ?? [])->map(fn (array $line) => [
            'image' => $line['imagen'] ?? null,
            'name' => ($line['tipo'] ?? '') === 'combo'
                ? ($line['producto'] ?? 'Combo').' · combo'
                : $title($line['producto'] ?? 'Prenda').' · '.$title($line['color'] ?? '').' · '.($line['talla'] ?? '').((int) ($line['cantidad'] ?? 1) > 1 ? ' × '.$line['cantidad'] : ''),
            'amount' => (float) ($line['total'] ?? (float) ($line['precio'] ?? 0) * (int) ($line['cantidad'] ?? 1)),
        ]);
        $summaryOffers = collect($order->ofertas ?? []);
        $summaryNet = (float) $order->subtotal;
        $summaryShipping = (float) $order->envio;
        $summaryTotal = (float) $order->precio_total;
        $summaryDelivery = $order->entrega;
    } else {
        $lineTotals = $pricing['line_totals'] ?? [];
        $summaryLines = collect($items)->map(fn (array $item, $key) => [
            'image' => \App\Support\CampaignRemate::isSurpriseGift($item) ? null : ($item['image'] ?? null),
            'name' => match (true) {
                ($item['kind'] ?? null) === 'combo' => ($item['producto'] ?? 'Combo').' · combo',
                \App\Support\CampaignRemate::isSurpriseGift($item) => \App\Support\CampaignRemate::surpriseGiftLabel($item),
                default => $title($item['producto'] ?? 'Prenda').' · '.$title($item['color'] ?? '').' · '.($item['talla'] ?? '').((int) ($item['qty'] ?? 1) > 1 ? ' × '.$item['qty'] : ''),
            },
            'amount' => (float) ($lineTotals[(string) $key] ?? (float) ($item['price'] ?? 0) * (int) ($item['qty'] ?? 1)),
        ]);
        $summaryOffers = collect($adjustments ?? []);
        $summaryNet = (float) ($net ?? $subtotal);
        $summaryShipping = $shipping;
        $summaryTotal = (float) $total;
        $summaryDelivery = session('checkout.customer.delivery');
    }
    $shippingLabel = match ($summaryDelivery) {
        'agencia' => 'Envío agencia Shalom',
        \App\Support\Shipping::PICKUP => 'Recojo en almacén',
        'domicilio' => 'Envío Lima',
        default => 'Envío',
    };
@endphp
<aside class="flex flex-col gap-3.5 bg-[#f3f1ec] p-6 font-['Manrope',sans-serif] text-[#171515] lg:sticky lg:top-6 lg:self-start" aria-labelledby="checkout-summary"
    @isset($shippingCosts) data-ck-summary data-subtotal="{{ $summaryNet }}" data-shipping-costs='@json($shippingCosts)' @endisset>
    <h2 id="checkout-summary" class="text-[20px] font-extrabold uppercase">Tu pedido</h2>
    @if (! empty($priceChanges))
        <div class="bg-[#fff6e0] px-4 py-3 text-[13px] text-[#8a5a00]" role="status">
            <p class="font-bold">Actualizamos precios de tu carrito:</p>
            @foreach ($priceChanges as $change)<p>{{ $change }}</p>@endforeach
        </div>
    @endif
    <ul class="flex flex-col gap-3.5">
        @foreach ($summaryLines as $line)
            <li class="flex items-center gap-3">
                <img src="{{ $line['image'] ?: asset('images/default-hero-banner.png') }}" alt="" class="h-16 w-12 shrink-0 bg-white object-cover">
                <p class="min-w-0 flex-1 text-[14px] font-bold">{{ $line['name'] }}</p>
                <p class="shrink-0 text-[14px] font-bold">{{ $money($line['amount']) }}</p>
            </li>
        @endforeach
    </ul>
    <span class="h-px w-full bg-[#dedbd3]"></span>
    @if ($order)
        <p class="flex gap-2 text-[15px]"><span class="flex-1">Pedido</span><span class="font-bold">{{ $order->displayNumber() }}</span></p>
    @endif
    <p class="flex gap-2 text-[15px]"><span class="flex-1">Prendas</span><span class="font-bold">{{ $money($summaryNet) }}</span></p>
    @foreach ($summaryOffers as $offer)
        <p class="flex gap-2 text-[15px] text-[#127a4b]"><span class="flex-1">{{ $offer['label'] }}</span><span class="font-bold">incluido</span></p>
    @endforeach
    @if ($summaryShipping !== null)
        <p class="flex gap-2 text-[15px]"><span class="flex-1" data-ck-shipping-label>{{ $shippingLabel }}</span><span class="font-bold" data-ck-shipping>{{ $summaryShipping > 0 ? $money($summaryShipping) : 'Gratis' }}</span></p>
    @endif
    <p class="flex gap-2 text-[20px] font-extrabold"><span class="flex-1">Total</span><span data-ck-total>{{ $money($summaryTotal) }}</span></p>
    {{ $slot ?? '' }}
</aside>
