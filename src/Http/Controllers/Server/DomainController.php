<?php

namespace Sites\Http\Controllers\Server;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Endpoint;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Sites\Jobs\IssueServerCertificate;
use Sites\Models\ServerDomain;
use Sites\Models\Site;
use Sites\Services\DnsVerifier;
use Sites\Services\DomainRules;
use Sites\Services\LocalAllocations;
use Sites\Services\SiteHelper;
use Sites\Services\SiteHelperException;

/**
 * Вкладка «Домен» сервера с тегом WebSite: свой домен -> проверка DNS -> сертификат -> HTTP/HTTPS.
 * Итоговые URL: /api/client/servers/{server}/extensions/sites/domain...
 */
class DomainController
{
    public function __construct(private SiteHelper $helper, private DnsVerifier $dns, private LocalAllocations $local)
    {
    }

    private static function authorize(Request $request, Server $server): void
    {
        abort_unless($request->user()->can('ext.sites.domain', $server), 403, 'Нет права «Домен сайта».');
        abort_unless(in_array('website', array_map('mb_strtolower', $server->egg?->tagSlugs() ?? []), true), 404);
    }

    /** Аллокация, на которой слушает сайт: выбранная или основная. */
    private function siteAllocation(Server $server, ?ServerDomain $record): Allocation
    {
        $chosen = $record?->allocation_id ? $server->allocations()->whereKey($record->allocation_id)->first() : null;

        return $chosen ?? $this->dns->primaryAllocation($server);
    }

    private function upstream(Server $server, ?ServerDomain $record): string
    {
        $allocation = $this->siteAllocation($server, $record);

        return "{$allocation->ip}:{$allocation->port}";
    }

    private function payload(Server $server, ?ServerDomain $record): JsonResponse
    {
        $allocation = $this->siteAllocation($server, $record);

        return new JsonResponse(['data' => [
            'domain' => $record?->toApi(),
            'allocation' => ['id' => $allocation->id, 'ip' => $allocation->ip, 'alias' => $allocation->ip_alias, 'port' => $allocation->port],
            'allocations' => $server->allocations()->orderBy('port')->get()->map(fn (Allocation $a) => [
                'id' => $a->id, 'ip' => $a->ip, 'alias' => $a->ip_alias, 'port' => $a->port, 'is_default' => $a->id === $server->allocation_id,
                'public' => (bool) filter_var($a->ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE),
                'local' => $this->local->isLocal($a),
            ])->values(),
            'local' => ['ip' => $this->local->ip(), 'used' => $this->local->used($server), 'limit' => $this->local->limit($server)],
            'expected_ips' => $this->dns->expectedIps($this->dns->primaryAllocation($server)),
            'le_supported' => $this->helperLeSupported(),
        ]]);
    }

    private function helperLeSupported(): bool
    {
        try {
            return (bool) ($this->helper->call('caps')['le_supported'] ?? false);
        } catch (SiteHelperException) {
            return false;
        }
    }

    private function record(Server $server): ?ServerDomain
    {
        return ServerDomain::query()->where('server_id', $server->id)->first();
    }

    private function requireVerified(Server $server): ServerDomain
    {
        $record = $this->record($server);
        abort_if($record === null, 409, 'Сначала укажите домен.');
        abort_if($record->verified_at === null, 409, 'Сначала проверьте DNS домена.');

        return $record;
    }

    private function args(Server $server, ServerDomain $record, array $extra = []): array
    {
        return ['key' => $server->uuid, 'domain' => $record->domain] + $extra;
    }

    #[Endpoint('Get server domain')]
    public function show(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $record = $this->record($server);
        if ($record?->verified_at !== null) {
            try {
                $info = $this->helper->call('proxy-info', $this->args($server, $record));
                // основная аллокация сменилась — переводим nginx на новый адрес
                if (($info['upstream'] ?? null) !== $this->upstream($server, $record)) {
                    $info = $this->helper->call('proxy-set', $this->args($server, $record, ['upstream' => $this->upstream($server, $record)]));
                }
                $record->fillFromHelper($info);
                $record->save();
            } catch (SiteHelperException $e) {
                $record->last_error = $e->getMessage();
            }
        }

        return $this->payload($server, $record);
    }

