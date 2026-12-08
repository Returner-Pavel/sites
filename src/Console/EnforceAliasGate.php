<?php

namespace Sites\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Sites\Models\AliasCheck;
use Sites\Services\AliasGate;
use Throwable;

/**
 * Кнопки питания в консоли идут через websocket прямо в Wings, мимо API панели.
 * Раз в минуту: сервер с непроверенным именем, который ЗАПУСТИЛИ (был выключен, стал работать),
 * останавливается. Уже работавший до смены имени не трогаем — блокируется только новый запуск.
 */
class EnforceAliasGate extends Command
{
    protected $signature = 'sites:enforce-aliases';

    protected $description = 'Stop servers that were started while an allocation name is unverified.';

    public function handle(ReadsServerState $states, SendsServerPower $power): int
    {
        $allocations = Allocation::query()->with('node')->whereNotNull('server_id')->whereNotNull('ip_alias')->where('ip_alias', '!=', '')->get();
        $checks = AliasCheck::query()->whereIn('allocation_id', $allocations->modelKeys())->get()->keyBy('allocation_id');
        $serverIds = $allocations->reject(fn (Allocation $a) => AliasGate::isVerified($a, $checks->get($a->id)))->pluck('server_id')->unique();

        foreach (Server::query()->whereIn('id', $serverIds)->get() as $server) {
            $key = "ext:sites:gate-state:{$server->id}";
            try {
                $state = $states->read($server)->state;
            } catch (Throwable $e) {
                continue; // нода недоступна — решим в следующий раз
            }
            $previous = Cache::get($key);
            Cache::put($key, $state, now()->addDay());
            if (in_array($previous, ['offline', 'stopping'], true) && in_array($state, ['starting', 'running'], true)) {
                Log::notice('sites: stopping server started with an unverified allocation name', ['server' => $server->uuid]);
                $this->warn("stop {$server->uuid}");
                try {
                    $power->send($server, 'stop');
                } catch (Throwable $e) {
                    Log::warning('sites: failed to stop server', ['server' => $server->uuid, 'error' => $e->getMessage()]);
                }
            }
        }

        return self::SUCCESS;
    }
}
