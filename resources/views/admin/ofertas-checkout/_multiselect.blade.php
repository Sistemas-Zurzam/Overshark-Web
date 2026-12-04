{{-- Selector de varias prendas: se escribe para filtrar, se elige de la lista y cada elegida queda como ficha que se quita.
     Variables: $name (p. ej. stages[pago][products]), $selected (lista), $options (nombres del catálogo), $label, $placeholder. --}}
<div data-multiselect data-name="{{ $name }}" data-options="{{ json_encode(collect($options)->values()->all()) }}" data-selected="{{ json_encode(array_values($selected)) }}" class="relative">
    <span class="mb-1.5 block text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary">{{ $label }}</span>
    <div class="flex min-h-11 flex-wrap items-center gap-1.5 border border-admin-border-strong bg-admin-surface px-2 py-1.5 focus-within:border-admin-accent" data-box>
        <span data-chips class="contents"></span>
        <input type="text" autocomplete="off" placeholder="{{ $placeholder ?? 'Escribe para buscar…' }}" data-input class="min-w-40 flex-1 bg-transparent px-1.5 py-1 text-sm text-admin-text outline-none">
    </div>
    <ul data-list hidden class="absolute z-30 mt-1 max-h-64 w-full overflow-auto border border-admin-border-strong bg-admin-surface shadow-lg"></ul>
</div>