    #[Endpoint('Set server domain', 'Sets (or replaces) the domain; it must then be verified.')]
    public function store(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $domain = DomainRules::normalize((string) $request->input('domain'));
        if (!preg_match(DomainRules::PATTERN, $domain)) {
            throw ValidationException::withMessages(['domain' => 'Некорректный домен.']);
        }
        $allocationId = $request->integer('allocation_id') ?: null;
        abort_if($allocationId !== null && !$server->allocations()->whereKey($allocationId)->exists(), 422, 'Порт не принадлежит серверу.');
        $record = $this->record($server);
        if ($record !== null && $record->domain === $domain) {
            return $this->allocation($request, $server);
        }
        $this->assertFree($server, $domain);
        if ($record !== null) {
            $this->helper->call('proxy-remove', ['key' => $server->uuid]);
            $record->delete();
        }
        $record = ServerDomain::query()->create(['server_id' => $server->id, 'domain' => $domain, 'mode' => ServerDomain::MODE_HTTP, 'allocation_id' => $allocationId])->refresh();

        return $this->payload($server, $record);
    }

    #[Endpoint('Choose site port', 'Which allocation of the server the site listens on (null — primary).')]
    public function allocation(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $record = $this->record($server);
        abort_if($record === null, 409, 'Сначала укажите домен.');
        $allocationId = $request->integer('allocation_id') ?: null;
        abort_if($allocationId !== null && !$server->allocations()->whereKey($allocationId)->exists(), 422, 'Порт не принадлежит серверу.');
        $record->allocation_id = $allocationId;
        if ($record->verified_at !== null) {
            $record->fillFromHelper($this->helper->call('proxy-set', $this->args($server, $record, ['upstream' => $this->upstream($server, $record)])));
        }
        $record->save();

        return $this->payload($server, $record);
    }

    #[Endpoint('Get local port', 'Assigns a port on the node-local IP (reachable only through nginx) and makes it primary.')]
    public function localPort(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $this->local->claim($server);
        $server->refresh();
        $record = $this->record($server);
        if ($record !== null) {
            // сайт идёт за основной аллокацией — теперь это новый локальный порт
            $record->allocation_id = null;
            if ($record->verified_at !== null) {
                $record->fillFromHelper($this->helper->call('proxy-set', $this->args($server, $record, ['upstream' => $this->upstream($server, $record)])));
            }
            $record->save();
        }

        return $this->payload($server, $record);
    }

    private function assertFree(Server $server, string $domain): void
    {
        $taken = ServerDomain::query()->where('domain', $domain)->where('server_id', '!=', $server->id)->whereNotNull('verified_at')->exists()
            || Site::query()->where('domain', $domain)->exists()
            || Site::query()->whereJsonContains('aliases', $domain)->exists();
        if ($taken) {
            throw ValidationException::withMessages(['domain' => "Домен $domain уже используется на этом сервере."]);
        }
        try {
            $this->helper->call('proxy-check', ['key' => $server->uuid, 'domain' => $domain]);
        } catch (SiteHelperException $e) {
            throw ValidationException::withMessages(['domain' => $e->getMessage()]);
        }
    }

    #[Endpoint('Verify server domain DNS')]
    public function verify(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $record = $this->record($server);
        abort_if($record === null, 409, 'Сначала укажите домен.');
        $check = $this->dns->check($record->domain, $this->dns->expectedIps($this->dns->primaryAllocation($server)));
        if (!$check['ok']) {
            $record->forceFill(['last_error' => $check['message']])->save();
            throw ValidationException::withMessages(['domain' => $check['message']]);
        }
        $this->assertFree($server, $record->domain);
        $info = $this->helper->call('proxy-set', $this->args($server, $record, ['upstream' => $this->upstream($server, $record)]));
        $record->fillFromHelper($info);
        $record->forceFill(['verified_at' => now(), 'verified_ips' => $check['a'], 'last_error' => null])->save();

        return $this->payload($server, $record);
    }

