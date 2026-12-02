{{--
    05 · Armador de combo · Overshark (Figma «11 · Flujo del cliente», 949:47257): una tarjeta por prenda con su color y
    talla (empiezan sin talla: «Falta talla» / «✓ Lista»), «Usar talla y color de la prenda 1 en las vacías», y a la
    derecha el banner del combo, el avance «Llevas 3 de 9 prendas» y el botón, que se activa al completar todas.
    El avance se guarda en este equipo. Lógica: resources/js/combo-builder.js (data-combo-*). Girls y Bravos siguen con
    su página.
--}}
@php
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $comboPrice = (float) $combo->price;
    $regular = (float) $comboSlots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1)) * (float) ($slot['variants']->min('price') ?? 0));
    $saving = max(0, $regular - $comboPrice);
    $prenda = 0;
    // Nombres tipo «4x99» no dicen qué lleva: «4 Camisa Waffle × S/ 99» (o «4 prendas» si mezcla productos).
    $productNames = $comboSlots->flatMap(fn (array $slot) => $slot['variants']->pluck('name'))->unique();
    $heading = preg_match('/^\s*\d+\s*x\s*\d+([.,]\d+)?\s*$/i', (string) $combo->name)
        ? $units.' '.($productNames->count() === 1 ? $title($productNames->first()) : 'prendas')
        : mb_convert_case($combo->name, MB_CASE_TITLE);
@endphp

