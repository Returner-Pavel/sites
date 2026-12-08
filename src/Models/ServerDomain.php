<?php

namespace Sites\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pterodactyl\Models\Server;

/**
 * @property int $id
 * @property int $server_id
 * @property string $domain
 * @property \Illuminate\Support\Carbon|null $verified_at
 * @property list<string>|null $verified_ips
 * @property string $mode
 * @property string $cert
 * @property bool $le_pending
 * @property list<string>|null $cert_names
 * @property \Illuminate\Support\Carbon|null $cert_not_after
 * @property int|null $allocation_id
 * @property string|null $upstream
 * @property string|null $last_error
 */
class ServerDomain extends Model
{
    public const MODE_HTTP = 'http';
    public const MODE_HTTPS = 'https';

    protected $table = 'ext_sites_server_domains';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    /** Из хелпера, не хранится: http-режим без nginx возможен только для публичного адреса. */
    public bool $direct = true;

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'verified_ips' => 'array',
            'cert_names' => 'array',
            'cert_not_after' => 'datetime',
            'le_pending' => 'boolean',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function certValid(): bool
    {
        return $this->cert !== 'none' && $this->cert_not_after !== null && $this->cert_not_after->isFuture();
    }

    /** Данные хелпера (proxy-info) -> поля модели. */
    public function fillFromHelper(array $info): void
    {
        $this->cert = $info['cert'] ?: 'none';
        $this->cert_names = $info['cert_names'] ?? null;
        $this->cert_not_after = isset($info['cert_not_after']) ? \Illuminate\Support\Carbon::createFromTimestamp($info['cert_not_after']) : null;
        $this->mode = $info['mode'] ?? $this->mode;
        $this->upstream = $info['upstream'] ?? $this->upstream;
        $this->direct = (bool) ($info['direct'] ?? true);
    }

    public function toApi(): array
    {
        return [
            'domain' => $this->domain,
            'verified' => $this->verified_at !== null,
            'verified_at' => $this->verified_at?->toAtomString(),
            'verified_ips' => $this->verified_ips ?? [],
            'mode' => $this->mode,
            'cert' => $this->cert,
            'cert_names' => $this->cert_names ?? [],
            'cert_not_after' => $this->cert_not_after?->toAtomString(),
            'cert_valid' => $this->certValid(),
            'le_pending' => $this->le_pending,
            'upstream' => $this->upstream,
            'direct' => $this->direct,
            'allocation_id' => $this->allocation_id,
            'last_error' => $this->last_error,
        ];
    }
}
