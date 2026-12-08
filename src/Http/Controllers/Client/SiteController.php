<?php

namespace Sites\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Knuckles\Scribe\Attributes\Endpoint;
use Sites\Jobs\IssueCertificate;
use Sites\Models\Site;
use Sites\Services\SiteHelper;
use Sites\Services\SiteHelperException;

class SiteController
{
    public function __construct(private SiteHelper $helper)
    {
    }

    public static function authorize(Request $request, Site $site): void
    {
        // 404, а не 403: чужие сайты не должны «просвечивать»
        abort_unless($site->isAccessibleBy($request->user()), 404);
    }

    #[Endpoint('List my sites')]
    public function index(Request $request): JsonResponse
    {
        $sites = Site::query()->where('user_id', $request->user()->id)->orderBy('domain')->get();

        return new JsonResponse(['data' => $sites->map(fn (Site $s) => $s->toApi())]);
    }

    #[Endpoint('Get site', 'Refreshes disk usage and SSL state from the host.')]
    public function show(Request $request, Site $site): JsonResponse
    {
        self::authorize($request, $site);
        $sftp = null;
        if ($site->system_user) {
            try {
                $info = $this->helper->call('info', ['domain' => $site->domain]);
                $site->fillFromHelper($info);
                $site->save();
                $sftp = $info['sftp'] ?? null;
            } catch (SiteHelperException) {
                // сайт ещё не создан на хосте или ошибка — покажем то, что есть в БД
            }
        }

        return new JsonResponse(['data' => $site->toApi() + ['sftp' => $sftp]]);
    }

    #[Endpoint('Reset SFTP password', 'Generates a new password; it is shown only once.')]
    public function sftpPassword(Request $request, Site $site): JsonResponse
    {
        self::authorize($request, $site);
        abort_if($site->status === Site::STATUS_SUSPENDED, 409, 'Сайт приостановлен.');
        $password = Str::password(20, symbols: false);
        $result = $this->helper->call('sftp-password', ['domain' => $site->domain], $password . "\n");

        return new JsonResponse(['data' => $result + ['password' => $password]]);
    }

    #[Endpoint('Request certificate')]
    public function ssl(Request $request, Site $site): JsonResponse
    {
        self::authorize($request, $site);
        abort_if($site->ssl === 'pending', 409, 'Сертификат уже выпускается.');
        IssueCertificate::dispatch($site->id);

        return new JsonResponse(['data' => $site->refresh()->toApi()]);
    }
}