    #[Endpoint('Upload certificate', 'PEM certificate (with chain) and unencrypted PEM key, as text fields or files.')]
    public function certificate(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $record = $this->requireVerified($server);
        $request->validate([
            'cert' => ['required_without:cert_file', 'nullable', 'string', 'max:65536'],
            'key' => ['required_without:key_file', 'nullable', 'string', 'max:65536'],
            'cert_file' => ['nullable', 'file', 'max:64'],
            'key_file' => ['nullable', 'file', 'max:64'],
        ]);
        $cert = $request->file('cert_file')?->get() ?? (string) $request->input('cert');
        $key = $request->file('key_file')?->get() ?? (string) $request->input('key');
        try {
            $info = $this->helper->call('proxy-cert', $this->args($server, $record), json_encode(['cert' => $cert, 'key' => $key], JSON_THROW_ON_ERROR));
        } catch (SiteHelperException $e) {
            throw ValidationException::withMessages(['cert' => self::certError($e->getMessage())]);
        }
        $record->fillFromHelper($info);
        $record->forceFill(['last_error' => null])->save();

        return $this->payload($server, $record);
    }

    public static function certError(string $error): string
    {
        return match (true) {
            str_starts_with($error, 'certificate does not cover') => 'Сертификат выпущен не на этот домен: ' . $error,
            $error === 'private key does not match the certificate' => 'Ключ не подходит к сертификату.',
            $error === 'certificate has expired' => 'Срок действия сертификата истёк.',
            $error === 'certificate is not valid yet' => 'Сертификат ещё не начал действовать.',
            str_starts_with($error, 'certificate must be PEM'), $error === 'certificate is not a valid PEM X.509 certificate' => 'Сертификат должен быть в формате PEM (-----BEGIN CERTIFICATE-----).',
            str_starts_with($error, 'private key must be'), $error === 'private key is not a valid PEM key' => 'Ключ должен быть в формате PEM без пароля.',
            default => $error,
        };
    }

    #[Endpoint("Issue Let's Encrypt certificate")]
    public function letsencrypt(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $record = $this->requireVerified($server);
        abort_if($record->le_pending, 409, 'Сертификат уже выпускается.');
        abort_unless($this->helperLeSupported(), 409, "Let's Encrypt на этой ноде выключен — загрузите свой сертификат.");
        $record->forceFill(['le_pending' => true, 'last_error' => null])->save();
        IssueServerCertificate::dispatch($record->id);

        return $this->payload($server, $record->refresh());
    }

    #[Endpoint('Switch HTTP/HTTPS')]
    public function mode(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $mode = $request->validate(['mode' => ['required', 'in:http,https']])['mode'];
        $record = $this->requireVerified($server);
        if ($mode === ServerDomain::MODE_HTTPS) {
            abort_unless($record->certValid(), 409, 'Нужен действующий сертификат на этот домен.');
        }
        $info = $this->helper->call('proxy-mode', $this->args($server, $record, ['mode' => $mode, 'upstream' => $this->upstream($server, $record)]));
        $record->fillFromHelper($info);
        $record->last_error = null;
        $record->save();

        return $this->payload($server, $record);
    }

    #[Endpoint('Remove server domain')]
    public function destroy(Request $request, Server $server): JsonResponse
    {
        self::authorize($request, $server);
        $this->helper->call('proxy-remove', ['key' => $server->uuid]);
        ServerDomain::query()->where('server_id', $server->id)->delete();

        return $this->payload($server, null);
    }
}
