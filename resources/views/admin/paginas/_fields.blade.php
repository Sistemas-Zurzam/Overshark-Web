{{--
    Campos de una sección (o de un elemento de una lista) del editor de Tienda online (admin/paginas/edit.blade.php).
    Recibe: $fields (esquema), $values (valores), $prefix (nombre base, p. ej. «c[temporada]») y $depth (nivel de lista,
    para la clave temporal «__K{n}__» de los elementos nuevos). Las listas se vuelven a incluir a sí mismas.
--}}
@php
    $field = 'w-full rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm text-admin-text outline-none focus:border-admin-text';
    $label = 'mb-1.5 block text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary';
    $help = 'mt-1 block text-xs text-admin-text-muted';
@endphp
<div class="grid gap-4 lg:grid-cols-2">
    @foreach ($fields as $f)
        @php
            $name = $prefix.'['.$f['key'].']';
            $value = $values[$f['key']] ?? null;
            $wide = in_array($f['type'], ['textarea', 'list', 'image', 'toggle'], true);
        @endphp

        @if ($f['type'] === 'toggle')
            <label class="flex items-start gap-2 text-sm lg:col-span-2">
                <input type="hidden" name="{{ $name }}" value="0">
                <input type="checkbox" name="{{ $name }}" value="1" @checked($value) class="mt-0.5 size-4">
                <span><span class="font-bold">{{ $f['label'] }}</span>@if (! empty($f['help']))<span class="{{ $help }}">{{ $f['help'] }}</span>@endif</span>
            </label>
        @elseif ($f['type'] === 'list')
            @php
                $items = is_array($value) ? array_values($value) : [];
                $firstText = collect($f['fields'])->first(fn ($sub) => in_array($sub['type'], ['text', 'product'], true))['key'] ?? null;
                $firstImage = collect($f['fields'])->first(fn ($sub) => $sub['type'] === 'image')['key'] ?? null;
            @endphp
            <div class="lg:col-span-2" data-list data-depth="{{ $depth }}" data-item-label="{{ $f['item'] }}">
                <p class="{{ $label }}">{{ $f['label'] }} <span class="normal-case tracking-normal text-admin-text-muted" data-list-count>({{ count($items) }})</span></p>
                <div class="flex flex-col gap-2" data-list-items>
                    @foreach ($items as $i => $item)
                        @include('admin.paginas._item', ['f' => $f, 'item' => $item, 'itemPrefix' => $name.'[i'.$i.']', 'number' => $i + 1, 'firstText' => $firstText, 'firstImage' => $firstImage, 'open' => false])
                    @endforeach
                </div>
                <template data-list-template>
                    @include('admin.paginas._item', ['f' => $f, 'item' => [], 'itemPrefix' => $name.'[__K'.$depth.'__]', 'number' => 0, 'firstText' => $firstText, 'firstImage' => $firstImage, 'open' => true])
                </template>
                <button type="button" class="mt-2 border border-dashed border-admin-border-strong px-4 py-2 text-xs font-extrabold uppercase tracking-[1px] text-admin-text hover:border-admin-text" data-list-add>+ Agregar {{ mb_strtolower($f['item']) }}</button>
            </div>
        @else
            <label @class(['block', 'lg:col-span-2' => $wide])>
                <span class="{{ $label }}">{{ $f['label'] }}</span>
                @switch($f['type'])
                    @case('textarea')
                        <textarea name="{{ $name }}" rows="2" maxlength="{{ $f['max'] ?? 500 }}" class="{{ $field }} py-2">{{ $value }}</textarea>
                        @break
                    @case('number')
                        <input type="number" name="{{ $name }}" value="{{ $value ?? 1 }}" step="{{ $f['step'] ?? 1 }}" min="{{ $f['min'] ?? 0 }}" max="{{ $f['max'] ?? 9999 }}" class="{{ $field }} h-10">
                        @break
                    @case('select')
                        <select name="{{ $name }}" class="{{ $field }} h-10">
                            @foreach ($f['options'] as $optionValue => $optionLabel)
                                <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                            @endforeach
                        </select>
                        @break
                    @case('product')
                        <select name="{{ $name }}" class="{{ $field }} h-10" data-summary-source>
                            <option value="">— Elige una prenda —</option>
                            @if (filled($value) && ! isset($products[$value]))<option value="{{ $value }}" selected>{{ $value }} (sin stock en la tienda)</option>@endif
                            @foreach ($products as $productValue => $productLabel)
                                <option value="{{ $productValue }}" @selected($value === $productValue)>{{ $productLabel }}</option>
                            @endforeach
                        </select>
                        @break
                    @case('combo')
                        @php
                            // Los valores originales guardan las prendas del combo («SLIM FIT:5»): se muestra el combo que coincide.
                            $comboId = is_numeric($value) ? (string) $value : (string) (\App\Support\StorePages::combo($brand, $value)['id'] ?? '');
                        @endphp
                        <select name="{{ $name }}" class="{{ $field }} h-10">
                            <option value="">— Elige un combo —</option>
                            @foreach ($combos as $comboValue => $comboLabel)
                                <option value="{{ $comboValue }}" @selected($comboId === (string) $comboValue)>{{ $comboLabel }}</option>
                            @endforeach
                        </select>
                        @if (filled($value) && $comboId === '')
                            <span class="mt-1 block text-xs font-bold text-admin-danger">El combo original ({{ $value }}) no existe o está inactivo: esta tarjeta no se muestra hasta que elijas uno.</span>
                        @endif
                        @break
                    @case('color')
                        <input type="text" name="{{ $name }}" value="{{ $value }}" list="store-colors" maxlength="40" class="{{ $field }} h-10 uppercase" placeholder="Ej. NEGRO">
                        @break
                    @case('image')
                        @php
                            $url = \App\Support\StorePages::url($value);
                        @endphp
                        <span class="flex flex-wrap items-center gap-3 rounded-sm border border-admin-border bg-admin-canvas p-2" data-image>
                            <img src="{{ $url }}" alt="" class="h-20 w-20 rounded-sm bg-white object-contain @unless ($url) hidden @endunless" data-image-preview>
                            <span class="text-xs text-admin-text-muted @if ($url) hidden @endif" data-image-empty>Sin foto</span>
                            <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-image-value>
                            <input type="file" name="{{ $prefix }}[{{ $f['key'] }}__file]" accept="image/png,image/jpeg,image/webp" class="text-xs" data-image-file>
                            <button type="button" class="text-xs font-extrabold uppercase tracking-[1px] text-admin-danger hover:underline" data-image-remove>Quitar foto</button>
                        </span>
                        @break
                    @default
                        <input type="text" name="{{ $name }}" value="{{ $value }}" maxlength="{{ $f['max'] ?? 255 }}" class="{{ $field }} h-10" @if ($f['type'] === 'text') data-summary-source @endif>
                @endswitch
                @if (! empty($f['help']))<span class="{{ $help }}">{{ $f['help'] }}</span>@endif
            </label>
        @endif
    @endforeach
</div>
