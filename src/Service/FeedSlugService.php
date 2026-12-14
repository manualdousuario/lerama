<?php

namespace App\Service;

use App\Repository\FeedRepository;
use App\Support\Slugger;

// Builds unique feed slugs from site_url (host + path + query, transliterated).
final readonly class FeedSlugService
{
    public function __construct(private FeedRepository $feeds)
    {
    }

    public static function fromUrl(string $url): string
    {
        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['host'])) {
            return '';
        }

        $parts = [$parsed['host']];
        if (! empty($parsed['path']) && $parsed['path'] !== '/') {
            $parts[] = $parsed['path'];
        }
        if (! empty($parsed['query'])) {
            $parts[] = $parsed['query'];
        }

        return Slugger::slug(implode('/', $parts));
    }

    public function makeUnique(string $baseSlug, ?int $excludeFeedId = null): string
    {
        $slug = $baseSlug;
        $counter = 1;

        while ($this->feeds->slugExists($slug, $excludeFeedId)) {
            $counter++;
            $slug = $baseSlug.'-'.$counter;
        }

        return $slug;
    }

    public function generateForFeed(string $siteUrl, ?int $excludeFeedId = null): string
    {
        $baseSlug = self::fromUrl($siteUrl);

        return $this->makeUnique($baseSlug === '' ? 'feed' : $baseSlug, $excludeFeedId);
    }
}
