<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\CustomerAccount;
use App\Models\User;
use App\Support\Checkout;
use App\Support\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pedidos de invitado y cuentas web: el correo se compara sin mayúsculas y solo una cuenta verificada recibe sus pedidos. */
class GuestOrdersLinkTest extends TestCase
{
    use RefreshDatabase;

    private Producto $polo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->polo = Producto::query()->create(['name' => 'CLASICO', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 20, 'price' => 40, 'zazu_company_id' => 1]);
    }

    private function account(string $email, bool $verified): CustomerAccount
    {
        $account = CustomerAccount::query()->create(['name' => 'Jaime', 'apellidos' => 'Montalvo', 'email' => $email, 'password' => 'clave1234']);
        if ($verified) {
            $account->markEmailAsVerified();
        }

        return $account;
    }

    private function guestOrder(string $email, ?int $accountId = null): Order
    {
        $this->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 1]);
        $cart = Checkout::verifyCart();

        return Checkout::place(
            ['doc_type' => 'DNI', 'email' => $email, 'nombres' => 'Jaime', 'apellidos' => 'Montalvo', 'phone' => '987654321',
                'doc_number' => '12345678', 'delivery' => Shipping::PICKUP, 'invoice' => 'boleta'],
            ['id' => Checkout::CASH_ON_DELIVERY, 'name' => Checkout::COD_NAME], null, null, str_repeat('a', 39).mt_rand(0, 9), $cart['lines'], $accountId,
            $cart['pricing']['adjustments'],
        );
    }

    public function test_the_email_is_compared_without_case_so_the_buyer_is_not_duplicated(): void
    {
        $this->guestOrder('JMontalvo@Example.com');
        session()->forget(['cart.items', 'checkout.token']);
        $this->guestOrder('jmontalvo@example.com');

        $this->assertSame(1, Cliente::query()->count());
        $this->assertSame('jmontalvo@example.com', Cliente::query()->value('email'));
    }

    public function test_a_guest_order_goes_to_the_verified_account_with_the_same_email(): void
    {
        $account = $this->account('jmontalvochacon@example.com', true);

        $order = $this->guestOrder('Jmontalvochacon@Example.com');

        $this->assertSame($account->id, $order->customer_account_id);
    }

    public function test_an_unverified_account_does_not_receive_guest_orders_until_it_verifies(): void
    {
        $account = $this->account('jaime@example.com', false);

        $order = $this->guestOrder('jaime@example.com');
        $this->assertNull($order->customer_account_id);
        $this->assertSame(0, $account->adoptGuestOrders());

        $account->markEmailAsVerified();
        $this->assertSame(1, $account->adoptGuestOrders());
        $this->assertSame($account->id, $order->fresh()->customer_account_id);
    }

    public function test_the_admin_counts_guest_orders_of_the_same_email_and_the_command_links_verified_accounts(): void
    {
        $verified = $this->account('ana@example.com', true);
        $pending = $this->account('luis@example.com', false);
        $this->guestOrder('ana@example.com');
        session()->forget(['cart.items', 'checkout.token']);
        $this->guestOrder('LUIS@example.com');
        // Como los pedidos anteriores al arreglo: ninguno está en una cuenta.
        Order::query()->update(['customer_account_id' => null]);

        // El panel cuenta los pedidos de invitado con el mismo correo aunque no estén enlazados.
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create())
            ->get(route('admin.clientes.index', ['tab' => 'cuentas']))->assertOk();

        $this->artisan('clientes:enlazar-pedidos', ['--dry' => true])->expectsOutputToContain('Se enlazarían 1 pedidos')->assertSuccessful();
        $this->assertSame(0, $verified->orders()->count());

        $this->artisan('clientes:enlazar-pedidos')->expectsOutputToContain('Enlazados 1 pedidos')->assertSuccessful();
        $this->assertSame(1, $verified->orders()->count());
        $this->assertSame(0, $pending->orders()->count());
    }
}
