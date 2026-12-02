<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\CartSuggestion;
use App\Models\Admin\Producto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reglas de "Te puede interesar" (App\Support\CartSuggestions): qué prendas se sugieren al agregar una prenda
 * concreta o cualquier prenda de una marca al carrito.
 */
class CartSuggestionController extends Controller
{
    public function index(): View
    {
        return view('admin.sugerencias.index', ['rules' => CartSuggestion::query()->orderBy('sort')->orderBy('id')->get()] + $this->options());
    }

    public function edit(CartSuggestion $suggestion): View
    {
        return view('admin.sugerencias.edit', ['rule' => $suggestion] + $this->options());
    }

    public function store(Request $request): RedirectResponse
    {
        CartSuggestion::query()->create($this->validated($request));

        return redirect()->route('admin.sugerencias.index')->with('status', 'Sugerencia guardada.');
    }

    public function update(Request $request, CartSuggestion $suggestion): RedirectResponse
    {
        $suggestion->update($this->validated($request));

        return redirect()->route('admin.sugerencias.index')->with('status', 'Sugerencia actualizada.');
    }

    public function toggle(CartSuggestion $suggestion): RedirectResponse
    {
        $suggestion->update(['active' => ! $suggestion->active]);

        return back()->with('status', $suggestion->active ? 'Sugerencia activada.' : 'Sugerencia desactivada.');
    }

    public function destroy(CartSuggestion $suggestion): RedirectResponse
    {
        $suggestion->delete();

        return back()->with('status', 'Sugerencia eliminada.');
    }

    /** Prendas y marcas entre las que se elige en el formulario. */
    private function options(): array
    {
        $sellable = Producto::query()->soldByStore()->whereNotNull('color')->where('price', '>', 0);

        return [
            'productNames' => (clone $sellable)->orderBy('name')->pluck('name')->unique()->values(),
            'brandNames' => (clone $sellable)->get(['marca', 'empresa_nombre'])
                ->map(fn (Producto $product) => trim((string) ($product->marca ?: $product->empresa_nombre)))
                ->filter()->unique()->sort()->values(),
            // Categorías de las dos líneas: una regla por categoría vale para las 3 marcas.
            'categoryNames' => collect(\App\Support\StorefrontCategories::all('hombre'))->map(fn (array $category) => $category['label'])
                ->union(collect(\App\Support\StorefrontCategories::all('mujer'))->map(fn (array $category) => $category['label'].' (mujer)')),
        ];
    }

    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'trigger_type' => ['required', 'in:'.implode(',', CartSuggestion::TRIGGERS)],
            'trigger_product' => ['nullable', 'string', 'max:255', 'required_if:trigger_type,'.CartSuggestion::TRIGGER_PRODUCT],
            'trigger_brand' => ['nullable', 'string', 'max:255', 'required_if:trigger_type,'.CartSuggestion::TRIGGER_BRAND],
            'trigger_category' => ['nullable', 'string', 'max:40', 'required_if:trigger_type,'.CartSuggestion::TRIGGER_CATEGORY],
            // Oferta cruzada (opcional): sin descuento es solo una sugerencia.
            'discount_type' => ['nullable', 'in:'.CartSuggestion::DISCOUNT_PERCENT.','.CartSuggestion::DISCOUNT_PRICE],
            'discount_value' => ['nullable', 'numeric', 'min:0.01', 'max:99999', 'required_with:discount_type'],
            'min_units' => ['nullable', 'integer', 'min:1', 'max:50'],
            'max_units' => ['nullable', 'integer', 'min:1', 'max:20'],
            'products' => ['required', 'array', 'min:1', 'max:12'],
            'products.*' => ['string', 'max:255'],
            'title' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ], [
            'products.required' => 'Elige al menos una prenda para sugerir.',
            'products.min' => 'Elige al menos una prenda para sugerir.',
            'trigger_product.required_if' => 'Elige la prenda que activa la sugerencia.',
            'trigger_brand.required_if' => 'Elige la marca que activa la sugerencia.',
            'trigger_category.required_if' => 'Elige la categoría que activa la oferta.',
            'discount_value.required_with' => 'Indica el descuento de la oferta.',
            'ends_at.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ]);

        return [
            'name' => $validated['name'],
            'trigger_type' => $validated['trigger_type'],
            'trigger_value' => match ($validated['trigger_type']) {
                CartSuggestion::TRIGGER_PRODUCT => $validated['trigger_product'],
                CartSuggestion::TRIGGER_CATEGORY => $validated['trigger_category'],
                default => $validated['trigger_brand'],
            },
            'discount_type' => $validated['discount_type'] ?? null,
            'discount_value' => filled($validated['discount_type'] ?? null) ? $validated['discount_value'] : null,
            'min_units' => (int) ($validated['min_units'] ?? 1),
            'max_units' => (int) ($validated['max_units'] ?? 1),
            'products' => array_values(array_unique($validated['products'])),
            'title' => filled($validated['title'] ?? null) ? $validated['title'] : null,
            'sort' => (int) ($validated['sort'] ?? 0),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'active' => $request->boolean('active', true),
        ];
    }
}
