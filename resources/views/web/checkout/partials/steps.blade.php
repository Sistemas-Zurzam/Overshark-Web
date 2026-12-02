{{-- Pasos de compra (Figma «OS / Pasos de compra»): 4 barras con su etiqueta; las hechas y la actual en azul noche. $step = 1..4. --}}
<nav aria-label="Pasos de la compra" class="w-full">
    <ol class="grid grid-cols-4 gap-2">
        @foreach ([1 => 'Carrito', 2 => 'Datos y entrega', 3 => 'Pago', 4 => 'Confirmado'] as $number => $label)
            <li class="flex min-w-0 flex-col gap-2" @if ($number === $step) aria-current="step" @endif>
                <span @class(['h-1 w-full', 'bg-[#171515]' => $number <= $step, 'bg-[#dedbd3]' => $number > $step])></span>
                <span @class([
                    'truncate text-[11px] uppercase tracking-[0.48px] sm:text-[12px]',
                    'font-extrabold text-[#171515]' => $number <= $step,
                    'font-bold text-[#5f5c57]' => $number > $step,
                ])>0{{ $number }} <span class="max-sm:hidden">{{ $label }}</span><span class="sm:hidden">{{ $number === 2 ? 'Datos' : $label }}</span></span>
            </li>
        @endforeach
    </ol>
</nav>
