<?php

namespace App\Support;

use App\Models\Admin\CartSuggestion;
use App\Models\Admin\CartTier;
use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use Illuminate\Support\Collection;

/**
 * Precio del carrito con las ofertas que se configuran en el panel. Es la única cuenta: la usan el carrito, el checkout,
 * el pedido y la venta en el CRM, así que lo que la clienta ve es lo que se cobra.
 *
 * En orden:
 *  1. Combos automáticos (Admin → Combos, «Aplicar solo en el carrito»): con N prendas sueltas del combo (cualquier color y
 *     talla) se cobra su precio. Vale para combos de una sola prenda (9 clásicos × S/ 99) y de «elegir N prendas». Si
 *     caben varios, se aplica primero el que más ahorra, sobre las prendas más caras.
 *  2. Ofertas cruzadas (Admin → Sugerencias con descuento): con min_units prendas de lo que activa la regla (prenda,
 *     marca o categoría, de cualquiera de las 3 marcas), hasta max_units de las prendas sugeridas bajan de precio.
 *  3. Escalones por monto (Admin → Ofertas del carrito): % o monto de descuento sobre lo que queda; el envío gratis lo
 *     resuelve Shipping con el mismo monto.
 *
 * Los descuentos se reparten prenda por prenda (net de cada unidad) y los totales por línea se redondean de modo que su
 * suma es exactamente el total del carrito.
 */
