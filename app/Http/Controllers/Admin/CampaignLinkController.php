<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Models\CampaignLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → Ventas → Enlaces de campaña: un enlace «/c/{slug}» por campaña (p. ej. para Meta) que lleva a un combo. */
class CampaignLinkController extends Controller
{
    public function index(Request $request): View
    {
        $links = CampaignLink::query()->with('combo:id,name,price,status')->latest()->get();
        // Fechas del embudo (?desde=2026-12-12&hasta=2026-12-14); sin fechas, todo.
        $from = $this->day($request->query('desde'))?->startOfDay();
        $to = $this->day($request->query('hasta'))?->endOfDay();
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        // Ver solo algunos enlaces (?enlaces[]=3&enlaces[]=7); sin elegir, todos.
        $selected = collect((array) $request->query('enlaces', []))
            ->filter(fn ($id) => is_string($id) && ctype_digit($id))->map(fn ($id) => (int) $id)
            ->intersect($links->pluck('id'))->unique()->values();
        $shown = $selected->isEmpty() ? $links : $links->whereIn('id', $selected)->values();

        return view('admin.campanas.index', [
            'links' => $shown,
            'allLinks' => $links,
            'selected' => $selected->all(),
            // Embudo de cada enlace: personas por paso, acciones extra, pedidos y ventas.
            'stats' => \App\Support\CampaignStats::forLinks($shown, $from, $to),
            'from' => $from,
            'to' => $to,
            'combos' => Combo::query()->where('is_draft', false)->orderBy('name')->get(['id', 'name', 'price']),
            'productNames' => Producto::query()->inStore()->where('price', '>', 0)->distinct()->orderBy('name')->pluck('name'),
        ]);
    }

    /** Fecha Y-m-d del filtro (un día de Lima) o null si no es válida. */
    private function day(mixed $value): ?\Illuminate\Support\Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $value, 'America/Lima');
        } catch (\Throwable) {
            return null;
        }
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'combo_id' => ['required', 'integer', 'exists:combos,id'],
        ], [
            'name.required' => 'Ponle un nombre a la campaña (por ejemplo, «Meta mayo»).',
            'combo_id.required' => 'Elige el combo al que llevará el enlace.',
        ]);

        $link = CampaignLink::query()->create([
            'name' => $validated['name'],
            'slug' => CampaignLink::uniqueSlug($validated['name']),
            'combo_id' => $validated['combo_id'],
            'active' => true,
        ]);

        return back()->with('status', 'Enlace creado: '.url('/c/'.$link->slug));
    }

    /** Edita el enlace: nombre, dirección («/c/…»), combo al que lleva y los textos de la landing. */
    public function update(Request $request, CampaignLink $link): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'unique:campaign_links,slug,'.$link->id],
            'combo_id' => ['required', 'integer', 'exists:combos,id'],
            'headline' => ['nullable', 'string', 'max:120'],
            'intro' => ['nullable', 'string', 'max:300'],
            'rating' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'sold' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ], [
            'rating.max' => 'La calificación va de 1 a 5 (por ejemplo, 4.9).',
            'rating.min' => 'La calificación va de 1 a 5 (por ejemplo, 4.9).',
            'slug.regex' => 'La dirección solo puede tener letras minúsculas, números y guiones (por ejemplo, meta-mayo).',
            'slug.unique' => 'Ya hay otro enlace con esa dirección.',
            'combo_id.required' => 'Elige el combo al que llevará el enlace.',
        ]);

        $link->update([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'combo_id' => $validated['combo_id'],
            'headline' => trim((string) ($validated['headline'] ?? '')) ?: null,
            'intro' => trim((string) ($validated['intro'] ?? '')) ?: null,
            'rating' => isset($validated['rating']) ? round((float) $validated['rating'], 1) : null,
            'sold' => isset($validated['sold']) ? (int) $validated['sold'] : null,
        ]);

        return back()->with('status', 'Enlace actualizado: '.url('/c/'.$link->slug));
    }

    /** Remate de la landing: hasta 3 prendas con su precio de remate (la clienta elige cuántas en la página de datos). */
    public function remate(Request $request, CampaignLink $link): RedirectResponse
    {
        $validated = $request->validate([
            'items' => ['array', 'max:3'],
            'items.*.product' => ['nullable', 'string', 'max:200'],
            'items.*.price' => ['nullable', 'numeric', 'min:0.01', 'max:100000'],
        ], [
            'items.*.price.min' => 'El precio de remate debe ser mayor a cero.',
        ]);

        $items = collect($validated['items'] ?? [])
            ->filter(fn ($item) => trim((string) ($item['product'] ?? '')) !== '' && (float) ($item['price'] ?? 0) > 0)
            ->map(fn ($item) => ['product' => trim($item['product']), 'price' => round((float) $item['price'], 2)])
            ->values()->all();

        $link->update(['remate' => $items === [] ? null : $items]);

        return back()->with('status', $items === [] ? 'Remate quitado de este enlace.' : 'Remate del enlace guardado.');
    }

    /** Guía de tallas de la landing: medidas en cm por talla. Una talla sin todas sus medidas no sale. */
    public function medidas(Request $request, CampaignLink $link): RedirectResponse
    {
        $rules = ['medidas' => ['array']];
        foreach (CampaignLink::SIZES as $size) {
            foreach (array_keys(CampaignLink::MEASURES) as $key) {
                $rules["medidas.$size.$key"] = ['nullable', 'numeric', 'min:1', 'max:300'];
            }
        }
        $validated = $request->validate($rules, ['medidas.*.*.numeric' => 'Las medidas van en números (cm).']);

        $medidas = collect($validated['medidas'] ?? [])
            ->only(CampaignLink::SIZES)
            ->map(fn ($row) => collect($row)->only(array_keys(CampaignLink::MEASURES))->filter(fn ($value) => $value !== null && $value !== '')->map(fn ($value) => round((float) $value, 1))->all())
            ->filter()
            ->all();

        $link->update(['medidas' => $medidas === [] ? null : $medidas]);
        $complete = count($link->sizeChart());

        return back()->with('status', $complete === 0 ? 'Guía de tallas vacía: no sale en la landing.' : "Guía de tallas guardada ({$complete} tallas completas).");
    }

    public function toggle(CampaignLink $link): RedirectResponse
    {
        $link->update(['active' => ! $link->active]);

        return back()->with('status', $link->active ? 'El enlace está activo otra vez.' : 'El enlace está desactivado: ya no lleva a nadie.');
    }

    public function destroy(CampaignLink $link): RedirectResponse
    {
        $link->delete();

        return back()->with('status', 'Enlace eliminado.');
    }
}
