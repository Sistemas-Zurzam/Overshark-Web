{{--
    Tarjeta destacada del Camisero Waffle (portada de Overshark Hombre): una sola foto que cambia entre los 12 tonos.
    Las tres láminas (public/images/inicio/destacadas/camisero-waffle-{0,1,2}.webp) son cuadrículas 2 × 2 y se muestra un
    cuadrante por vez: lámina 0 = Negro, Azul, Botella, Perla · 1 = Melange O., Beige, P. Rosa, Pacay · 2 = Cemento, Topo, Denim, Vino.
    Al pasar el cursor se ve Vino (o Negro si ya se eligió Vino). Estilos: brand-home.css · Cambio de tono: brand-home.js.
    Los tonos y la composición son recreaciones: validar antes de usarlos como fotos comerciales.
    Recibe: $card (tarjeta destacada de BrandHome) y $bhMoney.
--}}
@php
    $cwTones = ['Negro', 'Azul', 'Botella', 'Perla', 'Melange O.', 'Beige', 'P. Rosa', 'Pacay', 'Cemento', 'Topo', 'Denim', 'Vino'];
    $cwSheet = fn (int $n) => asset('images/inicio/destacadas/camisero-waffle-'.$n.'.webp');
@endphp
<div class="feat-card" id="camisero-waffle" data-camisero-waffle style="--cw-0: url('{{ $cwSheet(0) }}'); --cw-1: url('{{ $cwSheet(1) }}'); --cw-2: url('{{ $cwSheet(2) }}')">
    <a href="{{ $card['url'] }}" class="feat-media" aria-label="Ver {{ $card['name'] }} en tienda">
        <span role="img" aria-label="{{ $card['name'] }} sin botones, {{ $cwTones[0] }}" class="waffle-view" data-cw-view></span>
    </a>
    <span class="feat-copy">
        <a href="{{ $card['url'] }}" class="feat-name">{{ $card['name'] }}</a>
        <select class="feat-colors" aria-label="Color del {{ $card['name'] }}" data-cw-select>
            @foreach ($cwTones as $tone)
                <option>{{ $tone }} · 12 colores</option>
            @endforeach
        </select>
        <span class="feat-price">@if ($card['sale'] !== null)<s>{{ $bhMoney($card['price']) }}</s><strong>{{ $bhMoney($card['sale']) }}</strong>@else<strong>{{ $bhMoney($card['price']) }}</strong>@endif</span>
    </span>
</div>
