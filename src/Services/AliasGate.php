<?php

namespace Sites\Services;

use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Sites\Models\AliasCheck;

/**
 * Имя аллокации (ip_alias), сменённое на своё и не прошедшее проверку DNS, блокирует запуск сервера.
 * Без проверки допустимы: пустое имя (IP) и FQDN самой ноды.
 */
class AliasGate
{
    public static function isStandard(Allocation $allocation): bool
    {
        $alias = mb_strtolower(trim((string) $allocation->ip_alias));

        return $alias === '' || $alias === mb_strtolower((string) $allocation->node?->fqdn);
    }

    public static function isVerified(Allocation $allocation, ?AliasCheck $check): bool
    {
        return self::isStandard($allocation)
            || ($check !== null && $check->alias === mb_strtolower(trim((string) $allocation->ip_alias)));
    }

    /** @return list<string> непроверенные имена аллокаций сервера */
    public function unverified(Server $server): array
    {
        $allocations = $server->allocations()->with('node')->get();
        $checks = AliasCheck::query()->whereIn('allocation_id', $allocations->modelKeys())->get()->keyBy('allocation_id');
        $out = [];
        foreach ($allocations as $allocation) {
            if (!self::isVerified($allocation, $checks->get($allocation->id))) {
                $out[] = "{$allocation->ip_alias}:{$allocation->port}";
            }
        }

        return $out;
    }

    public function blockReason(Server $server): ?string
    {
        $names = $this->unverified($server);

        return $names === [] ? null
            : 'Запуск заблокирован: имя ' . implode(', ', $names) . ' не проверено. Проверьте его на вкладке «Сеть».';
    }
}