final class CartPricing
{
    /**
     * @param  array<string, array>|null  $items  líneas del carrito (por defecto, las de la sesión)
     * @return array{
     *     units: int, gross: float, discount: float, net: float,
     *     adjustments: list<array{type: string, label: string, amount: float}>,
     *     line_totals: array<string, float>, line_regular: array<string, float>,
     *     nudges: list<array>, next_tier: ?array, offers: list<array>
     * }
     */
    public static function price(?array $items = null): array
    {
        CampaignRemate::syncGift();
        $items ??= session('cart.items', []);
        $variants = Producto::query()
            ->whereIn('id', collect($items)->where('kind', '!=', 'combo')->pluck('variant_id')->filter()->all())
            ->get()
            ->keyBy('id');

        // Una entrada por prenda: así un combo o una oferta pueden tomar unidades sueltas de distintas líneas.
        $units = [];
        $fixed = [];
        foreach ($items as $key => $item) {
            $qty = max(1, (int) ($item['qty'] ?? 1));
            $price = (float) ($item['price'] ?? 0);

            if (($item['kind'] ?? null) === 'combo') {
                $fixed[(string) $key] = ['net' => $price * $qty, 'gross' => $price * $qty, 'units' => max(1, count($item['selections'] ?? [])) * $qty];

                continue;
            }

            $variant = $variants->get($item['variant_id'] ?? 0);
            $name = mb_strtoupper(trim((string) ($variant->name ?? $item['producto'] ?? '')));
            $offerPercent = isset($item['offer']['percent']) ? (float) $item['offer']['percent'] : null;
            for ($i = 0; $i < $qty; $i++) {
                $units[] = [
                    // Oferta especial del piloto: solo la primera unidad de la línea (App\Support\PilotOffers).
                    'offer' => $i === 0 ? $offerPercent : null,
                    'key' => (string) $key,
                    'product_id' => (int) ($item['producto_id'] ?? $item['variant_id'] ?? 0),
                    'name' => $name,
                    'brand' => $variant ? CartSuggestions::brandOf($variant) : '',
                    // Categoría en las dos líneas (polos/poleras… de hombre y baby-tees/tops… de mujer).
                    'categories' => array_values(array_filter([StorefrontCategories::slugFor($name, null, 'hombre'), StorefrontCategories::slugFor($name, null, 'mujer')])),
                    'price' => $price,
                    'net' => $price,
                    'by' => null,
                ];
            }
        }

        $gross = array_sum(array_column($units, 'price')) + array_sum(array_column($fixed, 'gross'));
        $adjustments = [];

        // 1. Combos automáticos.
        $combos = self::autoCombos();
        $applied = [];
        while (true) {
            $best = null;
            foreach ($combos as $combo) {
                if (! empty($combo['composition'])) {
                    // Combo de composición fija (2 Neru + 2 Boxy Fit): hacen falta todas sus prendas, las más caras de cada una.
                    $taken = [];
                    foreach ($combo['composition'] as $name => $quantity) {
                        $free = self::freeIndexes($units, fn (array $unit) => $unit['name'] === $name);
                        if (count($free) < $quantity) {
                            continue 2;
                        }
                        array_push($taken, ...array_slice($free, 0, $quantity));
                    }
                } else {
                    $free = self::freeIndexes($units, fn (array $unit) => in_array($unit['name'], $combo['pool'], true));
                    if (count($free) < $combo['size']) {
                        continue;
                    }
                    $taken = array_slice($free, 0, $combo['size']);
                }
                $sum = array_sum(array_map(fn (int $i) => $units[$i]['price'], $taken));
                $saving = $sum - $combo['price'];
                if ($saving > 0.009 && (! $best || $saving > $best['saving'])) {
                    $best = ['combo' => $combo, 'taken' => $taken, 'sum' => $sum, 'saving' => $saving];
                }
            }
            if (! $best) {
                break;
            }
            foreach ($best['taken'] as $i) {
                $units[$i]['net'] = $units[$i]['price'] * $best['combo']['price'] / $best['sum'];
                $units[$i]['by'] = 'combo:'.$best['combo']['id'];
            }
            $id = $best['combo']['id'];
            $applied[$id] = ['times' => ($applied[$id]['times'] ?? 0) + 1, 'saving' => ($applied[$id]['saving'] ?? 0) + $best['saving'], 'combo' => $best['combo']];
        }
        foreach ($applied as $entry) {
            $adjustments[] = [
                'type' => 'combo',
                'label' => $entry['combo']['label'].($entry['times'] > 1 ? ' (×'.$entry['times'].')' : ''),
                'amount' => round($entry['saving'], 2),
            ];
        }

        // 2. Ofertas cruzadas.
        $rules = CartSuggestion::query()->running()->whereNotNull('discount_type')->orderBy('sort')->orderBy('id')->get()
            ->filter(fn (CartSuggestion $rule) => $rule->isOffer());
        $ruleUse = [];
        foreach ($rules as $rule) {
            $targets = array_map(fn ($name) => mb_strtoupper(trim((string) $name)), (array) $rule->products);
            $free = self::freeIndexes($units, fn (array $unit) => in_array($unit['name'], $targets, true));
            $taken = array_slice($free, 0, max(1, (int) $rule->max_units));
            if ($taken === []) {
                continue;
            }
            $triggers = 0;
            foreach ($units as $i => $unit) {
                if (! in_array($i, $taken, true) && self::triggers($rule, $unit)) {
                    $triggers++;
                }
            }
            if ($triggers < max(1, (int) $rule->min_units)) {
                continue;
            }
            $saving = 0.0;
            foreach ($taken as $i) {
                $offer = $rule->offerPrice($units[$i]['price']);
                if ($offer < $units[$i]['price']) {
                    $saving += $units[$i]['price'] - $offer;
                    $units[$i]['net'] = $offer;
                    $units[$i]['by'] = 'offer:'.$rule->id;
                }
            }
            if ($saving > 0.009) {
                $ruleUse[$rule->id] = count($taken);
                $adjustments[] = ['type' => 'oferta', 'label' => self::offerLabel($rule), 'amount' => round($saving, 2)];
            }
        }

        // 2b. Ofertas especiales del piloto (antes de pagar, al salir…): valen mientras el carrito lleve la prenda que las activa.
        if (PilotOffers::enabled() && PilotOffers::cartHasTrigger()) {
            foreach ($units as $i => $unit) {
                if (($unit['offer'] ?? null) === null || $unit['by'] !== null) {
                    continue;
                }
                $special = round($unit['price'] * (1 - min(100, $unit['offer']) / 100), 2);
                if ($special < $unit['price']) {
                    $units[$i]['net'] = $special;
                    $units[$i]['by'] = 'pilot';
                    $adjustments[] = ['type' => 'oferta', 'label' => $unit['offer'] >= 100
                        ? 'Regalo: '.ProductName::title($unit['name']).' (gratis)'
                        : 'Oferta especial: '.ProductName::title($unit['name']).' ('.rtrim(rtrim(number_format($unit['offer'], 1), '0'), '.').' % menos)', 'amount' => round($unit['price'] - $special, 2)];
                }
            }
        }

        // 3. Escalón por monto (el mejor % o monto alcanzado).
        $base = array_sum(array_column($units, 'net')) + array_sum(array_column($fixed, 'net'));
        $tiers = CartTier::query()->running()->orderBy('min_amount')->get();
        $tierDiscount = 0.0;
        $tierLabel = null;
        foreach ($tiers->whereIn('reward_type', [CartTier::PERCENT, CartTier::AMOUNT]) as $tier) {
            if ($base + 0.001 < (float) $tier->min_amount) {
                continue;
            }
            $value = $tier->reward_type === CartTier::PERCENT ? $base * min(100, (float) $tier->reward_value) / 100 : min((float) $tier->reward_value, $base);
            if ($value > $tierDiscount) {
                $tierDiscount = $value;
                $tierLabel = 'Por compras desde '.SiteContent::money((float) $tier->min_amount).': '.$tier->rewardLabel();
            }
        }
        if ($tierDiscount > 0.009) {
            $ratio = ($base - $tierDiscount) / $base;
            foreach ($units as $i => $unit) {
                $units[$i]['net'] = $unit['net'] * $ratio;
            }
            foreach ($fixed as $key => $line) {
                $fixed[$key]['net'] = $line['net'] * $ratio;
            }
            $adjustments[] = ['type' => 'escalon', 'label' => $tierLabel, 'amount' => round($tierDiscount, 2)];
        }

        // Totales por línea, redondeados para que sumen exacto el total.
        $net = round($base - $tierDiscount, 2);
        $lineTotals = [];
        $lineRegular = [];
        foreach ($units as $unit) {
            $lineTotals[$unit['key']] = ($lineTotals[$unit['key']] ?? 0) + $unit['net'];
            $lineRegular[$unit['key']] = ($lineRegular[$unit['key']] ?? 0) + $unit['price'];
        }
        foreach ($fixed as $key => $line) {
            $lineTotals[$key] = $line['net'];
            $lineRegular[$key] = $line['gross'];
        }
        $lineTotals = array_map(fn (float $total) => round($total, 2), $lineTotals);
        $drift = round($net - array_sum($lineTotals), 2);
        if ($drift !== 0.0 && $lineTotals !== []) {
            $largest = array_search(max($lineTotals), $lineTotals, true);
            $lineTotals[$largest] = round($lineTotals[$largest] + $drift, 2);
        }

        return [
            'units' => count($units) + (int) array_sum(array_column($fixed, 'units')),
            'gross' => round($gross, 2),
            'discount' => round($gross - $net, 2),
            'net' => $net,
            'adjustments' => $adjustments,
            'line_totals' => $lineTotals,
            'line_regular' => array_map(fn (float $total) => round($total, 2), $lineRegular),
            'nudges' => self::nudges($combos, $units),
            'next_tier' => self::nextTier($tiers, $base, $net),
            'offers' => self::availableOffers($rules, $units, $ruleUse),
        ];
    }

