{{-- Remate de la landing de campaña (App\Support\CampaignRemate): cada prenda con su precio de remate, cuántas quiere y en qué talla.
     Los colores los reparte el sistema. Al enviar, reemplaza el remate de esta campaña en el carrito. --}}
@php
    $money = fn ($amount) => 'S/ '.number_format((float) $amount, 2);
    $field = 'os-focus h-10 w-full border border-[var(--shop-check-line)] bg-white px-2 text-[13px] font-semibold text-[#171515]';
@endphp
<section data-campaign-remate class="border border-[var(--shop-line)] bg-[#fffaf0] p-4 text-[#171515]">
    <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-[20px] font-black uppercase leading-none">Súmale a tu pedido</h2>
        <span class="bg-[#c8102e] px-2 py-1 text-[11px] font-extrabold uppercase tracking-[1px] text-white">Precio de remate</span>
    </div>

    @error('remate')
        <p class="mt-3 border border-red-200 bg-red-50 px-3 py-2 text-[13px] font-bold text-red-700">{{ $message }}</p>
    @enderror

    <form method="POST" action="{{ route('web.campaign.remate') }}" class="mt-4 flex flex-col gap-3">
        @csrf
        @foreach ($items as $item)
            @php
                $sizes = $item['sizes'];
                $selectedSize = in_array($item['talla'], $sizes, true) ? $item['talla'] : $sizes[0];
                $max = (int) ($item['free'][$selectedSize] ?? 0);
            @endphp
            <div data-remate-item data-free='@json($item['free'])' class="flex gap-3 border border-[var(--shop-line)] bg-white p-3">
                <img src="{{ $item['image'] ?: asset('images/default-hero-banner.png') }}" alt="" loading="lazy" class="h-24 w-20 shrink-0 object-cover">
                <div class="flex min-w-0 flex-1 flex-col gap-2">
                    <p class="text-[15px] font-extrabold uppercase leading-tight">{{ \App\Support\ProductName::title($item['product']) }}</p>
                    <p class="text-[15px] font-extrabold">
                        <span class="text-[#c8102e]">{{ $money($item['price']) }}</span>
                        <span class="ml-1 bg-[#171515] px-1.5 py-0.5 text-[10px] font-extrabold uppercase tracking-[1px] text-white">Remate</span>
                    </p>
                    <div class="grid grid-cols-[1fr_auto] items-end gap-2">
                        <label class="flex flex-col gap-1">
                            <span class="text-[11px] font-extrabold uppercase tracking-[1px]">Talla</span>
                            <select name="items[{{ $item['index'] }}][talla]" class="{{ $field }}" data-remate-talla>
                                @foreach ($sizes as $size)
                                    <option value="{{ $size }}" @selected($size === $selectedSize)>{{ $size }} · {{ $item['free'][$size] }} disponibles</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="flex items-center border border-[var(--shop-check-line)] bg-white">
                            <button type="button" data-remate-step="-1" class="os-focus grid h-10 w-10 place-items-center text-[18px] font-black hover:bg-[#f4f1ea]" aria-label="Quitar una">−</button>
                            <input type="number" name="items[{{ $item['index'] }}][qty]" value="{{ min($item['qty'], $max) }}" min="0" max="{{ $max }}" class="h-10 w-12 border-0 bg-transparent text-center text-[15px] font-black [appearance:textfield]" aria-label="Cantidad de {{ \App\Support\ProductName::title($item['product']) }}" readonly>
                            <button type="button" data-remate-step="1" class="os-focus grid h-10 w-10 place-items-center bg-[#171515] text-[18px] font-black text-white hover:bg-[#c8102e]" aria-label="Agregar una">+</button>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach

        <button type="submit" class="os-hh-btn os-focus w-full bg-[#171515] text-white hover:bg-[#c8102e]">Actualizar mi remate</button>
        <p class="text-[12px] font-semibold text-[#545966]">Solo se aplica a este pedido. Dejar en 0 quita la prenda.</p>
    </form>
</section>

<script>
    document.querySelectorAll('[data-remate-item]').forEach((row) => {
        const free = JSON.parse(row.dataset.free || '{}');
        const select = row.querySelector('[data-remate-talla]');
        const input = row.querySelector('input[type="number"]');
        const clamp = () => {
            const max = Number(free[select.value] || 0);
            input.max = max;
            input.value = Math.min(Number(input.value) || 0, max);
        };
        select.addEventListener('change', clamp);
        row.querySelectorAll('[data-remate-step]').forEach((button) => {
            button.addEventListener('click', () => {
                const max = Number(input.max) || 0;
                input.value = Math.min(max, Math.max(0, (Number(input.value) || 0) + Number(button.dataset.remateStep)));
            });
        });
    });
</script>
