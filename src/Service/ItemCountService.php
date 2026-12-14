<?php

namespace App\Service;

use App\Entity\FeedItem;
use Doctrine\DBAL\Connection;

/**
 * Maintains the item_count columns, replacing the 12 legacy MySQL triggers.
 *
 * - feeds.item_count: every item of the feed, visible or not
 * - feeds.visible_item_count: only visible items (powers the public totals)
 * - categories/tags.item_count: DISTINCT visible items across associated feeds
 */
final readonly class ItemCountService
{
    public function __construct(private Connection $connection)
    {
    }

    // AFTER INSERT ON feed_items.
    public function itemCreated(FeedItem $item): void
    {
        $this->connection->executeStatement(
            'UPDATE feeds SET item_count = item_count + 1, visible_item_count = visible_item_count + ? WHERE id = ?',
            [$item->isVisible() ? 1 : 0, (int) $item->getFeed()?->getId()]
        );

        if ($item->isVisible()) {
            $this->adjustTaxonomy((int) $item->getFeed()?->getId(), +1);
        }
    }

    // AFTER DELETE ON feed_items.
    public function itemDeleted(FeedItem $item): void
    {
        $this->connection->executeStatement(
            'UPDATE feeds SET item_count = GREATEST(0, item_count - 1), visible_item_count = GREATEST(0, visible_item_count - ?) WHERE id = ?',
            [$item->isVisible() ? 1 : 0, (int) $item->getFeed()?->getId()]
        );

        if ($item->isVisible()) {
            $this->adjustTaxonomy((int) $item->getFeed()?->getId(), -1);
        }
    }

    // AFTER UPDATE ON feed_items, only when is_visible changed.
    public function itemVisibilityChanged(FeedItem $item): void
    {
        $this->connection->executeStatement(
            'UPDATE feeds SET visible_item_count = GREATEST(0, visible_item_count + ?) WHERE id = ?',
            [$item->isVisible() ? 1 : -1, (int) $item->getFeed()?->getId()]
        );

        $this->adjustTaxonomy((int) $item->getFeed()?->getId(), $item->isVisible() ? +1 : -1);
    }

    /**
     * Aggregate adjustment after a feed processor bulk insert, which bypasses
     * Doctrine events.
     *
     * @param  int  $inserted  rows actually inserted, after dedupe
     * @param  int  $visible  how many of those are visible
     */
    public function bulkItemsInserted(int $feedId, int $inserted, int $visible): void
    {
        if ($inserted <= 0) {
            return;
        }

        $this->connection->executeStatement(
            'UPDATE feeds SET item_count = item_count + ?, visible_item_count = visible_item_count + ? WHERE id = ?',
            [$inserted, $visible, $feedId]
        );

        if ($visible > 0) {
            $this->adjustTaxonomy($feedId, $visible);
        }
    }

    /**
     * Recount taxonomy counters affected by feed<->category/tag association
     * changes, mirroring the legacy pivot triggers.
     *
     * @param  array<int>  $categoryIds
     * @param  array<int>  $tagIds
     */
    public function recountTaxonomy(array $categoryIds = [], array $tagIds = []): void
    {
        foreach (array_unique($categoryIds) as $id) {
            $this->connection->executeStatement(
                'UPDATE categories c SET c.item_count = (
                    SELECT COUNT(DISTINCT fi.id) FROM feed_items fi
                    JOIN feeds f ON fi.feed_id = f.id
                    JOIN feed_categories fc ON f.id = fc.feed_id
                    WHERE fc.category_id = ? AND fi.is_visible = 1
                ) WHERE c.id = ?',
                [$id, $id]
            );
        }

        foreach (array_unique($tagIds) as $id) {
            $this->connection->executeStatement(
                'UPDATE tags t SET t.item_count = (
                    SELECT COUNT(DISTINCT fi.id) FROM feed_items fi
                    JOIN feeds f ON fi.feed_id = f.id
                    JOIN feed_tags ft ON f.id = ft.feed_id
                    WHERE ft.tag_id = ? AND fi.is_visible = 1
                ) WHERE t.id = ?',
                [$id, $id]
            );
        }
    }

    // Recount a single feed and its taxonomy, after a processor bulk insert.
    public function recountFeedAndTaxonomy(int $feedId): void
    {
        $this->connection->executeStatement(
            'UPDATE feeds f SET
                f.item_count = (SELECT COUNT(*) FROM feed_items WHERE feed_id = ?),
                f.visible_item_count = (SELECT COUNT(*) FROM feed_items WHERE feed_id = ? AND is_visible = 1)
            WHERE f.id = ?',
            [$feedId, $feedId, $feedId]
        );

        $categoryIds = $this->connection->fetchFirstColumn('SELECT category_id FROM feed_categories WHERE feed_id = ?', [$feedId]);
        $tagIds = $this->connection->fetchFirstColumn('SELECT tag_id FROM feed_tags WHERE feed_id = ?', [$feedId]);

        $this->recountTaxonomy($categoryIds, $tagIds);
    }

    // Apply ±delta to every category/tag linked to the feed, mirroring the
    // update_{category,tag}_count_on_* triggers.
    private function adjustTaxonomy(int $feedId, int $delta): void
    {
        if ($delta > 0) {
            $this->connection->executeStatement(
                'UPDATE categories c INNER JOIN feed_categories fc ON c.id = fc.category_id
                 SET c.item_count = c.item_count + ? WHERE fc.feed_id = ?',
                [$delta, $feedId]
            );
            $this->connection->executeStatement(
                'UPDATE tags t INNER JOIN feed_tags ft ON t.id = ft.tag_id
                 SET t.item_count = t.item_count + ? WHERE ft.feed_id = ?',
                [$delta, $feedId]
            );
        } else {
            $abs = abs($delta);
            $this->connection->executeStatement(
                'UPDATE categories c INNER JOIN feed_categories fc ON c.id = fc.category_id
                 SET c.item_count = GREATEST(0, c.item_count - ?) WHERE fc.feed_id = ?',
                [$abs, $feedId]
            );
            $this->connection->executeStatement(
                'UPDATE tags t INNER JOIN feed_tags ft ON t.id = ft.tag_id
                 SET t.item_count = GREATEST(0, t.item_count - ?) WHERE ft.feed_id = ?',
                [$abs, $feedId]
            );
        }
    }
}
