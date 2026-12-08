<?php

namespace Sites\Services;

use Pterodactyl\Facades\Extensions;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Клиент привилегированного хелпера /usr/local/sbin/sites-helper (root, через sudo).
 * Хелпер сам валидирует домены и пути; здесь — только транспорт.
 */
class SiteHelper
{
    public const BINARY = '/usr/local/sbin/sites-helper';

    public function instance(): string
    {
        $instance = (string) Extensions::settings('sites')->get('helper_instance', 'test');
        if (!preg_match('/^[a-z][a-z0-9-]{0,15}$/', $instance)) {
            throw new RuntimeException('Invalid helper instance configured.');
        }

        return $instance;
    }

    /**
     * @throws SiteHelperException
     */
    public function call(string $verb, array $args = [], ?string $stdin = null, int $timeout = 60): array
    {
        if ($stdin !== null) {
            $args['stdin'] = true;
        }
        $process = new Process(
            ['sudo', '-n', self::BINARY, $this->instance(), $verb, json_encode($args, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)],
            null, ['LANG' => 'C.UTF-8'], $stdin, $timeout,
        );
        $process->run();

        $result = json_decode(trim($process->getOutput()), true);
        if (!is_array($result)) {
            throw new SiteHelperException('Хелпер сайтов недоступен: ' . trim($process->getErrorOutput() ?: $process->getOutput()));
        }
        if (!($result['ok'] ?? false)) {
            throw new SiteHelperException((string) ($result['error'] ?? 'unknown error'));
        }
        unset($result['ok']);

        return $result;
    }
}
