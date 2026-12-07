@extends('layouts.web')

{{--
    Detalle de combo (diseño del prototipo «overshark-web-completa»): web/partials/combo-builder-proto.blade.php.
    Aquí se preparan los datos: prendas del combo con su stock real, fotos por color y enlaces de vuelta.
    Lógica: resources/js/combo-builder.js.
--}}

@section('title', $combo->name.' · '.(mb_strtoupper(trim((string) $combo->brand)) === 'BRAVOS' ? 'Bravos' : 'Overshark'))
@if (($brandPage ?? null)?->slug === 'bravos')
    @section('body-class', 'theme-neon theme-bravos')
@elseif (str_contains(mb_strtolower((string) $combo->brand), 'girl'))
    @section('body-class', 'theme-neon theme-girls')
@else
    @section('body-class', 'theme-neon')
@endif

@push('head')
    @vite('resources/js/combo-builder.js')
@endpush

{{-- Landing de campaña (/c/{slug}): sin menú ni pie, con «Seguir comprando» y «Todos los combos», y sin indexar. --}}
@if ($campaign ?? false)
    @push('head')
        <meta name="robots" content="noindex, nofollow">
    @endpush
    {{-- La cabecera, el pie y la oferta de salida de la campaña los pone el layout (App\Support\CampaignRemate::active). --}}
@endif

@php
    $title = fn ($text) => \App\Support\ProductName::title((string) $text);
    $girls = str_contains(mb_strtolower((string) $combo->brand), 'girl');
    // Combo de Bravos: «Inicio» y «Combos» vuelven a las páginas de Bravos (la cabecera la pone el layout con $brandPage).
    $bravos = ($brandPage ?? null)?->slug === 'bravos';
    $comboHome = $bravos ? route('web.brands.show', $brandPage) : route('web.home');
    $comboList = route('web.combos.index', match (true) { $bravos => ['marca' => 'Bravos'], $girls => ['marca' => 'Girls'], default => [] });
    $hasUnavailableSlot = $comboSlots->isEmpty() || $comboSlots->contains(fn (array $slot): bool => $slot['variants']->isEmpty());
    $units = max(1, (int) $comboSlots->sum(fn (array $slot) => max(1, (int) ($slot['quantity'] ?? 1))));
    $fallback = asset('images/default-hero-banner.png');

    // Foto de cada variante: la galería de su color o la imagen del producto.
    $variantsAll = $comboSlots->flatMap(fn (array $slot) => $slot['variants']);
    $galleries = \App\Models\Admin\ProductoColorImage::query()
        ->whereIn('product_name', $variantsAll->pluck('name')->unique())
        ->get()
        ->keyBy(fn ($gallery) => $gallery->product_name.'|'.$gallery->color);
    $photo = fn ($variant) => \App\Support\Thumb::url($galleries->get($variant->name.'|'.$variant->color)?->imageUrls()[0] ?? $variant->imageUrl() ?? $fallback, 320);

    // Sin imagen propia del combo, se arma un collage con una foto de cada prenda incluida.
    $ownImage = $combo->imagen && $combo->imagen !== 'images/default-hero-banner.png' ? $combo->imageUrl() : null;
    $collage = $comboSlots->map(fn (array $slot) => $slot['variants']->first())->filter()->take(3)->map($photo)->values();
    $selectionOffset = 0;
@endphp

@section('content')
    {{-- Las tres marcas usan la página de combo del prototipo «overshark-web-completa», cada una con su color. --}}
    @if ($campaign ?? false)
        @include('web.partials.campaign-landing')
    @else
        @include('web.partials.combo-builder-proto')
    @endif
@endsection
