{{-- Oferta del piloto (App\Support\PilotOffers). $offer viene de PilotOffers::offer($stage).
     agregar = el sistema elige color y talla · pago = color fijo, la clienta elige talla · salida = elige color y talla. --}}
@php
    $nice = fn ($text) => \App\Support\ProductName::title((string) $text);
    $card = $offer['card'];
    $mode = $offer['mode'];
    $field = 'os-focus h-10 w-full border border-[var(--shop-check-line)] bg-white px-2 text-[13px] font-semibold text-[#171515]';
    $pct = rtrim(rtrim(number_format($offer['percent'], 1), '0'), '.');
    $title = ['agregar' => '¡Un regalo para ti!', 'pago' => 'Antes de pagar, súmala con '.$pct.' % menos', 'salida' => '¡Espera! Llévate una más con '.$pct.' % menos'][$offer['stage']];
    // Regalo: prenda gratis (la talla la elige la clienta; el color es sorpresa).
    $gift = ($offer['kind'] ?? 'descuento') === 'regalo';
    if ($gift) {
        $title = '¡Te regalamos 1 '.$nice($card['name']).' más!';
    }
@endphp
<section data-pilot-offer="{{ $offer['stage'] }}" class="border border-[var(--shop-line)] bg-[#fffaf0] p-4 text-[#171515] [&_h3]:text-[#171515] [&_p]:text-inherit">
    <p class="text-[12px] font-extrabold uppercase tracking-[1.4px] text-[var(--hh-accent,#c2410c)]">{{ $gift ? 'Regalo' : 'Oferta especial · '.$pct.' % menos' }}</p>
    <h3 class="mt-1 text-[17px] font-extrabold leading-snug">{{ $title }}</h3>
    <form method="POST" action="{{ route('web.cart.offer') }}" data-offer-form data-variants='@json($card['colors'])' data-images='@json($offer['images'] ?? [])' class="mt-3 flex gap-3">
        @csrf
        <input type="hidden" name="stage" value="{{ $offer['stage'] }}">
        <img src="{{ isset($offer['images'][$offer['color']]) ? $offer['images'][$offer['color']] : $card['image'] }}" alt="{{ $nice($card['name']) }}" loading="lazy" data-offer-photo class="h-28 w-24 shrink-0 object-cover">
        <div class="flex min-w-0 flex-1 flex-col gap-2">
            <p class="text-[14px] font-extrabold leading-snug">{{ $nice($card['name']) }}</p>
            <p class="text-[14px] font-extrabold">
                @if ($gift)
                    <span class="text-[var(--hh-accent,#c2410c)]">Gratis</span>
                @else
                    <span class="text-[var(--hh-accent,#c2410c)]">S/ {{ number_format($offer['offer_price'], 2) }}</span>
                @endif
                <span class="ml-1 text-[12px] font-semibold text-[#545966] line-through">S/ {{ number_format($offer['price'], 2) }}</span>
            </p>

            @if ($mode === 'auto')
                {{-- El sistema elige el color y la talla con más stock. --}}
                <input type="hidden" name="color" value="{{ $offer['color'] }}">
                <input type="hidden" name="talla" value="{{ $offer['size'] }}">
                <p class="text-[12px] font-semibold text-[#545966]">Te lo dejamos en {{ $nice($offer['color']) }}, talla {{ $offer['size'] }}.</p>
            @elseif ($mode === 'size')
                {{-- Color ya elegido: solo falta la talla. --}}
                <input type="hidden" name="color" value="{{ $offer['color'] }}">
                <p class="text-[12px] font-semibold text-[#545966]">{{ $gift ? 'Color sorpresa. Elige tu talla:' : 'Color '.$nice($offer['color']).'. Elige tu talla:' }}</p>
                <select name="talla" class="{{ $field }}" aria-label="Talla de {{ $nice($card['name']) }}">
                    @foreach ($offer['sizes'] as $size)
                        <option value="{{ $size }}" @selected($size === $offer['size'])>{{ $size }}</option>
                    @endforeach
                </select>
            @else
                <div class="grid grid-cols-2 gap-2">
                    <select name="color" data-offer-color class="{{ $field }}" aria-label="Color de {{ $nice($card['name']) }}">
                        @foreach (array_keys($card['colors']) as $color)
                            <option value="{{ $color }}" @selected($color === $offer['color'])>{{ $nice($color) }}</option>
                        @endforeach
                    </select>
                    <select name="talla" data-offer-size class="{{ $field }}" aria-label="Talla de {{ $nice($card['name']) }}">
                        @foreach ($offer['sizes'] as $size)
                            <option value="{{ $size }}" @selected($size === $offer['size'])>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <button type="submit" class="os-hh-btn os-focus mt-auto w-full bg-[#171515] text-white hover:bg-[var(--hh-accent)]">{{ $gift ? 'Quiero mi regalo' : 'Agregar con '.$pct.' % menos' }}</button>
        </div>
    </form>
</section>
