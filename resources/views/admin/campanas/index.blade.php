@extends('layouts.admin')

@section('title', 'Enlaces de campaña')

@php
    $field = 'w-full border border-admin-border-strong bg-admin-surface px-3.5 py-2.5 text-sm text-admin-text outline-none focus:border-admin-accent';
    $label = 'mb-1.5 block text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary';
    $money = fn ($amount) => \App\Support\SiteContent::money((float) $amount);
@endphp

@section('content')
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-1.5 border-b-2 border-admin-text pb-4.5">
            <p class="text-xs font-extrabold uppercase tracking-[2px] text-admin-accent">Ventas / Enlaces de campaña</p>
            <h1 class="font-admin-display text-[32px] font-black uppercase leading-[1.05] text-admin-text sm:text-[46px] sm:leading-11.5">Enlaces de campaña</h1>
            <p class="max-w-180 text-sm text-admin-text-secondary">
                Un enlace propio para cada campaña (por ejemplo, de Meta). Al abrirlo, la persona llega directo al combo elegido,
                y se conservan los parámetros de la campaña (utm_source, utm_campaign…). Desactívalo cuando termine la campaña.
            </p>
        </div>

        @if (session('status'))
            <div class="border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700 break-all">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="border border-red-200 bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ $errors->first() }}</div>
        @endif

        <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
            <h2 class="text-lg font-black uppercase text-admin-text">Nuevo enlace</h2>
            <form action="{{ route('admin.campanas.store') }}" method="POST" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1.4fr_auto] lg:items-end">
                @csrf
                <label>
                    <span class="{{ $label }}">Nombre de la campaña</span>
                    <input type="text" name="name" value="{{ old('name') }}" class="{{ $field }}" placeholder="Meta mayo · 5 clásicos">
                </label>
                <label>
                    <span class="{{ $label }}">Combo al que lleva</span>
                    <select name="combo_id" class="{{ $field }}">
                        <option value="">Elige un combo</option>
                        @foreach ($combos as $combo)
                            <option value="{{ $combo->id }}" @selected((int) old('combo_id') === $combo->id)>{{ $combo->name }} · {{ $money($combo->price) }} (#{{ $combo->id }})</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="bg-admin-text px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Crear enlace</button>
            </form>
        </section>

        <section class="border border-admin-border bg-admin-surface">
            @php
                $field = 'h-10 rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm font-medium normal-case tracking-normal text-admin-text outline-none';
                $chip = 'flex h-10 items-center border border-admin-border-strong px-3 text-xs font-extrabold uppercase tracking-[1px] text-admin-text';
                // Atajos de fecha que conservan los enlaces elegidos.
                $range = fn (string $desde) => route('admin.campanas.index', array_filter(['desde' => $desde, 'hasta' => now('America/Lima')->format('Y-m-d'), 'enlaces' => $selected]));
            @endphp
            {{-- Filtros del embudo: fechas (pasos dados y pedidos creados en ese rango) y qué enlaces ver. --}}
            <form action="{{ route('admin.campanas.index') }}" method="GET" class="flex flex-col gap-3 border-b border-admin-border px-5 py-4 lg:px-6" aria-label="Filtros del embudo">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <h2 class="whitespace-nowrap text-lg font-black uppercase text-admin-text">Enlaces ({{ $selected ? $links->count().' de '.$allLinks->count() : $allLinks->count() }})</h2>
                    <div class="flex flex-wrap items-end gap-2">
                        <label class="flex flex-col gap-1 text-[11px] font-extrabold uppercase tracking-[1px] text-admin-text-secondary">Desde
                            <input type="date" name="desde" value="{{ $from?->format('Y-m-d') }}" max="{{ now('America/Lima')->format('Y-m-d') }}" class="{{ $field }}">
                        </label>
                        <label class="flex flex-col gap-1 text-[11px] font-extrabold uppercase tracking-[1px] text-admin-text-secondary">Hasta
                            <input type="date" name="hasta" value="{{ $to?->format('Y-m-d') }}" max="{{ now('America/Lima')->format('Y-m-d') }}" class="{{ $field }}">
                        </label>
                        <button type="submit" class="h-10 bg-admin-text px-4 text-xs font-extrabold uppercase tracking-[1px] text-white">Filtrar</button>
                        <a href="{{ $range(now('America/Lima')->format('Y-m-d')) }}" class="{{ $chip }}">Hoy</a>
                        <a href="{{ $range(now('America/Lima')->subDays(6)->format('Y-m-d')) }}" class="{{ $chip }}">7 días</a>
                        @if ($from || $to || $selected)
                            <a href="{{ route('admin.campanas.index') }}" class="flex h-10 items-center px-2 text-xs font-extrabold uppercase tracking-[1px] text-admin-accent underline">Ver todo</a>
                        @endif
                    </div>
                </div>
                @if ($allLinks->count() > 1)
                    {{-- Marca los enlaces que quieres comparar y toca «Filtrar»; sin marcar ninguno se ven todos. --}}
                    <fieldset class="flex flex-wrap items-center gap-2">
                        <legend class="sr-only">Ver solo estos enlaces</legend>
                        <span class="text-[11px] font-extrabold uppercase tracking-[1px] text-admin-text-secondary" aria-hidden="true">Ver solo:</span>
                        @foreach ($allLinks as $option)
                            <label class="flex cursor-pointer items-center gap-2 rounded-full border border-admin-border-strong px-3 py-1.5 text-xs font-bold text-admin-text has-[:checked]:border-admin-accent has-[:checked]:bg-admin-accent-soft has-[:checked]:text-admin-accent">
                                <input type="checkbox" name="enlaces[]" value="{{ $option->id }}" @checked(in_array($option->id, $selected, true)) class="size-3.5 accent-[var(--color-admin-accent,#c8141b)]">
                                {{ $option->name }}@unless ($option->active)<span class="font-medium text-admin-text-secondary">(desactivado)</span>@endunless
                            </label>
                        @endforeach
                    </fieldset>
                @endif
            </form>
            @forelse ($links as $link)
                <div class="flex flex-col gap-3 border-b border-admin-border px-5 py-4 last:border-b-0 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between lg:px-6">
                    <div class="min-w-0">
                        <p class="text-sm font-black text-admin-text">{{ $link->name }}
                            <span class="ml-2 text-xs font-extrabold uppercase {{ $link->active ? 'text-emerald-700' : 'text-admin-text-secondary' }}">{{ $link->active ? 'Activo' : 'Desactivado' }}</span>
                        </p>
                        <p class="mt-1 break-all text-sm text-admin-accent">{{ url('/c/'.$link->slug) }}</p>
                        <p class="mt-1 text-xs text-admin-text-secondary">
                            Lleva a: {{ $link->combo?->name ?? 'combo eliminado' }}{{ $link->combo?->status === false ? ' (combo inactivo: el enlace no abre)' : '' }}
                            · Visitas: {{ $link->clicks }}
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <form action="{{ route('admin.campanas.toggle', $link) }}" method="POST">
                            @csrf @method('PATCH')
                            <button type="submit" class="border border-admin-border-strong px-4 py-2.5 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">{{ $link->active ? 'Desactivar' : 'Activar' }}</button>
                        </form>
                        <form action="{{ route('admin.campanas.destroy', $link) }}" method="POST" onsubmit="return confirm('¿Eliminar este enlace? Dejará de funcionar.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="border border-red-200 px-4 py-2.5 text-xs font-extrabold uppercase tracking-[1px] text-red-700">Eliminar</button>
                        </form>
                    </div>
                    {{-- Embudo (App\Support\CampaignStats): personas distintas (un navegador = una persona) en cada paso. --}}
                    @php
                        $linkStats = $stats[$link->id] ?? null;
                        $top = max(1, (int) ($linkStats['steps']['visita'] ?? 0));
                    @endphp
                    @if ($linkStats)
                        <section class="basis-full border-t border-admin-border pt-3" aria-label="Embudo de {{ $link->name }}">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Embudo de la campaña</p>
                                <p class="text-xs text-admin-text-secondary">
                                    @if ($from || $to)
                                        {{ $from ? 'Del '.$from->format('d/m/Y') : 'Hasta' }}{{ $to ? ($from ? ' al ' : ' el ').$to->format('d/m/Y') : ' a hoy' }}
                                    @else
                                        {{ $linkStats['since'] ? 'Desde el '.\Illuminate\Support\Carbon::parse($linkStats['since'])->timezone('America/Lima')->format('d/m/Y') : 'Aún sin visitas medidas' }}
                                    @endif
                                    · Ventas confirmadas: <b class="text-admin-text">{{ $money($linkStats['sales']) }}</b>
                                    ({{ $linkStats['confirmed'] }} de {{ $linkStats['orders'] }} {{ $linkStats['orders'] === 1 ? 'pedido' : 'pedidos' }})
                                    · <a href="{{ route('admin.pedidos.index', ['campana' => $link->id]) }}" class="font-bold text-admin-accent underline">Ver pedidos</a>
                                </p>
                            </div>
                            <ol class="mt-3 flex flex-col gap-1.5">
                                @php $previous = null; @endphp
                                @foreach (\App\Support\CampaignStats::STEPS as $step => $stepLabel)
                                    @php
                                        $people = (int) $linkStats['steps'][$step];
                                        $width = $people > 0 ? max(2, round($people / $top * 100)) : 0;
                                        $rate = $previous ? round($people / $previous * 100) : null;
                                        $previous = $people;
                                    @endphp
                                    <li class="grid grid-cols-[minmax(0,210px)_1fr_auto] items-center gap-3 text-sm">
                                        <span class="truncate text-admin-text">{{ $loop->iteration }}. {{ $stepLabel }}</span>
                                        <span class="h-3 bg-admin-border" aria-hidden="true"><span class="block h-3 bg-admin-accent" style="width: {{ $width }}%"></span></span>
                                        <span class="w-36 text-right tabular-nums text-admin-text">
                                            <b>{{ $people }}</b> {{ $people === 1 ? 'persona' : 'personas' }}
                                            @if ($rate !== null)<span class="text-xs text-admin-text-secondary">· {{ $rate }}%</span>@endif
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                            <p class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-admin-text-secondary">
                                @foreach (\App\Support\CampaignStats::EXTRAS as $extra => $extraLabel)
                                    <span>{{ $extraLabel }}: <b class="text-admin-text">{{ $linkStats['extras'][$extra] }}</b></span>
                                @endforeach
                            </p>
                            <p class="mt-1 text-xs text-admin-text-secondary">Personas distintas (un navegador = una persona). El % es cuántos pasaron del paso anterior. «Tocó Pagar» = pedido creado; «Pedido confirmado» incluye pagados, separos pagados y contraentrega. Con fechas, cada persona cuenta el día en que dio ese paso por primera vez.</p>
                        </section>
                    @endif
                    <details class="basis-full border-t border-admin-border pt-3">
                        <summary class="cursor-pointer text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Editar enlace y textos de la landing</summary>
                        <form action="{{ route('admin.campanas.update', $link) }}" method="POST" class="mt-3 grid gap-3 sm:grid-cols-2">
                            @csrf @method('PATCH')
                            <label>
                                <span class="{{ $label }}">Nombre de la campaña</span>
                                <input type="text" name="name" value="{{ old('name', $link->name) }}" class="{{ $field }}" required>
                            </label>
                            <label>
                                <span class="{{ $label }}">Dirección (/c/…)</span>
                                <input type="text" name="slug" value="{{ old('slug', $link->slug) }}" class="{{ $field }}" required>
                            </label>
                            <label class="sm:col-span-2">
                                <span class="{{ $label }}">Combo al que lleva</span>
                                <select name="combo_id" class="{{ $field }}" required>
                                    @foreach ($combos as $combo)
                                        <option value="{{ $combo->id }}" @selected((int) old('combo_id', $link->combo_id) === $combo->id)>{{ $combo->name }} · {{ $money($combo->price) }} (#{{ $combo->id }})</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>
                                <span class="{{ $label }}">Titular de la landing (opcional)</span>
                                <input type="text" name="headline" value="{{ old('headline', $link->headline) }}" class="{{ $field }}" placeholder="Si lo dejas vacío, sale el nombre del combo">
                            </label>
                            <label>
                                <span class="{{ $label }}">Texto de la landing (opcional)</span>
                                <input type="text" name="intro" value="{{ old('intro', $link->intro) }}" class="{{ $field }}" placeholder="Una frase corta bajo el titular">
                            </label>
                            <label>
                                <span class="{{ $label }}">Calificación de clientes (opcional, 1 a 5)</span>
                                <input type="number" step="0.1" min="1" max="5" name="rating" value="{{ old('rating', $link->rating) }}" class="{{ $field }}" placeholder="4.9">
                            </label>
                            <label>
                                <span class="{{ $label }}">Combos vendidos (opcional)</span>
                                <input type="number" step="1" min="0" name="sold" value="{{ old('sold', $link->sold) }}" class="{{ $field }}" placeholder="900">
                            </label>
                            <p class="text-xs text-admin-text-secondary sm:col-span-2">Con la calificación llena, la landing muestra las estrellas bajo el titular («★★★★★ 4.9 · 900 combos vendidos»). Usa datos reales.</p>
                            <div class="sm:col-span-2">
                                <button type="submit" class="bg-admin-text px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Guardar enlace</button>
                            </div>
                        </form>
                    </details>
                    <details class="basis-full border-t border-admin-border pt-3">
                        <summary class="cursor-pointer text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Remate de la landing ({{ count($link->remateItems()) }} de 3)</summary>
                        <p class="mt-2 text-xs text-admin-text-secondary">Prendas que la clienta de este enlace puede sumar en la página de datos, a su precio de remate. Sin prendas, no sale el bloque.</p>
                        <form action="{{ route('admin.campanas.remate', $link) }}" method="POST" class="mt-3 grid gap-3">
                            @csrf @method('PATCH')
                            @for ($i = 0; $i < 3; $i++)
                                @php($row = $link->remateItems()[$i] ?? null)
                                <div class="grid gap-3 sm:grid-cols-[1fr_160px]">
                                    <label>
                                        <span class="{{ $label }}">Prenda {{ $i + 1 }}</span>
                                        <input type="text" name="items[{{ $i }}][product]" list="remate-productos" value="{{ old("items.$i.product", $row['product'] ?? '') }}" class="{{ $field }}" placeholder="Nombre del producto">
                                    </label>
                                    <label>
                                        <span class="{{ $label }}">Precio de remate (S/)</span>
                                        <input type="number" step="0.01" min="0.01" name="items[{{ $i }}][price]" value="{{ old("items.$i.price", $row['price'] ?? '') }}" class="{{ $field }}">
                                    </label>
                                </div>
                            @endfor
                            <datalist id="remate-productos">
                                @foreach ($productNames as $productName)
                                    <option value="{{ $productName }}"></option>
                                @endforeach
                            </datalist>
                            <div>
                                <button type="submit" class="bg-admin-text px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Guardar remate</button>
                            </div>
                        </form>
                    </details>
                    <details class="basis-full border-t border-admin-border pt-3">
                        <summary class="cursor-pointer text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Guía de tallas de la landing ({{ count($link->sizeChart()) }} tallas)</summary>
                        <p class="mt-2 text-xs text-admin-text-secondary">Medidas de la prenda en cm. Vienen con la tabla de medidas del polo Overshark (Manga = largo de manga). Solo salen las tallas con todas sus medidas; si borras todas, vuelve la tabla por defecto.</p>
                        <form action="{{ route('admin.campanas.medidas', $link) }}" method="POST" class="mt-3 overflow-x-auto">
                            @csrf @method('PATCH')
                            <table class="w-full min-w-120 text-sm">
                                <thead>
                                    <tr class="text-left text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary">
                                        <th class="py-1.5 pr-2">Talla</th>
                                        @foreach (\App\Models\CampaignLink::MEASURES as $measureLabel)
                                            <th class="py-1.5 pr-2">{{ $measureLabel }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach (\App\Models\CampaignLink::SIZES as $size)
                                        <tr>
                                            <td class="py-1 pr-2 font-black text-admin-text">{{ $size }}</td>
                                            @foreach (\App\Models\CampaignLink::MEASURES as $key => $measureLabel)
                                                <td class="py-1 pr-2">
                                                    <input type="number" step="0.5" min="1" max="300" name="medidas[{{ $size }}][{{ $key }}]" value="{{ old("medidas.$size.$key", $link->medidasOrDefault()[$size][$key] ?? '') }}" class="{{ $field }}" aria-label="{{ $measureLabel }} talla {{ $size }} (cm)">
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <button type="submit" class="mt-3 bg-admin-text px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Guardar guía de tallas</button>
                        </form>
                    </details>
                </div>
            @empty
                <p class="px-5 py-6 text-sm text-admin-text-secondary lg:px-6">Todavía no hay enlaces de campaña.</p>
            @endforelse
        </section>
    </div>
@endsection
