<?php

namespace App\Service;

use App\Cache\SwrCache;
use App\Support\CacheKeys;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Listagens públicas de artigos, com cache. Controllers e CacheWarmer passam
 * por aqui, então as chaves de cache nunca divergem.
 */
final readonly class ItemListing
{
    private const LIST_COLUMNS = [
        'feed_items.id', 'feed_items.feed_id', 'feed_items.title', 'feed_items.author', 'feed_items.url',
        'feed_items.image_url', 'feed_items.published_at', 'feed_items.excerpt',
        'f.title AS feed_title', 'f.site_url', 'f.language',
    ];

    private const OUTPUT_COLUMNS = [
        'feed_items.id', 'feed_items.title', 'feed_items.author', 'feed_items.content', 'feed_items.url',
        'feed_items.image_url', 'feed_items.published_at', 'f.title AS feed_title', 'f.site_url AS feed_site_url',
    ];

    public function __construct(
        private Connection $connection,
        private SwrCache $cache,
        private int $itemsPerPage,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function home(ItemFilter $filter, int $page): array
    {
        return $this->cache->get(
            'items:home:'.$this->homeHash($filter, $page),
            CacheKeys::TTL_ITEMS,
            fn (): array => $this->fetch($this->filtered($filter), self::LIST_COLUMNS, $page, $this->itemsPerPage),
        );
    }

    public function homeCount(ItemFilter $filter, int $page): int
    {
        return $this->cache->get(
            'items:count:'.$this->homeHash($filter, $page),
            $filter->isEmpty() ? CacheKeys::TTL_LISTS : CacheKeys::TTL_ITEMS,
            fn (): int => $this->countFiltered($filter),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function ofFeed(int $feedId, int $page): array
    {
        return $this->cache->get(
            'items:feed:'.CacheKeys::feedItemsHash($feedId, $page, $this->itemsPerPage),
            CacheKeys::TTL_ITEMS,
            fn (): array => $this->fetch($this->filtered(new ItemFilter(feedId: $feedId)), self::LIST_COLUMNS, $page, $this->itemsPerPage),
        );
    }

    public function countOfFeed(int $feedId, int $page): int
    {
        return $this->cache->get(
            'items:feed:count:'.CacheKeys::feedItemsHash($feedId, $page, $this->itemsPerPage),
            CacheKeys::TTL_ITEMS,
            fn (): int => $this->countFiltered(new ItemFilter(feedId: $feedId)),
        );
    }

    /**
     * Itens completos para /feed/rss e /feed/json.
     *
     * @param list<string> $categorySlugs
     * @param list<string> $tagSlugs
     *
     * @return list<array<string, mixed>>
     */
    public function output(string $format, array $categorySlugs, array $tagSlugs, int $page, int $perPage): array
    {
        return $this->cache->get(
            "items:{$format}:".CacheKeys::outputHash($categorySlugs, $tagSlugs, $page, $perPage),
            CacheKeys::TTL_ITEMS,
            fn (): array => $this->fetch($this->outputQuery($categorySlugs, $tagSlugs), self::OUTPUT_COLUMNS, $page, $perPage),
        );
    }

    /**
     * @param list<string> $categorySlugs
     * @param list<string> $tagSlugs
     */
    public function outputCount(string $format, array $categorySlugs, array $tagSlugs, int $page, int $perPage): int
    {
        return $this->cache->get(
            "items:{$format}:count:".CacheKeys::outputHash($categorySlugs, $tagSlugs, $page, $perPage),
            CacheKeys::TTL_ITEMS,
            fn (): int => $this->count($this->outputQuery($categorySlugs, $tagSlugs)),
        );
    }

    /**
     * @return list<string>
     */
    public function randomPool(int $days): array
    {
        return $this->cache->get("random:pool:{$days}", CacheKeys::TTL_POOLS, fn (): array => $this->connection->fetchFirstColumn(
            'SELECT url FROM feed_items WHERE is_visible = 1 AND published_at >= ? ORDER BY published_at DESC LIMIT 500',
            [date('Y-m-d H:i:s', strtotime("-{$days} days"))],
        ));
    }

    private function homeHash(ItemFilter $filter, int $page): string
    {
        return CacheKeys::homeHash(
            $filter->search,
            $filter->feedId,
            $filter->categorySlug,
            $filter->tagSlug,
            $page,
            $this->itemsPerPage,
            $filter->latestPerFeed,
        );
    }

    private function visible(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->from('feed_items')
            ->innerJoin('feed_items', 'feeds', 'f', 'feed_items.feed_id = f.id')
            ->where('feed_items.is_visible = 1');
    }

    private function filtered(ItemFilter $filter): QueryBuilder
    {
        $query = $this->visible();

        if ($filter->latestPerFeed) {
            $query->andWhere('feed_items.id = f.last_feed_item_id');
        }

        if ('' !== $filter->search) {
            $query->andWhere('MATCH(feed_items.title, feed_items.content) AGAINST (:search IN BOOLEAN MODE)')
                ->setParameter('search', $filter->search);
        }

        if ($filter->feedId) {
            $query->andWhere('feed_items.feed_id = :feed')->setParameter('feed', $filter->feedId);
        }

        if ($filter->categorySlug) {
            $query->innerJoin('f', 'feed_categories', 'fc', 'fc.feed_id = f.id')
                ->innerJoin('fc', 'categories', 'c', 'c.id = fc.category_id AND c.slug = :category')
                ->setParameter('category', $filter->categorySlug);
        }

        if ($filter->tagSlug) {
            $query->innerJoin('f', 'feed_tags', 'ft', 'ft.feed_id = f.id')
                ->innerJoin('ft', 'tags', 't', 't.id = ft.tag_id AND t.slug = :tag')
                ->setParameter('tag', $filter->tagSlug);
        }

        return $query;
    }

    /**
     * Prefere os contadores já gravados; COUNT(*) varre feed_items.
     */
    private function countFiltered(ItemFilter $filter): int
    {
        if ('' === $filter->search && !$filter->latestPerFeed) {
            if ($filter->feedId) {
                return (int) $this->connection->fetchOne('SELECT visible_item_count FROM feeds WHERE id = ?', [$filter->feedId]);
            }

            if ($filter->categorySlug && !$filter->tagSlug) {
                return (int) $this->connection->fetchOne('SELECT item_count FROM categories WHERE slug = ?', [$filter->categorySlug]);
            }

            if ($filter->tagSlug && !$filter->categorySlug) {
                return (int) $this->connection->fetchOne('SELECT item_count FROM tags WHERE slug = ?', [$filter->tagSlug]);
            }

            if (!$filter->categorySlug && !$filter->tagSlug) {
                return (int) $this->connection->fetchOne('SELECT SUM(visible_item_count) FROM feeds');
            }
        }

        return $this->count($this->filtered($filter));
    }

    /**
     * @param list<string> $categorySlugs
     * @param list<string> $tagSlugs
     */
    private function outputQuery(array $categorySlugs, array $tagSlugs): QueryBuilder
    {
        $query = $this->visible();

        if ($categorySlugs) {
            $query->andWhere('EXISTS (SELECT 1 FROM feed_categories fc JOIN categories c ON fc.category_id = c.id WHERE fc.feed_id = f.id AND c.slug IN (:categories))')
                ->setParameter('categories', $categorySlugs, ArrayParameterType::STRING);
        }

        if ($tagSlugs) {
            $query->andWhere('EXISTS (SELECT 1 FROM feed_tags ft JOIN tags t ON ft.tag_id = t.id WHERE ft.feed_id = f.id AND t.slug IN (:tags))')
                ->setParameter('tags', $tagSlugs, ArrayParameterType::STRING);
        }

        return $query;
    }

    /**
     * @param list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function fetch(QueryBuilder $query, array $columns, int $page, int $perPage): array
    {
        return $query->select(...$columns)
            ->orderBy('feed_items.published_at', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->fetchAllAssociative();
    }

    private function count(QueryBuilder $query): int
    {
        return (int) $query->select('COUNT(*)')->fetchOne();
    }
}
