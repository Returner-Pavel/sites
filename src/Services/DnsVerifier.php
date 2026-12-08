<?php

namespace Sites\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * Проверяет, что DNS-имя указывает на публичные IP аллокации (или дополнительные IP).
 * Поддерживаются как A, так и AAAA-записи; неподтверждённые записи не допускаются.
 */
class DnsVerifier
{
    /** @return list<string> публичные IP, на которые имя может указывать для этой аллокации */
    public function expectedIps(Allocation $allocation): array
    {
        $ips = [];
        foreach ([FILTER_FLAG_IPV4, FILTER_FLAG_IPV6] as $family) {
            if (filter_var($allocation->ip, FILTER_VALIDATE_IP, $family | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $ips[] = $allocation->ip;
            }
        }

        if ($ips === []) {
            // Для приватного/неопределённого IP получаем публичные A и AAAA ноды.
            $records = @dns_get_record(rtrim((string) $allocation->node?->fqdn, '.') . '.', DNS_A | DNS_AAAA) ?: [];
            foreach ($records as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    $ips[] = $ip;
                }
            }
        }

        $extra = (string) Extensions::settings('sites')->get('extra_ips', '');
        foreach (preg_split('/[\s,;]+/', $extra, -1, PREG_SPLIT_NO_EMPTY) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                $ips[] = $ip;
            }
        }

        return array_values(array_unique($ips));
    }

    public function primaryAllocation(Server $server): Allocation
    {
        $allocation = $server->allocation;
        abort_if($allocation === null, 409, 'У сервера нет основной аллокации.');

        return $allocation;
    }

    /**
     * @return array{ok: bool, a: list<string>, aaaa: list<string>, expected: list<string>, message: string}
     */
    public function check(string $name, array $expected): array
    {
        $a = $this->records($name, DNS_A, 'ip');
        $aaaa = $this->records($name, DNS_AAAA, 'ipv6');
        $result = ['ok' => false, 'a' => $a, 'aaaa' => $aaaa, 'expected' => $expected];
        if ($expected === []) {
            return $result + ['message' => 'Не удалось определить IP ноды.'];
        }

        $expectedV4 = array_values(array_filter($expected, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)));
        $expectedV6 = array_values(array_filter($expected, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)));
        if ($a === [] && $aaaa === []) {
            $instructions = [];
            if ($expectedV4 !== []) {
                $instructions[] = 'A на ' . implode(' или ', $expectedV4);
            }
            if ($expectedV6 !== []) {
                $instructions[] = 'AAAA на ' . implode(' или ', $expectedV6);
            }

            return $result + ['message' => "У $name нет A- или AAAA-записи. Добавьте " . implode(' и/или ', $instructions) . '.'];
        }

        $wrongA = array_values(array_diff($a, $expectedV4));
        if ($wrongA !== []) {
            return $result + ['message' => "$name имеет A-запись на " . implode(', ', $wrongA) . ', ожидается ' . ($expectedV4 ? implode(' или ', $expectedV4) : 'отсутствие A-записи') . '.'];
        }
        $wrongAaaa = array_values(array_diff($aaaa, $expectedV6));
        if ($wrongAaaa !== []) {
            return $result + ['message' => "$name имеет AAAA-запись на " . implode(', ', $wrongAaaa) . ', ожидается ' . ($expectedV6 ? implode(' или ', $expectedV6) : 'отсутствие AAAA-записи') . '.'];
        }

        $resolved = array_merge($a, $aaaa);

        return ['ok' => true, 'a' => $a, 'aaaa' => $aaaa, 'expected' => $expected, 'message' => "$name указывает на " . implode(', ', $resolved) . '.'];
    }

    /** @return list<string> */
    private function records(string $name, int $type, string $field): array
    {
        // dns_get_record ходит в системный резолвер; кэш может держать старую запись до TTL.
        $records = @dns_get_record(rtrim($name, '.') . '.', $type) ?: [];
        $out = array_map(fn ($r) => (string) $r[$field], array_filter($records, fn ($r) => isset($r[$field])));
        sort($out);

        return array_values(array_unique($out));
    }
}
