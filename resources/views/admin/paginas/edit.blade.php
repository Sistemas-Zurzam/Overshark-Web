@extends('layouts.admin')

{{--
    Admin → Tienda online: editor de las portadas y de «Arma tu outfit» (App\Support\StorePages · StorePageController).
    Pestañas por marca, una sección plegable por bloque de la página y listas que se agregan, quitan y ordenan.
--}}

@section('title', $meta['title'])

@php
    $card = 'rounded-sm border border-admin-border bg-admin-surface';
    $brand = $meta['brand'];
    $isOutfit = $meta['group'] === 'outfit';
    $tabRoute = fn (string $slug) => $isOutfit
        ? route('admin.outfits.index', ['line' => \Illuminate\Support\Str::after($slug, 'outfit-')])
        : route('admin.portadas.edit', ['brand' => \Illuminate\Support\Str::after($slug, 'portada-')]);
    $preview = $isOutfit
        ? ($brand === 'bravos' ? route('web.bravos.outfit') : route('web.outfit', ['linea' => $brand === 'girls' ? 'mujer' : 'hombre']))
        : ($brand === 'bravos' ? route('web.brands.show', 'bravos') : route('web.home', ['linea' => $brand === 'girls' ? 'mujer' : 'hombre']));
@endphp

@section('content')
    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-4 border-b-2 border-admin-text pb-4.5 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-col gap-1.5">
                <p class="text-xs font-extrabold uppercase tracking-[2px] text-admin-accent">Tienda online / {{ $isOutfit ? 'Arma tu outfit' : 'Portadas' }}</p>
                <h1 class="font-admin-display text-[32px] font-black uppercase leading-[1.05] text-admin-text sm:text-[46px] sm:leading-11.5">{{ $meta['title'] }}</h1>
                <p class="max-w-160 text-sm text-admin-text-secondary">
                    @if ($isOutfit)
                        Los looks de la página «Arma tu outfit» y del bloque de outfit de la portada. Agrega, quita u ordena looks y elige las prendas de cada uno.
                    @else
                        Todo lo que se ve en la portada, sección por sección. Agrega, quita u ordena elementos, cambia textos y sube fotos.
                    @endif
                    Precios, stock y descuentos salen de la tienda.
                </p>
            </div>
            <div class="flex shrink-0 items-center gap-3">
                <a href="{{ $preview }}" target="_blank" class="border border-admin-border-strong bg-admin-surface px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Ver en la tienda</a>
            </div>
        </div>

        <nav class="flex flex-wrap gap-2" aria-label="Marcas">
            @foreach ($tabs as $slug => $tab)
                <a href="{{ $tabRoute($slug) }}" @class([
                    'px-4 py-2 text-xs font-extrabold uppercase tracking-[1px]',
                    'bg-admin-navy text-white' => $slug === $page,
                    'border border-admin-border-strong bg-admin-surface text-admin-text hover:border-admin-text' => $slug !== $page,
                ]) @if ($slug === $page) aria-current="page" @endif>{{ \App\Support\StorePages::BRAND_NAMES[$tab['brand']] }}</a>
            @endforeach
        </nav>

        @if (session('status'))
            <div class="rounded-sm border border-admin-success bg-admin-success-soft px-4 py-3 text-sm font-semibold text-admin-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-sm border border-admin-danger bg-admin-danger-soft px-4 py-3 text-sm font-semibold text-admin-danger">
                @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <datalist id="store-colors">
            @foreach ($colors as $color)<option value="{{ $color }}"></option>@endforeach
        </datalist>

        <form action="{{ route('admin.paginas.update', $page) }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4" data-store-page>
            @csrf
            @method('PUT')
            <input type="hidden" name="anchor" value="" data-anchor>

            @foreach ($schema as $section)
                <details id="seccion-{{ $section['key'] }}" class="{{ $card }}" @if ($loop->first) open @endif data-section>
                    <summary class="cursor-pointer px-6 py-4 font-admin-display text-xl font-black uppercase leading-none text-admin-text">{{ $section['title'] }}</summary>
                    <div class="flex flex-col gap-4 border-t border-admin-border p-6">
                        @if (! empty($section['help']))<p class="text-sm text-admin-text-secondary">{{ $section['help'] }}</p>@endif
                        @include('admin.paginas._fields', ['fields' => $section['fields'], 'values' => $content[$section['key']] ?? [], 'prefix' => 'c['.$section['key'].']', 'depth' => 0])
                    </div>
                </details>
            @endforeach

            <div class="sticky bottom-0 -mx-1 flex flex-wrap items-center gap-3 border-t border-admin-border bg-admin-canvas px-1 py-3">
                <button type="submit" class="bg-admin-navy px-6 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Guardar cambios</button>
                @if ($customized)
                    <button type="submit" form="reset-page" onclick="return confirm('¿Volver al contenido original de esta página? Se perderán los cambios y las fotos subidas aquí.')" class="border border-admin-border-strong px-6 py-3 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Restaurar original</button>
                @endif
                <span class="text-xs text-admin-text-muted">Las fotos se optimizan al subirlas (PNG, JPG o WEBP de hasta 8 MB; los fondos transparentes se conservan).</span>
            </div>
        </form>

        <form id="reset-page" action="{{ route('admin.paginas.reset', $page) }}" method="POST" class="hidden">@csrf</form>
    </div>

    <script>
        // Listas del editor: agregar (desde su <template>, con una clave nueva), quitar, ordenar y numerar; vista previa de fotos.
        (() => {
            const form = document.querySelector('[data-store-page]');
            if (!form) return;
            const renumber = (list) => {
                const items = [...list.querySelector('[data-list-items]').children];
                items.forEach((item, index) => {
                    const number = item.querySelector('[data-item-number]');
                    if (number) number.textContent = `${list.dataset.itemLabel} ${index + 1}`;
                });
                const count = list.querySelector('[data-list-count]');
                if (count) count.textContent = `(${items.length})`;
            };
            form.addEventListener('click', (event) => {
                const add = event.target.closest('[data-list-add]');
                if (add) {
                    const list = add.closest('[data-list]');
                    const template = [...list.children].find((child) => child.matches('template[data-list-template]'));
                    const key = `n${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
                    const html = template.innerHTML.replaceAll(`__K${list.dataset.depth}__`, key);
                    list.querySelector('[data-list-items]').insertAdjacentHTML('beforeend', html);
                    renumber(list);
                    list.querySelector('[data-list-items]').lastElementChild.querySelector('input, select, textarea')?.focus();
                    return;
                }
                const item = event.target.closest('[data-list-item]');
                if (!item) return;
                const list = item.closest('[data-list]');
                if (event.target.closest('[data-item-remove]')) {
                    event.preventDefault();
                    if (confirm('¿Quitar este elemento?')) { item.remove(); renumber(list); }
                } else if (event.target.closest('[data-item-up]')) {
                    event.preventDefault();
                    item.previousElementSibling?.before(item);
                    renumber(list);
                } else if (event.target.closest('[data-item-down]')) {
                    event.preventDefault();
                    item.nextElementSibling?.after(item);
                    renumber(list);
                }
                const remove = event.target.closest('[data-image-remove]');
                if (remove) {
                    const box = remove.closest('[data-image]');
                    box.querySelector('[data-image-value]').value = '';
                    box.querySelector('[data-image-file]').value = '';
                    box.querySelector('[data-image-preview]').classList.add('hidden');
                    box.querySelector('[data-image-empty]').classList.remove('hidden');
                }
            });
            form.addEventListener('change', (event) => {
                const file = event.target.closest('[data-image-file]');
                if (file?.files[0]) {
                    const box = file.closest('[data-image]');
                    const preview = box.querySelector('[data-image-preview]');
                    preview.src = URL.createObjectURL(file.files[0]);
                    preview.classList.remove('hidden');
                    box.querySelector('[data-image-empty]').classList.add('hidden');
                }
                // El título de cada elemento sigue a su primer texto (nombre, prenda…).
                const source = event.target.closest('[data-summary-source]');
                const item = source?.closest('[data-list-item]');
                if (item && item.querySelector('[data-summary-source]') === source) {
                    const text = source.tagName === 'SELECT' ? source.selectedOptions[0]?.textContent : source.value;
                    item.querySelector('[data-item-summary]').textContent = text && source.value ? ` · ${text}` : '';
                }
            });
            // Quitar foto fuera de una lista (en las listas lo atiende el clic de arriba).
            form.querySelectorAll('[data-image-remove]').forEach((button) => {
                if (!button.closest('[data-list-item]')) button.addEventListener('click', () => {
                    const box = button.closest('[data-image]');
                    box.querySelector('[data-image-value]').value = '';
                    box.querySelector('[data-image-preview]').classList.add('hidden');
                    box.querySelector('[data-image-empty]').classList.remove('hidden');
                });
            });
            // Al guardar se vuelve a la sección abierta.
            form.addEventListener('submit', () => {
                const open = form.querySelector('[data-section][open]:last-of-type') ?? form.querySelector('[data-section][open]');
                form.querySelector('[data-anchor]').value = open?.id ?? '';
            });
            form.querySelectorAll('[data-list]').forEach(renumber);
            if (location.hash) document.querySelector(location.hash)?.setAttribute('open', '');
        })();
    </script>
@endsection
