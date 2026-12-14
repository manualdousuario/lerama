<?php

namespace App\Cache;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;

/**
 * Favicons ficam em disco; com REDIS_URL ou REDIS_HOST definidas, no Redis.
 */
final class FaviconPoolFactory
{
    private ?CacheItemPoolInterface $pool = null;

    public function __construct(
        #[Target('cache.favicons')]
        private readonly CacheItemPoolInterface $filesystem,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(REDIS_URL)%')]
        #[\SensitiveParameter]
        private readonly string $redisUrl,
        #[Autowire('%env(REDIS_HOST)%')]
        private readonly string $redisHost,
        #[Autowire('%env(int:REDIS_PORT)%')]
        private readonly int $redisPort,
        #[Autowire('%env(REDIS_PASSWORD)%')]
        #[\SensitiveParameter]
        private readonly string $redisPassword,
        #[Autowire('%env(int:REDIS_FAVICON_DB)%')]
        private readonly int $redisDatabase,
    ) {
    }

    public function pool(): CacheItemPoolInterface
    {
        return $this->pool ??= $this->create();
    }

    private function create(): CacheItemPoolInterface
    {
        $dsn = $this->dsn();

        if (null === $dsn) {
            return $this->filesystem;
        }

        try {
            return new RedisAdapter(RedisAdapter::createConnection($dsn, ['timeout' => 1]), 'lerama-favicons');
        } catch (\Throwable $e) {
            $this->logger->warning('Redis unavailable, caching favicons on disk: {message}', ['message' => $e->getMessage()]);

            return $this->filesystem;
        }
    }

    private function dsn(): ?string
    {
        if ('' !== $this->redisUrl) {
            return $this->redisUrl;
        }

        if ('' === $this->redisHost) {
            return null;
        }

        $auth = \in_array($this->redisPassword, ['', 'null'], true) ? '' : rawurlencode($this->redisPassword).'@';

        return \sprintf('redis://%s%s:%d/%d', $auth, $this->redisHost, $this->redisPort, $this->redisDatabase);
    }
}
