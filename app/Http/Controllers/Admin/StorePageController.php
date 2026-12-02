<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageContent;
use App\Support\ImageOptimizer;
use App\Support\StorePages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin → Tienda online: editor de las portadas de las marcas y de «Arma tu outfit» (App\Support\StorePages).
 * Cada página se arma con su esquema: secciones, campos y listas que se pueden agregar, quitar y ordenar. Las fotos
 * subidas se optimizan (WEBP, conserva la transparencia) en el disco público tienda/; al reemplazarlas o quitarlas se
 * borran las anteriores.
 */
class StorePageController extends Controller
{
    private const IMAGE_MIMES = ['png', 'jpg', 'jpeg', 'webp'];

    private const IMAGE_MAX_KB = 8192;

    public function portadas(?string $brand = null): View
    {
        return $this->edit('portada-'.($brand ?: 'os'));
    }

    public function outfit(?string $line = null): View
    {
        return $this->edit('outfit-'.($line ?: 'hombre'));
    }

    private function edit(string $page): View
    {
        abort_unless(StorePages::exists($page), 404);
        $meta = StorePages::PAGES[$page];

        return view('admin.paginas.edit', [
            'page' => $page,
            'meta' => $meta,
            'schema' => StorePages::schema($page),
            'content' => StorePages::content($page),
            'tabs' => collect(StorePages::PAGES)->filter(fn (array $other) => $other['group'] === $meta['group']),
            'products' => StorePages::productOptions(),
            'colors' => StorePages::colorOptions(),
            'combos' => StorePages::comboOptions($meta['brand']),
            'customized' => PageContent::query()->where('slug', $page)->exists(),
        ]);
    }

    public function update(Request $request, string $page): RedirectResponse
    {
        abort_unless(StorePages::exists($page), 404);

        $errors = [];
        $content = [];
        foreach (StorePages::schema($page) as $section) {
            $content[$section['key']] = $this->section(
                $section['fields'],
                (array) $request->input("c.{$section['key']}", []),
                (array) (Arr::get($request->allFiles(), "c.{$section['key']}") ?? []),
                $section['title'],
                $errors,
            );
        }

        if ($errors !== []) {
            // Las fotos nuevas que sí se guardaron en este intento se borran: nada cambió.
            $this->deleteUploads($this->uploads($content), $this->uploads(PageContent::contentFor($page)));
            throw ValidationException::withMessages(['images' => array_values(array_unique($errors))]);
        }

        $record = PageContent::query()->firstOrNew(['slug' => $page]);
        $before = $this->uploads($record->content ?? []);
        $record->fill(['content' => $content])->save();
        $this->deleteUploads($before, $this->uploads($content));

        return redirect()->to(url()->previous().($request->filled('anchor') ? '#'.$request->input('anchor') : ''))
            ->with('status', StorePages::PAGES[$page]['title'].': cambios guardados.');
    }

    public function reset(string $page): RedirectResponse
    {
        abort_unless(StorePages::exists($page), 404);

        $record = PageContent::query()->where('slug', $page)->first();
        if ($record) {
            $this->deleteUploads($this->uploads($record->content ?? []), []);
            $record->delete();
        }

        return back()->with('status', StorePages::PAGES[$page]['title'].': se restauró el contenido original.');
    }

    /** Valores de una sección (o de un elemento de una lista) según sus campos. */
    private function section(array $fields, array $input, array $files, string $where, array &$errors): array
    {
        $out = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            $value = $input[$key] ?? null;
            $label = $where.' · '.$field['label'];

            $out[$key] = match ($field['type']) {
                'toggle' => (bool) $value,
                'number' => $this->number($value, $field),
                'select' => array_key_exists((string) $value, $field['options']) ? (string) $value : array_key_first($field['options']),
                'color' => mb_strtoupper(trim(mb_substr((string) $value, 0, 40))),
                'product', 'combo' => trim(mb_substr((string) $value, 0, 120)),
                'image' => $this->image((string) $value, $files[$key.'__file'] ?? null, $label, $errors),
                // Cada elemento llega con una clave propia (el orden es el de la página); sus fotos, con la misma clave.
                'list' => $this->list($field, is_array($value) ? $value : [], is_array($files[$key] ?? null) ? $files[$key] : [], $label, $errors),
                default => trim(mb_substr((string) $value, 0, $field['max'] ?? 255)),
            };
        }

        return $out;
    }

    private function list(array $field, array $items, array $files, string $label, array &$errors): array
    {
        $out = [];
        foreach ($items as $itemKey => $item) {
            $out[] = $this->section($field['fields'], is_array($item) ? $item : [], (array) ($files[$itemKey] ?? []), $label.' '.(count($out) + 1), $errors);
        }

        return $out;
    }

    private function number(mixed $value, array $field): float
    {
        $number = is_numeric($value) ? (float) $value : 1.0;

        return max($field['min'] ?? 0, min($field['max'] ?? 9999, $number));
    }

    /** Foto subida (se optimiza y se guarda) o la ruta que ya tenía (de public/images o del disco público). */
    private function image(string $current, mixed $file, string $label, array &$errors): string
    {
        if ($file instanceof UploadedFile) {
            $extension = mb_strtolower($file->getClientOriginalExtension());
            if (! $file->isValid() || ! in_array($extension, self::IMAGE_MIMES, true) || ! str_starts_with((string) $file->getMimeType(), 'image/')) {
                $errors[] = "{$label}: la foto debe ser PNG, JPG o WEBP.";

                return $current;
            }
            if ($file->getSize() > self::IMAGE_MAX_KB * 1024) {
                $errors[] = "{$label}: la foto puede pesar como máximo 8 MB.";

                return $current;
            }

            return ImageOptimizer::storeUploaded($file, 'tienda', ImageOptimizer::BANNER_MAX_SIDE);
        }

        // Solo rutas conocidas: fotos de la tienda (images/…) o subidas antes (tienda/…).
        return preg_match('#^(images|tienda)/[A-Za-z0-9._/\-]+$#', $current) && ! str_contains($current, '..') ? $current : '';
    }

    /** Fotos subidas (tienda/…) que usa un contenido. */
    private function uploads(array $content): array
    {
        $found = [];
        array_walk_recursive($content, function ($value) use (&$found): void {
            if (is_string($value) && str_starts_with($value, 'tienda/')) {
                $found[] = $value;
            }
        });

        return array_values(array_unique($found));
    }

    private function deleteUploads(array $before, array $after): void
    {
        $disk = Storage::disk('public');
        foreach (array_diff($before, $after) as $path) {
            $disk->delete($path);
        }
    }
}
