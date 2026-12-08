<?php

namespace Sites\Services;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Allocations\CreatesAllocations;
use Pterodactyl\Contracts\Allocations\SetsPrimaryAllocations;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Sites\Models\LocalLimit;

/**
 * Локальный порт: аллокация на внутреннем IP ноды (сеть Docker), снаружи недоступна —
 * сайт открывается только через nginx. Выдаётся кнопкой и становится основной;
 * у сервера таких может быть не больше лимита (вкладка «Сайты» в админке сервера).
 * Лимит аллокаций самой панели на них не распространяется.
 */
class LocalAllocations
{
    public function __construct(private CreatesAllocations $creates, private SetsPrimaryAllocations $primary)
    {
    }

    public function ip(): string
    {
        return trim((string) Extensions::settings('sites')->get('local_ip', '172.25.0.1'));
    }

    /** @return array{0: int, 1: int} */
    public function portRange(): array
    {
        $range = (string) Extensions::settings('sites')->get('local_ports', '40000-40999');
        if (!preg_match('/^\s*(\d{4,5})\s*-\s*(\d{4,5})\s*$/', $range, $m) || (int) $m[1] > (int) $m[2]) {
            return [40000, 40999];
        }

        return [max(1026, (int) $m[1]), min(65535, (int) $m[2])];
    }

    public function defaultLimit(): int
    {
        return max(0, (int) Extensions::settings('sites')->get('local_default_limit', 1));
    }

    public function limit(Server $server): int
    {
        return LocalLimit::query()->where('server_id', $server->id)->value('local_limit') ?? $this->defaultLimit();
    }

    /** null — вернуть лимит по умолчанию */
    public function setLimit(Server $server, ?int $limit): void
    {
        if ($limit === null) {
            LocalLimit::query()->where('server_id', $server->id)->delete();

            return;
        }
        LocalLimit::query()->updateOrCreate(['server_id' => $server->id], ['local_limit' => $limit]);
    }

    public function used(Server $server): int
    {
        return $server->allocations()->where('ip', $this->ip())->count();
    }

    public function isLocal(Allocation $allocation): bool
    {
        return $allocation->ip === $this->ip();
    }

    /** Выдаёт серверу локальный порт (свободный из уже созданных или новый) и делает его основным. */
    public function claim(Server $server): Allocation
    {
        $ip = $this->ip();
        throw_unless(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE),
            DisplayException::class, 'Локальный IP в настройках расширения не задан или не приватный.');

        $allocation = DB::transaction(function () use ($server, $ip): Allocation {
            Server::query()->whereKey($server->id)->lockForUpdate()->first();
            $limit = $this->limit($server);
            throw_if($this->used($server) >= $limit, DisplayException::class,
                $limit === 0 ? 'Локальные порты для этого сервера не разрешены.' : "Достигнут лимит локальных портов: $limit.");

            [$from, $to] = $this->portRange();
            $free = Allocation::query()->where('node_id', $server->node_id)->where('ip', $ip)->whereNull('server_id')
                ->whereBetween('port', [$from, $to])->orderBy('port')->lockForUpdate()->first();
            if ($free === null) {
                $taken = Allocation::query()->where('node_id', $server->node_id)->where('ip', $ip)
                    ->whereBetween('port', [$from, $to])->pluck('port')->flip();
                $port = null;
                for ($p = $from; $p <= $to; $p++) {
                    if (!$taken->has($p)) {
                        $port = $p;
                        break;
                    }
                }
                throw_if($port === null, DisplayException::class, "Свободных локальных портов в диапазоне $from-$to нет.");
                $this->creates->create($server->node, ['allocation_ip' => $ip, 'allocation_ports' => [(string) $port]]);
                $free = Allocation::query()->where('node_id', $server->node_id)->where('ip', $ip)->where('port', $port)->firstOrFail();
            }
            $free->forceFill(['server_id' => $server->id, 'notes' => 'Локальный порт (Сайты)'])->save();

            return $free;
        });

        return $this->primary->setPrimary($server->refresh(), $allocation);
    }
}
