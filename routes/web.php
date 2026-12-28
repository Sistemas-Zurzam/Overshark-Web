<?php

use App\Models\Admin\BannerPortada;
use App\Models\Admin\Combo;
use App\Models\Admin\Departamento;
use App\Models\Admin\Distrito;
use App\Models\Admin\MetodoPago;
use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use App\Models\Admin\StatusOrder;
use App\Services\Orders\OrderFulfillment;
use App\Services\Orders\OrderPayments;
use App\Services\Payments\CulqiGateway;
use App\Services\Payments\IzipayGateway;
use App\Services\Payments\MercadoPagoGateway;
use App\Services\Payments\PaymentSimulator;
use App\Services\Zazu\ZazuStockReservations;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;
use App\Models\Brand;
use App\Http\Controllers\LibroReclamacionController;
use App\Support\AccountCheckout;
use App\Support\CartSuggestions;
use App\Support\Checkout;
use App\Support\GirlsHome;
use App\Support\PixelEvents;
use App\Support\ProductCards;
use App\Support\Promotions;
use App\Support\SessionCart;
use App\Support\StorefrontCategories;
use App\Services\ComboSelectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Google: sitemap y los enlaces de la tienda anterior (/shop/camisero-jersey-…) que aún muestra, con redirección 301.
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('web.sitemap');
// Catálogo para Meta (Commerce Manager → URL programada); el token de la dirección se ve en Admin → Integraciones.
Route::get('/feeds/meta/{token}.xml', function (string $token) {
    abort_unless(hash_equals(\App\Services\Tracking\MetaCatalogFeed::token(), $token), 404);

    return response(\App\Services\Tracking\MetaCatalogFeed::xml(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->where('token', '[a-f0-9]{32}')->name('web.meta-feed');
Route::get('/shop/{slug?}', [\App\Http\Controllers\SeoController::class, 'legacyShop'])->where('slug', '.*')->name('web.legacy-shop');

// Checkout (Figma "04 · Compra compartida"): Carrito → Datos y entrega → Pago → Estado del pedido.
Route::get('/carrito', function () {
    $summary = Checkout::summary();

    // Campaña (DEMO4.0): no hay carrito aparte; el pedido se revisa en «Finaliza tu pedido».
    if (\App\Support\CampaignRemate::active() && $summary['items']->isNotEmpty()) {
        return redirect()->route('web.checkout.personal');
    }

    return view('web.checkout.cart', $summary);
})->name('web.cart.index');

Route::get('/combos/{combo}', function (Combo $combo) {
    abort_unless($combo->status, 404);

    // Un combo de Bravos se ve con la cabecera, el menú y la paleta de Bravos (no con los de Overshark).
    $isBravos = mb_strtoupper(trim((string) $combo->brand)) === 'BRAVOS';

    return view('web.combo-show', [
        'combo' => $combo,
        'comboSlots' => app(ComboSelectionService::class)->slots($combo),
        'brandPage' => $isBravos ? Brand::query()->active()->where('slug', 'bravos')->first() : null,
    ]);
})->where('combo', '[0-9]+(-[^/]*)?')->name('web.combos.show');

// Salida de la campaña (la oferta de «Salir»): vuelve el carrito de la tienda y lleva a la tienda.
// «_» no entra en las direcciones de campaña, así no choca con «/c/{slug}».
Route::get('/c/_salir', function () {
    \App\Support\CampaignRemate::exit();

    return redirect()->route('web.home');
})->name('web.campaign.exit');

// Enlace de campaña (Admin → Ventas → Enlaces de campaña): landing interna del combo, sin menú ni pie y sin indexar.
// La URL se queda como /c/{slug}, así los parámetros UTM de Meta llegan intactos y no hay redirección.
Route::get('/c/{slug}', function (Request $request, string $slug) {
    $link = \App\Models\CampaignLink::query()->where('slug', $slug)->where('active', true)->with('combo')->first();
    abort_unless($link && $link->combo && $link->combo->status, 404);

    $link->increment('clicks');
    // La campaña tiene su propio carrito: el de la tienda se guarda y vuelve al salir (App\Support\CampaignRemate).
    \App\Support\CampaignRemate::enter($link);
    \App\Support\CampaignStats::track('visita', $link);
    $combo = $link->combo;
    $isBravos = mb_strtoupper(trim((string) $combo->brand)) === 'BRAVOS';

    return view('web.combo-show', [
        'combo' => $combo,
        'comboSlots' => app(ComboSelectionService::class)->slots($combo),
        'brandPage' => $isBravos ? Brand::query()->active()->where('slug', 'bravos')->first() : null,
        'campaign' => true,
        'campaignLink' => $link,
    ]);
})->where('slug', '[a-z0-9-]+')->name('web.campaign');

// Regalo de la campaña: al aceptar la oferta de salida arrancan los 5 minutos (App\Support\CampaignRemate::startGift).
Route::post('/c/regalo', function (Request $request) {
    abort_unless(\App\Support\CampaignRemate::active(), 404);
    $offer = \App\Support\PilotOffers::offer('salida', false);
    abort_unless($offer, 422);

    \App\Support\CampaignRemate::startGift();
    $size = (string) $request->input('talla', '');
    \App\Support\CampaignRemate::giftSize(in_array($size, $offer['sizes'], true) ? $size : (string) $offer['size']);
    \App\Support\CampaignRemate::applyGift();
    \App\Support\CampaignStats::track('regalo');

    return response()->json(['ok' => true, 'seconds' => \App\Support\CampaignRemate::giftSecondsLeft(), 'size' => \App\Support\CampaignRemate::giftSize()]);
})->name('web.campaign.gift');

// Regalo por terminar la compra (App\Services\Orders\GiftRecovery): enlace que el CRM manda por WhatsApp al pedido de
// campaña que quedó sin pagar. Vuelve a «Finaliza tu pedido» con sus prendas y el polo de regalo asegurado.
Route::get('/r/{token}', function (string $token) {
    $order = Order::query()->with('statusOrder')->where('regalo_token', $token)->firstOrFail();
    $reason = \App\Services\Orders\GiftRecovery::reason($order);
    if ($reason === 'ya está pagado' || $reason === 'la clienta ya compró después') {
        return redirect()->route('web.home')->with('status', 'Tu compra ya está confirmada. ¡Gracias por elegir Overshark!');
    }
    if ($reason !== null) {
        return redirect()->route('web.home')->with('status', 'Esta promoción ya terminó, pero tenemos más prendas esperándote.');
    }

    $gift = \App\Services\Orders\GiftRecovery::open($order);

    return redirect()->route('web.checkout.personal')->with('gift_notice', $gift
        ? '🎁 Tu polo de regalo ya está en tu pedido. Termina tu compra y es tuyo.'
        : 'Volvimos a poner tus prendas. El polo de regalo se agotó, pero tu pedido te espera.');
})->where('token', '[A-Za-z0-9]+')->middleware('throttle:30,1')->name('web.orders.gift');

// Remate de la campaña (página de datos): reemplaza sus líneas del carrito con lo que eligió la clienta.
Route::post('/c/remate', function (Request $request) {
    $error = \App\Support\CampaignRemate::apply((array) $request->input('items', []));
    // Cuenta en el embudo solo si quedó algo del remate en el carrito.
    if (! $error && collect(session('cart.items', []))->keys()->contains(fn ($key) => str_starts_with((string) $key, 'remate-campaign-'))) {
        \App\Support\CampaignStats::track('remate');
    }

    return $error
        ? back()->withErrors(['remate' => $error])
        : back()->with('status', 'Tu remate se actualizó.');
})->name('web.campaign.remate');

Route::post('/combos/{combo}/carrito', function (Request $request, Combo $combo, ComboSelectionService $selector) {
    abort_unless($combo->status, 404);

    if ($combo->price === null) {
        return back()->withErrors(['selections' => 'Este combo todavía no tiene un precio configurado.']);
    }

    $validated = $request->validate([
        'selections' => ['required', 'array'],
        'selections.*' => ['required', 'integer', 'exists:productos,id'],
    ]);
    $selectedVariants = $selector->resolveSelections($combo, $validated['selections']);
    $items = session('cart.items', []);
    $selectionIds = $selectedVariants->pluck('id')->implode('-');
    $key = 'combo-'.$combo->id.'-'.substr(hash('sha256', $selectionIds), 0, 16);

    $existingItem = $items[$key] ?? null;
    $existingQuantities = collect($existingItem['selections'] ?? [])->countBy('variant_id');
    foreach ($selectedVariants->countBy(fn (Producto $variant): int => $variant->id) as $variantId => $quantity) {
        $variant = $selectedVariants->firstWhere('id', (int) $variantId);
        $requestedQuantity = (int) ($existingQuantities->get($variantId, 0)) + (int) $quantity;

        if ($requestedQuantity > (int) $variant->stock) {
            return back()->withErrors([
                'selections' => "No hay stock suficiente para {$variant->name} en el carrito.",
            ])->withInput();
        }
    }

    // La miniatura del carrito es la foto de la primera prenda elegida (el banner del combo sale oscuro en el carrito).
    $firstVariant = $selectedVariants->first();
    $comboItem = [
        'kind' => 'combo',
        'combo_id' => $combo->id,
        'producto' => $combo->name,
        'qty' => 1,
        'price' => (float) $combo->price,
        'image' => $firstVariant ? \App\Support\SessionCart::imageFor($firstVariant, $firstVariant) : $combo->imageUrl(),
        'selections' => $selectedVariants->map(fn (Producto $variant): array => [
            'variant_id' => $variant->id,
            'producto' => $variant->name,
            'talla' => $variant->talla,
            'color' => $variant->color,
        ])->values()->all(),
    ];

    if (isset($items[$key])) {
        $items[$key]['qty'] = (int) $items[$key]['qty'] + 1;
    } else {
        $items[$key] = $comboItem;
    }

    session(['cart.items' => $items]);
    // Embudo de la campaña: eligió sus prendas (solo cuenta si llegó desde un enlace de campaña).
    \App\Support\CampaignStats::track('combo');

    // Campaña: si aceptó el regalo, la talla que eligió en la landing se queda con él.
    if (\App\Support\CampaignRemate::giftActive()) {
        if ($request->filled('gift_size')) {
            \App\Support\CampaignRemate::giftSize((string) $request->input('gift_size'));
        }
        \App\Support\CampaignRemate::applyGift();
    }

    return redirect()->route('web.cart.index')->with('status', 'Combo agregado al carrito.');
})->name('web.combos.cart.store');

Route::post('/carrito', function (Request $request) {
    // Ficha de producto: la clienta armó varias prendas (una por color y talla) y las agrega juntas;
    // el carrito aplica solo el combo al llegar a la cantidad.
    if ($request->filled('picks')) {
        $request->merge(['picks' => is_array($request->input('picks')) ? $request->input('picks') : (json_decode((string) $request->input('picks'), true) ?: [])]);
        $data = $request->validate([
            'producto_id' => ['required', 'integer', 'exists:productos,id'],
            'picks' => ['required', 'array', 'min:1', 'max:40'],
            'picks.*.color' => ['required', 'string', 'max:255'],
            'picks.*.talla' => ['required', 'string', 'max:255'],
            'picks.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
        ], ['producto_id.exists' => 'Este producto ya no está disponible.']);
        $producto = Producto::query()->findOrFail($data['producto_id']);
        $added = 0;
        $missing = [];
        foreach ($data['picks'] as $pick) {
            $variant = Producto::query()->where('name', $producto->name)
                ->when($producto->zazu_company_id !== null, fn ($query) => $query->where('zazu_company_id', $producto->zazu_company_id))
                ->where('color', $pick['color'])->where('talla', $pick['talla'])
                ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->first();
            if (! $variant) {
                $missing[] = mb_convert_case(mb_strtolower($pick['color']), MB_CASE_TITLE).' '.$pick['talla'];

                continue;
            }
            $before = SessionCart::quantityOf($variant->id);
            $added += SessionCart::addVariant($variant, (int) $pick['qty'], $producto) - $before;
        }
        if ($added <= 0) {
            return back()->withErrors(['cart' => 'Esas prendas se acaban de agotar o ya las tienes todas en tu carrito.']);
        }
        $notice = $missing ? 'Se agotó: '.implode(', ', $missing).'. Agregamos el resto.' : null;
        PixelEvents::flash('AddToCart', ['value' => (float) $producto->price * $added, 'items' => [['id' => $producto->id, 'name' => $producto->name, 'price' => (float) $producto->price, 'quantity' => $added]]]);

        return $request->boolean('checkout')
            ? redirect()->route('web.cart.index')->with('cart_notice', $notice)
            : back()->with('status', "{$added} prendas agregadas al carrito.")->with('cart_notice', $notice)->with('cart_open', true);
    }

    $validated = $request->validate([
        'producto_id' => ['required', 'integer', 'exists:productos,id'],
        'color' => ['required', 'string', 'max:255'],
        'talla' => ['required', 'string', 'max:255'],
        'qty' => ['required', 'integer', 'min:1', 'max:99'],
    ], [
        'producto_id.exists' => 'Este producto ya no está disponible.',
        'color.required' => 'Elige un color.',
        'talla.required' => 'Elige una talla.',
        'qty.max' => 'Puedes agregar hasta 99 unidades por vez.',
    ]);

    $producto = Producto::query()->findOrFail($validated['producto_id']);
    $variant = Producto::query()
        ->where('name', $producto->name)
        ->when(
            $producto->zazu_company_id !== null,
            fn ($query) => $query->where('zazu_company_id', $producto->zazu_company_id),
        )
        ->where('color', $validated['color'])
        ->where('talla', $validated['talla'])
        ->inStore()
        ->where('price', '>', 0)
        ->where('stock', '>', 0)
        ->first();

    // La talla pudo agotarse en Zazu mientras la clienta tenía abierta la ficha.
    if (! $variant) {
        return $request->expectsJson()
            ? response()->json(['message' => 'Esa talla se acaba de agotar en este color. Elige otra opción.'], 422)
            : back()->withErrors(['cart' => 'Esa talla se acaba de agotar en este color. Elige otra opción.']);
    }

    $before = SessionCart::quantityOf($variant->id);
    $after = SessionCart::addVariant($variant, (int) $validated['qty'], $producto);
    $added = $after - $before;

    if ($added <= 0) {
        $message = "Ya tienes en tu carrito todas las unidades disponibles de esta prenda ({$after}).";

        return $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : back()->withErrors(['cart' => $message])->with('cart_open', true);
    }

    $notice = $added < (int) $validated['qty']
        ? "Solo quedaban {$after} unidades disponibles: agregamos {$added} a tu carrito."
        : null;

    request()->attributes->set('pixel.brand', Producto::query()->whereKey($variant->id)->ofBrand('BRAVOS')->exists()
        ? 'bravos'
        : (GirlsHome::isGirls($variant->name, $variant->marca) ? 'girls' : 'overshark'));
    PixelEvents::flash('AddToCart', [
        'value' => (float) $variant->price * $added,
        'items' => [['id' => $variant->id, 'name' => $variant->name, 'price' => (float) $variant->price, 'quantity' => $added]],
    ]);

    // Hoja rápida (catálogo y carrito): se agrega sin salir de la página; responde el aviso y el estado de la barra de pedido.
    if ($request->expectsJson()) {
        return response()->json([
            'message' => \App\Support\ProductName::title($variant->name).' agregado a tu pedido',
            'notice' => $notice,
            'cart' => $request->boolean('fast') ? null : \App\Support\CartPricing::bar(),
        ]);
    }

    if ($request->boolean('checkout')) {
        return redirect()->route('web.cart.index')->with('cart_notice', $notice);
    }

    // Desde "Te puede interesar" de la página del carrito solo se suma la prenda, sin volver a abrir nada.
    if ($request->boolean('quiet')) {
        return back()->with('status', 'Producto agregado al carrito.')->with('cart_notice', $notice);
    }

    // Con sugerencias disponibles se muestra primero el modal "Agregado"; si no hay, se abre el carrito lateral.
    $hasSuggestions = CartSuggestions::forProduct($producto)->isNotEmpty();

    return back()
        ->with('status', 'Producto agregado al carrito.')
        ->with('cart_notice', $notice)
        ->with($hasSuggestions ? 'cart_suggest' : 'cart_open', $hasSuggestions ? $producto->id : true);
})->name('web.cart.store');

// Oferta especial del piloto (App\Support\PilotOffers): el servidor decide la prenda y el descuento; la clienta solo
// elige lo que la etapa le permite (nada, la talla, o color y talla).
Route::post('/carrito/oferta', function (Request $request) {
    $validated = $request->validate([
        'stage' => ['required', 'in:'.implode(',', \App\Support\PilotOffers::STAGES)],
        'color' => ['required', 'string', 'max:255'],
        'talla' => ['required', 'string', 'max:255'],
    ]);

    // En la campaña la oferta de salida se muestra con el carrito vacío, pero la prenda solo se regala con el combo.
    // En la landing de la campaña el aviso se muestra donde está la clienta (bajo el combo); en la tienda, en el carrito.
    $campaign = \App\Support\CampaignRemate::active() !== null;
    if ($campaign && ! \App\Support\PilotOffers::cartHasTrigger()) {
        return back()->withErrors(['selections' => 'Primero agrega tu combo al carrito para llevarte esta prenda gratis.']);
    }

    // Dentro de la campaña la oferta de salida se arma igual que en la pantalla (sin exigir el disparador antes de mostrarla).
    $offer = \App\Support\PilotOffers::offer($validated['stage'], ! \App\Support\CampaignRemate::active());
    if (! $offer) {
        return back()->withErrors(['cart' => 'Esa oferta ya no está disponible.']);
    }

    // Si la etapa fija el color o la talla, vale lo que decidió el sistema, no lo que llegue del formulario.
    $color = $offer['mode'] === 'choose' ? $validated['color'] : $offer['color'];
    $size = $offer['mode'] === 'auto' ? (string) $offer['size'] : $validated['talla'];

    $variant = Producto::query()
        ->where('name', $offer['card']['name'])
        ->where('color', $color)->where('talla', $size)
        ->inStore()->where('price', '>', 0)->where('stock', '>', 0)
        ->first();
    if (! $variant) {
        return back()->withErrors(['cart' => 'Esa talla se acaba de agotar. Elige otra opción.']);
    }

    SessionCart::addOffer($variant, $validated['stage'], $offer['percent']);

    // En la campaña se abre el carrito para que la prenda gratis se vea en el momento.
    return back()
        ->with('status', 'Agregamos '.\App\Support\ProductName::title($variant->name).' con '.rtrim(rtrim(number_format($offer['percent'], 1), '0'), '.').' % menos.')
        ->with('cart_open', $campaign ?: null);
})->name('web.cart.offer');

// Remate de pack (App\Support\PackOffers): la clienta elige la talla; el sistema reparte las unidades entre colores.
Route::post('/carrito/pack', function (Request $request) {
    $validated = $request->validate(['talla' => ['required', 'string', 'max:10']]);

    $error = \App\Support\PackOffers::add($validated['talla']);
    if (! $error) {
        \App\Support\CampaignStats::track('pack');
    }

    return $error
        ? back()->withErrors(['pack' => $error])
        : back()->with('status', 'Agregamos el remate al carrito.');
})->name('web.cart.pack');

Route::get('/carrito/resumen', fn () => response()->json(\App\Support\CartPricing::bar()))->name('web.cart.summary');

// Look de "Arma tu outfit" de Bravos: agrega cada prenda elegida (color y talla) a su precio individual.
Route::post('/carrito/look', function (Request $request) {
    $validated = $request->validate([
        'items' => ['required', 'array', 'min:1', 'max:4'],
        'items.*.producto_id' => ['required', 'integer', 'exists:productos,id'],
        'items.*.color' => ['required', 'string', 'max:255'],
        'items.*.talla' => ['required', 'string', 'max:255'],
    ], [
        'items.required' => 'Elige las prendas de tu look.',
    ]);

    $variants = collect($validated['items'])->map(function (array $item) {
        $producto = Producto::query()->findOrFail($item['producto_id']);

        return [$producto, Producto::query()
            ->where('name', $producto->name)
            ->when($producto->zazu_company_id !== null, fn ($query) => $query->where('zazu_company_id', $producto->zazu_company_id))
            ->where('color', $item['color'])
            ->where('talla', $item['talla'])
            ->inStore()
            ->where('price', '>', 0)
            ->where('stock', '>', 0)
            ->first()];
    });

    if ($variants->contains(fn (array $pair) => $pair[1] === null)) {
        return back()->withErrors(['items' => 'Una de las prendas ya no tiene stock en ese color y talla. Elige otra opción.']);
    }

    $variants->each(fn (array $pair) => SessionCart::addVariant($pair[1], 1, $pair[0]));

    return back()
        ->with('status', 'Look agregado al carrito.')
        ->with('cart_open', true);
})->name('web.cart.look');

Route::patch('/carrito/{variantId}', function (Request $request, int $variantId) {
    $validated = $request->validate([
        'action' => ['required', 'in:increment,decrement'],
    ]);
    $items = session('cart.items', []);
    $key = (string) $variantId;

    abort_if(! isset($items[$key]), 404);

    // No se puede pedir más de lo que hay en stock.
    if ($validated['action'] === 'increment' && $items[$key]['qty'] >= (int) (Producto::query()->find($variantId)?->stock ?? 0)) {
        return back()->withErrors(['cart' => 'No hay más unidades disponibles de esa prenda.'])->with('cart_open', ! $request->boolean('stay'));
    }

    $items[$key]['qty'] += $validated['action'] === 'increment' ? 1 : -1;

    if ($items[$key]['qty'] <= 0) {
        unset($items[$key]);
    }

    session(['cart.items' => $items]);

    // Desde la página del carrito (stay=1) no se abre el carrito lateral.
    return back()->with('cart_open', ! $request->boolean('stay'));
})->name('web.cart.update');

// Cambiar color o talla de una línea del carrito (selectores del diseño «06 · Carrito»): se cambia por la variante de ese
// color y talla, con la misma cantidad (sin pasar su stock) y en el mismo lugar de la lista.
Route::patch('/carrito/{variantId}/variante', function (Request $request, int $variantId) {
    $validated = $request->validate([
        'color' => ['required', 'string', 'max:255'],
        'talla' => ['required', 'string', 'max:255'],
    ]);
    $items = session('cart.items', []);
    $key = (string) $variantId;
    abort_if(! isset($items[$key]), 404);

    $current = Producto::query()->findOrFail($variantId);
    $variant = Producto::query()
        ->where('name', $current->name)
        ->when($current->zazu_company_id !== null, fn ($query) => $query->where('zazu_company_id', $current->zazu_company_id))
        ->where('color', $validated['color'])
        ->where('talla', $validated['talla'])
        ->inStore()->where('price', '>', 0)->where('stock', '>', 0)
        ->first();

    if (! $variant) {
        return back()->withErrors(['cart' => 'Esa combinación de color y talla no tiene stock. Elige otra.']);
    }
    if ($variant->id === $current->id) {
        return back();
    }

    $qty = (int) $items[$key]['qty'];
    $product = Producto::query()->find($items[$key]['producto_id'] ?? 0) ?? $variant;
    $order = array_keys($items);
    unset($items[$key]);
    session(['cart.items' => $items]);
    $after = SessionCart::addVariant($variant, $qty, $product);
    // Misma posición en la lista que la línea original.
    $updated = session('cart.items', []);
    $ordered = [];
    foreach ($order as $itemKey) {
        $itemKey = (string) $itemKey === $key ? (string) $variant->id : (string) $itemKey;
        if (isset($updated[$itemKey])) {
            $ordered[$itemKey] = $updated[$itemKey];
        }
    }
    session(['cart.items' => $ordered + $updated]);

    return back()->with('cart_notice', $after < $qty ? "Solo quedaban {$after} unidades en ese color y talla." : null);
})->name('web.cart.variant');

Route::delete('/carrito/{variantId}', function (Request $request, int $variantId) {
    $items = session('cart.items', []);
    unset($items[(string) $variantId]);
    session(['cart.items' => $items]);

    return back()->with('cart_open', ! $request->boolean('stay'));
})->name('web.cart.destroy');

Route::delete('/carrito/combo/{itemKey}', function (Request $request, string $itemKey) {
    $items = session('cart.items', []);
    unset($items[$itemKey]);
    session(['cart.items' => $items]);

    return back()->with('cart_open', ! $request->boolean('stay'));
})->name('web.cart.combo.destroy');

$placeOrder = function (Request $request) {
    // Un pedido cancelado con este token no se reutiliza: se restaura su carrito y se cambia el token para que la
    // clienta confirme otra vez. Va antes de validar el medio de pago, porque el carrito del pedido ya se vació.
    $sentToken = (string) $request->input('token', '');
    if ($sentToken !== '' && ($cancelled = Order::query()->with('statusOrder')->where('checkout_token', $sentToken)->first())
        && $cancelled->statusName() === Checkout::STATUS_CANCELLED) {
        Checkout::restoreCart($cancelled);
        session(['checkout.token' => Str::random(40)]);

        return redirect()->route('web.checkout.payment')->withErrors(['method' => 'Tu pedido anterior se canceló. Vuelve a confirmar para generar uno nuevo.']);
    }

    $methods = Checkout::availableMethods(); // los "Muy pronto" no se pueden elegir
    $online = Checkout::onlineMethods();
    $deposit = Checkout::depositAmount(session('checkout.customer.delivery'), Checkout::summary()['total']);

    // «¿Cuánto pagas ahora?» (Figma «08 · Pago»): completo = el medio elegido; adelanto = contraentrega con el adelanto
    // pagado con ese medio; contraentrega = nada ahora (solo si la entrega lo permite, Checkout::payNowOptions).
    $payNow = $request->input('pay_now');
    if (in_array($payNow, [Checkout::PAY_DEPOSIT, Checkout::PAY_COD], true)) {
        $allowed = Checkout::payNowOptions(session('checkout.customer.delivery'), Checkout::summary()['total']);
        if (! isset($allowed[$payNow])) {
            return back()->withErrors(['method' => 'Esa forma de pago no está disponible para tu entrega. Elige otra.']);
        }
        $request->merge(['deposit_method' => $payNow === Checkout::PAY_DEPOSIT ? $request->input('method') : null, 'method' => Checkout::CASH_ON_DELIVERY]);
    }
    $codWithoutDeposit = $payNow === Checkout::PAY_COD;

    // Contraentrega (con o sin adelanto) solo si la entrega la permite: el recojo en almacén se paga completo.
    if ($request->input('method') === Checkout::CASH_ON_DELIVERY) {
        $allowed = Checkout::payNowOptions(session('checkout.customer.delivery'), Checkout::summary()['total']);
        if (! isset($allowed[Checkout::PAY_DEPOSIT]) && ! isset($allowed[Checkout::PAY_COD])) {
            return back()->withErrors(['method' => 'Con recojo en almacén se paga el total del pedido ahora. Elige un medio de pago.']);
        }
    }

    $validated = $request->validate([
        'method' => ['required', 'in:'.$methods->pluck('id')->implode(',')],
        // Contraentrega con adelanto: con qué se paga el adelanto ahora (tarjeta, Mercado Pago, Yape/Plin o transferencia).
        'deposit_method' => [Rule::requiredIf(fn () => $request->input('method') === Checkout::CASH_ON_DELIVERY && $deposit > 0 && ! $codWithoutDeposit), 'nullable', 'in:'.$online->pluck('id')->implode(',')],
        'token' => ['required', 'string', 'size:40'],
        'terms' => ['accepted'],
        // Total que la clienta vio en la pantalla de pago: el pedido solo se crea por ese importe.
        'expected_total' => ['required', 'numeric', 'min:0'],
    ], [
        'method.required' => 'Elige cómo vas a pagar.',
        'deposit_method.required' => 'Elige cómo pagarás el adelanto.',
        'terms.accepted' => 'Acepta los Términos y condiciones y la Política de privacidad para continuar.',
    ]);

    // Reenvío del mismo checkout (doble clic, volver atrás): se muestra el pedido ya creado.
    if ($existing = Order::query()->with('statusOrder')->where('checkout_token', $validated['token'])->first()) {
        session()->push('checkout.orders', $existing->id);

        return redirect()->route('web.checkout.done', $existing);
    }

    $customer = session('checkout.customer');
    if (! $customer) {
        return redirect()->route('web.checkout.personal');
    }

    if ($validated['token'] !== session('checkout.token')) {
        return redirect()->route('web.checkout.payment')->withErrors(['method' => 'Tu sesión de pago cambió. Revisa tu pedido y vuelve a confirmar.']);
    }

    $method = $methods->firstWhere('id', $validated['method']);
    $isCod = $method['id'] === Checkout::CASH_ON_DELIVERY;
    // Medio con el que se paga en línea: el elegido, o el del adelanto en contraentrega (sin adelanto: nada).
    $payWith = $isCod ? ($deposit > 0 && ! $codWithoutDeposit ? $online->firstWhere('id', $validated['deposit_method'] ?? null) : null) : $method;

    // Yape/Plin o transferencia ya no piden la captura antes del pedido: se paga en la pantalla del QR y se avisa «Ya pagué».
    $receipt = session('checkout.payment_receipt_path');
    $byWallet = ($payWith['kind'] ?? null) === 'wallet';

    // La pasarela de tarjeta (Izipay) pide el correo de la clienta.
    if (($payWith['kind'] ?? null) === 'card' && blank($customer['email'] ?? null) && ! PaymentSimulator::enabled()) {
        return back()->withErrors(['method' => 'Para pagar con tarjeta necesitamos tu correo. Agrégalo en «Tus datos» o elige otro medio de pago.']);
    }

    // Izipay, Culqi y Mercado Pago con Public Key abren su formulario en el siguiente paso; Mercado Pago sin Public
    // Key redirige a Checkout Pro.
    $byCard = ($payWith['kind'] ?? null) === 'card';
    $byMercadoPago = ($payWith['kind'] ?? null) === 'mercadopago';
    $byMercadoPagoForm = $byMercadoPago && app(MercadoPagoGateway::class)->usesCardForm();
    $byCulqi = ($payWith['kind'] ?? null) === 'culqi';

    // Precio, stock y combos se vuelven a validar en el servidor; si algo cambió, el carrito se conserva.
    $cart = Checkout::verifyCart();
    if ($cart['error']) {
        return redirect()->route('web.cart.index')->withErrors(['cart' => $cart['error']]);
    }

    // Si un precio cambió mientras pagaba, no se confirma un importe distinto: se actualiza el resumen
    // y se pide confirmar de nuevo el total nuevo.
    $total = Checkout::totalFor($cart['lines'], $customer['delivery'] ?? null);
    if (abs($total - round((float) $validated['expected_total'], 2)) >= 0.01) {
        Checkout::syncPrices();

        return redirect()->route('web.checkout.payment')->withErrors([
            'method' => 'El precio de tu pedido cambió. El nuevo total es S/ '.number_format($total, 2).'. Revisa el resumen y confirma de nuevo.',
        ]);
    }

    // Zazu es el dueño del stock: antes de crear el pedido se aparta allí lo que lleva, para que otro canal no venda la
    // misma prenda mientras la clienta paga. Sin stock o sin respuesta de Zazu no se crea el pedido (nunca se vende lo que
    // no hay). Pago en línea: pendiente mientras se espera el pago; contraentrega sin nada que pagar: ya confirmada.
    $reservation = ZazuStockReservations::reserveCart($cart['lines'], $validated['token'], ZazuStockReservations::termsFor($payWith !== null));
    if ($reservation['error']) {
        return redirect()->route('web.cart.index')->withErrors(['cart' => $reservation['error']]);
    }

    // El pedido se crea antes de pagar: así nunca queda un cobro sin pedido.
    try {
        $order = Checkout::place($customer, $method, $payWith, ($payWith['receipt'] ?? false) ? $receipt : null, $validated['token'], $cart['lines'], auth('customer')->id(), $cart['pricing']['adjustments'] ?? [], $reservation['id']);
    } catch (\Throwable $exception) {
        // Sin pedido no hay nada que apartar (salvo que un envío doble ya lo creara con esta misma reserva).
        if (! Order::query()->where('checkout_token', $validated['token'])->exists()) {
            ZazuStockReservations::cancel($reservation['id']);
        }

        throw $exception;
    }

    if ($order->wasRecentlyCreated) {
        if ($byCard) {
            $order->update(['payment_gateway' => 'izipay']);
        } elseif ($byMercadoPago) {
            $order->update(['payment_gateway' => 'mercadopago']);
        } elseif ($byCulqi) {
            $order->update(['payment_gateway' => 'culqi']);
            if (! app(CulqiGateway::class)->isProduction()) {
                OrderPayments::markGatewayTest($order);
            }
        }
        // Izipay mantiene el formulario incrustado y confirma mediante su callback firmado.
        if ($byCard || $byMercadoPagoForm || $byCulqi) {
            OrderPayments::awaitCardPayment($order);
        } elseif ($byMercadoPago) {
            OrderPayments::awaitCardPayment($order);
            $preferenceUrl = app(MercadoPagoGateway::class)->createCheckout($order);
            if (! $preferenceUrl) {
                ZazuStockReservations::release($order);
                $order->delete();
                return redirect()->route('web.checkout.payment')->withErrors(['method' => 'No pudimos iniciar el pago con Mercado Pago. Revisa la configuración e inténtalo de nuevo.']);
            }
            \App\Support\CampaignRemate::rememberCart($order);
            session()->forget(['cart.items', 'checkout.token', 'checkout.payment_receipt_path']);
            \App\Support\CampaignStats::track('pedido', null, $order->id);
            \App\Support\CampaignRemate::finishGift();
            session()->push('checkout.orders', $order->id);
            return redirect()->away($preferenceUrl);
        } elseif ($byWallet) {
            // Yape/Plin o transferencia: QR o cuenta a la vista; la clienta avisa «Ya pagué» y el equipo confirma.
            OrderPayments::awaitWalletPayment($order);
        } elseif (! $payWith) {
            // Contraentrega sin nada que pagar en línea: pasa directo a preparación; se cobra al entregar.
            OrderPayments::markCashOnDelivery($order);
        }
    }

    \App\Support\CampaignRemate::rememberCart($order);
    session()->forget(['cart.items', 'checkout.token', 'checkout.payment_receipt_path']);
    // El regalo de la campaña ya va en este pedido: se da por usado.
    // Embudo de la campaña: tocó «Pagar» y se creó el pedido.
    \App\Support\CampaignStats::track('pedido', null, $order->id);
    \App\Support\CampaignRemate::finishGift();
    session()->push('checkout.orders', $order->id);

    if ($byWallet && $order->wasRecentlyCreated) {
        return redirect()->route('web.checkout.qr', $order);
    }

    return ($byCard || $byMercadoPagoForm || $byCulqi) && $order->wasRecentlyCreated
        ? redirect()->route('web.checkout.pay', $order)
        : redirect()->route('web.checkout.done', $order);
};

Route::post('/checkout/pedido', $placeOrder)->middleware('throttle:10,1')->name('web.checkout.place');

Route::get('/checkout/datos-personales', function () {
    $summary = Checkout::summary();

    // Campaña: si vuelve del pago (flecha o «atrás»), el pedido sin pagar se anula y el carrito regresa con sus datos.
    if ($summary['items']->isEmpty() && \App\Support\CampaignRemate::reopenUnpaidOrder()) {
        $summary = Checkout::summary();
    }

    if ($summary['items']->isEmpty()) {
        return redirect()->route('web.cart.index');
    }

    // Con cuenta: se precargan sus datos y su dirección (la principal, o la que elija con ?direccion=). Lo que ya
    // escribió en esta sesión manda; invitados siguen igual que antes.
    $account = auth('customer')->user();
    $savedAddresses = $account ? $account->addresses()->get() : collect();
    $session = session('checkout.customer', []);
    $address = $account
        ? ($savedAddresses->firstWhere('id', (int) request('direccion')) ?? ($session ? null : $savedAddresses->firstWhere('is_default', true)))
        : null;
    $customer = $session ?: AccountCheckout::contact($account);

    if ($address) {
        $customer = AccountCheckout::withAddress($customer, $address);
    }

    // Campaña: «Finaliza tu pedido» (DEMO4.0), pedido, datos, entrega y pago en una sola pantalla. El token es el mismo
    // que usa el pedido. El total y las formas de pago cambian con la entrega: se mandan las de las tres.
    $campaignPay = [];
    $inCampaign = \App\Support\CampaignRemate::active() !== null;
    if ($inCampaign) {
        \App\Support\CampaignStats::track('datos');
        if (! session('checkout.token')) {
            session(['checkout.token' => Str::random(40)]);
        }
        $campaignPay = [
            'token' => session('checkout.token'),
            'payByDelivery' => collect(\App\Support\Shipping::costsFor((float) $summary['net']))
                ->map(function (float $cost, string $delivery) use ($summary) {
                    $total = round((float) $summary['net'] + $cost, 2);

                    return ['total' => $total, 'options' => Checkout::payNowOptions($delivery, $total)];
                })->all(),
            'onlineMethods' => Checkout::onlineMethods(),
        ];
    }

    return view($inCampaign ? 'web.checkout.campaign-finalize' : 'web.checkout.details', $summary + $campaignPay + [
        'customer' => $customer,
        'savedAddresses' => $savedAddresses,
        'selectedAddressId' => $address?->id,
        'ubigeo' => Departamento::query()->with('provincias.distritos:id,provincia_id,name')->orderBy('name')->get(['id', 'name'])
            ->map(fn ($departamento) => [
                'id' => $departamento->id,
                'name' => $departamento->name,
                'provincias' => $departamento->provincias->sortBy('name')->values()->map(fn ($provincia) => [
                    'id' => $provincia->id,
                    'name' => $provincia->name,
                    'distritos' => $provincia->distritos->sortBy('name')->values()->map(fn ($distrito) => ['id' => $distrito->id, 'name' => $distrito->name]),
                ]),
            ]),
    ]);
})->name('web.checkout.personal');

Route::post('/checkout/datos-personales', function (Request $request) use ($placeOrder) {
    // «Nombre completo» (Figma «07 · Datos y entrega»): se separa en nombres y apellidos para el pedido, el CRM y la boleta.
    if ($request->filled('nombre_completo')) {
        $words = preg_split('/\s+/u', trim((string) $request->input('nombre_completo'))) ?: [];
        $request->merge(count($words) >= 2
            ? ['nombres' => implode(' ', array_slice($words, 0, max(1, count($words) - 2))), 'apellidos' => implode(' ', array_slice($words, max(1, count($words) - 2)))]
            : ['nombres' => $words[0] ?? '', 'apellidos' => '']);
    }
    $validated = $request->validate([
        // Correo opcional: sin él no hay correo de confirmación (todo llega por WhatsApp).
        'email' => ['nullable', 'email', 'max:255'],
        'nombre_completo' => ['nullable', 'string', 'max:200'],
        'nombres' => ['required', 'string', 'max:120'],
        'apellidos' => ['required', 'string', 'max:120'],
        'whatsapp_optin' => ['nullable', 'boolean'],
        'phone' => ['required', 'regex:/^9\d{8}$/'],
        'doc_type' => ['required', 'in:DNI,CE'],
        'doc_number' => ['required', 'string', 'max:12', \App\Support\DocumentNumber::rule($request->input('doc_type'))],
        // Con recojo en almacén no se pide dirección.
        'distrito_id' => ['exclude_if:delivery,almacen', 'required', 'integer', 'exists:distritos,id'],
        'address' => ['exclude_unless:delivery,domicilio', 'required', 'string', 'max:255'],
        'reference' => ['exclude_unless:delivery,domicilio', 'nullable', 'string', 'max:255'],
        'delivery' => ['required', 'in:domicilio,agencia,almacen'],
        // El punto del mapa es opcional: quien recibe en otra dirección puede escribirla a mano.
        'delivery_lat' => ['exclude_unless:delivery,domicilio', 'nullable', 'required_with:delivery_lng', 'numeric', 'between:-90,90'],
        'delivery_lng' => ['exclude_unless:delivery,domicilio', 'nullable', 'required_with:delivery_lat', 'numeric', 'between:-180,180'],
        // Id de la agencia Shalom elegida (tabla courier).
        'agency' => ['exclude_unless:delivery,agencia', 'required', 'integer', 'exists:courier,id'],
        'invoice' => ['required', 'in:boleta,factura'],
        // Solo con cuenta: guardar esta dirección en la libreta (opción explícita).
        'save_address' => ['nullable', 'boolean'],
        'address_alias' => ['nullable', 'in:Casa,Trabajo,Otro'],
        'ruc' => ['required_if:invoice,factura', 'nullable', 'regex:/^(10|20)\d{9}$/'],
        'razon_social' => ['required_if:invoice,factura', 'nullable', 'string', 'max:255'],
    ], [
        'email.email' => 'Revisa tu correo.',
        'nombres.required' => 'Escribe tu nombre y apellido.',
        'apellidos.required' => 'Escribe tu nombre y apellido.',
        'phone.required' => 'Ingresa tu celular.',
        'phone.regex' => 'Ingresa un celular de 9 dígitos que empiece con 9.',
        'doc_number.required' => 'Ingresa tu número de documento.',
        'doc_number.regex' => \App\Support\DocumentNumber::message($request->input('doc_type')),
        'distrito_id.required' => 'Elige tu distrito.',
        'address.required' => 'Ingresa tu dirección.',
        'agency.required' => 'Elige la agencia Shalom donde recogerás tu pedido.',
        'agency.integer' => 'Elige una agencia Shalom de la lista.',
        'agency.exists' => 'Elige una agencia Shalom de la lista.',
        'ruc.required_if' => 'Para factura necesitamos el RUC.',
        'ruc.regex' => 'El RUC tiene 11 dígitos y empieza con 10 o 20.',
        'razon_social.required_if' => 'Para factura necesitamos la razón social.',
    ]);

    // Delivery a domicilio solo dentro de la cobertura: la dirección tiene que estar ubicada en el mapa (el navegador busca la
    // dirección escrita o la clienta marca el punto) y ese punto, dentro del área. Fuera de ella: courier (agencia Shalom).
    if ($validated['delivery'] === 'domicilio') {
        $hasPoint = filled($validated['delivery_lat'] ?? null) && filled($validated['delivery_lng'] ?? null);
        if (! $hasPoint) {
            return back()->withInput()->withErrors(['delivery' => 'Ubica tu dirección en el mapa para confirmar que llega el delivery. Si no la encuentras, elige envío por courier (agencia Shalom).']);
        }
        if (! \App\Support\DeliveryCoverage::contains((float) $validated['delivery_lat'], (float) $validated['delivery_lng'])) {
            return back()->withInput()->withErrors(['delivery' => 'Tu dirección está fuera de la cobertura de delivery. Te lo enviamos por courier: elige una agencia Shalom cerca de ti.']);
        }
    }

    // Se guarda el id (para volver a marcarla) y "Agencia — dirección" (para el pedido y el despacho).
    if ($validated['delivery'] === 'agencia') {
        $agency = DB::table('courier')->find($validated['agency']);
        $validated['agency_id'] = $agency->id;
        // ter_id: el id de la agencia en Shalom, con el que el CRM la reconoce.
        $validated['agency_shalom_id'] = $agency->ter_id;
        $validated['agency'] = 'Shalom '.$agency->lugar_over.' — '.$agency->direccion;
    }

    if (($account = auth('customer')->user()) && $request->boolean('save_address')) {
        AccountCheckout::saveAddress($account, $validated, $request->input('address_alias'));
    }

    $validated['whatsapp_optin'] = $request->boolean('whatsapp_optin');
    session(['checkout.customer' => Arr::except($validated, ['save_address', 'address_alias', 'nombre_completo'])]);

    // Campaña: si la clienta ya eligió el medio de pago, el pedido se crea en esta misma petición (sin otra pantalla).
    if (\App\Support\CampaignRemate::active() && $request->filled('method')) {
        \App\Support\CampaignRemate::lockGift();

        return $placeOrder($request);
    }

    return redirect()->route('web.checkout.payment');
})->name('web.checkout.personal.store');

// La entrega se elige en "Datos y entrega"; la ruta antigua lleva ahí.
Route::get('/checkout/entrega-y-pago', fn () => redirect()->route('web.checkout.personal'))->name('web.checkout.delivery');

Route::get('/checkout/pago', function () {
    $summary = Checkout::summary();

    if ($summary['items']->isEmpty()) {
        return redirect()->route('web.cart.index');
    }

    if (! session('checkout.customer')) {
        return redirect()->route('web.checkout.personal');
    }

    // Llegar al pago asegura el regalo de la campaña: el reloj se detiene.
    \App\Support\CampaignRemate::lockGift();

    // Un token por intento de compra: si el formulario se envía dos veces, se reutiliza el mismo pedido.
    if (! session('checkout.token')) {
        session(['checkout.token' => Str::random(40)]);
    }

    $customer = session('checkout.customer');
    $distrito = Distrito::query()->with('provincia.departamento')->find($customer['distrito_id'] ?? 0);
    PixelEvents::now('InitiateCheckout', ['value' => $summary['total'], 'items' => PixelEvents::cartItems($summary['items'])]);

    return view('web.checkout.payment', $summary + [
        'customer' => $customer,
        // "Distrito, Provincia, Departamento" para la tarjeta "Enviar a".
        'place' => $distrito ? collect([$distrito->name, $distrito->provincia?->name, $distrito->provincia?->departamento?->name])->filter()->implode(', ') : null,
        'deposit' => Checkout::depositAmount($customer['delivery'] ?? null, $summary['total']),
        'shippingDateLabel' => Checkout::shippingDateLabel(Checkout::shippingDate($customer['delivery'] ?? null)),
        'simulating' => PaymentSimulator::enabled(),
        'methods' => Checkout::paymentMethods(),
        // «¿Cuánto pagas ahora?» y «Método de pago» (Figma «08 · Pago»).
        'payNow' => Checkout::payNowOptions($customer['delivery'] ?? null, $summary['total']),
        'onlineMethods' => Checkout::onlineMethods(),
        'token' => session('checkout.token'),
        'receiptPath' => session('checkout.payment_receipt_path'),
    ]);
})->name('web.checkout.payment');


// Webhook de Mercado Pago (?data.id=PAGO&type=payment). Se registra en Tus integraciones > Webhooks y además va en cada
// preferencia (notification_url con source_news=webhooks). Con secreto guardado exige la firma x-signature; el pago
// siempre se consulta a la API con el Access Token antes de confirmar. Responde 200 salvo firma inválida (401) o API
// caída (503, para que Mercado Pago reintente).
Route::post('/webhooks/mercadopago', function (Request $request, MercadoPagoGateway $mercadoPago) {
    $notification = MercadoPagoGateway::notification($request);

    // Alerta de fraude (evento «Alertas de fraude»): marca el pedido del pago para no despacharlo; no cambia su estado.
    // Su aviso no siempre trae data.id en la URL: la firma se valida con o sin esa parte del manifiesto.
    if ($notification['type'] === MercadoPagoGateway::FRAUD_ALERT) {
        $signed = collect(array_unique([$notification['url_id'], '']))
            ->contains(fn (string $id) => $mercadoPago->signatureIsValid($id, $request->header('x-signature'), $request->header('x-request-id')));
        if (! $signed) {
            Log::warning('Mercado Pago: alerta de fraude con firma inválida; revisa el Secreto de webhook en Pasarelas de pago', ['query' => $request->getQueryString()]);

            return response()->json(['received' => false], 401);
        }

        try {
            $mercadoPago->flagFraud((array) $request->json('data', []));
        } catch (\Throwable $e) {
            Log::warning('Mercado Pago: no se pudo consultar el pago de una alerta de fraude', ['error' => $e->getMessage()]);

            return response()->json(['received' => false], 503);
        }

        return response()->json(['received' => true]);
    }

    if ($notification['type'] !== 'payment' || $notification['id'] === '') {
        return response()->json(['received' => true]); // otros eventos (o avisos IPN) no cambian pedidos
    }

    if (! $mercadoPago->signatureIsValid($notification['id'], $request->header('x-signature'), $request->header('x-request-id'))) {
        Log::warning('Mercado Pago: webhook con firma inválida; revisa el Secreto de webhook en Pasarelas de pago', ['payment_id' => $notification['id']]);

        return response()->json(['received' => false], 401);
    }

    try {
        $payment = $mercadoPago->payment($notification['id']);
    } catch (\Throwable $e) {
        Log::warning('Mercado Pago: no se pudo consultar el pago del webhook', ['payment_id' => $notification['id'], 'error' => $e->getMessage()]);

        return response()->json(['received' => false], 503);
    }

    if ($payment) {
        $mercadoPago->apply($payment);
    }

    return response()->json(['received' => true]);
})->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:120,1')->name('web.payments.mercadopago.webhook');

// 09 · Pago con QR: Yape/Plin (QR del medio de pago) o transferencia (cuenta), con el monto, la referencia del pedido y
// cuánto falta para que venza la reserva. «Ya pagué» lo deja en verificación para el equipo.
Route::get('/checkout/pedido/{order}/qr', function (Order $order) {
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($ownsOrder || in_array($order->id, session('checkout.orders', []), true), 404);

    if ($order->load('statusOrder')->statusName() !== Checkout::STATUS_AWAITING_QR) {
        return redirect()->route('web.checkout.done', $order);
    }

    return view('web.checkout.qr', [
        'order' => $order,
        'method' => $order->metodo_pago_id ? \App\Models\Admin\MetodoPago::query()->find($order->metodo_pago_id) : null,
        'whatsappUrl' => \App\Models\BrandSetting::current()->whatsappUrl(),
    ]);
})->name('web.checkout.qr');

Route::post('/checkout/pedido/{order}/ya-pague', function (Order $order) {
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($ownsOrder || in_array($order->id, session('checkout.orders', []), true), 404);
    OrderPayments::reportWalletPayment($order);

    return redirect()->route('web.checkout.done', $order);
})->middleware('throttle:10,1')->name('web.checkout.reported');

// Estado del pedido (pendiente o confirmado): solo lo ve quien lo hizo, desde su sesión.
Route::get('/checkout/pedido/{order}', function (Request $request, Order $order, MercadoPagoGateway $mercadoPago) {
    // Lo ve quien lo hizo desde esta sesión o la cuenta dueña del pedido (nunca otra cuenta ni otro invitado).
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($ownsOrder || in_array($order->id, session('checkout.orders', []), true), 404);

    // Vuelta desde Mercado Pago (back_urls: ?payment_id=...&status=...) o "Ya pagué": el estado se consulta a la API;
    // lo que trae la URL nunca confirma nada por sí solo.
    $paymentId = (string) ($request->query('payment_id') ?: $request->query('collection_id'));
    $checking = ctype_digit($paymentId) || $request->boolean('verificar') || $request->has('status');
    if ($order->payment_gateway === 'mercadopago' && $checking) {
        $confirmed = false;
        if ($order->load('statusOrder')->statusName() === Checkout::STATUS_AWAITING_QR) {
            try {
                $payment = ctype_digit($paymentId) ? $mercadoPago->payment($paymentId) : $mercadoPago->approvedPaymentFor($order);
                $confirmed = $payment && $mercadoPago->apply($payment);
            } catch (\Throwable $e) {
                Log::warning('Mercado Pago: no se pudo consultar el pago al volver al pedido', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }
        $redirect = redirect()->route('web.checkout.done', $order);
        $declined = in_array($request->query('status') ?? $request->query('collection_status'), ['rejected', 'null', 'failure'], true);

        return $confirmed || $order->fresh('statusOrder')->statusName() !== Checkout::STATUS_AWAITING_QR
            ? $redirect
            : $redirect->withErrors(['payment' => $declined
                ? 'El pago no se completó en Mercado Pago. Puedes intentarlo de nuevo antes de que venza la reserva.'
                : 'Aún no vemos tu pago aprobado en Mercado Pago. Si ya pagaste, espera unos segundos y actualiza; no pagues de nuevo.']);
    }

    // Culqi, «Ya pagué»: se busca el cargo del pedido en su API.
    if ($order->payment_gateway === 'culqi' && $request->boolean('verificar')) {
        if ($order->load('statusOrder')->statusName() === Checkout::STATUS_AWAITING_QR) {
            try {
                app(CulqiGateway::class)->verify($order);
            } catch (\Throwable $e) {
                Log::warning('Culqi: no se pudo consultar el pago del pedido', ['order_id' => $order->id, 'error' => $e->getMessage()]);
            }
        }
        $redirect = redirect()->route('web.checkout.done', $order);

        return $order->fresh('statusOrder')->statusName() !== Checkout::STATUS_AWAITING_QR
            ? $redirect
            : $redirect->withErrors(['payment' => 'Aún no vemos tu pago aprobado en Culqi. Si ya pagaste, espera unos segundos y actualiza; no pagues de nuevo.']);
    }

    // Pago confirmado (pagado, separo pagado o contraentrega): va a la página de gracias, donde se cuenta la compra.
    if (in_array($order->load('statusOrder')->statusName(), Checkout::PREPARATION_STATUSES, true)) {
        return redirect()->route('web.checkout.thanks', $order);
    }

    return view('web.checkout.status', [
        'order' => $order->load('statusOrder'),
        'paid' => $order->statusOrder?->name === Checkout::STATUS_PAID,
        'depositPaid' => $order->statusOrder?->name === Checkout::STATUS_DEPOSIT_PAID,
        'awaitingPayment' => $order->statusOrder?->name === Checkout::STATUS_AWAITING_QR,
        'verifying' => $order->statusOrder?->name === Checkout::STATUS_VERIFYING,
        'cancelled' => $order->statusOrder?->name === Checkout::STATUS_CANCELLED,
    ]);
})->name('web.checkout.done');

// Gracias (/checkout/pedido/{numero}/gracias): solo con el pago confirmado. Aquí se cuenta la compra en los píxeles.
Route::get('/checkout/pedido/{order}/gracias', function (Order $order) {
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($ownsOrder || in_array($order->id, session('checkout.orders', []), true), 404);

    if (! in_array($order->load('statusOrder')->statusName(), Checkout::PREPARATION_STATUSES, true)) {
        return redirect()->route('web.checkout.done', $order);
    }

    // Un pago de prueba no es una venta: no se informa a Meta, TikTok ni Google.
    if (! $order->is_test) {
        PixelEvents::purchase($order);
    }

    return view('web.checkout.status', [
        'order' => $order,
        'thanks' => true,
        'paid' => $order->statusOrder?->name === Checkout::STATUS_PAID,
        'depositPaid' => $order->statusOrder?->name === Checkout::STATUS_DEPOSIT_PAID,
        'awaitingPayment' => false,
        'verifying' => false,
        'cancelled' => false,
    ]);
})->name('web.checkout.thanks');

// Pago con tarjeta: formulario incrustado de Izipay (en modo simulación, botones de prueba). Solo mientras el pedido
// espera el pago; con otro estado lleva al estado del pedido.
Route::get('/checkout/pedido/{order}/pagar', function (Order $order, IzipayGateway $izipay) {
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($ownsOrder || in_array($order->id, session('checkout.orders', []), true), 404);

    if ($order->load('statusOrder')->statusName() !== Checkout::STATUS_AWAITING_QR) {
        return redirect()->route('web.checkout.done', $order);
    }

    // Pedido de Mercado Pago: con Public Key, su formulario de tarjeta (Card Payment Brick) en la tienda; sin ella se
    // abre Checkout Pro con una preferencia nueva (vence con la reserva).
    if ($order->payment_gateway === 'mercadopago') {
        $mercadoPago = app(MercadoPagoGateway::class);
        if ($mercadoPago->usesCardForm()) {
            return view('web.checkout.pay-mercadopago', [
                'order' => $order,
                'publicKey' => $mercadoPago->publicKey(),
                // Sin preferencia el Payment Brick igual cobra con tarjeta; solo se oculta "Cuenta de Mercado Pago".
                'preferenceId' => $mercadoPago->createPreferenceId($order),
            ]);
        }

        $url = $mercadoPago->createCheckout($order);

        return $url
            ? redirect()->away($url)
            : redirect()->route('web.checkout.done', $order)->withErrors(['payment' => 'No pudimos abrir Mercado Pago. Inténtalo de nuevo en unos segundos.']);
    }

    // Pedido de Culqi: su checkout (tarjeta o Yape) se abre sobre la página y el cargo se crea en web.checkout.culqi.charge.
    if ($order->payment_gateway === 'culqi') {
        $culqi = app(CulqiGateway::class);

        return view('web.checkout.pay-culqi', [
            'order' => $order,
            'publicKey' => $culqi->settings()?->isAvailable() ? $culqi->publicKey() : null,
            'testing' => ! $culqi->isProduction(),
        ]);
    }

    $simulating = PaymentSimulator::enabled();
    $formToken = null;
    $error = null;

    if (! $simulating) {
        if (! IzipayGateway::isConfigured()) {
            $error = 'El pago con tarjeta aún no está activo en la tienda.';
        } else {
            $created = $izipay->createFormToken($order, (float) $order->pago_monto);
            $formToken = $created['token'];
            $error = $created['ok'] ? null : $created['message'];
        }
    }

    return view('web.checkout.pay', [
        'order' => $order,
        'simulating' => $simulating,
        'formToken' => $formToken,
        'publicKey' => IzipayGateway::publicKey(),
        'error' => $error,
    ]);
})->name('web.checkout.pay');

// Card Payment Brick de Mercado Pago: el navegador envía el token de la tarjeta (nunca sus datos) y aquí se crea el pago
// por el importe del pedido. Solo el pago devuelto por la API confirma el pedido (MercadoPagoGateway::apply). Responde
// JSON: {redirect} al estado del pedido, o 422 {message} si se rechazó para que la clienta pruebe otra tarjeta.
Route::post('/checkout/pedido/{order}/mercadopago', function (Request $request, Order $order, MercadoPagoGateway $mercadoPago) {
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($order->payment_gateway === 'mercadopago' && ($ownsOrder || in_array($order->id, session('checkout.orders', []), true)), 404);

    $done = route('web.checkout.done', $order);
    if ($order->load('statusOrder')->statusName() !== Checkout::STATUS_AWAITING_QR) {
        return response()->json(['redirect' => $done]);
    }

    $form = $request->validate([
        'method' => ['nullable', 'in:card,yape'],
        'token' => ['required', 'string', 'max:255'],
        'payment_method_id' => ['required', 'string', 'max:50'],
        'issuer_id' => ['nullable', 'max:50'],
        'installments' => ['required', 'integer', 'min:1', 'max:36'],
        'payer.email' => ['nullable', 'email', 'max:255'],
        'payer.identification.type' => ['nullable', 'string', 'max:20'],
        'payer.identification.number' => ['nullable', 'string', 'max:30'],
        'device_id' => ['nullable', 'string', 'max:255'],
    ]);

    // La tienda no ofrece cuotas: todo se cobra en 1 pago, aunque el navegador mande otra cantidad.
    $form['installments'] = 1;

    // Yape se cobra como débito: siempre medio "yape" y sin banco emisor.
    $yape = ($form['method'] ?? null) === 'yape';
    if ($yape) {
        $form = array_merge($form, ['payment_method_id' => 'yape', 'issuer_id' => null]);
    }

    $charge = $mercadoPago->chargeCard($order, $form, $form['device_id'] ?? null);
    $payment = $charge['payment'];
    if (! $payment) {
        return response()->json(['message' => $charge['message']], 422);
    }

    if (($payment['status'] ?? null) === 'rejected') {
        return response()->json(['message' => MercadoPagoGateway::rejectionMessage($payment['status_detail'] ?? null, $yape)], 422);
    }

    // Aprobado (o en revisión): el pedido se confirma solo si el pago coincide; si no, el estado lo explica.
    $mercadoPago->apply($payment);

    return response()->json(['redirect' => $done]);
})->middleware('throttle:20,1')->name('web.checkout.mercadopago.charge');

// Culqi: el navegador envía el token de la tarjeta o de Yape (nunca sus datos) y aquí se crea el cargo por el importe del
// pedido. Responde JSON: {redirect} si terminó; {review: true} si hay que autenticar con 3DS y reenviar el mismo token con
// authentication; 422 {message} si se rechazó; 409 {message, check} si no se sabe si se cobró (no se debe reintentar aún).
Route::post('/checkout/pedido/{order}/culqi', function (Request $request, Order $order, CulqiGateway $culqi) {
    $ownsOrder = auth('customer')->check() && $order->customer_account_id === auth('customer')->id();
    abort_unless($order->payment_gateway === 'culqi' && ($ownsOrder || in_array($order->id, session('checkout.orders', []), true)), 404);

    $form = $request->validate([
        'token' => ['required', 'string', 'regex:/^(tkn|ype)_(live|test)_[A-Za-z0-9]+$/', 'max:100'],
        'email' => ['nullable', 'email', 'max:255'],
        'device_id' => ['nullable', 'string', 'max:255'],
        'authentication' => ['nullable', 'array:eci,xid,cavv,protocolVersion,directoryServerTransactionId'],
        'authentication.*' => ['nullable', 'string', 'max:255'],
    ]);

    $result = $culqi->pay($order, $form['token'], $form['email'] ?? null, $form['device_id'] ?? null, array_filter($form['authentication'] ?? []) ?: null);

    return match ($result['status']) {
        CulqiGateway::DONE => response()->json(['redirect' => route('web.checkout.done', $order)]),
        CulqiGateway::REVIEW => response()->json(['review' => true]),
        CulqiGateway::UNKNOWN => response()->json(['message' => $result['message'], 'check' => route('web.checkout.done', [$order, 'verificar' => 1])], 409),
        default => response()->json(['message' => $result['message']], 422),
    };
})->middleware('throttle:20,1')->name('web.checkout.culqi.charge');

// Webhook de Culqi (CulqiPanel > Eventos > Webhooks, evento de cargo exitoso). Confirma el pedido aunque la clienta haya
// cerrado el navegador. El aviso no se cree: solo se toma el id del cargo y se consulta a la API (CulqiGateway).
Route::post('/webhooks/culqi', function (Request $request, CulqiGateway $culqi) {
    try {
        $culqi->handleNotification($request->getContent());
    } catch (\Throwable $e) {
        Log::warning('Culqi: no se pudo procesar el aviso', ['error' => $e->getMessage()]);

        return response('Reintentar', 503);
    }

    return response('OK', 200);
})->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->middleware('throttle:60,1')->name('web.payments.culqi.webhook');

// El navegador devuelve aquí el resultado del pago (kr-post-url-success). Sin token CSRF: solo se acepta con la firma
// de Izipay válida (IzipayGateway::verify) y por el importe exacto del pedido (OrderPayments::confirmIzipay).
Route::post('/checkout/pedido/{order}/pagado', function (Request $request, Order $order) {
    $result = IzipayGateway::verify($request->all());

    if ($result && OrderPayments::confirmIzipay($order, $result)) {
        return redirect()->route('web.checkout.done', $order);
    }

    return redirect()->route('web.checkout.pay', $order)->withErrors(['payment' => 'No pudimos confirmar tu pago. Si ya te cobraron, no pagues de nuevo: te avisaremos por correo cuando lo confirmemos.']);
})->middleware('throttle:20,1')->name('web.checkout.paid');

// Notificación servidor a servidor (IPN) de Izipay al terminar un pago. Con la firma válida confirma el pedido aunque
// la clienta haya cerrado el navegador. Se configura en el Back Office de Izipay: https://TU-DOMINIO/webhooks/izipay
Route::post('/webhooks/izipay', function (Request $request) {
    $result = IzipayGateway::verify($request->all());
    abort_unless($result, 403);

    if ($order = Order::query()->where('number_zazu', $result['order_id'])->first()) {
        OrderPayments::confirmIzipay($order, $result);
    }

    return response('OK', 200);
})->middleware('throttle:120,1')->name('web.izipay.ipn');

// Modo simulación: "Pagar (aprobado/rechazado)" en lugar del formulario de Izipay.
Route::post('/checkout/pedido/{order}/simular-pago', function (Request $request, Order $order) {
    abort_unless(PaymentSimulator::enabled() && in_array($order->id, session('checkout.orders', []), true), 404);

    if ($order->load('statusOrder')->statusName() === Checkout::STATUS_AWAITING_QR) {
        if ($request->input('result') === 'declined') {
            return redirect()->route('web.checkout.pay', $order)->withErrors(['payment' => 'Pago rechazado (simulación): fondos insuficientes. Puedes intentarlo de nuevo.']);
        }

        OrderPayments::confirm($order, 'sim_chr_'.bin2hex(random_bytes(6)));
    }

    return redirect()->route('web.checkout.done', $order);
})->name('web.checkout.simulate-payment');

Route::post('/checkout/comprobante', function (Request $request) {
    $validated = $request->validate([
        'payment_receipt' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:8192'],
    ]);

    if ($previousPath = session('checkout.payment_receipt_path')) {
        Storage::disk('public')->delete($previousPath);
    }

    $path = $validated['payment_receipt']->store('payment-receipts', 'public');
    session(['checkout.payment_receipt_path' => $path]);

    return response()->json([
        'path' => $path,
        'url' => Storage::disk('public')->url($path),
        'name' => $validated['payment_receipt']->getClientOriginalName(),
        'size' => $validated['payment_receipt']->getSize(),
    ]);
})->middleware('throttle:6,1')->name('web.checkout.receipt');

// Agencias Shalom (tabla courier) para "Recojo en agencia Shalom": las de la provincia elegida (o del
// departamento si la provincia no tiene), primero las del distrito de la clienta. ?q= filtra por nombre,
// dirección o zona.
Route::get('/checkout/courier-agencies', function (Request $request) {
    $normalize = function (?string $value): string {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $value);

        return trim(preg_replace('/[\s\-]+/', ' ', strtolower($value ?: '')));
    };

    $department = $normalize($request->query('departamento'));
    $province = $normalize($request->query('provincia'));
    $district = $normalize($request->query('distrito'));
    $terms = collect(explode(' ', $normalize($request->query('q'))))->filter(fn ($term) => strlen($term) >= 2);

    $all = DB::table('courier')
        ->select('id', 'direccion', 'zona', 'provincia', 'departamento', 'lugar_over')
        ->whereNotNull('direccion')
        ->where('direccion', '!=', '')
        ->whereNotNull('lugar_over')
        ->get()
        ->each(function ($agency) use ($normalize) {
            $agency->dep = $normalize($agency->departamento);
            $agency->prov = $normalize($agency->provincia);
            $agency->zone = $normalize($agency->zona);
            $agency->haystack = $normalize("{$agency->lugar_over} {$agency->direccion} {$agency->zona} {$agency->provincia}");
        });

    $inDepartment = $department === '' ? $all : $all->where('dep', $department);
    $inProvince = $province === '' ? collect() : $inDepartment->where('prov', $province);
    $pool = $inProvince->isNotEmpty() ? $inProvince : $inDepartment;

    $agencies = $pool
        ->filter(fn ($agency) => $terms->every(fn ($term) => str_contains($agency->haystack, $term)))
        ->map(function ($agency) use ($district) {
            $agency->near = $district !== '' && $agency->zone !== '' && (str_contains($agency->zone, $district) || str_contains($district, $agency->zone));

            return $agency;
        })
        ->sortBy(fn ($agency) => [$agency->near ? 0 : 1, $agency->zona, $agency->lugar_over])
        ->take(200)
        ->values()
        ->map(fn ($agency) => [
            'id' => $agency->id,
            'name' => $agency->lugar_over,
            'address' => $agency->direccion,
            'zone' => $agency->zona,
            'near' => $agency->near,
        ]);

    return response()->json(['agencies' => $agencies]);
})->name('web.checkout.courier-agencies');

// Combos de la colección actual (Overshark u Overshark Girls), o de una marca con ?marca=.
Route::get('/combos', function (Request $request) {
    // La marca de la URL manda sobre la última marca visitada; acepta el nombre o el slug («girls», «mujer», «overshark-girls»).
    $requested = mb_strtolower(trim((string) $request->query('marca')));
    $brand = match (true) {
        $requested === '' => session('storefront.line') === 'mujer' ? 'Girls' : 'Overshark',
        in_array($requested, ['girls', 'mujer', 'overshark-girls', 'overshark girls'], true) => 'Girls',
        in_array($requested, ['overshark', 'hombre'], true) => 'Overshark',
        str_contains($requested, 'bravo') => 'Bravos',
        default => Brand::active()->where(fn ($query) => $query->whereRaw('LOWER(slug) = ?', [$requested])->orWhereRaw('LOWER(name) = ?', [$requested]))->value('name') ?? 'Overshark',
    };
    // Hombre y Girls comparten el tema por línea: con una marca explícita, la página usa la suya.
    if (in_array($brand, ['Girls', 'Overshark'], true)) {
        session(['storefront.line' => $brand === 'Girls' ? 'mujer' : 'hombre']);
    }

    return view('web.combos', [
        'combos' => \App\Support\ComboCatalog::forStore($brand),
        'brandLabel' => $brand === 'Girls' ? 'Overshark Girls' : $brand,
    ]);
})->name('web.combos.index');

// Arma tu outfit (prototipo «overshark-web-completa»): looks de cuerpo entero de la línea elegida (hombre o Girls) con
// prendas reales que se compran sueltas (App\Support\OutfitLooks, web/outfit-proto.blade.php).
Route::get('/arma-tu-outfit', function (Request $request) {
    if (in_array($request->query('linea'), ['hombre', 'mujer'], true)) {
        session(['storefront.line' => $request->query('linea')]);
    }
    $girls = session('storefront.line') === 'mujer';

    return view('web.outfit-proto', [
        'looks' => \App\Support\OutfitLooks::for($girls ? 'girls' : 'hombre'),
        'theme' => $girls ? 'girls' : 'os',
    ]);
})->name('web.outfit');

// Nosotros: historia, ADN, proceso de fabricación, marcas y comunidad (textos y fotos en Admin → Página Nosotros).
// Nosotros y Contacto: con ?marca=bravos se ven con la paleta de Bravos y el menú de Bravos.
Route::get('/nosotros', fn (Request $request) => view('web.nosotros', [
    'c' => \App\Support\AboutPage::content(),
    'bravosBrand' => Brand::active()->whereRaw('UPPER(name) LIKE ?', ['%BRAVO%'])->first(),
    'brandPage' => $request->query('marca') === 'bravos' ? Brand::active()->where('slug', 'bravos')->first() : null,
]))->name('web.nosotros');

Route::get('/contacto', [\App\Http\Controllers\ContactController::class, 'create'])->name('web.contact');
Route::post('/contacto', [\App\Http\Controllers\ContactController::class, 'store'])->middleware('throttle:5,1')->name('web.contact.store');

Route::view('/terminos-y-condiciones', 'web.legal-page', ['document' => 'terms'])->name('web.terms');
Route::view('/politica-de-privacidad', 'web.legal-page', ['document' => 'privacy'])->name('web.privacy');

Route::get('/libro-de-reclamaciones', [LibroReclamacionController::class, 'create'])->name('web.claims.create');
Route::post('/libro-de-reclamaciones', [LibroReclamacionController::class, 'review'])->middleware('throttle:10,1')->name('web.claims.submit');
Route::get('/libro-de-reclamaciones/revisar', [LibroReclamacionController::class, 'showReview'])->name('web.claims.review');
Route::get('/libro-de-reclamaciones/editar', [LibroReclamacionController::class, 'edit'])->name('web.claims.edit');
Route::post('/libro-de-reclamaciones/confirmar', [LibroReclamacionController::class, 'store'])->middleware('throttle:6,1')->name('web.claims.store');
Route::get('/libro-de-reclamaciones/no-se-pudo-enviar', [LibroReclamacionController::class, 'error'])->name('web.claims.error');
Route::get('/libro-de-reclamaciones/solicitud-registrada', [LibroReclamacionController::class, 'registered'])->name('web.claims.registered');
Route::get('/libro-de-reclamaciones/constancia', [LibroReclamacionController::class, 'receipt'])->name('web.claims.receipt');

// Arma tu outfit de Bravos (Figma "03 · Arma tu Outfit Bravos"): una polera y un pantalón a precio individual.
Route::get('/marcas/bravos/arma-tu-outfit', function () {
    $brand = Brand::query()->active()->where('slug', 'bravos')->firstOrFail();

    return view('web.outfit-proto', [
        'brandPage' => $brand,
        'looks' => \App\Support\OutfitLooks::for('bravos'),
        'theme' => 'bravos',
    ]);
})->name('web.bravos.outfit');

Route::get('/marcas/{brand:slug}', function (Brand $brand) {
    abort_unless($brand->is_active, 404);

    $fallbackImage = asset('images/default-hero-banner.png');
    $brandName = mb_strtoupper(trim($brand->name));
    $brandCombos = Combo::query()
        ->where('status', true)
        ->whereNotNull('imagen')
        ->whereRaw('UPPER(TRIM(brand)) = ?', [$brandName])
        ->latest()
        ->get();
    $products = ProductCards::make(
        Producto::query()
            ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
            ->where('price', '>', 0)
            ->where('stock', '>', 0)->withColorPhoto()
            ->ofBrand($brand->name)
            ->groupBy('zazu_company_id', 'name')
            ->orderByDesc('total_stock')
            ->limit(48)
            ->get(),
        $fallbackImage,
        $brand->name,
    );

    // Bravos tiene su propia portada (diseño Figma "01 · Home Bravos · Black & White").
    if ($brand->slug === 'bravos') {
        $range = Producto::query()->ofBrand($brand->name)->where('price', '>', 0)->where('stock', '>', 0)->withColorPhoto();

        return view('web.bravos', [
            'brandPage' => $brand,
            'banners' => BannerPortada::activeForHome($brand->id),
            'favorites' => $products->take(4),
            'modelCount' => (clone $range)->distinct()->count('name'),
            'colorCount' => (clone $range)->whereNotNull('color')->distinct()->count('color'),
        ]);
    }

    return view('web.brand-show', [
        'brandPage' => $brand,
        'brandCombos' => $brandCombos,
        'products' => $products,
    ]);
})->name('web.brands.show');

// Hoja rápida «Agregar» (diseño «04 · Hoja rápida de talla y color»): colores con su foto, tallas con stock por color,
// precio y el combo que se arma con esta prenda. La usan el catálogo, el carrito y las ofertas cruzadas.
Route::get('/productos/{producto}/rapido', function (Producto $producto) {
    $variants = Producto::query()
        ->where('name', $producto->name)
        ->when($producto->zazu_company_id !== null, fn ($query) => $query->where('zazu_company_id', $producto->zazu_company_id))
        ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->withColorPhoto()
        ->get();
    abort_if($variants->isEmpty(), 404);

    $galleries = ProductoColorImage::query()->where('product_name', $producto->name)->get()->keyBy('color');
    $sizeRank = fn (string $size) => array_search(mb_strtoupper($size), ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL'], true) ?: (is_numeric($size) ? 100 + (int) $size : 99);
    $sizes = $variants->pluck('talla')->filter()->unique()->sortBy($sizeRank)->values();
    $colors = $variants->whereNotNull('color')->groupBy('color')
        ->sortByDesc(fn ($items, string $color) => [$galleries->has($color) ? 1 : 0, $items->sum('stock')])
        ->map(fn ($items, string $color) => [
            'name' => $color,
            'label' => \App\Support\ProductName::title($color),
            'hex' => \App\Support\GarmentSwatch::hex($color),
            'image' => \App\Support\Thumb::url($galleries->get($color)?->imageUrls()[0] ?? null, 640) ?? $producto->imageUrl() ?? asset('images/default-hero-banner.png'),
            'stock' => $items->mapWithKeys(fn (Producto $variant) => [(string) $variant->talla => (int) $variant->stock])->all(),
        ])->values();

    $name = mb_strtoupper(trim($producto->name));
    $combo = collect(\App\Support\CartPricing::autoCombos())->first(fn (array $combo) => in_array($name, $combo['pool'], true));
    $company = mb_strtoupper((string) $producto->empresa_nombre);
    $category = \App\Support\StorefrontCategories::slugFor($producto->name);

    return response()->json([
        'id' => $producto->id,
        'name' => \App\Support\ProductName::title($producto->name),
        'brand' => GirlsHome::isGirls($producto->name, $producto->marca) ? 'Overshark Girls' : (str_contains($company, 'BRAVO') ? 'Bravos' : 'Overshark'),
        'category' => $category ? \App\Support\StorefrontCategories::label($category) : null,
        'price' => 'S/ '.number_format((float) $variants->map(fn (Producto $variant) => Promotions::priceFor($variant))->min(), 2),
        // Precio sin promoción (la ficha del perchero lo tacha cuando hay descuento).
        'regular' => 'S/ '.number_format((float) $variants->min('price'), 2),
        'combo' => $combo ? $combo['size'].' por '.\App\Support\SiteContent::money($combo['price']) : null,
        'sizes' => $sizes,
        'colors' => $colors,
        'url' => route('web.products.show', $producto),
        'action' => route('web.cart.store'),
    ]);
})->name('web.products.quick');

Route::get('/productos/{producto}', function (string $producto) {
    // «866» o «866-waffle»: el número manda; el nombre solo está para leer la URL.
    $producto = Producto::query()->findOrFail((int) strtok($producto, '-'));

    $fallbackImage = asset('images/default-hero-banner.png');
    $variants = Producto::query()
        ->where('name', $producto->name)
        ->when(
            $producto->zazu_company_id !== null,
            fn ($query) => $query->where('zazu_company_id', $producto->zazu_company_id),
        )
        ->where('price', '>', 0)
        ->where('stock', '>', 0)->withColorPhoto()
        ->orderBy('color')
        ->orderBy('talla')
        ->get();

    abort_if($variants->isEmpty(), 404);

    $galleries = ProductoColorImage::query()
        ->where('product_name', $producto->name)
        ->get()
        ->keyBy('color');
    $colorOptions = $variants
        ->whereNotNull('color')
        ->groupBy('color')
        // Mismo orden que la tarjeta del catálogo: primero los colores con foto propia y, entre ellos, el de más stock.
        ->sortByDesc(fn ($items, string $color) => [$galleries->has($color) ? 1 : 0, $items->sum('stock')])
        ->map(function ($items, string $color) use ($galleries, $producto, $fallbackImage) {
            $galleryImages = $galleries->get($color)?->imageUrls() ?? [];

            return [
                'name' => $color,
                'images' => $galleryImages ?: [$producto->imageUrl() ?? $fallbackImage],
                'sizes' => $items->pluck('talla')->filter()->unique()->values(),
            ];
        })
        ->values();
    $mainImages = $colorOptions->first()['images'] ?? [$producto->imageUrl() ?? $fallbackImage];
    $recommendedProductsQuery = Producto::query()
        ->selectRaw('MIN(id) as id, categoria_id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
        ->where('price', '>', 0)
        ->where('stock', '>', 0)->withColorPhoto()
        ->where('name', '!=', $producto->name)
        // Recomendaciones de la misma línea (Overshark Girls u Overshark hombre).
        ->tap(fn ($query) => GirlsHome::isGirls($producto->name, $producto->marca) ? GirlsHome::onlyGirls($query) : GirlsHome::exceptGirls($query)->exceptBrand('BRAVOS'));

    if ($producto->categoria_id) {
        $recommendedProductsQuery->where('categoria_id', $producto->categoria_id);
    }

    $recommendedProducts = ProductCards::make(
        $recommendedProductsQuery
            ->groupBy('categoria_id', 'zazu_company_id', 'name')
            ->orderByDesc('total_stock')
            ->limit(4)
            ->get(),
        $fallbackImage,
    );

    // Ficha con el diseño de Figma "PDP": paleta de Bravos, Overshark Girls u Overshark según el producto.
    $bravosBrand = Producto::query()->whereKey($producto->id)->ofBrand('BRAVOS')->exists()
        ? Brand::query()->active()->where('slug', 'bravos')->first()
        : null;

    if ($bravosBrand) {
        $recommendedProducts = ProductCards::make(
            Producto::query()
                ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
                ->ofBrand($bravosBrand->name)
                ->where('price', '>', 0)
                ->where('stock', '>', 0)->withColorPhoto()
                ->where('name', '!=', $producto->name)
                ->groupBy('zazu_company_id', 'name')
                ->orderByDesc('total_stock')
                ->limit(3)
                ->get(),
            $fallbackImage,
        );
    }

    // Precio por color y talla (con la promoción vigente): la ficha muestra el de la variante elegida, el mismo que se cobra.
    $priceMap = $variants->whereNotNull('color')->groupBy('color')->map(fn ($items) => $items->groupBy('talla')->map(fn ($rows) => [
        'regular' => round((float) $rows->min('price'), 2),
        'now' => round((float) $rows->map(fn (Producto $variant) => Promotions::priceFor($variant))->min(), 2),
    ]));

    // El píxel de la ficha es el de la marca del producto, no el de la línea que la clienta traía en la sesión.
    request()->attributes->set('pixel.brand', $bravosBrand ? 'bravos' : (GirlsHome::isGirls($producto->name, $producto->marca) ? 'girls' : 'overshark'));
    PixelEvents::now('ViewContent', [
        'value' => (float) $variants->min('price'),
        'items' => [['id' => $producto->id, 'name' => $producto->name, 'price' => (float) $variants->min('price'), 'quantity' => 1]],
    ]);

    return view('web.product-show', [
        'brandPage' => $bravosBrand,
        'line' => $bravosBrand ? 'bravos' : (GirlsHome::isGirls($producto->name, $producto->marca) ? 'girls' : 'hombre'),
        'producto' => $producto,
        'variants' => $variants,
        'colorOptions' => $colorOptions,
        'sizes' => $variants->pluck('talla')->filter()->unique()->values(),
        'mainImages' => $mainImages,
        'price' => (float) $variants->min('price') ?: (float) $producto->price,
        'priceMap' => $priceMap,
        'promo' => $variants->map(fn (Producto $variant) => Promotions::forVariant($variant))->filter()->sortBy('price')->first(),
        'paymentMethods' => MetodoPago::active(),
        'recommendedProducts' => $recommendedProducts,
    ]);
})->where('producto', '[0-9]+(-[^/]*)?')->name('web.products.show');

// Tienda: catálogo con filtros (categoría, talla, color y precio), orden y paginación de 12.
Route::get('/buscar', function (Request $request) {
    // ?linea=hombre|mujer abre la tienda directamente en esa línea.
    if (in_array($request->query('linea'), ['hombre', 'mujer'], true)) {
        session(['storefront.line' => $request->query('linea')]);
    }

    $search = trim((string) $request->query('q', ''));
    // En Zazu la Baby Tee se llama "Baby Ty": la búsqueda acepta el nombre con el que se vende.
    $searchTerm = preg_replace('/\bbaby\s*tees?\b/iu', 'baby ty', $search);
    $marca = trim((string) $request->query('marca', ''));
    // «Todas las marcas» (chips del catálogo móvil, Figma 02): Overshark, Girls y Bravos juntos.
    $allBrands = mb_strtolower($marca) === 'todas';
    $marca = $allBrands ? '' : $marca;
    // «Con promoción»: solo prendas que entran en un combo que se aplica solo en el carrito.
    $promo = $request->boolean('promo');
    $promoNames = $promo ? collect(\App\Support\CartPricing::autoCombos())->flatMap(fn (array $combo) => $combo['pool'])->unique()->values()->all() : [];
    // Bravos (poleras y pantalones) usa las categorías de la línea hombre aunque la sesión esté en mujer.
    $categoryLine = mb_strtoupper($marca) === 'BRAVOS' ? 'hombre' : null;
    $categoria = StorefrontCategories::find($request->query('categoria'), $categoryLine) ? (string) $request->query('categoria') : '';
    $orden = in_array($request->query('orden'), ['novedades', 'populares', 'precio-asc', 'precio-desc'], true) ? (string) $request->query('orden') : '';
    $line = session('storefront.line') === 'mujer' ? 'mujer' : 'hombre';

    // Variantes a la venta de la línea actual (en hombre sin Girls, salvo que se busque algo concreto).
    $available = fn () => Producto::query()
        ->where('price', '>', 0)
        ->where('stock', '>', 0)->withColorPhoto()
        ->when($marca !== '', fn ($query) => $query->ofBrand($marca))
        ->when($marca === '' && ! $allBrands && $line === 'mujer', fn ($query) => GirlsHome::onlyGirls($query))
        // La línea Hombre es Overshark: sin Girls ni Bravos, que tienen su propia tienda. Una búsqueda concreta sí los encuentra.
        ->when($marca === '' && ! $allBrands && $line === 'hombre' && $search === '', fn ($query) => GirlsHome::exceptGirls($query)->exceptBrand('BRAVOS'))
        ->when($promo, fn ($query) => $promoNames === [] ? $query->whereRaw('1 = 0') : $query->whereIn(\DB::raw('UPPER(TRIM(name))'), $promoNames));

    $sizeOrder = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
    $sizes = $available()->whereNotNull('talla')->distinct()->pluck('talla')
        ->map(fn ($size) => mb_strtoupper(trim($size)))->unique()
        ->sortBy(fn ($size) => array_search($size, $sizeOrder, true) === false ? 99 : array_search($size, $sizeOrder, true))
        ->values();
    $colors = $available()->whereNotNull('color')->selectRaw('UPPER(TRIM(color)) as color_name')->distinct()->orderBy('color_name')->pluck('color_name');
    $bounds = $available()->selectRaw('MIN(price) as low, MAX(price) as high')->first();
    $priceFloor = (int) floor((float) $bounds?->low);
    $priceCeil = (int) ceil((float) $bounds?->high);

    $talla = $sizes->contains(mb_strtoupper((string) $request->query('talla'))) ? mb_strtoupper((string) $request->query('talla')) : '';
    $color = $colors->contains(mb_strtoupper(trim((string) $request->query('color')))) ? mb_strtoupper(trim((string) $request->query('color'))) : '';
    $min = $request->filled('min') ? max($priceFloor, min($priceCeil, (int) $request->query('min'))) : null;
    $max = $request->filled('max') ? max($priceFloor, min($priceCeil, (int) $request->query('max'))) : null;
    $min = $min === $priceFloor ? null : $min;
    $max = $max === $priceCeil ? null : $max;

    $filtered = fn (bool $withCategory) => $available()
        ->when($search !== '', fn ($query) => \App\Support\ProductSearch::apply($query, $searchTerm))
        ->when($talla !== '', fn ($query) => $query->whereRaw('UPPER(TRIM(talla)) = ?', [$talla]))
        ->when($color !== '', fn ($query) => $query->whereRaw('UPPER(TRIM(color)) = ?', [$color]))
        ->when($min !== null, fn ($query) => $query->where('price', '>=', $min))
        ->when($max !== null, fn ($query) => $query->where('price', '<=', $max + 0.99))
        ->when($withCategory && $categoria !== '', fn ($query) => StorefrontCategories::apply($query, $categoria, $categoryLine));

    $categoryCounts = collect(StorefrontCategories::all($categoryLine))
        ->map(fn (array $category, string $slug) => StorefrontCategories::apply($filtered(false), $slug, $categoryLine)->distinct()->count('name'));

    $products = $filtered(true)
        ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen, MIN(created_at) as first_seen_at')
        ->groupBy('zazu_company_id', 'name')
        ->when($orden === 'novedades', fn ($query) => $query->orderByDesc('first_seen_at'))
        ->when($orden === 'precio-asc', fn ($query) => $query->orderBy('min_price'))
        ->when($orden === 'precio-desc', fn ($query) => $query->orderByDesc('min_price'))
        ->orderByDesc('total_stock')
        ->orderBy('name')
        ->paginate(12)
        ->withQueryString();

    ProductCards::make($products->getCollection(), asset('images/default-hero-banner.png'));

    // Con un color elegido, la tarjeta muestra la foto y el nombre de ese color.
    if ($color !== '') {
        $products->getCollection()->each(function (Producto $product) use ($color): void {
            $match = collect($product->display_colors)->first(fn (array $option) => mb_strtoupper(trim($option['name'])) === $color);

            if ($match) {
                $product->setAttribute('display_image', $match['image']);
                $product->setAttribute('card_color', $match['name']);
            }
        });
    }

    // Las tres marcas usan la Tienda del prototipo «overshark-web-completa» (web/search.blade.php), cada una con su color.
    $bravosBrand = mb_strtoupper($marca) === 'BRAVOS' ? Brand::query()->active()->where('slug', 'bravos')->first() : null;

    return view('web.search', [
        'bravosBrand' => $bravosBrand,
        'allCount' => $bravosBrand ? $filtered(false)->distinct()->count('name') : null,
        'products' => $products,
        'search' => $search,
        'marca' => $marca,
        'categoria' => $categoria,
        'orden' => $orden,
        'allBrands' => $allBrands,
        'promo' => $promo,
        'filters' => array_filter(['q' => $search, 'marca' => $allBrands ? 'todas' : $marca, 'promo' => $promo ? 1 : null, 'categoria' => $categoria, 'talla' => $talla, 'color' => $color, 'min' => $min, 'max' => $max, 'orden' => $orden], fn ($value) => $value !== null && $value !== ''),
        'categoryCounts' => $categoryCounts,
        'sizes' => $sizes,
        'colors' => $colors,
        'priceFloor' => $priceFloor,
        'priceCeil' => $priceCeil,
    ]);
})->name('web.products.search');

// Catálogo de la colección mujer, con el diseño de Overshark Girls.
Route::get('/mujer/productos', function (Request $request) {
    session(['storefront.line' => 'mujer']);
    $search = trim((string) $request->query('q', ''));
    // En Zazu la Baby Tee se llama "Baby Ty": la búsqueda acepta el nombre con el que se vende.
    $searchTerm = preg_replace('/\bbaby\s*tees?\b/iu', 'baby ty', $search);

    return view('web.girls-products', [
        'search' => $search,
        'products' => ProductCards::make(
            GirlsHome::onlyGirls(Producto::query())
                ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
                ->where('price', '>', 0)
                ->where('stock', '>', 0)->withColorPhoto()
                ->when($search !== '', fn ($query) => \App\Support\ProductSearch::apply($query, $searchTerm))
                ->groupBy('zazu_company_id', 'name')
                ->orderByDesc('total_stock')
                ->limit(48)
                ->get(),
            asset('images/default-hero-banner.png'),
        ),
    ]);
})->name('web.girls.products');

Route::get('/explorar', fn () => redirect()->route('web.home', ['linea' => 'hombre']))->name('web.explore');

Route::get('/', function (Request $request) {
    $storeLines = ['hombre', 'mujer'];

    if (in_array($request->query('linea'), $storeLines, true)) {
        session(['storefront.line' => $request->query('linea')]);
    }

    $storeLine = session('storefront.line');

    if (! in_array($storeLine, $storeLines, true)) {
        $storeLine = 'hombre';
        session(['storefront.line' => $storeLine]);
    }

    // "Los más vendidos": mismo orden que Tienda → populares (más stock movido primero), de la línea elegida.
    $bestSellers = ProductCards::make(
        Producto::query()
            ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
            ->where('price', '>', 0)
            ->where('stock', '>', 0)->withColorPhoto()
            ->tap(fn ($query) => $storeLine === 'mujer' ? GirlsHome::onlyGirls($query) : GirlsHome::exceptGirls($query)->exceptBrand('BRAVOS'))
            ->groupBy('zazu_company_id', 'name')
            ->orderByDesc('total_stock')
            ->limit(15)
            ->get(),
        asset('images/default-hero-banner.png'),
    );
    $bravosBrand = \App\Models\Brand::query()->active()->whereRaw('UPPER(name) LIKE ?', ['%BRAVO%'])->first();

    if ($storeLine === 'mujer') {
        // Overshark Girls: sus banners activos reemplazan la portada fija; sin banners se ve la de siempre.
        $girlsBrand = \App\Models\Brand::query()->where('slug', 'overshark-girls')->first();

        return view('web.home-mujer', [
            'bestSellers' => $bestSellers,
            'bravosBrand' => $bravosBrand,
            'banners' => $girlsBrand ? BannerPortada::activeForHome($girlsBrand->id) : collect(),
        ]);
    }

    $overshark = \App\Models\Brand::query()->active()->whereRaw('UPPER(name) = ?', ['OVERSHARK'])->first();

    // "Ofertas relámpago": prendas de la línea con una promoción por horas vigente, las más baratas primero.
    $flashDeals = ProductCards::make(
        Promotions::constrain(Producto::query())
            ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
            ->where('price', '>', 0)
            ->where('stock', '>', 0)->withColorPhoto()
            ->tap(fn ($query) => GirlsHome::exceptGirls($query)->exceptBrand('BRAVOS'))
            ->groupBy('zazu_company_id', 'name')
            ->orderByDesc('total_stock')
            ->limit(8)
            ->get(),
        asset('images/default-hero-banner.png'),
    )->filter(fn (Producto $product) => $product->promo !== null)->values();

    // Overshark Hombre: landing «Nacido del océano» (web/partials/landing-hombre.blade.php). Con banners activos
    // (Admin → Banners) el carrusel de banners reemplaza al hero.
    return view('web.home', [
        'storeLine' => $storeLine,
        'banners' => BannerPortada::activeForHome($overshark?->id),
        'bestSellers' => $bestSellers,
        'flashDeals' => $flashDeals,
        'bravosBrand' => $bravosBrand,
    ]);
})->name('web.home');

// Cuentas de compradores (registro, acceso, Mi cuenta).
require __DIR__.'/customer.php';
