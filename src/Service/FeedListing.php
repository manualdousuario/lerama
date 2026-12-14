<?php

namespace App\Service;

use App\Cache\SwrCache;
use App\Support\CacheKeys;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Listagem pública de feeds, com cache.
 */
final readonly class FeedListing
{
    public const PER_PAGE = 50;

    public function __construct(
        private Connection $connection,
        private SwrCache $cache,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function page(?string $categorySlug, ?string $tagSlug, int $page): array
    {
        return $this->cache->get(
            'feeds:list:'.CacheKeys::feedsListHash($categorySlug, $tagSlug, $page, self::PER_PAGE),
            CacheKeys::TTL_LISTS,
            fn (): array => $this->withTaxonomy(
                $this->query($categorySlug, $tagSlug)
                    ->orderBy('f.title')
                    ->setFirstResult(($page - 1) * self::PER_PAGE)
                    ->setMaxResults(self::PER_PAGE)
                    ->fetchAllAssociative(),
            ),
        );
    }

    public function count(?string $categorySlug, ?string $tagSlug, int $page): int
    {
        return $this->cache->get(
            'feeds:count:'.CacheKeys::feedsListHash($categorySlug, $tagSlug, $page, self::PER_PAGE),
            CacheKeys::TTL_LISTS,
            fn (): int => (int) $this->query($categorySlug, $tagSlug)->distinct(false)->select('COUNT(DISTINCT f.id)')->fetchOne(),
        );
    }

    private function query(?string $categorySlug, ?string $tagSlug): QueryBuilder
    {
        $query = $this->connection->createQueryBuilder()->select('f.*')->distinct()->from('feeds', 'f');

        if ($categorySlug) {
            $query->innerJoin('f', 'feed_categories', 'fc', 'fc.feed_id = f.id')
                ->innerJoin('fc', 'categories', 'c', 'c.id = fc.category_id AND c.slug = :category')
                ->setParameter('category', $categorySlug);
        }

        if ($tagSlug) {
            $query->innerJoin('f', 'feed_tags', 'ft', 'ft.feed_id = f.id')
                ->innerJoin('ft', 'tags', 't', 't.id = ft.tag_id AND t.slug = :tag')
                ->setParameter('tag', $tagSlug);
        }

        return $query;
    }

    /**
     * @param list<array<string, mixed>> $feeds
     *
     * @return list<array<string, mixed>>
     */
    private function withTaxonomy(array $feeds): array
    {
        if (!$feeds) {
            return [];
        }

        $feedIds = array_column($feeds, 'id');
        $categories = $this->taxonomyByFeed('feed_categories', 'category_id', 'categories', $feedIds);
        $tags = $this->taxonomyByFeed('feed_tags', 'tag_id', 'tags', $feedIds);

        foreach ($feeds as &$feed) {
            $feed['categories'] = $categories[$feed['id']] ?? [];
            $feed['tags'] = $tags[$feed['id']] ?? [];
        }

        return $feeds;
    }

    /**
     * @param list<int> $feedIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function taxonomyByFeed(string $pivot, string $column, string $table, array $feedIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT p.feed_id, t.id, t.name, t.slug FROM {$pivot} p JOIN {$table} t ON t.id = p.{$column} WHERE p.feed_id IN (?) ORDER BY t.name",
            [$feedIds],
            [ArrayParameterType::INTEGER],
        );

        $byFeed = [];
        foreach ($rows as $row) {
            $byFeed[$row['feed_id']][] = $row;
        }

        return $byFeed;
    }
}
