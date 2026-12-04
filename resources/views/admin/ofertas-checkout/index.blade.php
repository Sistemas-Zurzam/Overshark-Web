@extends('layouts.admin')

@section('title', 'Ofertas del checkout')

@php
    $field = 'w-full border border-admin-border-strong bg-admin-surface px-3.5 py-2.5 text-sm text-admin-text outline-none focus:border-admin-accent';
    $label = 'mb-1.5 block text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary';
    $old = fn (string $key, $default) => old($key, $default);
@endphp

@section('content')
    <form action="{{ route('admin.ofertas-checkout.update') }}" method="POST" class="flex flex-col gap-6">
        @csrf
        @method('PUT')

        <div class="flex flex-col gap-1.5 border-b-2 border-admin-text pb-4.5">
            <p class="text-xs font-extrabold uppercase tracking-[2px] text-admin-accent">Ventas / Ofertas del checkout</p>
            <h1 class="font-admin-display text-[32px] font-black uppercase leading-[1.05] text-admin-text sm:text-[46px] sm:leading-11.5">Ofertas del checkout</h1>
            <p class="max-w-180 text-sm text-admin-text-secondary">
                Una prenda extra con descuento que sale cuando la clienta ya eligió una prenda que la activa. Puedes apagarla,
                cambiar la prenda, el porcentaje y quién elige la talla en cada momento.
            </p>
        </div>

        @if (session('status'))
            <div class="border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="border border-red-200 bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ $errors->first() }}</div>
        @endif

        <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
            <label class="flex items-center gap-3 text-sm font-bold text-admin-text">
                <input type="checkbox" name="enabled" value="1" class="h-5 w-5 accent-admin-text" @checked($old('enabled', $settings['enabled']))>
                Ofertas del checkout activas en la tienda
            </label>

            <label class="mt-5 block">
                <span class="{{ $label }}">Prendas que activan las ofertas</span>
                <input type="text" name="trigger" value="{{ $old('trigger', $settings['trigger']) }}" class="{{ $field }}" placeholder="WAFFLE, BOXY FIT">
                <span class="mt-1.5 block text-xs text-admin-text-secondary">Nombres de producto separados por coma, tal como aparecen en el catálogo. Las ofertas solo salen mientras el carrito lleve una de estas prendas.</span>
            </label>
        </section>

        <datalist id="productos-catalogo">
            @foreach ($products as $name)
                <option value="{{ $name }}"></option>
            @endforeach
        </datalist>

        @foreach ($stageLabels as $stage => [$title, $help])
            @php $row = $settings['stages'][$stage] ?? ['enabled' => false, 'product' => '', 'percent' => 10, 'mode' => 'choose']; @endphp
            <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-lg font-black uppercase text-admin-text">{{ $title }}</h2>
                        <p class="mt-1 max-w-180 text-sm text-admin-text-secondary">{{ $help }}</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">
                        <input type="checkbox" name="stages[{{ $stage }}][enabled]" value="1" class="h-5 w-5 accent-admin-text" @checked($old("stages.$stage.enabled", $row['enabled']))>
                        Activa
                    </label>
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.4fr_0.6fr_1.4fr]">
                    <label>
                        <span class="{{ $label }}">Prenda que se ofrece</span>
                        <input type="text" name="stages[{{ $stage }}][product]" list="productos-catalogo" value="{{ $old("stages.$stage.product", $row['product']) }}" class="{{ $field }}" placeholder="SLIM FIT">
                    </label>
                    <label>
                        <span class="{{ $label }}">Descuento (%)</span>
                        <input type="number" name="stages[{{ $stage }}][percent]" step="0.5" min="1" max="{{ $maxPercent }}" value="{{ $old("stages.$stage.percent", $row['percent']) }}" class="{{ $field }}">
                    </label>
                    <label>
                        <span class="{{ $label }}">Quién elige color y talla</span>
                        <select name="stages[{{ $stage }}][mode]" class="{{ $field }}">
                            @foreach ($modes as $value => $text)
                                <option value="{{ $value }}" @selected($old("stages.$stage.mode", $row['mode']) === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </section>
        @endforeach

        @php $pack = $settings['pack']; @endphp
        <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-lg font-black uppercase text-admin-text">Remate de pack</h2>
                    <p class="mt-1 max-w-180 text-sm text-admin-text-secondary">Antes de pagar, la clienta elige solo su talla y el sistema reparte las unidades entre los colores con más stock. Se ofrece una vez por pedido.</p>
                </div>
                <label class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">
                    <input type="checkbox" name="pack[enabled]" value="1" class="h-5 w-5 accent-admin-text" @checked($old('pack.enabled', $pack['enabled']))>
                    Activo
                </label>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.4fr_0.5fr_0.6fr_0.5fr]">
                <label>
                    <span class="{{ $label }}">Prenda del remate</span>
                    <input type="text" name="pack[product]" list="productos-catalogo" value="{{ $old('pack.product', $pack['product']) }}" class="{{ $field }}" placeholder="POLO CLASICO">
                </label>
                <label>
                    <span class="{{ $label }}">Cantidad</span>
                    <input type="number" name="pack[qty]" step="1" min="2" max="10" value="{{ $old('pack.qty', $pack['qty']) }}" class="{{ $field }}">
                </label>
                <label>
                    <span class="{{ $label }}">Precio del pack (S/)</span>
                    <input type="number" name="pack[price]" step="0.01" min="0.01" value="{{ $old('pack.price', $pack['price']) }}" class="{{ $field }}">
                </label>
                <label>
                    <span class="{{ $label }}">Margen por talla y color</span>
                    <input type="number" name="pack[margin]" step="1" min="0" max="50" value="{{ $old('pack.margin', $pack['margin']) }}" class="{{ $field }}">
                </label>
            </div>
            <p class="mt-3 text-xs text-admin-text-secondary">El margen son unidades que cada color y talla conserva para la venta normal. Si una variante tiene menos del margen más una unidad, no entra al pack.</p>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="bg-admin-text px-6 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Guardar ofertas</button>
        </div>
    </form>
@endsection
