<?php

namespace Tests\Feature;

use App\Models\Admin\Producto;
use App\Support\ProductSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Búsqueda de la tienda: sin tildes, por palabra y con los nombres comerciales de las prendas. */
class ProductSearchTest extends TestCase
{
    use RefreshDatabase;

    private function names(string $term): array
    {
        return ProductSearch::apply(Producto::query(), $term)->pluck('name')->unique()->sort()->values()->all();
    }

    private function product(string $name, string $color = 'NEGRO'): void
    {
        Producto::query()->create([
            'name' => $name, 'default_code' => $name.'-'.$color, 'color' => $color, 'talla' => 'M',
            'stock' => 5, 'price' => 40, 'marca' => 'OVERSHARK', 'zazu_company_id' => 1,
        ]);
    }

    public function test_tokens_ignore_accents_and_case(): void
    {
        $this->assertSame(['pique', 'manga'], ProductSearch::tokens('  Piqué MANGA '));
    }

    public function test_commercial_names_find_the_catalog_names(): void
    {
        $this->product('CAMISERO PIKE');
        $this->product('JEANS');
        $this->product('WAFFLE');

        $this->assertSame(['CAMISERO PIKE'], $this->names('piqué'));
        $this->assertSame(['CAMISERO PIKE'], $this->names('pique'));
        $this->assertSame(['JEANS'], $this->names('mom'));
        $this->assertSame(['WAFFLE'], $this->names('wafle'));
    }

    public function test_a_word_does_not_match_inside_another_word(): void
    {
        $this->product('POLERA NERU', 'STOP');
        $this->product('TOP RIB');

        $this->assertSame(['TOP RIB'], $this->names('top'));
    }
}
