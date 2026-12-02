@extends('layouts.web')

{{-- Portada de Bravos: la del prototipo «overshark-web-completa» (web/partials/brand-home.blade.php), en negro y amarillo. --}}

@section('title', 'Bravos | Overshark')
@section('body-class', 'theme-neon theme-bravos')

@section('content')
    @include('web.partials.brand-home', ['brand' => 'Bravos', 'banners' => $banners ?? collect()])
@endsection
