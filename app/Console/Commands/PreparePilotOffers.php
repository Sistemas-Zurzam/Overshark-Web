<?php

namespace App\Console\Commands;

use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Solo para probar el piloto de ofertas en local (config/offers.php): la base de desarrollo no trae fotos de producto y
 * la tienda no muestra ni sugiere prendas sin foto. Crea una galería de color con una foto de marcador para cada color
 * de las prendas del piloto que todavía no tenga galería. No toca las que ya tienen fotos.
 */
class PreparePilotOffers extends Command
{
    protected $signature = 'offers:preparar-piloto';

    protected $description = 'Local: pone una foto de marcador a los colores de las prendas del piloto de ofertas que no tienen galería';

    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->error('Este comando es solo para el entorno local.');

            return self::FAILURE;
        }

        $source = public_path('images/combos/promo-camisa-waffle.webp');
        $target = storage_path('app/public/piloto/marcador.webp');
        File::ensureDirectoryExists(dirname($target));
        File::copy($source, $target);

        $names = collect(config('offers.pilot.trigger', []))
            ->merge(collect(config('offers.pilot.stages', []))->pluck('product'))
            ->map(fn ($name) => mb_strtoupper(trim((string) $name)))->unique()->values();

        $created = 0;
        foreach ($names as $name) {
            $colors = Producto::query()->inStore()->where('name', $name)->whereNotNull('color')->where('color', '<>', '')->distinct()->pluck('color');
            foreach ($colors as $color) {
                $gallery = ProductoColorImage::query()->firstOrCreate(['product_name' => $name, 'color' => $color], ['images' => ['piloto/marcador.webp']]);
                $created += $gallery->wasRecentlyCreated ? 1 : 0;
            }
        }

        $this->info("Galerías de marcador creadas: {$created} (productos: {$names->implode(', ')}).");

        return self::SUCCESS;
    }
}
