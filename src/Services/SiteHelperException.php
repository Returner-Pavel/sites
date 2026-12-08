<?php

namespace Sites\Services;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class SiteHelperException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return new JsonResponse(['errors' => [['code' => 'SiteHelperException', 'status' => '422', 'detail' => $this->getMessage()]]], 422);
    }
}
