<?php

namespace App\Support;

use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Models\CampaignLink;
use Illuminate\Support\Collection;

/**
 * Remate de la landing de campaña (/c/{slug}): solo para quien llega por ese enlace. En la página de datos se ofrecen
 * las prendas configuradas en el enlace, a su precio de remate; la clienta elige cuántas y en qué talla (los colores
 * los reparte el sistema, con el stock libre).
 *
 * Cada prenda entra al carrito como una línea de combo (igual que el remate de pack), con el precio total de sus
 * unidades, así el pago, el stock y el pedido ya lo manejan.
 */
final class CampaignRemate
{
    /** Sesión: id del enlace de campaña por el que llegó la clienta. */
    public const SESSION = 'campaign.link_id';

    private const PREFIX = 'remate-campaign-';

    /** Sesión: carrito de la tienda guardado mientras dura la campaña (vuelve al salir). */
    public const STASH = 'campaign.stash';

    /** Campaña activa en esta sesión (enlace activo y con combo activo), o null. */
    public static function active(): ?CampaignLink
    {
        $id = (int) session(self::SESSION, 0);
        if ($id === 0) {
            return null;
        }

        $link = CampaignLink::query()->with('combo')->find($id);

        return $link && $link->active && $link->combo?->status ? $link : null;
    }

    /**
     * Entra a la campaña: el carrito pasa a ser el de la campaña. El carrito de la tienda se guarda aparte y vuelve al salir.
     */
    public static function enter(CampaignLink $link): void
    {
        // Primera entrada: el carrito de la tienda se guarda y la campaña empieza vacía. Volver a entrar no lo borra.
        if (! session()->has(self::STASH)) {
            session([self::STASH => session('cart.items', []), 'cart.items' => []]);
        }
        session([self::SESSION => $link->id]);
    }

    /** Sale de la campaña: vuelve el carrito de la tienda y se quitan las líneas de la campaña. */
    public static function exit(): void
    {
        session(['cart.items' => session(self::STASH, [])]);
        session()->forget([self::STASH, self::SESSION, self::GIFT, self::GIFT.'_gone']);
    }

    /**
     * Precio vigente de una línea de combo del carrito. El combo del remate de campaña guarda el precio POR PRENDA
     * (syncCombo) y su línea lleva todas las prendas elegidas en «selecciones» con qty 1: el precio de la línea es
     * precio × prendas. Los demás combos (y el remate de pack) guardan ya el precio de la línea.
     */
    public static function comboLinePrice(Combo $combo, array $item): float
    {
        $price = (float) $combo->price;

        return str_starts_with((string) $combo->source_key, self::PREFIX)
            ? round($price * max(1, count($item['selections'] ?? [])), 2)
            : $price;
    }

    /** Guarda el carrito de la campaña al crear el pedido, por si la clienta vuelve del pago a «Finaliza tu pedido». */
    public static function rememberCart(\App\Models\Admin\Order $order): void
    {
        if (self::active() !== null) {
            session(['checkout.restore' => ['order' => $order->id, 'items' => session('cart.items', [])]]);
        }
    }

    /**
     * Vuelve del pago a «Finaliza tu pedido»: si el pedido sigue sin pagar, se anula (la reserva de stock se libera) y el
     * carrito regresa para editar y pagar de nuevo. Un pedido ya pagado o avisado como pagado no se toca.
     */
    public static function reopenUnpaidOrder(): bool
    {
        $restore = session('checkout.restore');
        if (self::active() === null || ! is_array($restore) || empty($restore['items'])) {
            return false;
        }

        $order = \App\Models\Admin\Order::query()->with('statusOrder')->find((int) ($restore['order'] ?? 0));
        if (! $order || ! in_array($order->id, (array) session('checkout.orders', []), true)
            || $order->statusName() !== \App\Support\Checkout::STATUS_AWAITING_QR) {
            return false;
        }

        \App\Services\Orders\OrderStatus::change($order, \App\Support\Checkout::STATUS_CANCELLED);
        session(['cart.items' => $restore['items'], 'checkout.orders' => array_values(array_diff((array) session('checkout.orders', []), [$order->id]))]);
        session()->forget(['checkout.restore', 'checkout.token']);

        return true;
    }

