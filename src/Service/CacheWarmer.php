<?php

namespace App\Service;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Preenche as chaves mais acessadas depois de uma coleta ou em cache:warm.
 */
final readonly class CacheWarmer
{
    public function __construct(
        private Connection $connection,
        private Catalog $catalog,
        private ItemListing $items,
        private FeedListing $feeds,
        private ThumbnailService $thumbnails,
        #[Autowire('%env(int:CACHE_WARM_FEEDS_LIMIT)%')]
        private int $feedsLimit,
    ) {
    }

    /**
     * @return array{categories: int, tags: int, feeds_dropdown: int, home: array{items_count: int, total_count: int}, feeds_list: int, top_feeds: int, thumbnails: int}
     */
    public function warmImportant(): array
    {
        $summary = [
            'categories' => \count($this->catalog->categories()),
            'tags' => \count($this->catalog->tags()),
            'feeds_dropdown' => \count($this->catalog->feedsDropdown()),
        ];

        $noFilter = new ItemFilter();
        $homeTotal = $this->items->homeCount($noFilter, 1);
        $homeItems = $this->items->home($noFilter, 1);
        $thumbnails = $this->warmThumbnails($homeItems);

        $this->items->homeCount($noFilter, 2);
        $thumbnails += $this->warmThumbnails($this->items->home($noFilter, 2));

        $this->feeds->count(null, null, 1);
        $feedsList = $this->feeds->page(null, null, 1);

        $topFeeds = $this->connection->fetchFirstColumn(
            "SELECT id FROM feeds WHERE status = 'online' ORDER BY last_updated DESC LIMIT ".max(0, $this->feedsLimit),
        );

        foreach ($topFeeds as $feedId) {
            $this->items->countOfFeed($feedId, 1);
            $thumbnails += $this->warmThumbnails($this->items->ofFeed($feedId, 1));
        }

        return $summary + [
            'home' => ['items_count' => \count($homeItems), 'total_count' => $homeTotal],
            'feeds_list' => \count($feedsList),
            'top_feeds' => \count($topFeeds),
            'thumbnails' => $thumbnails,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function warmThumbnails(array $items): int
    {
        $generated = 0;

        foreach ($items as $item) {
            $url = $item['image_url'] ?? null;

            if (empty($url)) {
                continue;
            }

            foreach ([[180, 100], [360, 200]] as [$width, $height]) {
                if (!$this->thumbnails->hasThumbnail($url, $width, $height) && !$this->thumbnails->recentlyFailed($url, $width, $height)) {
                    $this->thumbnails->getThumbnail($url, $width, $height);
                    ++$generated;
                }
            }
        }

        return $generated;
    }
}
