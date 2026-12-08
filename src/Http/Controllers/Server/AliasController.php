<?php

namespace Sites\Http\Controllers\Server;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Endpoint;
use Pterodactyl\Contracts\Allocations\UpdatesAllocations;
use Pterodactyl\Enum\Permissions;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Sites\Models\AliasCheck;
use Sites\Services\AliasGate;
use Sites\Services\DnsVerifier;
use Sites\Services\DomainRules;

/**
 * Имена (ip_alias) аллокаций сервера: смена только с проверкой DNS.
 * Итоговые URL: /api/client/servers/{server}/extensions/sites/aliases...
 */
class AliasController
{
    public function __construct(private DnsVerifier $dns)
    {
    }

    private function allocation(Server $server, int $id): Allocation
    {
        return $server->allocations()->with('node')->whereKey($id)->firstOrFail();
    }

    private function row(Allocation $allocation, ?AliasCheck $check): array
    {
        return [
            'id' => $allocation->id,
            'ip' => $allocation->ip,
            'port' => $allocation->port,
            'alias' => $allocation->ip_alias,
            'standard' => AliasGate::isStandard($allocation),
            'verified' => AliasGate::isVerified($allocation, $check),
            'verified_at' => $check?->verified_at?->toAtomString(),
            'source' => $check?->source,
            'is_default' => $allocation->id === $allocation->server?->allocation_id,
            'expected_ips' => $this->dns->expectedIps($allocation),
        ];
    }

    #[Endpoint('List allocation names')]
    public function index(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can(Permissions::AllocationRead->value, $server), 403);
        $allocations = $server->allocations()->with(['node', 'server'])->orderBy('port')->get();
        $checks = AliasCheck::query()->whereIn('allocation_id', $allocations->modelKeys())->get()->keyBy('allocation_id');

        return new JsonResponse(['data' => [
            'allocations' => $allocations->map(fn (Allocation $a) => $this->row($a, $checks->get($a->id)))->values(),
            'can_update' => $request->user()->can(Permissions::AllocationUpdate->value, $server),
        ]]);
    }

    #[Endpoint('Start gate', 'Why the server cannot be started, if it cannot.')]
    public function gate(Request $request, Server $server, AliasGate $gate): JsonResponse
    {
        return new JsonResponse(['data' => ['blocked' => $gate->blockReason($server)]]);
    }

    #[Endpoint('Set allocation name', 'Checks that the name resolves to the node, then saves it. An empty name resets to the IP.')]
    public function update(Request $request, Server $server, int $allocation, UpdatesAllocations $updates): JsonResponse
    {
        abort_unless($request->user()->can(Permissions::AllocationUpdate->value, $server), 403);
        $allocation = $this->allocation($server, $allocation);
        $alias = DomainRules::normalize((string) $request->input('alias', ''));

        if ($alias === '' || $alias === mb_strtolower((string) $allocation->node?->fqdn)) {
            $updates->update($allocation, $alias === '' ? null : $alias);
            AliasCheck::query()->where('allocation_id', $allocation->id)->delete();

            return $this->single($allocation->refresh());
        }
        if (!preg_match(DomainRules::PATTERN, $alias)) {
            throw ValidationException::withMessages(['alias' => 'Некорректное имя: нужен домен вида play.example.ru.']);
        }
        $this->verifyOrFail($allocation, $alias);
        $updates->update($allocation, $alias);

        return $this->single($allocation->refresh());
    }

    #[Endpoint('Verify current allocation name')]
    public function verify(Request $request, Server $server, int $allocation): JsonResponse
    {
        abort_unless($request->user()->can(Permissions::AllocationUpdate->value, $server), 403);
        $allocation = $this->allocation($server, $allocation);
        if (!AliasGate::isStandard($allocation)) {
            $this->verifyOrFail($allocation, mb_strtolower(trim((string) $allocation->ip_alias)));
        }

        return $this->single($allocation);
    }

    private function verifyOrFail(Allocation $allocation, string $alias): void
    {
        $check = $this->dns->check($alias, $this->dns->expectedIps($allocation));
        if (!$check['ok']) {
            throw ValidationException::withMessages(['alias' => $check['message']]);
        }
        AliasCheck::query()->updateOrCreate(['allocation_id' => $allocation->id], [
            'alias' => $alias, 'source' => 'verified', 'resolved_ips' => array_merge($check['a'], $check['aaaa']), 'verified_at' => now(),
        ]);
    }

    private function single(Allocation $allocation): JsonResponse
    {
        $allocation->loadMissing(['node', 'server']);

        return new JsonResponse(['data' => $this->row($allocation, AliasCheck::query()->where('allocation_id', $allocation->id)->first())]);
    }
}
