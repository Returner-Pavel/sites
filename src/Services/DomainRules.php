<?php

namespace Sites\Services;

use Illuminate\Validation\ValidationException;
use Sites\Models\Site;

class DomainRules
{
    // Совпадает с DOMAIN_RE в sites-helper; окончательная проверка — там.
    public const PATTERN = '/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})$/';

    public static function normalize(string $domain): string
    {
        return rtrim(strtolower(trim($domain)), '.');
    }

    /**
     * @param  list<string>  $aliases
     * @return list<string>
     */
    public static function normalizeAliases(array $aliases, string $domain): array
    {
        $out = [];
        foreach ($aliases as $alias) {
            $alias = self::normalize((string) $alias);
            if ($alias !== '' && $alias !== $domain) {
                $out[$alias] = true;
            }
        }
        $out = array_keys($out);
        sort($out);

        return $out;
    }

    /** Домен и алиасы не должны пересекаться с другими сайтами (включая их алиасы). */
    public static function assertFree(string $domain, array $aliases, ?Site $except = null): void
    {
        $names = array_merge([$domain], $aliases);
        foreach ($names as $name) {
            if (!preg_match(self::PATTERN, $name)) {
                throw ValidationException::withMessages(['domain' => "Некорректный домен: $name"]);
            }
        }
        $others = Site::query()->when($except, fn ($q) => $q->whereKeyNot($except->id))->get(['domain', 'aliases']);
        foreach ($others as $other) {
            $taken = array_merge([$other->domain], $other->aliases);
            $clash = array_intersect($names, $taken);
            if ($clash) {
                throw ValidationException::withMessages(['domain' => 'Уже используется: ' . implode(', ', $clash)]);
            }
        }
        // Хелпер знает про остальные nginx-конфиги хоста (панель, gitea, status...) и про свой реестр.
        try {
            app(SiteHelper::class)->call('check', ['domain' => $domain, 'aliases' => $aliases]);
        } catch (SiteHelperException $e) {
            throw ValidationException::withMessages(['domain' => $e->getMessage()]);
        }
    }
}
