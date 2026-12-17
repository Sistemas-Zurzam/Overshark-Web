<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\PaymentGateway;
use App\Services\Payments\CulqiGateway;
use App\Services\Payments\MercadoPagoGateway;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $gateways = PaymentGateway::query()->get()
            ->sortBy(fn (PaymentGateway $gateway) => array_search($gateway->provider, PaymentGateway::PROVIDERS, true))
            ->values();

        return view('admin.pasarelas-pago.index', compact('gateways'));
    }

    public function update(Request $request, PaymentGateway $gateway)
    {
        $keys = match ($gateway->provider) {
            'culqi' => ['public_key', 'secret_key'],
            'mercadopago' => ['public_key', 'access_token', 'client_id', 'client_secret', 'webhook_secret'],
            'izipay' => ['shop_id', 'password', 'public_key', 'hmac_key'],
        };
        $validated = $request->validate([
            'environment' => ['required', Rule::in(['test', 'production'])],
            'enabled' => ['nullable', 'boolean'],
            ...collect($keys)->mapWithKeys(fn ($key) => ["credentials.$key" => ['nullable', 'string', 'max:4096']])->all(),
        ]);

        $credentials = $gateway->credentials ?? [];
        foreach ($keys as $key) {
            $value = trim((string) data_get($validated, "credentials.$key", ''));
            if ($value !== '') {
                $credentials[$key] = $value;
            }
        }

        $gateway->credentials = $credentials;
        $gateway->environment = $validated['environment'];
        $gateway->enabled = (bool) ($validated['enabled'] ?? false);
        if ($gateway->enabled && ! $gateway->isConfigured()) {
            return back()->withInput()->withErrors(['credentials' => 'Para activar '.$gateway->label().' falta: '.implode(', ', $gateway->missingCredentials()).'.']);
        }

        // Mercado Pago y Culqi: antes de mostrarlos en la tienda se comprueba que las llaves funcionen en el ambiente elegido.
        $check = $this->checkCredentials($gateway);
        if ($check && ! $check['ok'] && $check['definitive'] && $gateway->enabled) {
            return back()->withInput()->withErrors(['credentials' => $check['message']]);
        }
        $gateway->save();

        $saved = back()->with('status', $gateway->label().' guardado.'.($check && $check['ok'] ? ' '.$check['message'] : ''));

        return $check && ! $check['ok'] ? $saved->withErrors(['credentials' => $check['message']]) : $saved;
    }

    /** Prueba la conexión con la pasarela usando las credenciales guardadas (sin cambiarlas). */
    public function test(PaymentGateway $gateway)
    {
        abort_unless(in_array($gateway->provider, ['culqi', 'mercadopago'], true), 404);

        $check = $this->checkCredentials($gateway);
        if (! $check) {
            return back()->withErrors(['credentials' => $gateway->provider === 'culqi' ? 'Guarda primero las llaves de Culqi.' : 'Guarda primero el Access Token de Mercado Pago.']);
        }

        return $check['ok'] ? back()->with('status', $check['message']) : back()->withErrors(['credentials' => $check['message']]);
    }

    /** Culqi en Pruebas: lo muestra en la tienda solo en esta sesión del navegador, durante 2 horas. */
    public function preview(PaymentGateway $gateway)
    {
        abort_unless($gateway->isTestOnly(), 404);
        CulqiGateway::startPreview();

        return redirect()->route('web.home');
    }

    /** @return array{ok: bool, definitive: bool, message: string}|null null si faltan llaves o la pasarela no se comprueba */
    private function checkCredentials(PaymentGateway $gateway): ?array
    {
        return match (true) {
            $gateway->provider === 'mercadopago' && (bool) $gateway->credential('access_token') => app(MercadoPagoGateway::class)
                ->checkCredentials($gateway->credential('access_token'), $gateway->environment, $gateway->credential('public_key')),
            $gateway->provider === 'culqi' && (bool) $gateway->credential('secret_key') => app(CulqiGateway::class)
                ->checkCredentials($gateway->credential('secret_key'), $gateway->environment, $gateway->credential('public_key')),
            default => null,
        };
    }

    public function clear(Request $request, PaymentGateway $gateway)
    {
        $gateway->update(['enabled' => false, 'credentials' => []]);

        return back()->with('status', 'Credenciales eliminadas y pasarela desactivada.');
    }
}