    /**
     * «Combina con tu pedido»: primero las ofertas cruzadas ya desbloqueadas y, si faltan, prendas con stock de otras
     * categorías que las del carrito, alternando las 3 marcas (si lleva polos, se ofrecen poleras, jeans, pantalones…).
     * Nunca lo que ya está en el carrito.
     *
     * @return list<array{product: Producto, brand: string, price: float, offer_price: ?float, label: ?string}>
     */
    public static function crossSell(array $pricing, int $limit = 4): array
    {
        $cards = array_slice(array_map(fn (array $offer) => $offer + ['brand' => self::brandLabel($offer['product'])], $pricing['offers']), 0, $limit);

        // Luego las sugerencias del panel sin descuento (Admin → Sugerencias).
        $offered = array_map(fn (array $card) => mb_strtoupper(trim((string) $card['product']->name)), $cards);
        foreach (CartSuggestions::forCart($limit, false) as $suggestion) {
            $product = Producto::query()->find($suggestion['id']);
            if ($product && count($cards) < $limit && ! in_array(mb_strtoupper(trim((string) $product->name)), $offered, true)) {
                $cards[] = ['product' => $product, 'brand' => self::brandLabel($product), 'price' => (float) $suggestion['price'], 'offer_price' => null, 'label' => null];
            }
        }

        $items = collect(session('cart.items', []))->where('kind', '!=', 'combo');
        $names = Producto::query()->whereIn('id', $items->pluck('variant_id')->filter()->all())->pluck('name')
            ->map(fn ($name) => mb_strtoupper(trim((string) $name)))
            ->merge(array_map(fn (array $card) => mb_strtoupper(trim((string) $card['product']->name)), $cards))
            ->unique();
        $taken = $names->map(fn (string $name) => StorefrontCategories::slugFor($name, null, 'hombre'))->filter()->unique()->all();

        $candidates = Producto::query()
            ->selectRaw('MIN(id) as id, name, MAX(zazu_company_id) as zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, MIN(price) as price, SUM(stock) as total_stock')
            ->inStore()->where('price', '>', 0)->where('stock', '>', 0)->withColorPhoto()
            ->when($names->isNotEmpty(), fn ($query) => $query->whereNotIn(\Illuminate\Support\Facades\DB::raw('UPPER(TRIM(name))'), $names->all()))
            ->groupBy('name')->orderByDesc('total_stock')->limit(60)->get()
            ->filter(fn (Producto $product) => ! in_array(StorefrontCategories::slugFor($product->name, null, 'hombre'), $taken, true));

        // Una de cada marca por turno para que el carrito mezcle Overshark, Overshark Girls y Bravos.
        $byBrand = $candidates->groupBy(fn (Producto $product) => self::brandLabel($product))->map->values();
        for ($round = 0; count($cards) < $limit && $byBrand->contains(fn ($group) => isset($group[$round])); $round++) {
            foreach ($byBrand as $brand => $group) {
                if (isset($group[$round]) && count($cards) < $limit) {
                    $cards[] = ['product' => $group[$round], 'brand' => $brand, 'price' => (float) $group[$round]->price, 'offer_price' => null, 'label' => null];
                }
            }
        }

        // Foto de tarjeta (display_image) como en el catálogo.
        ProductCards::make(collect(array_column($cards, 'product')), asset('images/default-hero-banner.png'));

        return $cards;
    }

