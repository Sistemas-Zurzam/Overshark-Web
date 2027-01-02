@extends('layouts.admin')

@section('title', 'Dashboard')

@php
    use App\Support\BrandSales;
    use App\Support\Checkout;

    $money = fn (float $value) => 'S/ '.number_format($value, 2);
    $periods = \App\Http\Controllers\Admin\BrandSalesController::PERIODS;
    $total = array_sum(array_column($days, 'amount'));

    // Gráfico de evolución (SVG): área roja con la línea arriba y un punto en el último día.
    $chartW = 760; $chartH = 230; $padL = 56; $padR = 14; $padT = 12; $padB = 30;
    $plotW = $chartW - $padL - $padR; $plotH = $chartH - $padT - $padB;
    $maxAmount = max(array_column($days, 'amount') ?: [0]);
    // Escala del eje: 5 líneas con un paso redondo (1, 2 o 5 × 10ⁿ).
    $raw = max($maxAmount, 1) / 5;
    $magnitude = 10 ** floor(log10($raw));
    $step = (($raw / $magnitude) <= 1 ? 1 : (($raw / $magnitude) <= 2 ? 2 : (($raw / $magnitude) <= 5 ? 5 : 10))) * $magnitude;
    $yMax = $maxAmount <= 0 ? 500 : $step * 5;
    $count = count($days);
    $xAt = fn (int $i) => $padL + ($count > 1 ? $plotW * $i / ($count - 1) : $plotW / 2);
    $yAt = fn (float $v) => $padT + $plotH - ($yMax > 0 ? $plotH * $v / $yMax : 0);
    $points = collect($days)->values()->map(fn ($d, $i) => round($xAt($i), 1).','.round($yAt($d['amount']), 1))->all();
    $line = 'M'.implode(' L', $points);
    $area = $line.' L'.round($xAt($count - 1), 1).','.($padT + $plotH).' L'.round($xAt(0), 1).','.($padT + $plotH).' Z';
    $labelEvery = max(1, (int) ceil($count / 15));
    $lastPoint = $count ? ['x' => $xAt($count - 1), 'y' => $yAt($days[$count - 1]['amount'])] : null;

    // Dona de ventas por marca.
    $radius = 54; $circ = 2 * M_PI * $radius; $offset = 0;

    $statusTone = function (string $status): string {
        return match (true) {
            in_array($status, [Checkout::STATUS_PAID, Checkout::STATUS_DEPOSIT_PAID, Checkout::STATUS_COD, 'Enviado', 'Entregado'], true) => 'bg-admin-success-soft text-admin-success',
            in_array($status, [Checkout::STATUS_PENDING, Checkout::STATUS_AWAITING_QR, Checkout::STATUS_VERIFYING], true) => 'bg-admin-warning-soft text-admin-warning',
            default => 'bg-admin-subtle text-admin-text-secondary',
        };
    };
    $label = 'text-[11px] font-extrabold uppercase tracking-[1.5px] text-admin-text-secondary';
    $select = 'h-10 w-full rounded-sm border border-admin-border-strong bg-admin-surface pl-10 pr-8 text-sm font-medium text-admin-text';
    $icons = [
        'sales' => '<path d="M5 8h14l-1.2 12H6.2L5 8Z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/>',
        'orders' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
        'average' => '<path d="M3 12 12 3h8v8l-9 9-8-8Z"/><circle cx="16" cy="8" r="1.5"/>',
        'buyers' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
    ];
@endphp

