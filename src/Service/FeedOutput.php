<?php

namespace App\Service;

use App\Support\HtmlSanitizer;

/**
 * Conteúdo de /feed/rss e /feed/json.
 *
 * Parâmetros: page, per_page (até 100), category ou categories, tag ou tags.
 */
final readonly class FeedOutput
{
    private const DEFAULT_PER_PAGE = 20;
    private const MAX_PER_PAGE = 100;

    public function __construct(
        private ItemListing $items,
        private string $appName,
        private string $appUrl,
    ) {
    }

    /**
     * @param array<string, string|null> $params
     *
     * @return array<string, mixed>
     */
    public function json(array $params): array
    {
        $query = $this->query($params);
        $totalItems = $this->items->outputCount('json', ...$query);

        return [
            'items' => array_map(fn (array $item): array => [
                'id' => $item['id'],
                'title' => $item['title'],
                'author' => $this->author($item),
                'content' => $this->content($item),
                'url' => $item['url'],
                'image_url' => $item['image_url'],
                'published_at' => $item['published_at'],
                'feed' => [
                    'title' => $item['feed_title'],
                    'site_url' => $item['feed_site_url'],
                ],
            ], $this->items->output('json', ...$query)),
            'pagination' => [
                'total_items' => $totalItems,
                'total_pages' => (int) ceil($totalItems / $query['perPage']),
                'current_page' => $query['page'],
                'per_page' => $query['perPage'],
            ],
        ];
    }

    /**
     * @param array<string, string|null> $params
     */
    public function rss(array $params): string
    {
        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"></rss>');

        $channel = $xml->addChild('channel');
        $channel->addChild('title', htmlspecialchars($this->appName));
        $channel->addChild('link', htmlspecialchars($this->appUrl));
        $channel->addChild('description', 'Diretório e buscador de blogs pessoais atualizado em tempo real.');
        $channel->addChild('language', 'pt-br');
        $channel->addChild('pubDate', date('r'));

        foreach ($this->items->output('rss', ...$this->query($params)) as $item) {
            $node = $channel->addChild('item');
            $node->addChild('title', htmlspecialchars((string) $item['title']));
            $node->addChild('author', htmlspecialchars($this->author($item)));
            $node->addChild('link', htmlspecialchars((string) $item['url']));
            $node->addChild('guid', htmlspecialchars((string) $item['url']));
            $node->addChild('pubDate', date('r', strtotime((string) $item['published_at'])));

            if (!empty($item['image_url'])) {
                $enclosure = $node->addChild('enclosure');
                $enclosure->addAttribute('url', htmlspecialchars((string) $item['image_url']));
                $enclosure->addAttribute('type', 'image/jpeg');
            }

            $description = dom_import_simplexml($node->addChild('description'));
            $description->appendChild($description->ownerDocument->createCDATASection($this->content($item)));

            $source = $node->addChild('source', htmlspecialchars((string) $item['feed_title']));
            $source->addAttribute('url', htmlspecialchars((string) $item['feed_site_url']));
        }

        return $xml->asXML();
    }

    /**
     * @param array<string, string|null> $params
     *
     * @return array{categorySlugs: list<string>, tagSlugs: list<string>, page: int, perPage: int}
     */
    private function query(array $params): array
    {
        return [
            'categorySlugs' => $this->slugs($params, 'category', 'categories'),
            'tagSlugs' => $this->slugs($params, 'tag', 'tags'),
            'page' => max(1, (int) ($params['page'] ?? 1)),
            'perPage' => min(self::MAX_PER_PAGE, max(1, (int) ($params['per_page'] ?? self::DEFAULT_PER_PAGE))),
        ];
    }

    /**
     * @param array<string, string|null> $params
     *
     * @return list<string>
     */
    private function slugs(array $params, string $single, string $list): array
    {
        if (isset($params[$single])) {
            return [$params[$single]];
        }

        return array_values(array_filter(explode(',', $params[$list] ?? '')));
    }

    /**
     * @param array<string, mixed> $item
     */
    private function author(array $item): string
    {
        return !empty($item['author']) ? $item['author'].' em '.$item['feed_title'] : (string) $item['feed_title'];
    }

    /**
     * @param array<string, mixed> $item
     */
    private function content(array $item): string
    {
        return \sprintf(
            '<p>Leia no <a href="%s">%s</a></p>%s',
            htmlspecialchars((string) $item['url']),
            htmlspecialchars((string) $item['feed_title']),
            HtmlSanitizer::sanitize($item['content']),
        );
    }
}
