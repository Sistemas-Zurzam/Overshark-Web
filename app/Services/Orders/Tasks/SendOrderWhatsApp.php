<?php

namespace App\Services\Orders\Tasks;

use App\Models\Admin\IntegrationSetting;
use App\Models\Admin\Order;
use App\Models\Admin\OrderTask;
use App\Services\Tracking\ServerEvents;
use Illuminate\Support\Facades\Http;

/**
 * Avisa por WhatsApp (API de la nube de Meta) que el pedido quedó confirmado, solo a la clienta que NO dejó correo:
 * con correo, la confirmación ya le llega por SendOrderEmail y no se le escribe por WhatsApp. Usa una plantilla de
 * utilidad aprobada por Meta con 3 variables: {{1}} nombre, {{2}} número de pedido, {{3}} total. Un fallo del servidor
 * de Meta reintenta por la cola; un rechazo (número inválido, plantilla no aprobada) queda como fallido para revisarlo.
 */
class SendOrderWhatsApp implements OrderTaskHandler
{
    private const URL = 'https://graph.facebook.com/v21.0/%s/messages';

    public function handle(Order $order): array
    {
        if (filled($order->email)) {
            return ['status' => OrderTask::SKIPPED, 'message' => 'La clienta dejó correo: la confirmación se le envió por correo, no por WhatsApp.'];
        }

        $setting = IntegrationSetting::for('whatsapp');
        $phoneId = trim((string) $setting->value('phone_number_id'));
        $token = trim((string) $setting->value('access_token'));
        $template = trim((string) $setting->value('template'));
        if (! $setting->enabled || $phoneId === '' || $token === '' || $template === '') {
            return ['status' => OrderTask::SKIPPED, 'message' => 'WhatsApp no está configurado (Admin → Integraciones → WhatsApp).'];
        }

        $phone = ServerEvents::phoneDigits($order->cliente_cel);
        if (! $phone || strlen($phone) < 11) {
            return ['status' => OrderTask::SKIPPED, 'message' => 'El pedido no tiene un celular válido para WhatsApp.'];
        }

        $response = Http::acceptJson()->connectTimeout(5)->timeout(15)->withToken($token)->post(sprintf(self::URL, $phoneId), [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => trim((string) $setting->value('language', 'es'))],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $text) => ['type' => 'text', 'text' => $text], [
                        trim((string) $order->cliente_name) ?: 'cliente',
                        $order->displayNumber(),
                        'S/ '.number_format((float) $order->precio_total, 2),
                    ]),
                ]],
            ],
        ]);

        if ($response->serverError() || $response->status() === 429) {
            $response->throw(); // la cola lo reintenta
        }
        if ($response->failed()) {
            return ['status' => OrderTask::FAILED, 'message' => 'WhatsApp rechazó el mensaje: '.mb_substr((string) data_get($response->json(), 'error.message', $response->body()), 0, 300)];
        }

        return ['status' => OrderTask::DONE, 'message' => "WhatsApp de confirmación enviado al {$phone}.", 'data' => ['message_id' => data_get($response->json(), 'messages.0.id')]];
    }
}
