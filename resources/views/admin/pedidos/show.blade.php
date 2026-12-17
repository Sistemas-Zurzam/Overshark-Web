@extends('layouts.admin')

@section('title', 'Pedido '.$order->displayNumber())

@php
    $place = $order->distrito ? collect([$order->distrito->name, $order->distrito->provincia?->name, $order->distrito->provincia?->departamento?->name])->filter()->implode(', ') : null;
@endphp

@section('content')
    <a href="{{ route('admin.pedidos.index') }}" class="text-sm font-bold text-cyan-700 hover:underline">← Pedidos</a>
    <div class="mb-8 mt-3 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-bold uppercase tracking-widest text-cyan-600">Pedido</p>
            <h1 class="mt-2 text-3xl font-black text-slate-950">{{ $order->displayNumber() }}</h1>
            <p class="mt-2 text-slate-500">{{ $order->created_at?->timezone('America/Lima')->format('d/m/Y H:i') }} · {{ $order->statusOrder?->name }}</p>
            @if ($order->nota_venta)
                <p class="mt-1 text-sm font-bold text-slate-700">Nota de venta del CRM · pedido web {{ $order->number_zazu }}</p>
            @endif
            {{-- Origen: enlace de campaña (/c/{slug}) del que vino el pedido; se guarda desde el 11/12/2026. --}}
            @php
                $campaign = $order->campaign_link_id ? \App\Models\CampaignLink::query()->find($order->campaign_link_id) : null;
            @endphp
            <p class="mt-1 text-sm font-bold {{ $order->campaign_link_id ? 'text-admin-accent' : 'text-slate-500' }}">
                @if ($order->campaign_link_id)
                    Origen: enlace de campaña «{{ $campaign?->name ?? 'eliminado' }}»@if ($campaign) · <span class="font-medium">/c/{{ $campaign->slug }}</span>@endif
                @elseif ($order->created_at?->gte(\App\Support\CampaignStats::TRACKING_SINCE))
                    Origen: venta normal (sin enlace de campaña)
                @else
                    Origen: sin dato (pedido anterior al 11/12/2026)
                @endif
            </p>
        </div>
        <form method="POST" action="{{ route('admin.pedidos.status', $order) }}" class="flex gap-2">
            @csrf @method('PATCH')
            <select name="status" class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">
                {{-- Los estados de pago los pone el sistema: si el pedido está en uno, se muestra sin poder elegirlo. --}}
                @if (! in_array($order->statusOrder?->name, $statuses, true))
                    <option value="" selected disabled>{{ $order->statusOrder?->name }} (automático)</option>
                @endif
                @foreach ($statuses as $statusName)
                    <option value="{{ $statusName }}" @selected($order->statusOrder?->name === $statusName)>{{ $statusName }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-xl bg-slate-950 px-5 py-3 text-sm font-bold text-white hover:bg-cyan-600">Guardar estado</button>
        </form>
    </div>

    {{-- Prueba o interno: el pedido sigue aquí, pero no cuenta en los reportes. --}}
    <form method="POST" action="{{ route('admin.pedidos.test', $order) }}" class="mb-6 flex flex-col gap-3 rounded-xl border px-4 py-3 text-sm sm:flex-row sm:items-center {{ $order->is_test ? 'border-amber-300 bg-amber-50 text-amber-900' : 'border-slate-200 bg-white text-slate-600' }}">
        @csrf @method('PATCH')
        @if ($order->is_test)
            <p class="flex-1"><b>Pedido de prueba o interno.</b> No cuenta en el dashboard, ventas por marca, compradores ni campañas.@if ($order->test_note) Nota: {{ $order->test_note }}.@endif</p>
            <input type="hidden" name="is_test" value="0">
            <button type="submit" class="rounded-xl border border-amber-400 px-4 py-2 text-xs font-bold uppercase tracking-wide">Volver a contarlo</button>
        @else
            <p class="flex-1">¿Es un pedido de prueba o interno? Márcalo para que no cuente en los reportes.</p>
            <input type="hidden" name="is_test" value="1">
            <input type="text" name="note" maxlength="160" placeholder="Motivo (opcional)" class="rounded-xl border border-slate-200 px-3 py-2 text-sm" aria-label="Motivo">
            <button type="submit" class="rounded-xl border border-slate-300 px-4 py-2 text-xs font-bold uppercase tracking-wide hover:bg-slate-50">Marcar como prueba</button>
        @endif
    </form>

    @if (session('status'))
        <div class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('status') }}</div>
    @endif

    @if ($order->hasOpenFraudAlert())
        <div class="mb-6 flex flex-col gap-3 rounded-xl border border-red-300 bg-red-50 px-4 py-4 text-sm text-red-800 sm:flex-row sm:items-center sm:justify-between" role="alert">
            <div>
                <p class="font-black uppercase">Alerta de fraude de Mercado Pago · No despaches este pedido</p>
                <p class="mt-1">Recibida el {{ $order->fraud_alert_at->timezone('America/Lima')->format('d/m/Y H:i') }}. {{ $order->fraud_alert_detail }}</p>
                <p class="mt-1">Revisa el pago en tu cuenta de Mercado Pago. Si no es legítimo, anula el pedido y devuelve el dinero desde Mercado Pago; luego márcala como revisada.</p>
            </div>
            <form method="POST" action="{{ route('admin.pedidos.fraud-alert.review', $order) }}" class="shrink-0">
                @csrf @method('PATCH')
                <button type="submit" class="rounded-xl bg-red-700 px-5 py-3 text-sm font-bold text-white hover:bg-red-600">Marcar como revisada</button>
            </form>
        </div>
    @elseif ($order->fraud_alert_at)
        <p class="mb-6 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-500">Alerta de fraude de Mercado Pago del {{ $order->fraud_alert_at->timezone('America/Lima')->format('d/m/Y H:i') }}, revisada el {{ $order->fraud_alert_reviewed_at?->timezone('America/Lima')->format('d/m/Y H:i') }}. {{ $order->fraud_alert_detail }}</p>
    @endif

    {{-- El pago llegó cuando la reserva de stock en Zazu ya había vencido y Zazu no tenía stock para apartarlo de nuevo. --}}
    @if ($order->zazu_reservation_alert)
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-4 py-4 text-sm text-amber-900" role="alert">
            <p class="font-black uppercase">Sin stock en Zazu para este pedido pagado</p>
            <p class="mt-1">{{ $order->zazu_reservation_alert }}</p>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:p-6">
            <h2 class="text-lg font-black text-slate-950">Prendas</h2>
            <ul class="mt-4 divide-y divide-slate-100">
                @foreach ($order->productos_json ?? [] as $line)
                    <li class="flex gap-4 py-3">
                        <img src="{{ $line['imagen'] ?? asset('images/default-hero-banner.png') }}" alt="" class="h-20 w-16 rounded-lg bg-slate-100 object-cover">
                        <div class="text-sm">
                            <p class="font-bold text-slate-950">{{ $line['producto'] ?? 'Producto' }} × {{ $line['cantidad'] ?? 1 }}</p>
                            @if (($line['tipo'] ?? '') === 'combo')
                                @foreach ($line['selecciones'] ?? [] as $selection)
                                    <p class="text-slate-500">{{ $selection['producto'] ?? '' }} · {{ $selection['color'] ?? '' }} · {{ $selection['talla'] ?? '' }}</p>
                                @endforeach
                            @else
                                <p class="text-slate-500">{{ $line['color'] ?? '' }} · Talla {{ $line['talla'] ?? '-' }}</p>
                            @endif
                            <p class="font-bold">S/ {{ number_format((float) ($line['precio'] ?? 0) * (int) ($line['cantidad'] ?? 1), 2) }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
            <dl class="mt-4 space-y-1 border-t border-slate-200 pt-4 text-sm">
                <div class="flex justify-between"><dt>Subtotal</dt><dd>S/ {{ number_format((float) $order->subtotal, 2) }}</dd></div>
                <div class="flex justify-between"><dt>Envío</dt><dd>S/ {{ number_format((float) $order->envio, 2) }}</dd></div>
                <div class="flex justify-between text-base font-black"><dt>Total</dt><dd>S/ {{ number_format((float) $order->precio_total, 2) }}</dd></div>
            </dl>
        </section>

        <aside class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
                <h2 class="text-lg font-black text-slate-950">Cliente y entrega</h2>
                <dl class="mt-3 space-y-2">
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Cliente</dt><dd>{{ $order->cliente_name }} · {{ $order->cliente_doc_identidad }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Contacto</dt><dd>{{ $order->cliente_cel }} · {{ $order->email }}</dd></div>
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Entrega</dt><dd>{{ \App\Support\Shipping::deliveryLabel($order->entrega, $order->agencia, $order->direccion) }}</dd></div>
                    @if ($place)<div><dt class="text-xs font-bold uppercase text-slate-500">Distrito</dt><dd>{{ $place }}</dd></div>@endif
                    @if ($order->entrega === 'domicilio')
                        <div>
                            <dt class="text-xs font-bold uppercase text-slate-500">Punto en el mapa</dt>
                            @if ($order->delivery_lat !== null && $order->delivery_lng !== null)
                                <dd>{{ $order->delivery_lat }}, {{ $order->delivery_lng }} · <a href="https://www.google.com/maps?q={{ $order->delivery_lat }},{{ $order->delivery_lng }}" target="_blank" rel="noopener" class="font-bold text-sky-700 underline">Ver en Google Maps</a></dd>
                            @else
                                <dd class="font-bold text-red-600">Sin punto: la clienta no lo marcó, el CRM y Zazu no recibieron coordenadas.</dd>
                            @endif
                            {{-- El equipo puede poner o corregir el punto; el próximo envío al CRM («Reintentar») lo lleva. --}}
                            <form method="POST" action="{{ route('admin.pedidos.point', $order) }}" class="mt-2 flex flex-col gap-2">
                                @csrf @method('PATCH')
                                <label for="order-point" class="text-xs text-slate-500">{{ $order->delivery_lat !== null ? 'Corregir punto' : 'Poner punto' }}: coordenadas o enlace de Google Maps</label>
                                <div class="flex gap-2">
                                    <input id="order-point" type="text" name="point" value="{{ old('point') }}" required placeholder="-12.0712, -77.0431" class="min-w-0 flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                    <button type="submit" class="rounded-xl bg-slate-950 px-4 py-2 text-xs font-bold uppercase tracking-wide text-white hover:bg-cyan-600">Guardar</button>
                                </div>
                                @error('point')<p class="text-xs font-bold text-red-600">{{ $message }}</p>@enderror
                            </form>
                        </div>
                    @endif
                    @if ($order->referencia)<div><dt class="text-xs font-bold uppercase text-slate-500">Referencia</dt><dd>{{ $order->referencia }}</dd></div>@endif
                    <div><dt class="text-xs font-bold uppercase text-slate-500">Comprobante</dt><dd>{{ ucfirst((string) $order->tipo_comprobante) }}@if ($order->ruc) · RUC {{ $order->ruc }} · {{ $order->razon_social }}@endif</dd></div>
                </dl>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
                <h2 class="text-lg font-black text-slate-950">Pago</h2>
                <p class="mt-2">{{ $order->metodo_pago_nombre ?? '—' }}</p>
                @if ($order->comprobante_pago)
                    <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($order->comprobante_pago) }}" target="_blank" rel="noopener" class="mt-3 block">
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($order->comprobante_pago) }}" alt="Captura del pago" class="max-h-80 rounded-xl border border-slate-200">
                    </a>
                @elseif ($order->pago_referencia)
                    <p class="mt-2 text-emerald-700">Cobrado en línea por {{ \App\Models\Admin\PaymentGateway::labelFor($order->payment_gateway ?? 'izipay') }} · transacción {{ $order->pago_referencia }}</p>
                @elseif ((float) $order->pago_monto > 0)
                    <p class="mt-2 text-red-600">Sin captura de pago.</p>
                @endif
                @if ((float) $order->pago_monto > 0)
                    <p class="mt-2">Pagado en línea: <span class="font-bold">S/ {{ number_format((float) $order->pago_monto, 2) }}</span></p>
                @endif
                @if ($order->pago_qr_expira)
                    <p class="mt-2 text-amber-700">Esperando el pago · se cancela a las {{ $order->pago_qr_expira->timezone('America/Lima')->format('d/m H:i') }} si no se paga</p>
                @endif
                @if ($order->pago_reportado_at)
                    <p class="mt-2 text-amber-700">La clienta avisó «Ya pagué» el {{ $order->pago_reportado_at->timezone('America/Lima')->format('d/m H:i') }}.</p>
                @endif
                @if ($order->pago_confirmado_por)
                    <p class="mt-2 text-slate-600">{{ str_contains($order->pago_confirmado_por, 'rechazó') ? '' : 'Pago confirmado por ' }}{{ $order->pago_confirmado_por }} · {{ $order->pago_confirmado_at?->timezone('America/Lima')->format('d/m/Y H:i') }}</p>
                @endif
                {{-- Yape/Plin o transferencia: el equipo revisa la cuenta y confirma; recién ahí la venta va al CRM. --}}
                @if (in_array($order->statusName(), [\App\Support\Checkout::STATUS_VERIFYING, \App\Support\Checkout::STATUS_AWAITING_QR, \App\Support\Checkout::STATUS_PENDING], true) && ! in_array($order->payment_gateway, \App\Models\Admin\PaymentGateway::PROVIDERS, true) && (float) $order->pago_monto > 0)
                    @error('payment') <p class="mt-3 text-sm font-bold text-red-600">{{ $message }}</p> @enderror
                    <div class="mt-4 flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 p-3">
                        <p class="text-sm font-bold text-amber-900">Revisa en tu cuenta que llegó S/ {{ number_format((float) $order->pago_monto, 2) }} con la referencia {{ $order->displayNumber() }}.</p>
                        <form method="POST" action="{{ route('admin.pedidos.payment.confirm', $order) }}" class="flex flex-wrap gap-2" onsubmit="return confirm('¿Confirmas que el pago llegó a la cuenta?')">
                            @csrf
                            <input type="text" name="reference" maxlength="80" placeholder="N.º de operación (opcional)" class="min-w-0 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                            <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">Confirmar pago</button>
                        </form>
                        <form method="POST" action="{{ route('admin.pedidos.payment.reject', $order) }}" onsubmit="return confirm('¿El pago no llegó? Se anulará el pedido.')">
                            @csrf
                            <button type="submit" class="text-sm font-bold text-red-600 hover:underline">El pago no llegó · anular pedido</button>
                        </form>
                    </div>
                @endif
                @if ((float) $order->separo > 0)
                    <dl class="mt-3 space-y-1 border-t border-slate-200 pt-3">
                        <div class="flex justify-between"><dt>Separo (pagado en el checkout)</dt><dd class="font-bold">S/ {{ number_format((float) $order->separo, 2) }}</dd></div>
                        <div class="flex justify-between"><dt>Saldo a cobrar al entregar</dt><dd class="font-bold">S/ {{ number_format((float) $order->precio_total - (float) $order->separo, 2) }}</dd></div>
                    </dl>
                @endif
            </section>

            {{-- Después del pago (App\Services\Orders\OrderFulfillment): nota de venta, ERP, comprobante y correo. --}}
            <section class="rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm">
                <h2 class="text-lg font-black text-slate-950">Después del pago</h2>
                @if ($order->tasks->isEmpty())
                    <p class="mt-2 text-slate-500">Empieza cuando el pago se confirme.</p>
                @else
                    <ol class="mt-3 space-y-3">
                        @foreach ($order->tasks->sortBy(fn ($task) => array_search($task->task, array_keys(\App\Services\Orders\OrderFulfillment::TASKS), true)) as $task)
                            <li class="flex items-start gap-3">
                                <span @class([
                                    'mt-0.5 shrink-0 rounded-full px-2 py-0.5 text-xs font-bold',
                                    'bg-emerald-50 text-emerald-700' => $task->status === \App\Models\Admin\OrderTask::DONE,
                                    'bg-slate-100 text-slate-600' => $task->status === \App\Models\Admin\OrderTask::SKIPPED,
                                    'bg-amber-50 text-amber-700' => $task->status === \App\Models\Admin\OrderTask::PENDING,
                                    'bg-red-50 text-red-700' => $task->status === \App\Models\Admin\OrderTask::FAILED,
                                ])>{{ $task->status }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-slate-900">{{ \App\Services\Orders\OrderFulfillment::LABELS[$task->task] ?? $task->task }}</p>
                                    @if ($task->message)<p class="text-slate-500">{{ $task->message }}</p>@endif
                                    @if ($task->attempts > 1)<p class="text-xs text-slate-400">{{ $task->attempts }} intentos</p>@endif
                                    @if ($task->status === \App\Models\Admin\OrderTask::FAILED)
                                        <form method="POST" action="{{ route('admin.pedidos.tasks.retry', [$order, $task]) }}" class="mt-1">
                                            @csrf
                                            <button type="submit" class="text-xs font-bold text-blue-700 hover:underline">Reintentar</button>
                                        </form>
                                    @endif
                                    @if ($task->task === 'correo')
                                        <div class="mt-1 flex gap-4">
                                            <a href="{{ route('admin.pedidos.email.preview', $order) }}" target="_blank" rel="noopener" class="text-xs font-bold text-blue-700 hover:underline">Ver correo</a>
                                            @if ($task->status !== \App\Models\Admin\OrderTask::PENDING)
                                                <form method="POST" action="{{ route('admin.pedidos.email.resend', $order) }}">
                                                    @csrf
                                                    <button type="submit" class="text-xs font-bold text-blue-700 hover:underline">Reenviar al cliente</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </aside>
    </div>
@endsection
