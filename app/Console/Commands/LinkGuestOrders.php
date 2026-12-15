<?php

namespace App\Console\Commands;

use App\Models\CustomerAccount;
use Illuminate\Console\Command;

/**
 * Pasa a cada cuenta web (con el correo verificado) los pedidos que hizo como invitado con ese mismo correo,
 * sin distinguir mayúsculas. Las cuentas sin verificar no se tocan: no se puede mostrar un pedido a quien no probó
 * que el correo es suyo. Con --dry solo cuenta.
 */
class LinkGuestOrders extends Command
{
    protected $signature = 'clientes:enlazar-pedidos {--dry : Solo muestra cuántos pedidos se enlazarían}';

    protected $description = 'Enlaza a cada cuenta web verificada los pedidos de invitado hechos con su mismo correo';

    public function handle(): int
    {
        $total = 0;

        CustomerAccount::query()->whereNotNull('email_verified_at')->orderBy('id')->each(function (CustomerAccount $account) use (&$total) {
            $count = $this->option('dry') ? $account->guestOrdersQuery()->count() : $account->adoptGuestOrders();
            if ($count > 0) {
                $this->line("{$account->email}: {$count}");
                $total += $count;
            }
        });

        $this->info(($this->option('dry') ? 'Se enlazarían ' : 'Enlazados ').$total.' pedidos.');

        return self::SUCCESS;
    }
}
