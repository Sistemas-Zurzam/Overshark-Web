<?php

/**
 * Piloto de ofertas adicionales (App\Support\PilotOffers). Empieza con un solo producto, el Clásico Waffle (en la
 * base se llama «WAFFLE»); cuando el carrito lleva esa prenda, se ofrece una prenda más en tres momentos:
 *  - agregar: al agregar la prenda; el sistema elige el color y la talla con más stock (se liquida lo que más hay).
 *  - pago: justo antes de pagar; el color ya viene elegido y la clienta solo elige su talla.
 *  - salida: cuando se quiere ir del sitio; la clienta elige color y talla, con la mejor oferta.
 * La etapa del carrito (cross-selling) se configura en Admin → Sugerencias.
 *
 * Desde el panel (Admin → Ventas → Ofertas del checkout) se cambian la prenda, el %, quién elige la talla y si está
 * activa. Estos valores son solo los iniciales, hasta que se guarde esa pantalla. Apagado por defecto (OFFERS_PILOT).
 */
return [
    'pilot' => [
        'enabled' => (bool) env('OFFERS_PILOT', false),

        // Prendas que activan las ofertas (nombre tal como está en productos.name).
        'trigger' => ['WAFFLE'],

        'stages' => [
            'agregar' => ['product' => 'CUELLO CHINO', 'percent' => 15, 'mode' => 'auto'],
            'pago' => ['product' => 'SLIM FIT', 'percent' => 20, 'mode' => 'size'],
            'salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'choose'],
        ],
    ],
];
