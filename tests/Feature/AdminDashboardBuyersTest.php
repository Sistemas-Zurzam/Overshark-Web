<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\CustomerAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dashboard: la tarjeta cuenta compradores (quienes hicieron un pedido), no cuentas web. */
class AdminDashboardBuyersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_card_is_called_buyers_and_shows_the_web_accounts_apart(): void
    {
        Cliente::query()->create(['name' => 'Ana', 'email' => 'ana@example.com', 'cel' => '987654321']);
        Cliente::query()->create(['name' => 'Luis', 'email' => 'luis@example.com', 'cel' => '987654322']);
        CustomerAccount::query()->create(['name' => 'Rider', 'apellidos' => 'Yactayo', 'email' => 'rider@example.com', 'password' => 'clave1234']);

        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Compradores')
            ->assertDontSee('Clientes registrados')
            ->assertSee('1 cuenta web');
    }
}
