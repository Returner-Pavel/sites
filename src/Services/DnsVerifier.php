<?php

namespace Sites\Services;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

/**
 * Проверка, что имя реально указывает на ноду: все A-записи — на IP аллокации
 * (или на дополнительные IP из настроек, например прокси), AAAA-записей нет —
 * у нод нет публичного IPv6, и клиенты с IPv6 уйдут мимо.
 */
class DnsVerifier
{
    /** @return list<string> IP, на которые имя обязано указывать для этой аллокации */
    public function expectedIps(Allocation $allocation): array
    {
        $ips = [];
        if (filter_var($allocation->ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $ips[] = $allocation->ip;
        } else {
            // 0.0.0.0 / приватный адрес: берём публичный IP по FQDN ноды
            $ips = array_values(array_filter(gethostbynamel((string) $allocation->node?->fqdn) ?: [],
                fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)));
        }
        $extra = (string) Extensions::settings('sites')->get('extra_ips', '');
        foreach (preg_split('/[\s,;]+/', $extra, -1, PREG_SPLIT_NO_EMPTY) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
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
        if ($a === []) {
            return $result + ['message' => "У $name нет A-записи. Добавьте A-запись на " . implode(' или ', $expected) . '.'];
        }
        $wrong = array_values(array_diff($a, $expected));
        if ($wrong !== []) {
            return $result + ['message' => "$name указывает на " . implode(', ', $wrong) . ', а должен на ' . implode(' или ', $expected) . '.'];
        }
        if ($aaaa !== []) {
            return $result + ['message' => "У $name есть AAAA-запись (" . implode(', ', $aaaa) . '): у ноды нет публичного IPv6, удалите её.'];
        }

        return ['ok' => true, 'a' => $a, 'aaaa' => [], 'expected' => $expected, 'message' => "$name указывает на " . implode(', ', $a) . '.'];
    }

    /** @return list<string> */
    private function records(string $name, int $type, string $field): array
    {
        // dns_get_record ходит в системный резолвер; кэш резолвера может держать старую запись до TTL
        $records = @dns_get_record($name . '.', $type) ?: [];
        $out = array_map(fn ($r) => (string) $r[$field], array_filter($records, fn ($r) => isset($r[$field])));
        sort($out);

        return array_values(array_unique($out));
    }
}