    /** Overshark, Overshark Girls o Bravos, para las tarjetas y la hoja rápida. */
    public static function brandLabel(Producto $product): string
    {
        if (GirlsHome::isGirls((string) $product->name, $product->marca)) {
            return 'Overshark Girls';
        }

        return str_contains(mb_strtoupper((string) ($product->marca ?: $product->empresa_nombre)), 'BRAVO') ? 'Bravos' : 'Overshark';
    }

    /**
     * Estado de la barra de pedido (catálogo, ficha, inicio) y del ícono del carrito: prendas, total con ofertas y el aviso
     * que más empuja la compra («Llevas 8 de 9…», «Te faltan S/ 21 para envío gratis») con su avance.
     *
     * @return array{count: int, total: float, total_label: string, discount: float, text: ?string, progress: ?float, url: string}
     */
    public static function bar(): array
    {
        $items = session('cart.items', []);
        $state = ['count' => 0, 'total' => 0.0, 'total_label' => SiteContent::money(0), 'discount' => 0.0, 'text' => null, 'progress' => null, 'url' => route('web.cart.index')];
        if ($items === []) {
            return $state;
        }

        $pricing = self::price($items);
        $nudge = $pricing['nudges'][0] ?? null;
        $tier = $pricing['next_tier'];

        return [
            'count' => $pricing['units'],
            'total' => $pricing['net'],
            'total_label' => 'S/ '.number_format($pricing['net'], 2),
            'discount' => $pricing['discount'],
            'text' => match (true) {
                $nudge !== null => $nudge['title'].'. '.$nudge['text'],
                $tier !== null => $tier['text'],
                $pricing['discount'] > 0 => 'Ya ahorras '.SiteContent::money($pricing['discount']).' con combos y ofertas.',
                default => null,
            },
            'progress' => $nudge['progress'] ?? $tier['progress'] ?? null,
            'url' => route('web.cart.index'),
        ];
    }

