<?php

namespace App\Service\Feed;

use App\Cache\SwrCache;
use App\Service\ProxyService;
use App\Support\HttpClient;
use App\Support\UrlValidator;
use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class ImageExtractor
{
    private const MAX_URL_LENGTH = 512;

    private const RETRY_AFTER_HOURS = 6;

    private const RETRY_WINDOW_HOURS = 48;

    /** @var null|callable(string): void */
    private $out;

    public function __construct(
        private readonly Connection $connection,
        private readonly ProxyService $proxyService,
        private readonly SwrCache $cache,
        #[Autowire('%env(int:IMAGE_EXTRACT_BATCH_SIZE)%')]
        private readonly int $batchSize = 50,
    ) {
    }

    /**
     * @param null|callable(string): void $out
     */
    public function setOutput(?callable $out): void
    {
        $this->out = $out;
    }


    private function say(string $message): void
    {
        if ($this->out !== null) {
            ($this->out)($message);
        }
    }

    public function run(?int $limit = null): array
    {
        $processed = 0;
        $success = 0;
        $failed = 0;

        do {
            $items = $this->fetchPendingItems($this->batchSize);
            $batchCount = count($items);

            if ($batchCount === 0) {
                break;
            }

            foreach ($items as $item) {
                $processed++;
                $itemId = (int) $item['id'];

                $this->connection->update('feed_items', ['image_fetched_at' => date('Y-m-d H:i:s')], ['id' => $itemId]);

                $imageUrl = $this->extractImageFromUrl($item['url']);
                if ($imageUrl) {
                    $this->connection->update('feed_items', ['image_url' => $imageUrl], ['id' => $itemId]);
                    $success++;
                } else {
                    $failed++;
                }

                if ($limit !== null && $processed >= $limit) {
                    break 2;
                }
            }

            unset($items);
            gc_collect_cycles();
        } while ($batchCount === $this->batchSize);

        if ($success > 0) {
            $this->cache->clear();
        }

        $this->say("✓ Image extraction complete — processed: {$processed}, successful: {$success}, failed: {$failed}");

        return ['processed' => $processed, 'success' => $success, 'failed' => $failed];
    }

    /**
     * @return list<array{id: int, url: string}>
     */
    private function fetchPendingItems(int $limit): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, url FROM feed_items
             WHERE created_at > ? AND image_url IS NULL AND (image_fetched_at IS NULL OR image_fetched_at < ?)
             ORDER BY id DESC LIMIT '.$limit,
            [
                date('Y-m-d H:i:s', time() - self::RETRY_WINDOW_HOURS * 3600),
                date('Y-m-d H:i:s', time() - self::RETRY_AFTER_HOURS * 3600),
            ],
        );
    }


    public function extractImageFromUrl(?string $url): ?string
    {
        if (empty($url)) {
            return null;
        }

        $attempts = $this->proxyService->buildAttemptConfigs([
            'timeout' => 10,
            'connect_timeout' => 5,
        ] + HttpClient::defaultConfig());

        foreach ($attempts as $attempt) {
            try {
                $client = new Client($attempt['config']);

                // A 200 with no usable og:image is a miss, not a success: fall
                // through to the next proxy (or the direct attempt) instead of
                // giving up on the first config.
                $imageUrl = $this->fetchImageUrl($client, $url);
                if ($imageUrl !== null) {
                    return $imageUrl;
                }
            } catch (\Throwable $e) {
                $this->say("Image extraction via {$attempt['label']} failed for {$url}: {$e->getMessage()}");
            }
        }

        return null;
    }

    private function fetchImageUrl(Client $client, string $url): ?string
    {
        $response = $client->get($url);
        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException("HTTP Status {$response->getStatusCode()}");
        }

        $imageUrl = $this->matchOgImage((string) $response->getBody());
        if ($imageUrl === null) {
            return null;
        }

        $imageUrl = $this->resolveUrl($url, $imageUrl);
        if ($imageUrl === null || strlen($imageUrl) > self::MAX_URL_LENGTH) {
            return null;
        }

        if (! UrlValidator::validate($imageUrl)['valid']) {
            $this->say("Rejected og:image {$imageUrl} from {$url}");

            return null;
        }

        return $imageUrl;
    }

    private function resolveUrl(string $pageUrl, string $imageUrl): ?string
    {
        $parsed = parse_url($pageUrl);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';

        if ($host === '') {
            return null;
        }

        $authority = $host.(isset($parsed['port']) ? ':'.$parsed['port'] : '');

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $imageUrl)) {
            return $imageUrl;
        }

        if (str_starts_with($imageUrl, '//')) {
            return $scheme.':'.$imageUrl;
        }

        if (str_starts_with($imageUrl, '/')) {
            return $scheme.'://'.$authority.$imageUrl;
        }

        if (str_contains($imageUrl, ':')) {
            return null;
        }

        $basePath = rtrim(str_replace('\\', '/', dirname($parsed['path'] ?? '/')), '/');

        return $scheme.'://'.$authority.$basePath.'/'.$imageUrl;
    }

    private function matchOgImage(string $html): ?string
    {
        $patterns = [
            '/<meta[^>]*property=(["\'])og:image\1[^>]*content=(["\'])(.*?)\2/i',
            '/<meta[^>]*content=(["\'])(.*?)\1[^>]*property=(["\'])og:image\3/i',
        ];

        foreach ($patterns as $index => $pattern) {
            if (preg_match($pattern, $html, $matches)) {
                $value = trim($index === 0 ? $matches[3] : $matches[2]);

                $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }
}
