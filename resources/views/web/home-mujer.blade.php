@extends('layouts.web')

{{-- Inicio de Overshark Girls: portada del prototipo «overshark-web-completa» (web/partials/brand-home.blade.php). --}}

@section('title', 'Overshark Girls | Colección mujer')

@section('content')
    @include('web.partials.brand-home', ['brand' => 'Girls', 'banners' => $banners ?? collect()])
@endsection