    /** Enlace activo de esta sesión con remate configurado, o null. */
    public static function link(): ?CampaignLink
    {
        $link = self::active();

        return $link && $link->remateItems() !== [] ? $link : null;
    }

    /**
     * Las prendas del remate para la página de datos. Null si no hay enlace o ninguna prenda tiene unidades libres.
     *
     * @return list<array{index: int, product: string, price: float, image: string, sizes: list<string>, free: array<string, int>, qty: int, talla: ?string}>|null
     */
    public static function offer(): ?array
    {
        $link = self::link();
        if (! $link) {
            return null;
        }

        $cart = self::cartWithoutOwnRemate($link);
        $used = self::usedByVariant($cart);
        $current = self::currentLines($link);

        $items = [];
        foreach ($link->remateItems() as $index => $item) {
            $rows = self::variantRows($item['product'], $used);
            $free = $rows->groupBy(fn (array $row) => (string) $row['variant']->talla)
                ->map(fn (Collection $group) => (int) $group->sum('free'))
                ->filter(fn (int $units) => $units > 0);
            if ($free->isEmpty()) {
                continue;
            }

            $sizes = $free->keys()->sortBy(fn (string $size) => self::sizeOrder($size))->values()->all();
            $line = $current[$index] ?? null;
            // Cada color con su foto y sus tallas libres: la clienta elige color y talla de cada unidad (diseño DEMO4.0).
            // $used no cuenta el remate propio, así que sus unidades ya en el carrito siguen libres para ella.
            $photos = [];
            $galleries = [];
            $variants = $rows
                ->map(function (array $row) use (&$photos, &$galleries) {
                    $variant = $row['variant'];
                    $photos[$variant->color] ??= self::productPhoto($variant);
                    $galleries[$variant->color] ??= self::colorGallery($variant);
                    $gallery = $galleries[$variant->color];
                    // Polo waffle: las mismas tres vistas de la landing (tela, modelo de frente y espalda referencial).
                    // Otras prendas: su foto de frente, la tela de cerca (la misma foto ampliada) y la espalda si su
                    // galería del color tiene una segunda foto.
                    $waffle = self::isWaffle($variant->name);

                    return [
                        'id' => (int) $variant->id,
                        'color' => (string) $variant->color,
                        'talla' => (string) $variant->talla,
                        'hex' => self::colorHex($variant->color) ?? GarmentSwatch::hex($variant->color),
                        'image' => $photos[$variant->color],
                        'swatch' => $waffle ? self::colorSwatch($variant->color) : null,
                        'fabric' => $waffle ? self::colorImage($variant->color) : null,
                        'front' => $waffle ? self::colorFront($variant->color) : ($photos[$variant->color] ?: null),
                        'back' => $waffle ? self::colorBackStyle($variant->color) : null,
                        'back_image' => $waffle ? null : ($gallery[1] ?? null),
                        'free' => $row['free'],
                    ];
                })->values()->all();
            $items[] = [
                'index' => $index,
                'product' => $item['product'],
                'price' => $item['price'],
                // Precio normal de la tienda (el más bajo de sus variantes), para tacharlo y mostrar el ahorro.
                'regular' => round((float) $rows->min(fn (array $row) => (float) $row['variant']->price), 2),
                'image' => self::productPhoto($rows->first()['variant']),
                'sizes' => $sizes,
                'free' => $free->all(),
                'qty' => (int) ($line['qty'] ?? 0),
                'talla' => $line['talla'] ?? null,
                'variants' => $variants,
                'units' => array_values($line['units'] ?? []),
            ];
        }

        return $items === [] ? null : $items;
    }

    /** Foto de la prenda: la primera de la galería de su color y, si no hay, la foto de la variante (como URL usable). */
    private static function productPhoto(?Producto $variant): string
    {
        if (! $variant) {
            return '';
        }
        $gallery = \App\Models\Admin\ProductoColorImage::query()
            ->where('product_name', $variant->name)->where('color', $variant->color)->first();

        return (string) ($gallery?->imageUrls()[0] ?? $variant->imageUrl() ?? '');
    }

    /** Todas las fotos del color de la prenda (Admin → fotos por color), en su orden. */
    private static function colorGallery(Producto $variant): array
    {
        return \App\Models\Admin\ProductoColorImage::query()
            ->where('product_name', $variant->name)->where('color', $variant->color)->first()?->imageUrls() ?? [];
    }

