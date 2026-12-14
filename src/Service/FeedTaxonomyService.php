<?php

namespace App\Service;

use App\Cache\SwrCache;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

class FeedTaxonomyService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ItemCountService $counts,
        private readonly SwrCache $cache,
    ) {
    }

    /**
     * @param  array<int>  $feedIds
     * @param  array<int>  $categoryIds
     */
    public function replaceCategories(array $feedIds, array $categoryIds): void
    {
        $affected = $this->replace('feed_categories', 'category_id', $feedIds, $categoryIds);

        $this->counts->recountTaxonomy($affected, []);

        $this->cache->clear();
    }

    /**
     * @param  array<int>  $feedIds
     * @param  array<int>  $tagIds
     */
    public function replaceTags(array $feedIds, array $tagIds): void
    {
        $affected = $this->replace('feed_tags', 'tag_id', $feedIds, $tagIds);

        $this->counts->recountTaxonomy([], $affected);

        $this->cache->clear();
    }

    private function replace(string $table, string $taxonomyColumn, array $feedIds, array $taxonomyIds): array
    {
        $detached = $this->connection->fetchFirstColumn(
            "SELECT {$taxonomyColumn} FROM {$table} WHERE feed_id IN (?)",
            [$feedIds],
            [ArrayParameterType::INTEGER],
        );

        $this->connection->executeStatement(
            "DELETE FROM {$table} WHERE feed_id IN (?)",
            [$feedIds],
            [ArrayParameterType::INTEGER],
        );

        $rows = [];
        foreach ($feedIds as $feedId) {
            foreach ($taxonomyIds as $taxonomyId) {
                array_push($rows, (int) $feedId, (int) $taxonomyId);
            }
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            $this->connection->executeStatement(
                "INSERT IGNORE INTO {$table} (feed_id, {$taxonomyColumn}) VALUES ".implode(',', array_fill(0, intdiv(count($chunk), 2), '(?,?)')),
                $chunk,
            );
        }

        return array_values(array_unique(array_map(
            'intval',
            array_merge($detached, $taxonomyIds)
        )));
    }
}
