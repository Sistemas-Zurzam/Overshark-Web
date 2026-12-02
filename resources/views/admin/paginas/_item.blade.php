{{--
    Un elemento de una lista del editor de Tienda online (diapositiva, prenda, tarjeta, look…): se abre y se cierra, se
    ordena con ↑ ↓ y se quita. Recibe: $f (campo lista), $item (valores), $itemPrefix (nombre base), $number, $firstText
    y $firstImage (lo que se muestra en el título) y $open.
--}}
@php
    $summary = $firstText ? ($f['fields'][array_search($firstText, array_column($f['fields'], 'key'), true)]['type'] === 'product'
        ? \App\Support\ProductName::title((string) ($item[$firstText] ?? ''))
        : (string) ($item[$firstText] ?? '')) : '';
    $thumb = $firstImage ? \App\Support\StorePages::url($item[$firstImage] ?? null) : null;
@endphp
<details class="rounded-sm border border-admin-border bg-admin-surface" data-list-item @if ($open) open @endif>
    <summary class="flex cursor-pointer list-none items-center gap-3 px-3 py-2">
        @if ($thumb)<img src="{{ $thumb }}" alt="" class="h-10 w-10 shrink-0 rounded-sm bg-admin-canvas object-contain">@endif
        <span class="min-w-0 flex-1 truncate text-sm font-bold text-admin-text">
            <span data-item-number>{{ $f['item'] }} {{ $number ?: '' }}</span><span class="font-normal text-admin-text-secondary" data-item-summary>{{ $summary !== '' ? ' · '.$summary : '' }}</span>
        </span>
        <span class="flex shrink-0 items-center gap-1">
            <button type="button" class="grid size-8 place-items-center border border-admin-border text-sm hover:border-admin-text" data-item-up aria-label="Subir">↑</button>
            <button type="button" class="grid size-8 place-items-center border border-admin-border text-sm hover:border-admin-text" data-item-down aria-label="Bajar">↓</button>
            <button type="button" class="grid size-8 place-items-center border border-admin-border text-sm text-admin-danger hover:border-admin-danger" data-item-remove aria-label="Quitar">✕</button>
        </span>
    </summary>
    <div class="border-t border-admin-border p-4">
        @include('admin.paginas._fields', ['fields' => $f['fields'], 'values' => $item, 'prefix' => $itemPrefix, 'depth' => $depth + 1])
    </div>
</details>
