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

            <div class="mt-5">
                @include('admin.ofertas-checkout._multiselect', [
                    'name' => 'trigger',
                    'selected' => old('trigger', \App\Support\CheckoutOffers::names($settings['trigger'])),
                    'options' => $triggerOptions,
                    'label' => 'Prendas o combos que activan las ofertas',
                    'placeholder' => 'Escribe para buscar una prenda…',
                ])
                <span class="mt-1.5 block text-xs text-admin-text-secondary">Las ofertas solo salen mientras el carrito lleve una de estas prendas (también dentro de un combo) o uno de estos combos.</span>
            </div>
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

                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.4fr_0.9fr_0.6fr_1.4fr]">
                    <div>
                        @include('admin.ofertas-checkout._multiselect', [
                            'name' => "stages[$stage][products]",
                            'selected' => old("stages.$stage.products", $row['products']),
                            'options' => $products,
                            'label' => 'Prendas que se ofrecen (en orden de prioridad)',
                            'placeholder' => 'Escribe para buscar una prenda…',
                        ])
                        <span class="mt-1.5 block text-xs text-admin-text-secondary">Se ofrece la primera que tenga stock y no esté ya en el carrito.</span>
                    </div>
                    <label>
                        <span class="{{ $label }}">Tipo de oferta</span>
                        <select name="stages[{{ $stage }}][kind]" class="{{ $field }}">
                            @foreach (\App\Support\CheckoutOffers::KINDS as $value => $text)
                                <option value="{{ $value }}" @selected($old("stages.$stage.kind", $row['kind'] ?? 'descuento') === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                        <span class="mt-1 block text-[11px] text-admin-text-secondary">Regalo: prenda gratis; la clienta elige la talla y el descuento no se usa.</span>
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
                <label class="mt-4 block">
                    <span class="{{ $label }}">Color que pone el sistema (si elige el sistema)</span>
                    <select name="stages[{{ $stage }}][color]" class="{{ $field }}">
                        <option value="">Automático: el color con más stock</option>
                        @foreach ($colors as $color)
                            <option value="{{ $color }}" @selected($old("stages.$stage.color", $row['color'] ?? '') === $color)>{{ $color }}</option>
                        @endforeach
                    </select>
                    <span class="mt-1 block text-xs text-admin-text-secondary">Se usa si ese color tiene stock; si se agota, se usa el de más stock.</span>
                </label>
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

    <script>
        // Selector de varias opciones: se escribe para filtrar, se elige de la lista y cada elegida queda como ficha que se quita.
        document.querySelectorAll('[data-multiselect]').forEach((root) => {
            const name = root.dataset.name;
            const options = JSON.parse(root.dataset.options || '[]');
            const chips = root.querySelector('[data-chips]');
            const input = root.querySelector('[data-input]');
            const list = root.querySelector('[data-list]');
            let items = JSON.parse(root.dataset.selected || '[]');

            const norm = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().trim();
            const labelOf = (value) => options.find((option) => option.v === value)?.l ?? value;
            const available = () => options.filter((option) => !items.includes(option.v));

            function renderChips() {
                chips.replaceChildren();
                items.forEach((item, index) => {
                    const chip = document.createElement('span');
                    chip.className = 'inline-flex items-center gap-1.5 bg-admin-text px-2.5 py-1 text-xs font-bold text-white';
                    chip.textContent = labelOf(item);
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = name + '[]';
                    hidden.value = item;
                    chip.appendChild(hidden);
                    const remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'ml-0.5 text-white/70 hover:text-white';
                    remove.setAttribute('aria-label', 'Quitar ' + labelOf(item));
                    remove.textContent = '×';
                    remove.addEventListener('mousedown', (event) => event.preventDefault());
                    remove.addEventListener('click', () => { items.splice(index, 1); renderChips(); input.focus(); });
                    chip.appendChild(remove);
                    chips.appendChild(chip);
                });
            }

            // Una opción de la lista se guarda con su valor; lo escrito a mano se guarda en mayúsculas.
            function add(value) {
                const clean = options.some((option) => option.v === value) ? value : value.trim().toUpperCase();
                if (clean && !items.includes(clean)) {
                    items.push(clean);
                    renderChips();
                }
                input.value = '';
                hideList();
            }

            function showList() {
                const query = norm(input.value);
                const matches = available().filter((option) => norm(option.l).includes(query)).slice(0, 12);
                list.replaceChildren();
                matches.forEach((option) => {
                    const row = document.createElement('li');
                    row.className = 'cursor-pointer px-3.5 py-2 text-sm text-admin-text hover:bg-admin-subtle';
                    row.textContent = option.l;
                    row.addEventListener('mousedown', (event) => { event.preventDefault(); add(option.v); });
                    list.appendChild(row);
                });
                if (matches.length === 0 && query !== '') {
                    const row = document.createElement('li');
                    row.className = 'px-3.5 py-2 text-sm text-admin-text-secondary';
                    row.textContent = 'Sin coincidencias: Enter para agregar «' + query + '»';
                    list.appendChild(row);
                }
                list.hidden = list.childElementCount === 0;
            }

            function hideList() { list.hidden = true; }

            input.addEventListener('input', showList);
            input.addEventListener('focus', showList);
            input.addEventListener('blur', hideList);
            input.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    if (norm(input.value) === '') return;
                    const first = available().find((option) => norm(option.l).includes(norm(input.value)));
                    add(first ? first.v : input.value);
                } else if (event.key === 'Backspace' && input.value === '' && items.length) {
                    items.pop();
                    renderChips();
                } else if (event.key === 'Escape') {
                    hideList();
                }
            });

            renderChips();
        });
    </script>
@endsection
