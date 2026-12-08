<?php

namespace Sites\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Knuckles\Scribe\Attributes\Endpoint;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Sites\Models\LocalLimit;
use Sites\Services\LocalAllocations;

/** Вкладка «Сайты» в админке сервера: лимит локальных портов. */
class LocalLimitController
{
    public function __construct(private LocalAllocations $local)
    {
    }

    private function payload(Server $server): JsonResponse
    {
        $allocations = $server->allocations()->where('ip', $this->local->ip())->orderBy('port')->get();

        return new JsonResponse(['data' => [
            'ip' => $this->local->ip(),
            'limit' => $this->local->limit($server),
            'default_limit' => $this->local->defaultLimit(),
            'custom' => LocalLimit::query()->where('server_id', $server->id)->exists(),
            'used' => $allocations->count(),
            'allocations' => $allocations->map(fn (Allocation $a) => [
                'id' => $a->id, 'ip' => $a->ip, 'port' => $a->port, 'is_default' => $a->id === $server->allocation_id,
            ])->values(),
            'website' => in_array('website', array_map('mb_strtolower', $server->egg?->tagSlugs() ?? []), true),
        ]]);
    }

    #[Endpoint('Get local port limit')]
    public function show(int $serverId): JsonResponse
    {
        return $this->payload(Server::query()->findOrFail($serverId));
    }

    #[Endpoint('Set local port limit', 'limit: 0-100, or null to use the extension default.')]
    public function update(Request $request, int $serverId): JsonResponse
    {
        $server = Server::query()->findOrFail($serverId);
        $data = $request->validate(['limit' => ['present', 'nullable', 'integer', 'min:0', 'max:100']]);
        $this->local->setLimit($server, $data['limit'] === null ? null : (int) $data['limit']);

        return $this->payload($server->refresh());
    }
}