<div class="bg-white font-['Manrope',sans-serif] text-[#171515]">
    <div class="mx-auto grid max-w-[1440px] items-start gap-10 px-4 pb-28 pt-6 sm:px-6 lg:grid-cols-[minmax(0,1fr)_400px] lg:px-[100px] lg:pb-24 lg:pt-10">
        <div class="flex min-w-0 flex-col gap-6">
            <a href="{{ $comboList }}" class="os-focus self-start py-2 text-[13px] font-extrabold text-[#9e1610] underline">← Volver</a>
            <div class="flex flex-col gap-2">
                <h1 class="text-[28px] font-extrabold uppercase leading-tight md:text-[36px]">{{ $heading }} × {{ \App\Support\SiteContent::money($comboPrice) }}</h1>
                <p class="flex flex-wrap gap-3 text-[15px]">
                    <span class="font-bold">Sale a {{ $money($comboPrice / $units) }} c/u</span>
                    @if ($saving > 0)<span class="font-extrabold text-[#127a4b]">Ahorras {{ \App\Support\SiteContent::money($saving) }}</span>@endif
                </p>
                <p class="text-[15px] text-[#5f5c57]">Elige color y talla de cada prenda. Tu avance se guarda aunque cambies de pantalla.</p>
            </div>

            @if ($errors->any())
                <p class="bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#b42318]" role="alert">{{ $errors->first('selections') }}</p>
            @endif

            @if ($hasUnavailableSlot)
                <div class="flex flex-col items-start gap-4 bg-[#f3f1ec] p-6">
                    <p class="text-[18px] font-extrabold">Este combo está agotado por ahora</p>
                    <p class="text-[14px] text-[#5f5c57]">Alguna de sus prendas no tiene stock. Mira otros combos o arma tu pedido en la tienda.</p>
                    <a href="{{ $comboList }}" class="os-focus inline-flex h-12 items-center bg-[#171515] px-7 text-[13px] font-extrabold uppercase text-white">Ver otros combos</a>
                </div>
            @else
                @if ($units > 1)
                    <div class="flex flex-wrap items-center gap-3 bg-[#f3f1ec] px-4 py-3">
                        <p class="flex-1 text-[14px] font-bold">¿Misma talla para todas?</p>
                        <button type="button" class="os-focus text-[13px] font-extrabold text-[#9e1610] underline" data-combo-fill>Usar talla y color de la prenda 1 en las vacías</button>
                    </div>
                @endif

                <form id="combo-form" action="{{ route('web.combos.cart.store', $combo) }}" method="POST" data-combo-builder data-combo-v2 data-combo-key="combo-{{ $combo->id }}" novalidate class="grid grid-cols-[minmax(0,1fr)] gap-4 md:grid-cols-2">
                    @csrf
                    @foreach ($comboSlots as $slot)
                        @php
                            $variantData = $slot['variants']->map(fn ($variant): array => [
                                'id' => $variant->id,
                                'producto' => $variant->name,
                                'talla' => $variant->talla,
                                'color' => $variant->color,
                                'hex' => \App\Support\GarmentSwatch::hex($variant->color),
                                'image' => $photo($variant),
                            ])->values();
                        @endphp
                        @for ($unit = 0; $unit < max(1, (int) ($slot['quantity'] ?? 1)); $unit++)
                            @php
                                $prenda++;
                                $selectionIndex = $selectionOffset + $unit;
                                $old = $slot['variants']->firstWhere('id', (int) old("selections.{$selectionIndex}"));
                                $initial = $old ?? $slot['variants']->first();
                            @endphp
                            <div class="os-combo-unit" data-combo-unit data-variants='@json($variantData)' @if ($old) data-chosen @endif>
                                <img src="{{ $photo($initial) }}" alt="" class="h-[116px] w-[88px] shrink-0 bg-white object-cover" data-combo-photo>
                                <div class="flex min-w-0 flex-1 flex-col gap-2.5">
                                    <p class="flex gap-2 text-[13px] font-extrabold">
                                        <span class="min-w-0 flex-1">Prenda {{ $prenda }} · <span data-combo-name>{{ $title($initial->name) }}</span></span>
                                        <span class="shrink-0 text-[12px]" data-combo-status></span>
                                    </p>
                                    @if ($slot['allow_product_choice'])
                                        <select class="os-focus h-10 border-[1.5px] border-[#dedbd3] bg-white px-2 text-[13px] font-bold" aria-label="Producto de la prenda {{ $prenda }}" data-combo-product>
                                            @foreach ($slot['variants']->pluck('name')->unique()->values() as $productName)
                                                <option value="{{ $productName }}" @selected($initial->name === $productName)>{{ $title($productName) }}</option>
                                            @endforeach
                                        </select>
                                    @endif
                                    <div class="-mr-4 flex overflow-x-auto pr-4 [scrollbar-width:none] sm:mr-0 sm:flex-wrap sm:overflow-visible sm:pr-0" role="radiogroup" aria-label="Color de la prenda {{ $prenda }}" data-combo-colors></div>
                                    <div class="flex flex-wrap gap-1.5" role="radiogroup" aria-label="Talla de la prenda {{ $prenda }}" data-combo-sizes></div>
                                    <span class="sr-only" data-combo-choice></span>
                                    <input type="hidden" name="selections[]" value="{{ $old?->id }}" data-combo-variant>
                                </div>
                            </div>
                        @endfor
                        @php
                            $selectionOffset += max(1, (int) ($slot['quantity'] ?? 1));
                        @endphp
                    @endforeach
                    <p class="hidden bg-[#fdecec] px-4 py-3 text-[14px] font-bold text-[#b42318] md:col-span-2" role="alert" data-combo-error></p>
                </form>
            @endif
        </div>

        {{-- Resumen del combo --}}
        <aside class="flex flex-col gap-5 bg-[#f3f1ec] p-6 lg:sticky lg:top-[calc(var(--header-h,108px)+16px)]" aria-label="Tu combo">
            <div class="aspect-square overflow-hidden bg-[#171515]">
                @if ($ownImage)
                    <img src="{{ $ownImage }}" alt="{{ $combo->name }}" class="h-full w-full object-cover">
                @elseif ($collage->isNotEmpty())
                    <div class="grid h-full gap-0.5" style="grid-template-columns: repeat({{ $collage->count() }}, minmax(0, 1fr))">
                        @foreach ($collage as $image)<img src="{{ $image }}" alt="" class="h-full w-full bg-white object-cover">@endforeach
                    </div>
                @endif
            </div>
            @unless ($hasUnavailableSlot)
                <p class="flex gap-2 text-[15px] font-extrabold"><span class="flex-1" data-combo-progress-text>Llevas 0 de {{ $units }} prendas</span><span>{{ $money($comboPrice) }}</span></p>
                <div class="h-1.5 w-full bg-white"><div class="h-full bg-[#cc1f16] transition-[width] duration-300" style="width: 0%" data-combo-progress-fill></div></div>
                <button type="submit" form="combo-form" class="os-focus h-12 w-full bg-[#171515] text-[13px] font-extrabold uppercase tracking-[0.52px] text-white transition hover:bg-[#2e2a2b] disabled:cursor-not-allowed disabled:bg-[#dedbd3] disabled:text-[#5f5c57]" data-combo-submit data-combo-total="{{ $units }}">Agregar combo a mi pedido</button>
                <p class="text-[13px] text-[#5f5c57]">{{ \App\Support\SiteContent::t('Envío desde {desde} a todo el Perú.') }} Pago con Yape, Plin, tarjeta o contraentrega.</p>
            @endunless
        </aside>
    </div>

    @unless ($hasUnavailableSlot)
        {{-- Celular: avance y compra siempre a mano --}}
        <div class="fixed inset-x-0 bottom-0 z-40 flex items-center gap-4 border-t border-[#dedbd3] bg-white px-4 py-3 shadow-[0_-8px_24px_rgb(7_18_38/8%)] lg:hidden">
            <p class="flex flex-1 flex-col leading-tight">
                <span class="text-[12px] font-bold text-[#5f5c57]" data-combo-progress-text>Llevas 0 de {{ $units }} prendas</span>
                <span class="text-[18px] font-extrabold">{{ $money($comboPrice) }}</span>
            </p>
            <button type="submit" form="combo-form" class="os-focus h-12 bg-[#171515] px-5 text-[12px] font-extrabold uppercase text-white disabled:bg-[#dedbd3] disabled:text-[#5f5c57]" data-combo-submit data-combo-total="{{ $units }}">Agregar combo</button>
        </div>
    @endunless
</div>