    /**
     * Combos que se aplican solos: activos, con precio, de una sola prenda o de «elegir N». pool = nombres de producto
     * (en mayúsculas) cuyas unidades cuentan; size = prendas del combo.
     *
     * @return list<array{id: int, pool: list<string>, size: int, price: float, label: string, noun: string}>
     */
    public static function autoCombos(): array
    {
        return Combo::query()
            ->where('status', true)->where('is_draft', false)->where('auto_apply', true)
            ->where('price', '>', 0)
            ->where(fn ($query) => $query->whereNull('modality')->orWhere('modality', '!=', 'Outfit'))
            ->get()
            ->map(function (Combo $combo) {
                $names = $combo->displayItems()->pluck('zazu')->map(fn ($name) => mb_strtoupper(trim((string) $name)))->filter()->unique()->values();
                $size = $combo->selection_mode === 'choice' ? (int) $combo->selection_limit : ($names->count() === 1 ? $combo->units() : 0);
                // Composición fija de varias prendas («2 Neru + 2 Boxy Fit»): se aplica cuando el carrito tiene todas.
                $composition = null;
                if ($size < 2 && $combo->selection_mode !== 'choice' && $names->count() > 1 && $combo->displayItems()->every(fn (array $item) => empty($item['grupo']))) {
                    $composition = $combo->displayItems()
                        ->groupBy(fn (array $item) => mb_strtoupper(trim((string) ($item['zazu'] ?? ''))))
                        ->map(fn ($rows) => (int) $rows->sum('cantidad'))
                        ->filter(fn (int $quantity) => $quantity > 0)
                        ->all();
                    $size = array_sum($composition);
                }
                if ($names->isEmpty() || $size < 2) {
                    return null;
                }
                $name = trim((string) $combo->name);
                // «10x99» o «4 x 50» no dicen qué prenda es: se nombra por el producto («10 Clasico»), como en la página de combos.
                if (preg_match('/^\s*\d+\s*[x×]\s*[\d.,]+\s*$/iu', $name) || $name === '') {
                    $name = $size.' '.($names->count() === 1 ? ProductName::title($names[0]) : 'prendas');
                }
                $noun = trim((string) preg_replace('/^\s*\d+\s*[x×]?\s*/iu', '', $name)) ?: ProductName::title($names[0]);

                return [
                    'id' => $combo->id,
                    'pool' => $names->all(),
                    'composition' => $composition,
                    'size' => $size,
                    'price' => (float) $combo->price,
                    'label' => mb_convert_case($name, MB_CASE_TITLE).' × '.SiteContent::money((float) $combo->price),
                    'noun' => mb_convert_case($noun, MB_CASE_TITLE),
                ];
            })
            ->filter()
            ->sortBy(fn (array $combo) => $combo['price'] / $combo['size'])
            ->values()
            ->all();
    }

    /** «9 × S/ 99»: etiqueta del combo sobre la foto de la tarjeta (Figma «Etiqueta combo»). */
    public static function comboBadgeFor(string $productName): ?string
    {
        $hint = self::comboHintFor($productName);

        return $hint ? str_replace(' por ', ' × ', $hint) : null;
    }

    /** «9 por S/ 99»: el combo automático con mejor precio por prenda que incluye este producto (tarjetas y hoja rápida). */
    public static function comboHintFor(string $productName): ?string
    {
        // Una sola consulta por página aunque haya muchas tarjetas.
        $combos = request()->attributes->get('cart-pricing.auto-combos');
        if ($combos === null) {
            $combos = self::autoCombos();
            request()->attributes->set('cart-pricing.auto-combos', $combos);
        }
        $name = mb_strtoupper(trim($productName));
        $combo = collect($combos)->first(fn (array $combo) => empty($combo['composition']) && in_array($name, $combo['pool'], true));

        return $combo ? $combo['size'].' por '.SiteContent::money($combo['price']) : null;
    }

    /** Índices de las unidades sin oferta que cumplen $match, de la más cara a la más barata. */
    private static function freeIndexes(array $units, callable $match): array
    {
        $free = array_keys(array_filter($units, fn (array $unit) => $unit['by'] === null && $match($unit)));
        usort($free, fn (int $a, int $b) => $units[$b]['price'] <=> $units[$a]['price']);

        return $free;
    }

    private static function triggers(CartSuggestion $rule, array $unit): bool
    {
        $value = mb_strtoupper(trim((string) $rule->trigger_value));

        return match ($rule->trigger_type) {
            CartSuggestion::TRIGGER_BRAND => $unit['brand'] === $value,
            CartSuggestion::TRIGGER_CATEGORY => in_array(mb_strtolower($value), $unit['categories'], true),
            default => $unit['name'] === $value,
        };
    }

    private static function offerLabel(CartSuggestion $rule): string
    {
        if (filled($rule->title)) {
            return $rule->title;
        }
        $products = collect($rule->products)->map(fn ($name) => ProductName::title((string) $name))->implode(' o ');

        return $rule->discount_type === CartSuggestion::DISCOUNT_PERCENT
            ? $products.' con '.rtrim(rtrim(number_format((float) $rule->discount_value, 2), '0'), '.').' % menos'
            : $products.' a '.SiteContent::money((float) $rule->discount_value);
    }

