<?php

namespace Sites\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Sites\Models\Site;
use Sites\Services\SiteHelper;
use Sites\Services\SiteHelperException;

/** Let's Encrypt (HTTP-01 webroot): домен уже должен указывать на этот сервер. */
class IssueCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 360;

    public function __construct(public int $siteId)
    {
        $this->queue = 'low';
    }

    public function handle(SiteHelper $helper): void
    {
        $site = Site::query()->find($this->siteId);
        if (!$site || $site->status === Site::STATUS_SUSPENDED) {
            return;
        }
        $site->ssl = 'pending';
        $site->save();
        try {
            $site->fillFromHelper($helper->call('ssl', ['domain' => $site->domain], null, 330));
            $site->last_error = null;
        } catch (SiteHelperException $e) {
            $info = rescue(fn () => $helper->call('info', ['domain' => $site->domain]), [], false);
            $site->ssl = $info['ssl'] ?? 'error';
            $site->last_error = 'SSL: ' . $e->getMessage();
        }
        $site->save();
    }
}
