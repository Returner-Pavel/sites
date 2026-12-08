<?php

namespace Sites\Http\Controllers\Client;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Knuckles\Scribe\Attributes\Endpoint;
use Sites\Models\Site;
use Sites\Services\SiteHelper;

/** Файловый менеджер сайта. Все операции выполняет хелпер от имени пользователя сайта. */
class FileController
{
    public function __construct(private SiteHelper $helper)
    {
    }

    private function guard(Request $request, Site $site, bool $write = false): void
    {
        SiteController::authorize($request, $site);
        abort_if($site->status === Site::STATUS_PENDING || !$site->system_user, 409, 'Сайт ещё создаётся.');
        abort_if($write && $site->status === Site::STATUS_SUSPENDED, 409, 'Сайт приостановлен.');
    }

    #[Endpoint('List directory')]
    public function index(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site);

        return new JsonResponse($this->helper->call('fs-list', ['domain' => $site->domain, 'path' => (string) $request->query('path', '/')]));
    }

    #[Endpoint('Read file', 'Text contents for the editor (up to 2 MB).')]
    public function contents(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site);
        $res = $this->helper->call('fs-read', ['domain' => $site->domain, 'path' => (string) $request->query('path')]);
        $raw = base64_decode($res['content_b64'], true);
        if (!mb_check_encoding($raw, 'UTF-8')) {
            return new JsonResponse(['errors' => [['code' => 'BinaryFile', 'status' => '422', 'detail' => 'Файл не текстовый — скачайте его.']]], 422);
        }

        return new JsonResponse(['path' => $res['path'], 'content' => $raw]);
    }

    #[Endpoint('Download file')]
    public function download(Request $request, Site $site): Response
    {
        $this->guard($request, $site);
        $res = $this->helper->call('fs-read', ['domain' => $site->domain, 'path' => (string) $request->query('path')]);
        $name = basename($res['path']);

        return new Response(base64_decode($res['content_b64']), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename*=UTF-8\'\'' . rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Endpoint('Write text file')]
    public function write(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site, true);
        $data = $request->validate(['path' => ['required', 'string', 'max:1024'], 'content' => ['present', 'nullable', 'string', 'max:2097152']]);

        return new JsonResponse($this->helper->call('fs-write', ['domain' => $site->domain, 'path' => $data['path']], base64_encode($data['content'] ?? '')));
    }

    #[Endpoint('Upload files', 'multipart: directory + files[] (each up to 50 MB).')]
    public function upload(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site, true);
        $data = $request->validate([
            'directory' => ['required', 'string', 'max:1024'],
            'files' => ['required', 'array', 'max:50'],
            'files.*' => ['file', 'max:51200'],
        ]);
        $written = [];
        foreach ($data['files'] as $file) {
            $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
            abort_if($name === '' || $name === '.' || $name === '..', 422, 'Некорректное имя файла.');
            $written[] = $this->helper->call('fs-write', [
                'domain' => $site->domain,
                'path' => rtrim($data['directory'], '/') . '/' . $name,
            ], base64_encode((string) file_get_contents($file->getRealPath())), 120);
        }

        return new JsonResponse(['written' => $written]);
    }

    #[Endpoint('Create folder')]
    public function folder(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site, true);
        $data = $request->validate(['path' => ['required', 'string', 'max:1024']]);

        return new JsonResponse($this->helper->call('fs-mkdir', ['domain' => $site->domain, 'path' => $data['path']]));
    }

    #[Endpoint('Rename or move')]
    public function rename(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site, true);
        $data = $request->validate(['from' => ['required', 'string', 'max:1024'], 'to' => ['required', 'string', 'max:1024']]);

        return new JsonResponse($this->helper->call('fs-rename', ['domain' => $site->domain] + $data));
    }

    #[Endpoint('Delete files')]
    public function delete(Request $request, Site $site): JsonResponse
    {
        $this->guard($request, $site, true);
        $data = $request->validate(['paths' => ['required', 'array', 'max:100'], 'paths.*' => ['string', 'max:1024']]);

        return new JsonResponse($this->helper->call('fs-delete', ['domain' => $site->domain, 'paths' => $data['paths']]));
    }
}
