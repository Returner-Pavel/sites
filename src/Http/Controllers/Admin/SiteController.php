<?php

namespace Sites\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Knuckles\Scribe\Attributes\Endpoint;
use Pterodactyl\Models\User;
use Sites\Jobs\IssueCertificate;
use Sites\Jobs\ProvisionSite;
use Sites\Models\Site;
use Sites\Services\DomainRules;
use Sites\Services\SiteHelper;
use Sites\Services\SiteHelperException;

class SiteController
{
    public function __construct(private SiteHelper $helper)
    {
    }

    #[Endpoint('List sites', 'Every site with its owner.')]
    public function index(): JsonResponse
    {
        $sites = Site::query()->with('user')->orderBy('domain')->get();

        return new JsonResponse(['data' => $sites->map(fn (Site $s) => $s->toApi(true))]);
    }

    #[Endpoint('Search users', 'Owner picker: users matching a username or e-mail.')]
    public function users(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('query', ''));
        $users = User::query()
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('username', 'like', "%$q%")->orWhere('email', 'like', "%$q%")))
            ->orderBy('username')->limit(50)->get(['id', 'username', 'email']);

        return new JsonResponse(['data' => $users]);
    }

    #[Endpoint('Create site')]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253'],
            'aliases' => ['array', 'max:10'],
            'aliases.*' => ['string', 'max:253'],
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'ssl' => ['boolean'],
        ]);
        $domain = DomainRules::normalize($data['domain']);
        $aliases = DomainRules::normalizeAliases($data['aliases'] ?? [], $domain);
        DomainRules::assertFree($domain, $aliases);

        $site = Site::query()->create(['domain' => $domain, 'aliases' => $aliases, 'user_id' => $data['user_id']]);
        ProvisionSite::dispatch($site->id, (bool) ($data['ssl'] ?? true));

        return new JsonResponse(['data' => $site->refresh()->load('user')->toApi(true)], 201);
    }

    #[Endpoint('Update site', 'Change owner and/or aliases.')]
    public function update(Request $request, Site $site): JsonResponse
    {
        $data = $request->validate([
            'aliases' => ['sometimes', 'array', 'max:10'],
            'aliases.*' => ['string', 'max:253'],
            'user_id' => ['sometimes', 'integer', 'exists:users,id'],
        ]);
        if (isset($data['user_id'])) {
            $site->user_id = $data['user_id'];
        }
        if (array_key_exists('aliases', $data)) {
            $aliases = DomainRules::normalizeAliases($data['aliases'], $site->domain);
            DomainRules::assertFree($site->domain, $aliases, $site);
            if ($aliases !== $site->aliases) {
                $site->aliases = $aliases;
                $site->save();
                ProvisionSite::dispatch($site->id, $site->ssl !== 'unavailable');
            }
        }
        $site->save();

        return new JsonResponse(['data' => $site->refresh()->load('user')->toApi(true)]);
    }

    #[Endpoint('Re-run provisioning')]
    public function provision(Site $site): JsonResponse
    {
        ProvisionSite::dispatch($site->id, false);

        return new JsonResponse(['data' => $site->refresh()->load('user')->toApi(true)]);
    }

    #[Endpoint('Issue certificate')]
    public function ssl(Site $site): JsonResponse
    {
        IssueCertificate::dispatch($site->id);

        return new JsonResponse(['data' => $site->refresh()->load('user')->toApi(true)]);
    }

    #[Endpoint('Suspend or unsuspend site')]
    public function suspend(Request $request, Site $site): JsonResponse
    {
        $suspend = (bool) $request->validate(['suspended' => ['required', 'boolean']])['suspended'];
        $site->fillFromHelper($this->helper->call($suspend ? 'suspend' : 'unsuspend', ['domain' => $site->domain]));
        $site->save();

        return new JsonResponse(['data' => $site->load('user')->toApi(true)]);
    }

    #[Endpoint('Delete site', 'Removes the vhost and system user; files are moved to the trash directory on the host.')]
    public function destroy(Site $site): Response
    {
        try {
            $this->helper->call('remove', ['domain' => $site->domain]);
        } catch (SiteHelperException $e) {
            // сайт мог так и не дойти до хоста (ошибка провижна) — тогда удалять там нечего
            if ($e->getMessage() !== 'unknown site') {
                throw $e;
            }
        }
        $site->delete();

        return response()->noContent();
    }
}
