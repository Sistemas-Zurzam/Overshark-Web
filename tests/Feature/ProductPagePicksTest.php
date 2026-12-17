<?php

namespace Tests\Feature;

use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Support\CartPricing;
use App\Support\SessionCart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ficha de producto: se arman varias prendas (color y talla) y se agregan juntas; el combo se aplica solo. */
class ProductPagePicksTest extends TestCase
{
    use RefreshDatabase;

    private int $sku = 0;

    private function variant(string $color, string $talla, int $stock = 9): Producto
    {
        return Producto::query()->create([
            'name' => 'WAFFLE CAMISERO', 'default_code' => 'SKU-'.(++$this->sku), 'color' => $color, 'talla' => $talla,
            'stock' => $stock, 'price' => 35, 'zazu_company_id' => 2, 'empresa_nombre' => 'OVERSHARK PERU S.A.C',
        ]);
    }

    public function test_mixed_colors_and_sizes_are_added_together_and_the_combo_applies(): void
    {
        Combo::query()->create([
            'name' => '4 camiseros waffle', 'brand' => 'Overshark', 'price' => 99, 'status' => true, 'auto_apply' => true,
            'items' => [['zazu' => 'WAFFLE CAMISERO', 'cantidad' => 4]],
        ]);
        $vino = $this->variant('VINO', 'XL');
        $this->variant('NEGRO', 'M');
        $this->variant('AZUL', 'L');

        $this->post(route('web.cart.store'), [
            'producto_id' => $vino->id,
            'picks' => json_encode([
                ['color' => 'VINO', 'talla' => 'XL', 'qty' => 2],
                ['color' => 'NEGRO', 'talla' => 'M', 'qty' => 1],
                ['color' => 'AZUL', 'talla' => 'L', 'qty' => 1],
                ['color' => 'BEIGE', 'talla' => 'S', 'qty' => 1], // no existe: se avisa y se agrega el resto
            ]),
        ])->assertSessionHas('status', '4 prendas agregadas al carrito.')->assertSessionHas('cart_notice');

        $cart = session('cart.items', []);
        $this->assertSame(4, array_sum(array_column($cart, 'qty')));
        $this->assertSame(99.0, CartPricing::price($cart)['net']);
    }

    public function test_nothing_available_returns_an_error(): void
    {
        $vino = $this->variant('VINO', 'XL', 0);

        $this->post(route('web.cart.store'), ['producto_id' => $vino->id, 'picks' => json_encode([['color' => 'VINO', 'talla' => 'XL', 'qty' => 1]])])
            ->assertSessionHasErrors('cart');
    }
}
