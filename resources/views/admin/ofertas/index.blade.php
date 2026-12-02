@extends('layouts.admin')

@section('title', 'Ofertas del carrito')

@php
    $field = 'w-full border border-admin-border-strong bg-admin-surface px-3.5 py-2.5 text-sm text-admin-text outline-none focus:border-admin-accent';
    $label = 'mb-1.5 block text-xs font-extrabold uppercase tracking-[1px] text-admin-text-secondary';
    $money = fn ($amount) => \App\Support\SiteContent::money((float) $amount);
@endphp

@section('content')
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-1.5 border-b-2 border-admin-text pb-4.5">
            <p class="text-xs font-extrabold uppercase tracking-[2px] text-admin-accent">Ventas / Ofertas del carrito</p>
            <h1 class="font-admin-display text-[32px] font-black uppercase leading-[1.05] text-admin-text sm:text-[46px] sm:leading-11.5">Ofertas del carrito</h1>
            <p class="max-w-180 text-sm text-admin-text-secondary">
                Todo lo que el carrito aplica solo para que el pedido suba. El cliente ve el ahorro y cuánto le falta para la siguiente meta,
                y el mismo precio llega al checkout, al pedido y al CRM.
            </p>
        </div>

        @if (session('status'))
            <div class="border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="border border-red-200 bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ $errors->first() }}</div>
        @endif

        {{-- 1. Escalones por monto --}}
        <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
            <h2 class="text-lg font-black uppercase text-admin-text">1 · Escalones por monto</h2>
            <p class="mt-1 max-w-180 text-sm text-admin-text-secondary">
                «Te faltan S/ 21 para envío gratis». Se cuentan después de combos y ofertas. Si alcanza varios, se aplica el mejor descuento
                y, aparte, el envío gratis.
            </p>

            <form action="{{ route('admin.ofertas.store') }}" method="POST" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1.2fr_1fr_1fr_1fr_auto] lg:items-end">
                @csrf
                <label><span class="{{ $label }}">Desde (S/)</span><input type="number" name="min_amount" step="0.01" min="1" required value="{{ old('min_amount') }}" class="{{ $field }}" placeholder="200"></label>
                <label><span class="{{ $label }}">Premio</span>
                    <select name="reward_type" class="{{ $field }}">
                        @foreach (\App\Models\Admin\CartTier::TYPES as $value => $name)
                            <option value="{{ $value }}" @selected(old('reward_type') === $value)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="{{ $label }}">Valor (% o S/)</span><input type="number" name="reward_value" step="0.01" min="0" value="{{ old('reward_value') }}" class="{{ $field }}" placeholder="10"></label>
                <label><span class="{{ $label }}">Desde (opcional)</span><input type="date" name="starts_at" value="{{ old('starts_at') }}" class="{{ $field }}"></label>
                <label><span class="{{ $label }}">Hasta (opcional)</span><input type="date" name="ends_at" value="{{ old('ends_at') }}" class="{{ $field }}"></label>
                <button type="submit" class="bg-admin-text px-5 py-3 text-xs font-extrabold uppercase tracking-[1px] text-white">Agregar</button>
            </form>

            <div class="mt-6 divide-y divide-admin-border border-t border-admin-border">
                @forelse ($tiers as $tier)
                    <div class="flex flex-col gap-3 py-4 lg:flex-row lg:items-center lg:justify-between">
                        <form action="{{ route('admin.ofertas.update', $tier) }}" method="POST" class="grid flex-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1.2fr_1fr_1fr_1fr_auto] lg:items-end">
                            @csrf @method('PUT')
                            <input type="hidden" name="active" value="{{ $tier->active ? 1 : 0 }}">
                            <label><span class="{{ $label }}">Desde (S/)</span><input type="number" name="min_amount" step="0.01" min="1" value="{{ $tier->min_amount }}" class="{{ $field }}"></label>
                            <label><span class="{{ $label }}">Premio</span>
                                <select name="reward_type" class="{{ $field }}">
                                    @foreach (\App\Models\Admin\CartTier::TYPES as $value => $name)
                                        <option value="{{ $value }}" @selected($tier->reward_type === $value)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label><span class="{{ $label }}">Valor</span><input type="number" name="reward_value" step="0.01" min="0" value="{{ $tier->reward_value }}" class="{{ $field }}"></label>
                            <label><span class="{{ $label }}">Desde</span><input type="date" name="starts_at" value="{{ $tier->starts_at?->format('Y-m-d') }}" class="{{ $field }}"></label>
                            <label><span class="{{ $label }}">Hasta</span><input type="date" name="ends_at" value="{{ $tier->ends_at?->format('Y-m-d') }}" class="{{ $field }}"></label>
                            <button type="submit" class="border border-admin-border-strong px-4 py-3 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Guardar</button>
                        </form>
                        <div class="flex shrink-0 items-center gap-4 text-xs font-extrabold uppercase tracking-[1px]">
                            <span @class(['px-2 py-1', 'bg-emerald-50 text-emerald-700' => $tier->active, 'bg-admin-subtle text-admin-text-muted' => ! $tier->active])>
                                {{ $tier->active ? 'Activo' : 'Inactivo' }} · {{ $money($tier->min_amount) }} → {{ $tier->rewardLabel() }}
                            </span>
                            <form action="{{ route('admin.ofertas.toggle', $tier) }}" method="POST">@csrf @method('PATCH')<button type="submit" class="text-admin-accent">{{ $tier->active ? 'Desactivar' : 'Activar' }}</button></form>
                            <form action="{{ route('admin.ofertas.destroy', $tier) }}" method="POST" onsubmit="return confirm('¿Eliminar este escalón?')">@csrf @method('DELETE')<button type="submit" class="text-red-600">Eliminar</button></form>
                        </div>
                    </div>
                @empty
                    <p class="py-5 text-sm text-admin-text-secondary">Aún no hay escalones. Ejemplo: desde S/ 200 envío gratis y desde S/ 300 un 10 % de descuento.</p>
                @endforelse
            </div>
        </section>

        {{-- 2. Combos automáticos --}}
        <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-lg font-black uppercase text-admin-text">2 · Combos que se aplican solos</h2>
                    <p class="mt-1 max-w-180 text-sm text-admin-text-secondary">Si el cliente junta las prendas sueltas (cualquier color y talla), el carrito cobra el precio del combo y le avisa cuántas le faltan. Se activa o apaga en cada combo con «Aplicar solo en el carrito».</p>
                </div>
                <a href="{{ route('admin.combos.index') }}" class="border border-admin-border-strong px-4 py-2.5 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Ir a Combos</a>
            </div>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($autoCombos as $combo)
                    <li class="flex items-center justify-between gap-3 bg-admin-subtle px-4 py-3 text-sm">
                        <span class="font-bold text-admin-text">{{ $combo['label'] }}</span>
                        @if ($combo['model'])<a href="{{ route('admin.combos.edit', $combo['model']) }}" class="shrink-0 text-xs font-extrabold uppercase text-admin-accent">Editar</a>@endif
                    </li>
                @empty
                    <li class="text-sm text-admin-text-secondary">Ningún combo activo se aplica solo todavía.</li>
                @endforelse
            </ul>
        </section>

        {{-- 3. Ofertas cruzadas --}}
        <section class="border border-admin-border bg-admin-surface p-5 lg:p-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="text-lg font-black uppercase text-admin-text">3 · Ofertas cruzadas entre marcas</h2>
                    <p class="mt-1 max-w-180 text-sm text-admin-text-secondary">«Con 2 polos, la polera Bravos a S/ 29». Se crean en Sugerencias eligiendo un descuento: el carrito las ofrece con «Agregar» sin salir y cobra el precio especial.</p>
                </div>
                <a href="{{ route('admin.sugerencias.index') }}" class="border border-admin-border-strong px-4 py-2.5 text-xs font-extrabold uppercase tracking-[1px] text-admin-text">Ir a Sugerencias</a>
            </div>
            <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                @forelse ($crossOffers as $offer)
                    <li class="flex items-center justify-between gap-3 bg-admin-subtle px-4 py-3 text-sm">
                        <span><span class="font-bold text-admin-text">{{ $offer->name }}</span>
                            <span class="block text-xs text-admin-text-secondary">Con {{ $offer->min_units }} de {{ $offer->trigger_value }} → {{ collect($offer->products)->implode(', ') }}
                                · {{ $offer->discount_type === 'porcentaje' ? rtrim(rtrim(number_format((float) $offer->discount_value, 2), '0'), '.').' % menos' : 'a '.$money($offer->discount_value) }}
                                {{ $offer->active ? '' : '· inactiva' }}</span></span>
                        <a href="{{ route('admin.sugerencias.edit', $offer) }}" class="shrink-0 text-xs font-extrabold uppercase text-admin-accent">Editar</a>
                    </li>
                @empty
                    <li class="text-sm text-admin-text-secondary">Aún no hay ofertas cruzadas. En Sugerencias, elige un descuento para convertir una sugerencia en oferta.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
