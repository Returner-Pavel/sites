<?php

namespace Sites\Services;

use Illuminate\Support\Facades\Log;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Server;
use Throwable;

/** Обёртка core-действия питания: start/restart отклоняются, пока у сервера есть непроверенное имя. */
class GatedServerPower implements SendsServerPower
{
    public function __construct(private SendsServerPower $inner, private AliasGate $gate)
    {
    }

    public function send(Server $server, string $signal): void
    {
        if (in_array($signal, ['start', 'restart'], true)) {
            try {
                $reason = $this->gate->blockReason($server);
            } catch (Throwable $e) {
                // ошибка самой проверки не должна ломать управление серверами
                Log::warning('sites: alias gate check failed', ['server' => $server->uuid, 'error' => $e->getMessage()]);
                $reason = null;
            }
            if ($reason !== null) {
                throw new DisplayException($reason);
            }
        }

        $this->inner->send($server, $signal);
    }
}
