<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\Cliente;
use App\Models\CustomerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin → Clientes: quienes compraron en la tienda (tabla clientes, que llena el checkout) y las cuentas que se
 * registraron en la web (customer_accounts, con o sin compras).
 */
class ClienteController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $tab = $request->query('tab') === 'cuentas' ? 'cuentas' : 'compradores';
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        $buyers = Cliente::query()
            ->withCount(['orders' => fn ($orders) => $orders->real()])
            ->withSum(['orders' => fn ($orders) => $orders->real()], 'precio_total')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', $like)->orWhere('apellidos', 'like', $like)
                ->orWhere('documento_identidad', 'like', $like)->orWhere('email', 'like', $like)->orWhere('cel', 'like', $like)))
            ->latest('id')
            ->paginate(25, ['*'], 'page')
            ->withQueryString();

        $accounts = CustomerAccount::query()
            ->withCount('orders')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', $like)->orWhere('apellidos', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like)))
            ->latest('id')
            ->paginate(25, ['*'], 'page')
            ->withQueryString();

        // «Pedidos» de la cuenta: los suyos más los de invitado hechos con su mismo correo (sin distinguir mayúsculas).
        if ($tab === 'cuentas') {
            $accounts->getCollection()->each(fn (CustomerAccount $account) => $account->orders_count += $account->guestOrdersQuery()->count());
        }

        return view('admin.clientes.index', [
            'tab' => $tab,
            'search' => $search,
            'buyers' => $tab === 'compradores' ? $buyers : null,
            'accounts' => $tab === 'cuentas' ? $accounts : null,
            'buyerCount' => Cliente::query()->count(),
            'accountCount' => CustomerAccount::query()->count(),
        ]);
    }

    /** Reenvía a una cuenta web el enlace para verificar su correo (el mismo que recibe al registrarse). */
    public function resendVerification(CustomerAccount $account): RedirectResponse
    {
        if ($account->hasVerifiedEmail()) {
            return back()->with('status', "El correo {$account->email} ya está verificado.");
        }

        $account->sendEmailVerificationNotification();

        return back()->with('status', "Enviamos un nuevo enlace de verificación a {$account->email}.");
    }

    /** Marca (o desmarca) como prueba o interno todos los pedidos de un cliente de una vez. */
    public function markTest(Request $request, Cliente $cliente): RedirectResponse
    {
        $test = $request->boolean('is_test');
        $count = $cliente->orders()->update([
            'is_test' => $test,
            'test_note' => $test ? mb_substr(trim((string) $request->input('note')), 0, 160) ?: null : null,
            'test_marked_at' => $test ? now() : null,
        ]);

        return back()->with('status', $test ? "Marcamos {$count} pedido(s) como prueba o interno: ya no cuentan en los reportes." : "{$count} pedido(s) vuelven a contar en los reportes.");
    }

    public function show(Cliente $cliente): View
    {
        $orders = $cliente->orders()->with('statusOrder')->latest('id')->get();
        $real = $orders->reject(fn ($order) => $order->is_test);

        return view('admin.clientes.show', [
            'cliente' => $cliente->load(['tipoDocumento']),
            'orders' => $orders,
            'total' => (float) $real->sum('precio_total'),
            'realCount' => $real->count(),
            'account' => $cliente->email ? CustomerAccount::query()->where('email', $cliente->email)->first() : null,
        ]);
    }
}
