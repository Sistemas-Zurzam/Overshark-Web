<?php

namespace Tests\Feature;

use App\Models\Admin\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\GivesProductsColorPhotos;
use Tests\TestCase;

/** "Construye tu look": la clienta elige prendas del catálogo (también de Bravos), sin depender de combos armados. */
class FreeOutfitBuilderTest extends TestCase
{
    use GivesProductsColorPhotos;
    use RefreshDatabase;

    private function variant(string $name, string $company, string $size = 'M', float $price = 40): Producto
    {
        return Producto::query()->create([
            'name' => $name, 'default_code' => "{$name}-{$size}", 'color' => 'NEGRO', 'talla' => $size, 'stock' => 5, 'price' => $price,
            'zazu_company_id' => $company === 'BRAVOS' ? 2 : 1, 'empresa_nombre' => $company, 'zazu_source_key' => "v:{$name}:{$size}",
        ]);
    }

    public function test_the_chosen_garments_go_to_the_cart_at_their_individual_price(): void
    {
        $top = $this->variant('CLASICO', 'OVERSHARK PERU S.A.C', 'M', 40);
        $bottom = $this->variant('PANTALON CARGO', 'BRAVOS', 'L', 90);

        $this->post(route('web.cart.look'), ['items' => [
            ['producto_id' => $top->id, 'color' => 'NEGRO', 'talla' => 'M'],
            ['producto_id' => $bottom->id, 'color' => 'NEGRO', 'talla' => 'L'],
        ]])->assertRedirect();

        $this->assertEqualsCanonicalizing([40.0, 90.0], collect(session('cart.items'))->pluck('price')->map(fn ($price) => (float) $price)->all());
    }
}
