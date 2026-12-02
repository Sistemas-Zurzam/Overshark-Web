@extends('layouts.web')

@section('title', 'Overshark | Tienda')

{{--
    Inicio de Overshark Hombre: portada del prototipo «overshark-web-completa» (web/partials/brand-home.blade.php).
    La línea mujer usa web/home-mujer.blade.php y Bravos web/bravos.blade.php, con la misma portada.
--}}

@section('content')
    @include('web.partials.brand-home', ['brand' => 'Overshark', 'banners' => $banners ?? collect()])
@endsection
