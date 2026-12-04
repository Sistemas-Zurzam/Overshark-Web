{{-- Remate de pack (App\Support\PackOffers): la clienta elige solo la talla; los colores los reparte el sistema. --}}
@php
    $field = 'os-focus h-10 w-full border border-[var(--shop-check-line)] bg-white px-2 text-[13px] font-semibold text-[#171515]';
    $money = fn ($amount) => 'S/ '.number_format((float) $amount, 2);
@endphp
<section data-pack-offer class="border border-[var(--shop-line)] bg-[#fffaf0] p-4 text-[#171515] [&_h3]:text-[#171515] [&_p]:text-inherit">
    <p class="text-[12px] font-extrabold uppercase tracking-[1.4px] text-[var(--hh-accent,#c2410c)]">Remate · solo con este pedido</p>
    <h3 class="mt-1 text-[17px] font-extrabold leading-snug">{{ $pack['qty'] }} {{ \App\Support\ProductName::title($pack['product']) }} por {{ $money($pack['price']) }}</h3>
    <p class="mt-1 text-[13px] font-semibold text-[#545966]">Sale a {{ $money($pack['unit_price']) }} cada una. Los colores van surtidos.</p>

    <form method="POST" action="{{ route('web.cart.pack') }}" class="mt-3 flex flex-col gap-2">
        @csrf
        <label class="text-[12px] font-extrabold uppercase tracking-[1px]" for="pack-talla">Tu talla</label>
        <select id="pack-talla" name="talla" class="{{ $field }}" required>
            @foreach ($pack['sizes'] as $size)
                <option value="{{ $size }}">{{ $size }}</option>
            @endforeach
        </select>
        <button type="submit" class="os-hh-btn os-focus mt-1 w-full bg-[#171515] text-white hover:bg-[var(--hh-accent)]">Agregar remate por {{ $money($pack['price']) }}</button>
    </form>
</section>
