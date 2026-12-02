@extends('layouts.admin')

{{--
    Admin → Ventas → Ventas por marca (App\Support\BrandSales · BrandSalesController): totales del periodo, una tarjeta
    por marca (Overshark hombre, Overshark Girls, Bravos y Zazu distribución), ventas por día, prendas vendidas por marca,
    servicio de envío y a qué marca va cada empresa de Zazu. Exporta a CSV (Excel).
--}}

@section('title', 'Ventas por marca')

@php
    $money = fn (float $amount) => 'S/ '.number_format($amount, 2);
    $card = 'rounded-sm border border-admin-border bg-admin-surface';
    $label = 'text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary';
    $colors = ['overshark' => '#cc1f16', 'girls' => '#ff4f9a', 'bravos' => '#e0b800', 'zazu' => '#5f5c57'];
    $query = fn (array $changes = []) => array_filter(array_merge(request()->only(['periodo', 'desde', 'hasta', 'ventas']), $changes), fn ($value) => $value !== null && $value !== '');
    $maxDay = max(1, (float) $report['days']->map(fn (array $day) => array_sum(array_slice($day, 1)))->max());
    $periods = \App\Http\Controllers\Admin\BrandSalesController::PERIODS;
@endphp

@section('content')
    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-4 border-b-2 border-admin-text pb-4.5 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-col gap-1.5">
                <p class="text-xs font-extrabold uppercase tracking-[2px] text-admin-accent">Ventas / Por marca</p>
                <h1 class="font-admin-display text-[32px] font-black uppercase leading-[1.05] text-admin-text sm:text-[46px] sm:leading-11.5">Ventas por marca</h1>
                <p class="max-w-160 text-sm text-admin-text-secondary">
                    Del {{ $from->format('d/m/Y') }} al {{ $to->format('d/m/Y') }} · {{ \App\Support\BrandSales::SCOPES[$scope]['label'] }} ({{ \App\Support\BrandSales::SCOPES[$scope]['help'] }}).
                    Los montos de las prendas ya tienen descontados los descuentos y combos; el envío se muestra aparte como servicio.
                </p>
            </div>
            <a href="{{ route('admin.ventas-marcas.export', $query()) }}" class="shrink-0 border border-admin-border-strong bg-admin-surface px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Exportar a Excel (CSV)</a>
        </div>

        @if (session('status'))
            <div class="rounded-sm border border-admin-success bg-admin-success-soft px-4 py-3 text-sm font-semibold text-admin-success">{{ session('status') }}</div>
        @endif

        {{-- Filtros --}}
        <form method="GET" action="{{ route('admin.ventas-marcas.index') }}" class="{{ $card }} flex flex-wrap items-end gap-3 p-4" data-sales-filters>
            <label class="flex flex-col gap-1.5"><span class="{{ $label }}">Periodo</span>
                <select name="periodo" class="h-10 rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm" data-period>
                    @foreach ($periods as $value => $text)<option value="{{ $value }}" @selected($period === $value)>{{ $text }}</option>@endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1.5 @if ($period !== 'rango') hidden @endif" data-range><span class="{{ $label }}">Desde</span>
                <input type="date" name="desde" value="{{ $from->toDateString() }}" class="h-10 rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm">
            </label>
            <label class="flex flex-col gap-1.5 @if ($period !== 'rango') hidden @endif" data-range><span class="{{ $label }}">Hasta</span>
                <input type="date" name="hasta" value="{{ $to->toDateString() }}" class="h-10 rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm">
            </label>
            <label class="flex flex-col gap-1.5"><span class="{{ $label }}">Qué pedidos cuentan</span>
                <select name="ventas" class="h-10 rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm">
                    @foreach (\App\Support\BrandSales::SCOPES as $value => $option)<option value="{{ $value }}" @selected($scope === $value)>{{ $option['label'] }}</option>@endforeach
                </select>
            </label>
            <button type="submit" class="h-10 bg-admin-navy px-5 text-xs font-extrabold uppercase tracking-[1px] text-white">Ver</button>
        </form>

        {{-- Totales --}}
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            @foreach ([
                ['Vendido en prendas', $money($report['total']['amount']), $report['total']['units'].' unidades'],
                ['Servicio de envío', $money($report['service']['amount']), 'Cobrado en los pedidos'],
                ['Ingresos totales', $money($report['total']['revenue']), 'Prendas + envío'],
                ['Pedidos', (string) $report['total']['orders'], 'En el periodo'],
                ['Ticket promedio', $money($report['total']['average']), 'Prendas por pedido'],
            ] as [$title, $value, $note])
                <div class="{{ $card }} flex flex-col gap-1 p-4">
                    <p class="{{ $label }}">{{ $title }}</p>
                    <p class="font-admin-display text-[28px] font-black leading-none text-admin-text">{{ $value }}</p>
                    <p class="text-xs text-admin-text-muted">{{ $note }}</p>
                </div>
            @endforeach
        </div>

        {{-- Una tarjeta por marca --}}
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            @foreach ($report['brands'] as $brand)
                <a href="#prendas" data-brand-filter="{{ $brand['key'] }}" class="{{ $card }} flex flex-col gap-3 p-4 hover:border-admin-text" style="border-top: 4px solid {{ $colors[$brand['key']] }}">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-sm font-extrabold text-admin-text">{{ $brand['label'] }}</p>
                        <p class="text-xs font-bold text-admin-text-secondary">{{ number_format($brand['share'], 1) }}%</p>
                    </div>
                    <p class="font-admin-display text-[30px] font-black leading-none text-admin-text">{{ $money($brand['amount']) }}</p>
                    <span class="block h-1.5 w-full overflow-hidden rounded-full bg-admin-canvas"><span class="block h-full" style="width: {{ $brand['share'] }}%; background: {{ $colors[$brand['key']] }}"></span></span>
                    <dl class="grid grid-cols-3 gap-2 text-xs">
                        <div><dt class="text-admin-text-muted">Unidades</dt><dd class="font-bold text-admin-text">{{ $brand['units'] }}</dd></div>
                        <div><dt class="text-admin-text-muted">Pedidos</dt><dd class="font-bold text-admin-text">{{ $brand['orders'] }}</dd></div>
                        <div><dt class="text-admin-text-muted">Ticket</dt><dd class="font-bold text-admin-text">{{ $money($brand['average']) }}</dd></div>
                    </dl>
                </a>
            @endforeach
        </div>

        {{-- Ventas por día --}}
        <section class="{{ $card }} p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-admin-display text-xl font-black uppercase text-admin-text">Ventas por día</h2>
                <div class="flex flex-wrap gap-3 text-xs">
                    @foreach (\App\Support\BrandSales::BRANDS as $key => $name)
                        <span class="flex items-center gap-1.5"><span class="size-3 rounded-sm" style="background: {{ $colors[$key] }}"></span>{{ $name }}</span>
                    @endforeach
                </div>
            </div>
            @if ($report['days']->isEmpty())
                <p class="py-8 text-center text-sm text-admin-text-muted">No hay ventas en este periodo.</p>
            @else
                <div class="flex h-48 items-end gap-1 overflow-x-auto border-b border-admin-border pb-px">
                    @foreach ($report['days'] as $day)
                        @php
                            $dayTotal = array_sum(array_slice($day, 1));
                        @endphp
                        <div class="flex h-full min-w-6 max-w-14 flex-1 flex-col justify-end" title="{{ \Carbon\Carbon::parse($day['day'])->format('d/m') }}: {{ $money($dayTotal) }}">
                            @foreach (array_reverse(array_keys(\App\Support\BrandSales::BRANDS)) as $key)
                                @if ($day[$key] > 0)<span class="block w-full" style="height: {{ round($day[$key] / $maxDay * 100, 2) }}%; background: {{ $colors[$key] }}"></span>@endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex justify-between text-[11px] text-admin-text-muted">
                    <span>{{ \Carbon\Carbon::parse($report['days']->first()['day'])->format('d/m') }}</span>
                    <span>{{ \Carbon\Carbon::parse($report['days']->last()['day'])->format('d/m') }}</span>
                </div>
            @endif
        </section>

        <div class="grid gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            {{-- Prendas vendidas por marca --}}
            <section id="prendas" class="{{ $card }} scroll-mt-20">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-admin-border p-4">
                    <h2 class="font-admin-display text-xl font-black uppercase text-admin-text">Prendas vendidas</h2>
                    <div class="flex flex-wrap gap-1.5" role="tablist" data-brand-tabs>
                        <button type="button" class="border border-admin-text bg-admin-navy px-3 py-1.5 text-xs font-extrabold uppercase text-white" data-brand-tab="">Todas</button>
                        @foreach (\App\Support\BrandSales::BRANDS as $key => $name)
                            <button type="button" class="border border-admin-border-strong px-3 py-1.5 text-xs font-extrabold uppercase text-admin-text" data-brand-tab="{{ $key }}">{{ $name }}</button>
                        @endforeach
                    </div>
                </div>
                @if ($report['products']->isEmpty())
                    <p class="p-8 text-center text-sm text-admin-text-muted">No hay prendas vendidas en este periodo.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-admin-canvas text-left text-xs uppercase tracking-[1px] text-admin-text-secondary">
                                <tr><th class="px-4 py-2">Prenda</th><th class="px-4 py-2">Marca</th><th class="px-4 py-2 text-right">Unidades</th><th class="px-4 py-2 text-right">Pedidos</th><th class="px-4 py-2 text-right">Ventas</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($report['products'] as $row)
                                    <tr class="border-t border-admin-border" data-brand-row="{{ $row['brand'] }}">
                                        <td class="px-4 py-2 font-bold text-admin-text">{{ $row['name'] }}</td>
                                        <td class="px-4 py-2"><span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-full" style="background: {{ $colors[$row['brand']] }}"></span>{{ \App\Support\BrandSales::BRANDS[$row['brand']] }}</span></td>
                                        <td class="px-4 py-2 text-right">{{ $row['units'] }}</td>
                                        <td class="px-4 py-2 text-right">{{ $row['orders'] }}</td>
                                        <td class="px-4 py-2 text-right font-bold">{{ $money($row['amount']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <div class="flex flex-col gap-5">
                {{-- Servicio de envío --}}
                <section class="{{ $card }}">
                    <h2 class="border-b border-admin-border p-4 font-admin-display text-xl font-black uppercase text-admin-text">Servicio de envío</h2>
                    <table class="w-full text-sm">
                        <tbody>
                            @foreach ($report['service']['rows'] as $row)
                                <tr class="border-t border-admin-border first:border-t-0">
                                    <td class="px-4 py-2 text-admin-text">{{ $row['label'] }}<span class="block text-xs text-admin-text-muted">{{ $row['orders'] }} {{ $row['orders'] === 1 ? 'pedido' : 'pedidos' }}</span></td>
                                    <td class="px-4 py-2 text-right font-bold">{{ $money($row['amount_rounded']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="border-t-2 border-admin-text"><td class="px-4 py-2 font-extrabold">Total envío</td><td class="px-4 py-2 text-right font-extrabold">{{ $money($report['service']['amount']) }}</td></tr>
                        </tbody>
                    </table>
                </section>

                {{-- Empresas de Zazu --}}
                <details class="{{ $card }}">
                    <summary class="cursor-pointer p-4 font-admin-display text-xl font-black uppercase text-admin-text">Empresas de Zazu</summary>
                    <form method="POST" action="{{ route('admin.ventas-marcas.companies') }}" class="flex flex-col gap-3 border-t border-admin-border p-4">
                        @csrf
                        @method('PUT')
                        <p class="text-xs text-admin-text-secondary">Cada prenda vendida cuenta para la marca de su empresa en Zazu. Las de Overshark se separan entre hombre y Girls por el nombre de la prenda (baby tee, top…).</p>
                        @foreach ($companies as $company)
                            <label class="flex flex-col gap-1.5"><span class="text-sm font-bold text-admin-text">{{ $company['name'] }} <span class="font-normal text-admin-text-muted">({{ $company['variants'] }} variantes)</span></span>
                                <select name="companies[{{ $company['id'] }}]" class="h-10 rounded-sm border border-admin-border-strong bg-admin-surface px-3 text-sm">
                                    @foreach (\App\Support\BrandSales::COMPANY_TARGETS as $value => $text)<option value="{{ $value }}" @selected($company['target'] === $value)>{{ $text }}</option>@endforeach
                                </select>
                            </label>
                        @endforeach
                        <button type="submit" class="self-start bg-admin-navy px-5 py-2.5 text-xs font-extrabold uppercase tracking-[1px] text-white">Guardar</button>
                    </form>
                </details>
            </div>
        </div>
    </div>

    <script>
        // Periodo «Elegir fechas» muestra las fechas; las pestañas filtran la tabla de prendas por marca.
        (() => {
            const period = document.querySelector('[data-period]');
            period?.addEventListener('change', () => {
                document.querySelectorAll('[data-range]').forEach((el) => el.classList.toggle('hidden', period.value !== 'rango'));
                if (period.value !== 'rango') period.form.requestSubmit();
            });
            const tabs = [...document.querySelectorAll('[data-brand-tab]')];
            const select = (brand) => {
                tabs.forEach((tab) => {
                    const on = tab.dataset.brandTab === brand;
                    tab.className = on
                        ? 'border border-admin-text bg-admin-navy px-3 py-1.5 text-xs font-extrabold uppercase text-white'
                        : 'border border-admin-border-strong px-3 py-1.5 text-xs font-extrabold uppercase text-admin-text';
                    tab.setAttribute('aria-selected', String(on));
                });
                document.querySelectorAll('[data-brand-row]').forEach((row) => { row.hidden = brand !== '' && row.dataset.brandRow !== brand; });
            };
            tabs.forEach((tab) => tab.addEventListener('click', () => select(tab.dataset.brandTab)));
            // Las tarjetas de marca filtran la tabla.
            document.querySelectorAll('[data-brand-filter]').forEach((link) => link.addEventListener('click', () => select(link.dataset.brandFilter)));
        })();
    </script>
@endsection
