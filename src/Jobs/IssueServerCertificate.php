<?php

namespace Sites\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Sites\Models\ServerDomain;
use Sites\Services\SiteHelper;
use Sites\Services\SiteHelperException;
use Throwable;

/** Let's Encrypt для домена сервера (HTTP-01 через :80 этой ноды). */
class IssueServerCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 360;

    public function __construct(public int $domainId)
    {
        $this->queue = 'low';
    }

    public function handle(SiteHelper $helper): void
    {
        $record = ServerDomain::query()->with('server')->find($this->domainId);
        if (!$record || !$record->server) {
            return;
        }
        try {
            $record->fillFromHelper($helper->call('proxy-le', ['key' => $record->server->uuid, 'domain' => $record->domain], null, 330));
            $record->last_error = null;
        } catch (SiteHelperException $e) {
            $record->last_error = $e->getMessage();
        } finally {
            $record->le_pending = false;
            $record->save();
        }
    }

    public function failed(Throwable $e): void
    {
        ServerDomain::query()->whereKey($this->domainId)->update(['le_pending' => false, 'last_error' => $e->getMessage()]);
    }
}