@section('content')
    <div class="flex flex-col gap-5">
        <div class="flex flex-col gap-1.5">
            <p class="text-xs font-extrabold uppercase tracking-[2px] text-admin-accent">Inicio</p>
            <h1 class="font-admin-display text-[32px] font-black uppercase leading-[1.05] text-admin-text sm:text-[46px]">Resumen de ventas</h1>
            <p class="text-sm text-admin-text-secondary">Visión ejecutiva del rendimiento de tu tienda de moda OVERSHARK.</p>
        </div>

        {{-- Filtros --}}
        <form method="GET" action="{{ route('admin.dashboard') }}" class="grid grid-cols-1 gap-4 rounded-sm border border-admin-border bg-admin-surface p-5 sm:grid-cols-2 xl:flex xl:items-end">
            <label class="flex flex-1 flex-col gap-2">
                <span class="{{ $label }}">Rango de fechas</span>
                <span class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4.5 -translate-y-1/2 text-admin-text-secondary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>
                    <select name="periodo" class="{{ $select }}" data-periodo>
                        @foreach ($periods as $key => $name)
                            <option value="{{ $key }}" @selected($period === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </span>
            </label>
            <div class="flex flex-1 gap-2 {{ $period === 'rango' ? '' : 'hidden' }}" data-rango>
                <label class="flex flex-1 flex-col gap-2"><span class="{{ $label }}">Desde</span><input type="date" name="desde" value="{{ $from->toDateString() }}" class="h-10 rounded-sm border border-admin-border-strong px-3 text-sm"></label>
                <label class="flex flex-1 flex-col gap-2"><span class="{{ $label }}">Hasta</span><input type="date" name="hasta" value="{{ $to->toDateString() }}" class="h-10 rounded-sm border border-admin-border-strong px-3 text-sm"></label>
            </div>
            <label class="flex flex-1 flex-col gap-2">
                <span class="{{ $label }}">Marca</span>
                <span class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4.5 -translate-y-1/2 text-admin-text-secondary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M3 12 12 3h8v8l-9 9-8-8Z"/><circle cx="16" cy="8" r="1.5"/></svg>
                    <select name="marca" class="{{ $select }}">
                        <option value="">Todas las marcas</option>
                        @foreach (collect(BrandSales::BRANDS)->except('zazu') as $key => $name)
                            <option value="{{ $key }}" @selected($brand === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </span>
            </label>
            <label class="flex flex-1 flex-col gap-2">
                <span class="{{ $label }}">Canal de venta</span>
                <span class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 size-4.5 -translate-y-1/2 text-admin-text-secondary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/></svg>
                    <select name="canal" class="{{ $select }}">
                        <option value="">Todos los canales</option>
                        @foreach (BrandSales::CHANNELS as $key => $name)
                            <option value="{{ $key }}" @selected($channel === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </span>
            </label>
            <button type="submit" class="flex h-10 shrink-0 items-center justify-center gap-2 self-end rounded-sm bg-admin-accent px-6 text-xs font-extrabold uppercase tracking-[1px] text-white transition hover:bg-[#a8180f] ">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 5h16l-6 7.5V19l-4 1.5v-8L4 5Z"/></svg>
                Aplicar filtros
            </button>
        </form>

        @if ($alerts)
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 rounded-sm bg-admin-warning-soft px-4 py-2.5">
                <span class="text-[11px] font-extrabold uppercase tracking-[1px] text-admin-warning">Requiere atención</span>
                @foreach ($alerts as $alert)
                    <a href="{{ $alert['url'] }}" class="flex items-center gap-2 text-[13px] font-semibold text-admin-warning hover:underline">
                        <img src="{{ asset('images/admin/dot-warning.svg') }}" class="size-1.5" alt="">{{ $alert['text'] }}
                    </a>
                @endforeach
            </div>
        @endif

        {{-- Indicadores --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($kpis as $kpi)
                <div class="flex items-start justify-between gap-3 rounded-sm border border-admin-border border-t-[3px] border-t-admin-accent bg-admin-surface p-5">
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <p class="{{ $label }}">{{ $kpi['label'] }}</p>
                        <p class="font-admin-display text-[34px] font-black leading-10 text-admin-text sm:text-[40px]">{{ $kpi['value'] }}</p>
                        @if ($kpi['change'] !== null)
                            <p class="flex items-center gap-1 text-xs font-semibold {{ $kpi['change'] >= 0 ? 'text-admin-success' : 'text-admin-danger' }}">
                                <svg class="size-3.5 {{ $kpi['change'] >= 0 ? '' : 'rotate-180' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                                {{ sprintf('%+.1f%%', $kpi['change']) }} vs. periodo anterior
                            </p>
                        @else
                            <p class="text-xs font-semibold text-admin-text-muted">{{ $kpi['any'] ? 'Sin datos del periodo anterior' : 'Sin ventas en el periodo' }}</p>
                        @endif
                    </div>
                    <span class="grid size-12 shrink-0 place-items-center rounded-sm bg-admin-danger-soft text-admin-accent">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">{!! $icons[$kpi['key']] !!}</svg>
                    </span>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.75fr)_minmax(0,1fr)]">
            {{-- Evolución de ventas --}}
            <div class="flex flex-col gap-4 rounded-sm border border-admin-border bg-admin-surface p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="font-admin-display text-2xl font-black uppercase leading-none text-admin-text sm:text-[28px]">Evolución de ventas</h2>
                        <p class="mt-1 text-[13px] text-admin-text-secondary">Ventas confirmadas por día, sin contar el envío.</p>
                    </div>
                    <div class="text-right">
                        <p class="text-[11px] font-extrabold uppercase tracking-[1.5px] text-admin-accent">Total del periodo</p>
                        <p class="font-admin-display text-[26px] font-black leading-8 text-admin-text">{{ $money($total) }}</p>
                    </div>
                </div>
                <svg viewBox="0 0 {{ $chartW }} {{ $chartH }}" class="h-auto w-full" role="img" aria-label="Ventas por día del {{ $from->format('d/m/Y') }} al {{ $to->format('d/m/Y') }}: total {{ $money($total) }}">
                    <defs>
                        <linearGradient id="sales-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#cc1f16" stop-opacity=".35"/><stop offset="1" stop-color="#cc1f16" stop-opacity=".04"/></linearGradient>
                    </defs>
                    @for ($i = 0; $i <= 5; $i++)
                        @php($y = $padT + $plotH * $i / 5)
                        <line x1="{{ $padL }}" x2="{{ $chartW - $padR }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#eceef1" stroke-width="1"/>
                        <text x="{{ $padL - 8 }}" y="{{ $y + 4 }}" text-anchor="end" font-size="11" fill="#65717c">S/ {{ number_format($yMax * (5 - $i) / 5) }}</text>
                    @endfor
                    @if ($count)
                        <path d="{{ $area }}" fill="url(#sales-fill)"/>
                        <path d="{{ $line }}" fill="none" stroke="#cc1f16" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/>
                        <circle cx="{{ $lastPoint['x'] }}" cy="{{ $lastPoint['y'] }}" r="4.5" fill="#fff" stroke="#cc1f16" stroke-width="2"/>
                        @foreach ($days as $i => $day)
                            @if ($i % $labelEvery === 0 ? ($count - 1 - $i >= $labelEvery || $i === $count - 1) : ($i === $count - 1))
                                <text x="{{ $xAt($i) }}" y="{{ $chartH - 8 }}" text-anchor="middle" font-size="11" fill="#65717c">{{ \Carbon\Carbon::parse($day['day'])->locale('es')->isoFormat('D MMM') }}</text>
                            @endif
                            <circle cx="{{ $xAt($i) }}" cy="{{ $yAt($day['amount']) }}" r="7" fill="transparent"><title>{{ \Carbon\Carbon::parse($day['day'])->locale('es')->isoFormat('D [de] MMMM') }}: {{ $money($day['amount']) }}</title></circle>
                        @endforeach
                    @endif
                </svg>
            </div>

            {{-- Ventas por marca --}}
            <div class="flex flex-col gap-4 rounded-sm border border-admin-border bg-admin-surface p-6">
                <div>
                    <h2 class="font-admin-display text-2xl font-black uppercase leading-none text-admin-text sm:text-[28px]">Ventas por marca</h2>
                    <p class="mt-1 text-[13px] text-admin-text-secondary">Distribución de ventas confirmadas.</p>
                </div>
                <div class="flex flex-col items-center gap-5 sm:flex-row xl:flex-col min-[1800px]:flex-row">
                    <div class="relative size-44 shrink-0">
                        <svg viewBox="0 0 140 140" class="size-full -rotate-90" role="img" aria-label="Ventas por marca: {{ collect($brands)->map(fn ($b) => $b['label'].' '.$b['share'].'%')->implode(', ') }}">
                            <circle cx="70" cy="70" r="{{ $radius }}" fill="none" stroke="#eceef1" stroke-width="26"/>
                            @foreach ($brands as $row)
                                @if ($row['share'] > 0)
                                    @php($length = $circ * $row['share'] / 100)
                                    <circle cx="70" cy="70" r="{{ $radius }}" fill="none" stroke="{{ $row['color'] }}" stroke-width="26" stroke-dasharray="{{ $length }} {{ $circ - $length }}" stroke-dashoffset="{{ -$offset }}"><title>{{ $row['label'] }}: {{ $money($row['amount']) }}</title></circle>
                                    @php($offset += $length)
                                @endif
                            @endforeach
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                            <p class="font-admin-display text-[20px] font-black leading-6 text-admin-text">{{ $money($brandsTotal) }}</p>
                            <p class="text-[10px] font-bold uppercase tracking-[1px] text-admin-text-muted">Ventas totales</p>
                        </div>
                    </div>
                    <ul class="flex w-full flex-col gap-3">
                        @foreach ($brands as $row)
                            <li class="flex items-center gap-2.5 text-[13px] {{ $brand && $brand !== $row['key'] ? 'opacity-50' : '' }}">
                                <span class="size-3 shrink-0 rounded-full" style="background: {{ $row['color'] }}"></span>
                                <span class="min-w-0 flex-1 font-bold uppercase text-admin-text">{{ $row['label'] }}</span>
                                <span class="shrink-0 text-right text-admin-text-secondary">{{ number_format($row['share'], 1) }}%</span>
                                <span class="w-24 shrink-0 whitespace-nowrap text-right font-semibold text-admin-text">{{ $money($row['amount']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <a href="{{ route('admin.ventas-marcas.index', ['periodo' => $period, 'desde' => $from->toDateString(), 'hasta' => $to->toDateString()]) }}" class="mt-auto text-xs font-extrabold uppercase tracking-[1px] text-admin-accent">Ver detalle por marca →</a>
            </div>
        </div>

        {{-- Pedidos recientes --}}
        <div class="flex flex-col gap-3 rounded-sm border border-admin-border bg-admin-surface p-6">
            <div class="flex items-center justify-between gap-3">
                <h2 class="font-admin-display text-2xl font-black uppercase leading-none text-admin-text sm:text-[28px]">Pedidos recientes</h2>
                <a href="{{ route('admin.pedidos.index') }}" class="flex items-center gap-1.5 text-xs font-extrabold uppercase tracking-[1px] text-admin-accent">Ver todos los pedidos <span aria-hidden="true">→</span></a>
            </div>
            @if ($recent->isEmpty())
                <p class="rounded-sm bg-admin-subtle px-6 py-10 text-center text-sm text-admin-text-secondary">Aún no hay pedidos. Cuando un cliente compre, lo verás aquí.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[880px] text-left text-[13px]">
                        <thead>
                            <tr class="border-b border-admin-border bg-admin-subtle text-[11px] font-extrabold uppercase tracking-[1px] text-admin-text-secondary">
                                <th class="px-3 py-2.5">N° de pedido</th><th class="px-3 py-2.5">Fecha</th><th class="px-3 py-2.5">Cliente</th><th class="px-3 py-2.5">Productos</th><th class="px-3 py-2.5">Total</th><th class="px-3 py-2.5">Canal</th><th class="px-3 py-2.5">Estado</th><th class="px-3 py-2.5"><span class="sr-only">Ver</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-admin-border">
                            @foreach ($recent as $row)
                                @php($order = $row['order'])
                                <tr>
                                    <td class="px-3 py-2.5"><a href="{{ route('admin.pedidos.show', $order) }}" class="font-extrabold text-admin-accent">{{ $order->displayNumber() }}</a></td>
                                    <td class="px-3 py-2.5 text-admin-text-secondary">{{ $order->created_at?->timezone('America/Lima')->locale('es')->isoFormat('D MMM YYYY, HH:mm') }}</td>
                                    <td class="px-3 py-2.5 font-medium text-admin-text">{{ \Illuminate\Support\Str::title(mb_strtolower((string) ($order->cliente_name ?: 'Cliente'))) }}</td>
                                    <td class="px-3 py-2.5">
                                        <span class="flex items-center gap-2">
                                            <span class="flex gap-1">
                                                @forelse ($row['images'] as $image)
                                                    <img src="{{ $image }}" alt="" class="size-8 rounded-sm bg-admin-subtle object-cover" loading="lazy">
                                                @empty
                                                    <span class="grid size-8 place-items-center rounded-sm bg-admin-subtle text-[9px] font-extrabold text-admin-text-muted">IMG</span>
                                                @endforelse
                                            </span>
                                            <span class="text-admin-text-secondary">{{ $row['units'] }} {{ $row['units'] === 1 ? 'producto' : 'productos' }}</span>
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 font-extrabold text-admin-text">{{ $money((float) $order->precio_total) }}</td>
                                    <td class="px-3 py-2.5 text-admin-text">{{ $row['channel'] }}</td>
                                    <td class="px-3 py-2.5"><span class="rounded-sm px-2 py-1 text-[11px] font-bold {{ $statusTone($row['status']) }}">{{ $row['status'] }}</span></td>
                                    <td class="px-3 py-2.5 text-right"><a href="{{ route('admin.pedidos.show', $order) }}" class="inline-grid size-8 place-items-center rounded-sm hover:bg-admin-subtle" aria-label="Ver pedido {{ $order->displayNumber() }}"><img src="{{ asset('images/admin/icon-more.svg') }}" class="size-4" alt=""></a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <script>
        document.querySelector('[data-periodo]')?.addEventListener('change', (event) => {
            document.querySelector('[data-rango]')?.classList.toggle('hidden', event.target.value !== 'rango');
        });
    </script>
@endsection
