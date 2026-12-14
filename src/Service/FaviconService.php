<?php

namespace App\Service;

use App\Cache\FaviconPoolFactory;
use GuzzleHttp\Client;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

class FaviconService implements ResetInterface
{
    private const ERROR_TTL = 3600;

    private const SOURCE = 'https://icons.duckduckgo.com/ip3/%s.ico';

    /** @var array<string, bool> */
    private array $memo = [];

    public function __construct(
        private readonly FaviconPoolFactory $pools,
        #[Autowire('%env(int:FAVICON_CACHE_TTL)%')]
        private readonly int $ttl = 604800,
        private ?Client $client = null,
    ) {
    }

    public function domain(string $siteUrl): ?string
    {
        $host = parse_url($siteUrl, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        return preg_replace('/^www\./', '', strtolower($host));
    }

    public function url(string $siteUrl): ?string
    {
        $domain = $this->domain($siteUrl);

        if ($domain === null) {
            return null;
        }

        return $this->hasFavicon($domain) ? $this->iconUrl($domain) : null;
    }

    public function hasFavicon(string $domain): bool
    {
        if (isset($this->memo[$domain])) {
            return $this->memo[$domain];
        }

        $item = $this->pools->pool()->getItem('favicon.'.hash('xxh128', $domain));

        if ($item->isHit()) {
            return $this->memo[$domain] = (bool) $item->get();
        }

        $status = $this->check($domain);
        $has = $status === 200;

        // Só 200 e 404 são respostas definitivas; o resto é tentado de novo logo.
        $item->set($has);
        $item->expiresAfter(in_array($status, [200, 404], true) ? $this->ttl : self::ERROR_TTL);
        $this->pools->pool()->save($item);

        return $this->memo[$domain] = $has;
    }

    public function iconUrl(string $domain): string
    {
        return sprintf(self::SOURCE, rawurlencode($domain));
    }

    public function reset(): void
    {
        $this->memo = [];
    }

    private function check(string $domain): ?int
    {
        try {
            return $this->client()->head($this->iconUrl($domain))->getStatusCode();
        } catch (\Throwable) {
            return null;
        }
    }

    private function client(): Client
    {
        return $this->client ??= new Client([
            'timeout' => 3,
            'connect_timeout' => 2,
            'http_errors' => false,
            'allow_redirects' => false,
        ]);
    }
}
