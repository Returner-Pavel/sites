<?php

namespace Sites\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Sites\Models\Site;
use Sites\Services\SiteHelper;
use Sites\Services\SiteHelperException;

/** Создаёт/обновляет системную часть сайта (каталог, пользователь, vhost), затем по желанию — SSL. */
class ProvisionSite implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $siteId, public bool $withSsl = true)
    {
        $this->queue = 'standard';
    }

    public function handle(SiteHelper $helper): void
    {
        $site = Site::query()->find($this->siteId);
        if (!$site) {
            return;
        }
        try {
            $info = $helper->call('provision', ['domain' => $site->domain, 'aliases' => $site->aliases]);
            $site->fillFromHelper($info);
            if ($site->status === Site::STATUS_PENDING || $site->status === Site::STATUS_ERROR) {
                $site->status = Site::STATUS_ACTIVE;
            }
            $site->last_error = null;
        } catch (SiteHelperException $e) {
            $site->status = Site::STATUS_ERROR;
            $site->last_error = $e->getMessage();
            $site->save();

            return;
        }
        $site->save();

        if ($this->withSsl && ($info['ssl_supported'] ?? false) && $site->ssl !== 'active') {
            IssueCertificate::dispatch($site->id);
        }
    }
}
