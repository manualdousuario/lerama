<?php

namespace App\Service;

use App\Cache\SwrCache;
use App\Repository\FeedRepository;
use App\Support\CacheKeys;
use App\Support\UrlValidator;
use Doctrine\DBAL\Connection;

/**
 * Listas curtas que aparecem em todo o site público, com cache. O painel não
 * usa estas chaves: um erro lá não pode envenenar o site.
 */
final readonly class Catalog
{
    public function __construct(
        private Connection $connection,
        private FeedRepository $feeds,
        private SwrCache $cache,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function categories(): array
    {
        return $this->cache->get('categories:all', CacheKeys::TTL_LISTS, fn (): array => $this->connection->fetchAllAssociative('SELECT * FROM categories ORDER BY name'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tags(): array
    {
        return $this->cache->get('tags:all', CacheKeys::TTL_LISTS, fn (): array => $this->connection->fetchAllAssociative('SELECT * FROM tags ORDER BY name'));
    }

    /**
     * @return list<array{id: int, title: string}>
     */
    public function feedsDropdown(): array
    {
        return $this->cache->get('feeds:dropdown', CacheKeys::TTL_LISTS, fn (): array => $this->connection->fetchAllAssociative('SELECT id, title FROM feeds ORDER BY title'));
    }

    /**
     * Site sorteado para /shuffle, ou '' se não houver um que sirva.
     */
    public function shuffleUrl(): string
    {
        $pool = $this->cache->get('shuffle:pool', CacheKeys::TTL_POOLS, $this->feeds->shuffleableSiteUrls(...));

        $url = $pool ? (string) $pool[array_rand($pool)] : '';

        return '' !== $url && UrlValidator::validateRedirectUrl($url) ? $url : '';
    }
}
