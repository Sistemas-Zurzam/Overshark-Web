<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\CartSuggestion;
use App\Models\Admin\CartTier;
use App\Models\Admin\Combo;
use App\Support\CartPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin → Ofertas del carrito: los escalones por monto (envío gratis, % o S/ de descuento) y un resumen de lo que se
 * aplica solo en el carrito (combos automáticos de Admin → Combos y ofertas cruzadas de Admin → Sugerencias).
 */
class CartTierController extends Controller
{
    public function index(): View
    {
        return view('admin.ofertas.index', [
            'tiers' => CartTier::query()->orderBy('min_amount')->get(),
            'autoCombos' => collect(CartPricing::autoCombos())->map(fn (array $combo) => $combo + ['model' => Combo::query()->find($combo['id'])]),
            'crossOffers' => CartSuggestion::query()->whereNotNull('discount_type')->orderBy('sort')->get()->filter->isOffer(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        CartTier::query()->create($this->validated($request));

        return back()->with('status', 'Escalón guardado.');
    }

    public function update(Request $request, CartTier $tier): RedirectResponse
    {
        $tier->update($this->validated($request));

        return back()->with('status', 'Escalón actualizado.');
    }

    public function toggle(CartTier $tier): RedirectResponse
    {
        $tier->update(['active' => ! $tier->active]);

        return back()->with('status', $tier->active ? 'Escalón activado.' : 'Escalón desactivado.');
    }

    public function destroy(CartTier $tier): RedirectResponse
    {
        $tier->delete();

        return back()->with('status', 'Escalón eliminado.');
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'min_amount' => ['required', 'numeric', 'min:1', 'max:99999'],
            'reward_type' => ['required', 'in:'.implode(',', array_keys(CartTier::TYPES))],
            'reward_value' => ['nullable', 'numeric', 'min:0', 'max:99999', 'required_unless:reward_type,'.CartTier::FREE_SHIPPING],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ], [
            'min_amount.required' => 'Indica desde qué monto aplica.',
            'reward_value.required_unless' => 'Indica el descuento.',
            'ends_at.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ]);

        if ($validated['reward_type'] === CartTier::PERCENT && (float) $validated['reward_value'] > 90) {
            throw \Illuminate\Validation\ValidationException::withMessages(['reward_value' => 'El porcentaje no puede pasar de 90 %.']);
        }

        return [
            'min_amount' => $validated['min_amount'],
            'reward_type' => $validated['reward_type'],
            'reward_value' => $validated['reward_type'] === CartTier::FREE_SHIPPING ? 0 : $validated['reward_value'],
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'active' => $request->boolean('active', true),
        ];
    }
}
