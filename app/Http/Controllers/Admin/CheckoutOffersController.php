<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Models\PageContent;
use App\Support\CheckoutOffers;
use App\Support\PackOffers;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin → Ventas → Ofertas del checkout: la oferta especial de cada momento (App\Support\CheckoutOffers). */
class CheckoutOffersController extends Controller
{
    public function index(): View
    {
        $products = Producto::query()->inStore()->where('price', '>', 0)->where('stock', '>', 0)
            ->distinct()->orderBy('name')->pluck('name');

        return view('admin.ofertas-checkout.index', [
            'settings' => CheckoutOffers::settings(),
            'modes' => CheckoutOffers::MODES,
            'maxPercent' => CheckoutOffers::MAX_PERCENT,
            'stageLabels' => [
                'agregar' => ['Al agregar el producto', 'Aparece en el modal «Agregado» junto a la prenda que la activa.'],
                'pago' => ['Antes de pagar', 'Aparece en la página de pago, justo antes del botón de pagar.'],
                'salida' => ['Al salir del sitio', 'Aparece como ventana cuando la clienta se quiere ir (una vez por visita).'],
            ],
            'colors' => Producto::query()->inStore()->whereNotNull('color')->distinct()->orderBy('color')->pluck('color'),
            'products' => $products,
            // Disparadores: prendas sueltas y combos concretos (el valor «COMBO:id» distingue cada combo aunque se llame igual).
            'triggerOptions' => $products->map(fn (string $name) => [$name, $name])->values()
                ->merge(Combo::query()->where('is_draft', false)->orderBy('name')->get(['id', 'name'])
                    ->map(fn (Combo $combo) => ['COMBO:'.$combo->id, 'Combo: '.$combo->name.' (#'.$combo->id.')'])),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        // Un disparador es una prenda del catálogo o un combo («COMBO:id»).
        $triggerExists = fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            $value = trim((string) $value);
            if ($value === '') {
                return;
            }
            if (str_starts_with(mb_strtoupper($value), 'COMBO:')) {
                if (! Combo::query()->where('id', (int) substr($value, 6))->where('is_draft', false)->exists()) {
                    $fail('No encontramos ese combo.');
                }

                return;
            }
            if (! Producto::query()->where('name', mb_strtoupper($value))->exists()) {
                $fail('No encontramos «'.$value.'» en el catálogo.');
            }
        };

        $productExists = fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
            if (trim((string) $value) === '') {
                return;
            }
            if (! Producto::query()->where('name', mb_strtoupper(trim((string) $value)))->exists()) {
                $fail('No encontramos «'.$value.'» en el catálogo.');
            }
        };

        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'trigger' => ['nullable', 'array', 'max:50'],
            'trigger.*' => ['string', 'max:255', $triggerExists()],
            'stages' => ['required', 'array'],
            'stages.*.enabled' => ['nullable', 'boolean'],
            'stages.*.products' => ['required', 'array', 'min:1', 'max:30'],
            'stages.*.products.*' => ['required', 'string', 'max:255', $productExists()],
            'stages.*.color' => ['nullable', 'string', 'max:50'],
            'stages.*.kind' => ['nullable', Rule::in(array_keys(CheckoutOffers::KINDS))],
            // El descuento solo se pide si el tipo es descuento (un regalo no lo usa).
            'stages.*.percent' => ['nullable', 'numeric', 'min:1', 'max:'.CheckoutOffers::MAX_PERCENT],
            'stages.*.mode' => ['required', Rule::in(array_keys(CheckoutOffers::MODES))],
            'pack.enabled' => ['nullable', 'boolean'],
            'pack.product' => ['nullable', 'string', 'max:255', $productExists()],
            'pack.qty' => ['sometimes', 'integer', 'min:2', 'max:10'],
            'pack.price' => ['sometimes', 'numeric', 'min:0.01', 'max:100000'],
            'pack.margin' => ['sometimes', 'integer', 'min:0', 'max:50'],
        ], [
            'stages.*.percent.max' => 'El descuento máximo es '.CheckoutOffers::MAX_PERCENT.' %.',
        ]);

        $trigger = implode(', ', CheckoutOffers::names(implode(',', $validated['trigger'] ?? [])));
        if ((bool) ($validated['enabled'] ?? false) && $trigger === '') {
            return back()->withInput()->withErrors(['trigger' => 'Indica al menos una prenda que active las ofertas.']);
        }

        $stages = [];
        foreach (array_keys(CheckoutOffers::defaults()['stages']) as $stage) {
            $row = $validated['stages'][$stage] ?? null;
            if ($row === null) {
                continue;
            }
            if (($row['kind'] ?? 'descuento') === 'descuento' && (float) ($row['percent'] ?? 0) < 1) {
                return back()->withInput()->withErrors(['stages.'.$stage.'.percent' => 'Pon el descuento (de 1 a '.CheckoutOffers::MAX_PERCENT.' %) o elige Regalo gratis.']);
            }

            $stages[$stage] = [
                'enabled' => (bool) ($row['enabled'] ?? false),
                'products' => CheckoutOffers::names(implode(',', $row['products'])),
                'kind' => (string) ($row['kind'] ?? 'descuento'),
                'color' => ($color = mb_strtoupper(trim((string) ($row['color'] ?? '')))) !== '' ? $color : null,
                // Regalo: 100 % y el color lo pone el sistema (solo se elige la talla).
                'percent' => ($row['kind'] ?? 'descuento') === 'regalo' ? 100.0 : (float) ($row['percent'] ?? 0),
                'mode' => ($row['kind'] ?? 'descuento') === 'regalo' ? 'size' : (string) $row['mode'],
            ];
        }

        $pack = $validated['pack'] ?? [];
        if ((bool) ($pack['enabled'] ?? false) && trim((string) ($pack['product'] ?? '')) === '') {
            return back()->withInput()->withErrors(['pack.product' => 'Elige la prenda del remate de pack.']);
        }
        $packContent = [
            'enabled' => (bool) ($pack['enabled'] ?? false),
            'product' => mb_strtoupper(trim((string) ($pack['product'] ?? ''))),
            'qty' => (int) ($pack['qty'] ?? 3),
            'price' => (float) ($pack['price'] ?? 20),
            'margin' => (int) ($pack['margin'] ?? 2),
        ];

        PageContent::query()->updateOrCreate(['slug' => CheckoutOffers::SLUG], ['content' => [
            'enabled' => (bool) ($validated['enabled'] ?? false),
            'trigger' => $trigger,
            'stages' => $stages,
            'pack' => $packContent,
        ]]);
        PackOffers::syncCombo();

        return back()->with('status', 'Ofertas del checkout guardadas. Ya se muestran en la tienda.');
    }
}