    /**
     * «Llevas 1 de 2 Mom Jeans»: combos a los que les faltan pocas prendas y que ahorrarían algo al completarse. Los que
     * menos prendas necesitan van primero (máximo 2).
     */
    private static function nudges(array $combos, array $units): array
    {
        $nudges = [];
        foreach ($combos as $combo) {
            if (! empty($combo['composition'])) {
                continue; // el aviso «Llevas N de M» es para combos de una sola prenda o de «elegir N».
            }
            // Cuentan las prendas del combo aunque ya estén en otro combo más chico (8 en «4 × S/ 50» → «Llevas 8 de 10»);
            // no las que ya pagan este mismo combo ni las que tienen una oferta cruzada.
            $pool = array_values(array_filter($units, fn (array $unit) => in_array($unit['name'], $combo['pool'], true)
                && $unit['by'] !== 'combo:'.$combo['id'] && ! str_starts_with((string) $unit['by'], 'offer:')));
            $have = count($pool);
            if ($have === 0 || $have >= $combo['size']) {
                continue;
            }
            $prices = array_column($pool, 'price');
            $missing = $combo['size'] - $have;
            // Solo si completar el combo cuesta menos que lo que ya paga más las prendas que faltan a precio normal.
            if (array_sum(array_column($pool, 'net')) + $missing * min($prices) - $combo['price'] <= 0.009) {
                continue;
            }
            $saving = array_sum($prices) + $missing * min($prices) - $combo['price'];
            $nudges[] = [
                'combo_id' => $combo['id'],
                'product_id' => $pool[0]['product_id'],
                'have' => $have,
                'size' => $combo['size'],
                'missing' => $missing,
                'price' => $combo['price'],
                'saving' => round($saving, 2),
                'title' => "Llevas {$have} de {$combo['size']} {$combo['noun']}",
                'text' => 'Agrega '.$missing.' '.($missing === 1 ? 'prenda' : 'prendas').' más y pagas '.SiteContent::money($combo['price'])
                    .' en total. Ahorras '.SiteContent::money(round($saving, 2)).'.',
                'progress' => round($have / $combo['size'], 3),
            ];
        }
        usort($nudges, fn (array $a, array $b) => [$a['missing'], -$a['saving']] <=> [$b['missing'], -$b['saving']]);
        // Dos combos iguales (mismas prendas y precio, p. ej. de distintos canales) dan un solo aviso.
        $nudges = array_values(collect($nudges)->unique(fn (array $nudge) => $nudge['size'].'|'.$nudge['price'].'|'.$nudge['have'])->all());

        return array_slice($nudges, 0, 2);
    }

    /** Siguiente escalón: cuánto falta y qué se gana (el más cercano). */
    private static function nextTier(Collection $tiers, float $base, float $net): ?array
    {
        $next = null;
        foreach ($tiers as $tier) {
            $amount = $tier->reward_type === CartTier::FREE_SHIPPING ? $net : $base;
            $missing = round((float) $tier->min_amount - $amount, 2);
            if ($missing > 0 && (! $next || $missing < $next['missing'])) {
                $next = [
                    'missing' => $missing,
                    'reward' => $tier->rewardLabel(),
                    'min' => (float) $tier->min_amount,
                    'progress' => round(max(0, $amount) / (float) $tier->min_amount, 3),
                    'text' => 'Te faltan '.SiteContent::money($missing).' para '.$tier->rewardLabel().'.',
                ];
            }
        }

        return $next;
    }

    /**
     * Ofertas cruzadas que la clienta ya desbloqueó y aún puede usar: una prenda por producto sugerido, con stock y foto,
     * de cualquiera de las 3 marcas, con su precio normal y el de la oferta.
     */
    private static function availableOffers(Collection $rules, array $units, array $ruleUse): array
    {
        $offers = [];
        $inCart = array_unique(array_column($units, 'name'));
        foreach ($rules as $rule) {
            if (($ruleUse[$rule->id] ?? 0) >= max(1, (int) $rule->max_units)) {
                continue;
            }
            $triggers = count(array_filter($units, fn (array $unit) => self::triggers($rule, $unit)));
            if ($triggers < max(1, (int) $rule->min_units)) {
                continue;
            }
            foreach ((array) $rule->products as $name) {
                $upper = mb_strtoupper(trim((string) $name));
                if (isset($offers[$upper]) || in_array($upper, $inCart, true)) {
                    continue;
                }
                $product = Producto::query()->inStore()->where('price', '>', 0)->where('stock', '>', 0)
                    ->whereRaw('UPPER(TRIM(name)) = ?', [$upper])->orderBy('price')->first();
                if (! $product) {
                    continue;
                }
                $offers[$upper] = [
                    'product' => $product,
                    'price' => (float) $product->price,
                    'offer_price' => $rule->offerPrice((float) $product->price),
                    'label' => self::offerLabel($rule),
                ];
            }
        }

        return array_values(array_slice($offers, 0, 4));
    }
}
