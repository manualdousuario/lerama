<?php

namespace App\Support;

/**
 * Compara o endereço de onde o script do webring rodou com o site_url dos
 * feeds. Esquema, porta e "www." não contam.
 */
class SiteMatcher
{
    public static function host(string $url): ?string
    {
        $host = parse_url(str_contains($url, '://') ? $url : 'http://'.$url, \PHP_URL_HOST);

        if (!\is_string($host) || '' === $host) {
            return null;
        }

        $host = rtrim(strtolower($host), '.');

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }

    public static function path(string $url): string
    {
        $path = parse_url($url, \PHP_URL_PATH);

        return '/'.trim(\is_string($path) ? strtolower($path) : '', '/');
    }

    /**
     * O site do mesmo host que contém a página. Se o host tiver um site só, é
     * ele; se tiver vários, o de caminho mais longo que contém a página.
     *
     * @template T of array-key
     *
     * @param array<T, string> $siteUrls chave => site_url
     *
     * @return T|null
     */
    public static function best(array $siteUrls, string $pageUrl): int|string|null
    {
        $host = self::host($pageUrl);
        if (null === $host) {
            return null;
        }

        $candidates = array_filter($siteUrls, static fn (string $siteUrl): bool => self::host($siteUrl) === $host);
        if (\count($candidates) <= 1) {
            return array_key_first($candidates);
        }

        $pagePath = self::path($pageUrl);
        $best = null;
        $bestLength = -1;

        foreach ($candidates as $key => $siteUrl) {
            $sitePath = self::path($siteUrl);
            $contains = '/' === $sitePath || $pagePath === $sitePath || str_starts_with($pagePath, $sitePath.'/');

            if ($contains && \strlen($sitePath) > $bestLength) {
                $best = $key;
                $bestLength = \strlen($sitePath);
            }
        }

        return $best;
    }
}