    /**
     * Reemplaza el remate de esta campaña en el carrito con lo que eligió la clienta.
     *
     * @param  array<int|string, array{qty?: mixed, talla?: mixed}>  $requested  por índice de prenda
     */
    public static function apply(array $requested): ?string
    {
        $link = self::link();
        if (! $link) {
            return 'Esta oferta ya no está disponible.';
        }

        $items = $link->remateItems();
        $cart = self::cartWithoutOwnRemate($link);
        $used = self::usedByVariant($cart);
        $lines = [];

        foreach ($requested as $index => $choice) {
            // Diseño DEMO4.0: la clienta eligió color y talla de cada unidad (una variante por unidad).
            if (isset($choice['units']) && is_array($choice['units'])) {
                $index = (int) $index;
                $product = $items[$index] ?? null;
                $ids = array_values(array_filter(array_map('intval', $choice['units'])));
                if ($product === null || $ids === []) {
                    continue;
                }
                $rows = self::variantRows($product['product'], $used)->keyBy(fn (array $row) => (int) $row['variant']->id);
                $picked = [];
                foreach ($ids as $id) {
                    $row = $rows->get($id);
                    if (! $row || $row['free'] <= 0) {
                        $variant = $row['variant'] ?? Producto::query()->find($id);

                        return 'Ya no hay unidades de '.ProductName::title($product['product'])
                            .($variant ? ' '.ProductName::title((string) $variant->color).' talla '.$variant->talla : '').'. Elige otro color o talla.';
                    }
                    $picked[] = $row['variant'];
                    $rows->put($id, ['variant' => $row['variant'], 'free' => $row['free'] - 1]);
                    $used[$id] = ($used[$id] ?? 0) + 1;
                }
                $lines[$index] = ['product' => $product, 'size' => (string) $picked[0]->talla, 'picked' => $picked];

                continue;
            }

            $qty = (int) ($choice['qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $index = (int) $index;
            $product = $items[$index] ?? null;
            $size = (string) ($choice['talla'] ?? '');
            if ($product === null || $size === '') {
                return 'Elige la talla de cada prenda que quieras agregar.';
            }

            // Reparto: cada unidad va a la variante (color) con más unidades libres de esa talla.
            $rows = self::variantRows($product['product'], $used)->filter(fn (array $row) => (string) $row['variant']->talla === $size)->values()->all();
            $picked = [];
            while (count($picked) < $qty) {
                $best = collect($rows)->filter(fn (array $row) => $row['free'] > 0)->sortByDesc('free')->keys()->first();
                if ($best === null) {
                    return 'Ya no hay unidades suficientes de '.ProductName::title($product['product']).' en talla '.$size.'. Elige otra talla o menos unidades.';
                }
                $picked[] = $rows[$best]['variant'];
                $rows[$best]['free']--;
                $used[(int) $rows[$best]['variant']->id] = ($used[(int) $rows[$best]['variant']->id] ?? 0) + 1;
            }

            $lines[$index] = ['product' => $product, 'size' => $size, 'picked' => $picked];
        }

        $items = $cart;
        foreach ($lines as $index => $line) {
            $combo = self::syncCombo($link, $index, $line['product']);
            $count = count($line['picked']);
            $items[self::PREFIX.$link->id.'-'.$index] = [
                'kind' => 'combo',
                'pack' => true,
                'combo_id' => $combo->id,
                'producto' => ProductName::title($line['product']['product']).' × '.$count,
                'qty' => 1,
                'price' => round($line['product']['price'] * $count, 2),
                'image' => self::productPhoto($line['picked'][0] ?? null),
                'campaign_index' => $index,
                'selections' => collect($line['picked'])->map(fn (Producto $variant): array => [
                    'variant_id' => $variant->id,
                    'producto' => $variant->name,
                    'talla' => $variant->talla,
                    'color' => $variant->color,
                ])->values()->all(),
            ];
        }

        session(['cart.items' => $items]);

        return null;
    }

    /** Carrito sin las líneas de remate de esta campaña (se vuelven a armar al confirmar). */
    private static function cartWithoutOwnRemate(CampaignLink $link): array
    {
        $prefix = self::PREFIX.$link->id.'-';

        return collect(session('cart.items', []))
            ->reject(fn ($item, $key) => str_starts_with((string) $key, $prefix))
            ->all();
    }

    /** Unidades que ya usa el carrito, por variante (líneas sueltas y prendas de combos). */
    private static function usedByVariant(array $cart): array
    {
        $used = [];
        foreach ($cart as $key => $item) {
            if (! empty($item['selections'])) {
                foreach ($item['selections'] as $selection) {
                    $id = (int) ($selection['variant_id'] ?? 0);
                    $used[$id] = ($used[$id] ?? 0) + max(1, (int) ($item['qty'] ?? 1));
                }
            } elseif (is_numeric($key)) {
                $used[(int) $key] = ($used[(int) $key] ?? 0) + max(0, (int) ($item['qty'] ?? 0));
            }
        }

        return $used;
    }

    /**
     * Variantes (color y talla) de una prenda con unidades libres: stock menos lo que ya usa el carrito.
     *
     * @return Collection<int, array{variant: Producto, free: int}>
     */
    private static function variantRows(string $product, array $used): Collection
    {
        return self::ofCampaignCompany(Producto::query()->inStore())
            ->where('name', $product)
            ->where('price', '>', 0)->whereNotNull('color')->whereNotNull('talla')
            ->orderBy('color')->get()
            ->map(fn (Producto $variant) => [
                'variant' => $variant,
                'free' => (int) $variant->stock - ($used[(int) $variant->id] ?? 0),
            ])
            ->filter(fn (array $row) => $row['free'] > 0)
            ->values();
    }

    /**
     * Empresa de Zazu de la campaña: la del producto vinculado a su combo o, sin vínculo, la de la marca del combo
     * (Overshark → OVERSHARK PERU, Bravos → BRAVOS). La misma prenda puede estar cargada en las dos empresas
     * con el mismo nombre; el remate y el regalo solo toman la de la campaña (antes un Camisero Pike salió de BRAVOS
     * en una campaña de Overshark y el CRM lo rechazó).
     */
    public static function companyId(?CampaignLink $link = null): ?int
    {
        $combo = ($link ?? self::active())?->combo;
        if (! $combo) {
            return null;
        }
        $linked = $combo->productos()->whereNotNull('zazu_company_id')->value('zazu_company_id');
        if ($linked !== null) {
            return (int) $linked;
        }
        $bravos = str_contains(mb_strtoupper((string) $combo->brand), 'BRAVO');
        $company = Producto::query()->whereNotNull('zazu_company_id')
            ->where('empresa_nombre', $bravos ? 'like' : 'not like', '%BRAVO%')
            ->where('empresa_nombre', 'not like', '%BOX%')
            ->selectRaw('zazu_company_id, COUNT(*) as n')->groupBy('zazu_company_id')->orderByDesc('n')
            ->value('zazu_company_id');

        return $company !== null ? (int) $company : null;
    }

    private static function ofCampaignCompany(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        $company = self::companyId();

        return $query->when($company !== null, fn ($q) => $q->where('zazu_company_id', $company));
    }

    /** Lo que ya está en el carrito de esta campaña, por prenda: cantidad y talla. */
    private static function currentLines(CampaignLink $link): array
    {
        $prefix = self::PREFIX.$link->id.'-';
        $lines = [];
        foreach (session('cart.items', []) as $key => $item) {
            if (! str_starts_with((string) $key, $prefix)) {
                continue;
            }
            $index = (int) ($item['campaign_index'] ?? 0);
            $lines[$index] = [
                'qty' => count($item['selections'] ?? []),
                'talla' => $item['selections'][0]['talla'] ?? null,
                'units' => collect($item['selections'] ?? [])->map(fn (array $pick) => (int) ($pick['variant_id'] ?? 0))->all(),
            ];
        }

        return $lines;
    }

    /** Combo oculto que representa una prenda del remate de la campaña (precio por unidad, sin imagen). */
    private static function syncCombo(CampaignLink $link, int $index, array $item): Combo
    {
        return Combo::query()->updateOrCreate(['source_key' => self::PREFIX.$link->id.'-'.$index], [
            'name' => 'Remate campaña '.$link->slug.': '.$item['product'],
            'brand' => 'OVERSHARK',
            'price' => $item['price'],
            'imagen' => null,
            'status' => true,
            'is_draft' => true,
            'auto_apply' => false,
            'items' => [],
            'selection_mode' => 'fixed',
        ]);
    }

    private static function sizeOrder(string $size): int
    {
        $order = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];
        $index = array_search(mb_strtoupper(trim($size)), $order, true);

        return $index === false ? 100 : $index;
    }

    /** Sesión: {until: int, locked: bool, size: ?string} del regalo aceptado en la oferta de salida. */
    public const GIFT = 'campaign.gift';

    /**
     * Reloj del regalo (solo presión: el regalo nunca se pierde). 5 minutos y luego 3 minutos finales en rojo; al
     * terminar, el regalo sigue en el pedido.
     */
    public const GIFT_SECONDS = 300;

    /** Minutos finales (en rojo) después de los 5 minutos. */
    public const GIFT_EXTRA_SECONDS = 180;

    /** Foto del color en la landing (public/images/campana/waffle/{color}.webp), o null si no hay. */
    public static function colorImage(?string $color): ?string
    {
        return self::colorFile($color, 'images/campana/waffle/%s.webp');
    }

    /** Muestra chica de la tela para el botón de color («palo rosa» → mini/rosa.jpg). */
    public static function colorSwatch(?string $color): ?string
    {
        return self::colorFile($color, 'images/campana/waffle/mini/%s.jpg');
    }

    /** El polo clásico de tela waffle (el de la landing), que tiene fotos de tela, frente y espalda por color. */
    public static function isWaffle(?string $product): bool
    {
        return (bool) preg_match('/\b(clasico|waffle|wafle)\b/', \Illuminate\Support\Str::slug((string) $product, ' '));
    }

    /** Foto del modelo de frente con el polo de ese color («palo rosa» → frente/rosa.jpg). */
    public static function colorFront(?string $color): ?string
    {
        return self::colorFile($color, 'images/campana/waffle/frente/%s.jpg');
    }

    /**
     * Espalda referencial del modelo: espalda.jpg es una hoja de 4 × 3 fotos; devuelve el estilo CSS que muestra la del
     * color (fondo y posición), o null si el color no está en la hoja.
     */
    public static function colorBackStyle(?string $color): ?string
    {
        // Colores agregados después de la hoja (plomo): su propia foto en espalda/{color}.jpg.
        if ($own = self::colorFile($color, 'images/campana/waffle/espalda/%s.jpg')) {
            return sprintf("background-image:url('%s');background-size:cover;background-position:50%% 30%%", $own);
        }
        $order = ['azul', 'cemento', 'melange', 'rosa', 'pacay', 'topo', 'vino', 'beige', 'botella', 'denim', 'negro', 'perla'];
        $words = preg_split('/\s+/', \Illuminate\Support\Str::slug((string) $color, ' ')) ?: [];
        foreach (array_reverse($words) as $word) {
            $cell = array_search($word, $order, true);
            if ($cell !== false) {
                return sprintf("background-image:url('%s');background-position:%s%% %s%%", asset('images/campana/waffle/espalda.jpg'),
                    round(($cell % 4) / 3 * 100, 4), round(intdiv($cell, 4) / 2 * 100, 4));
            }
        }

        return null;
    }

    /** Tono de la tela waffle (paleta de DEMO4.0) para el punto de cada prenda; null si el color no es de la tela. */
    public static function colorHex(?string $color): ?string
    {
        $palette = [
            'azul' => '#212231', 'beige' => '#DDC6A5', 'botella' => '#213A24', 'cemento' => '#95BD9D', 'denim' => '#829EAC',
            'melange' => '#9EA2A0', 'negro' => '#1A1B17', 'rosa' => '#EEC5BF', 'pacay' => '#9AA683', 'perla' => '#F1F1EF',
            'plomo' => '#70737C', 'topo' => '#9E7D65', 'vino' => '#5D0F1E',
        ];
        $words = preg_split('/\s+/', \Illuminate\Support\Str::slug((string) $color, ' ')) ?: [];
        foreach (array_reverse($words) as $word) {
            if (isset($palette[$word])) {
                return $palette[$word];
            }
        }

        return null;
    }

    private static function colorFile(?string $color, string $pattern): ?string
    {
        $words = preg_split('/\s+/', \Illuminate\Support\Str::slug((string) $color, ' ')) ?: [];
        foreach (array_reverse($words) as $word) {
            $path = sprintf($pattern, $word);
            if ($word !== '' && is_file(public_path($path))) {
                return asset($path);
            }
        }

        return null;
    }

    /** Acepta el regalo: arranca los 5 minutos (una sola vez por visita). */
    public static function startGift(): void
    {
        if (! session()->has(self::GIFT)) {
            session([self::GIFT => ['until' => time() + self::GIFT_SECONDS, 'locked' => false, 'size' => null]]);
        }
    }

    public static function giftSize(?string $size = null): ?string
    {
        if ($size !== null) {
            session([self::GIFT.'.size' => $size]);
        }

        return session(self::GIFT.'.size');
    }

    /** Al llegar al pago el regalo queda asegurado: el reloj se detiene. */
    public static function lockGift(): void
    {
        if (self::giftActive()) {
            session([self::GIFT.'.locked' => true]);
        }
    }

    public static function giftLocked(): bool
    {
        return (bool) session(self::GIFT.'.locked', false);
    }

    public static function giftActive(): bool
    {
        return self::active() !== null && session()->has(self::GIFT);
    }

    /**
     * Segundos que le quedan al reloj, contando los 5 minutos y los 3 finales (0 si ya terminó o no hay regalo).
     * Asegurado: siempre el máximo. Que llegue a 0 no quita el regalo: es solo el reloj.
     */
    public static function giftSecondsLeft(): int
    {
        if (! self::giftActive()) {
            return 0;
        }
        if (self::giftLocked()) {
            return self::GIFT_SECONDS + self::GIFT_EXTRA_SECONDS;
        }

        return max(0, (int) session(self::GIFT.'.until', 0) + self::GIFT_EXTRA_SECONDS - time());
    }

    /** El pedido ya se creó con el regalo: se da por usado, así una compra nueva no arranca con «Regalo asegurado». */
    public static function finishGift(): void
    {
        session()->forget([self::GIFT, self::GIFT.'_gone']);
    }

    /**
     * Pone (o cambia) la prenda de regalo en el carrito con la talla elegida. El color es sorpresa: el fijado en el panel
     * si tiene esa talla; si no, uno al azar entre los que tienen stock en esa talla (más stock, más probabilidad).
     * Se recuerda en la sesión para que no cambie en cada visita mientras siga habiendo stock.
     */
    public static function applyGift(): void
    {
        if (! self::giftActive()) {
            return;
        }
        session(['cart.items' => collect(session('cart.items', []))->reject(fn (array $item) => ($item['offer']['stage'] ?? null) === 'salida')->all()]);

        $offer = PilotOffers::offer('salida', false);
        if (! $offer || ! PilotOffers::cartHasTrigger()) {
            return;
        }
        $size = in_array(self::giftSize(), $offer['sizes'], true) ? self::giftSize() : (string) $offer['size'];
        $variants = self::ofCampaignCompany(Producto::query())->where('name', $offer['card']['name'])->where('talla', $size)
            ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->whereNotNull('color')->get();
        if ($variants->isEmpty()) {
            return;
        }

        $kept = $variants->firstWhere('color', session(self::GIFT.'.color'));
        $fixed = $variants->firstWhere('color', CheckoutOffers::stage('salida')['color'] ?? null);
        $variant = $kept ?? $fixed ?? self::weightedByStock($variants);
        session([self::GIFT.'.color' => $variant->color]);
        SessionCart::addOffer($variant, 'salida', 100.0);
    }

    /** Línea del carrito con el regalo de campaña: su color no se muestra antes de pagar (es sorpresa). */
    public static function isSurpriseGift(array $item): bool
    {
        return self::active() !== null && ($item['offer']['stage'] ?? null) === 'salida';
    }

    /** Texto de la línea del regalo sin revelar el color: «1 Waffle de regalo · talla M (color sorpresa)». */
    public static function surpriseGiftLabel(array $item): string
    {
        return '1 '.ProductName::title((string) ($item['producto'] ?? 'Prenda')).' de regalo · talla '.($item['talla'] ?? '').' (color sorpresa)';
    }

    /** Una variante al azar; cada una pesa según su stock. */
    private static function weightedByStock(\Illuminate\Support\Collection $variants): Producto
    {
        $ticket = random_int(1, max(1, (int) $variants->sum('stock')));
        foreach ($variants as $variant) {
            $ticket -= (int) $variant->stock;
            if ($ticket <= 0) {
                return $variant;
            }
        }

        return $variants->last();
    }
}
