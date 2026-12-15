<?php

namespace App\Service;

use App\Cache\SwrCache;
use App\Repository\FeedRepository;
use App\Support\CacheKeys;
use App\Support\SiteMatcher;
use App\Support\UrlValidator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * O webring do Lerama. Instalar o script é a adesão: o site entra no anel na
 * primeira vez que o script roda nele e sai se passar $ttlDays sem aparecer.
 */
final readonly class Webring
{
    /** Só regrava webring_seen_at depois disto, para não escrever a cada visita. */
    private const TOUCH_INTERVAL = '-1 day';

    public function __construct(
        private FeedRepository $feeds,
        private SwrCache $cache,
        #[Autowire('%lerama.webring.ttl_days%')]
        private int $ttlDays,
    ) {
    }

    /**
     * Encontra o feed do site onde o script rodou e o mantém no anel.
     *
     * @return array{id: int, slug: string}|null
     */
    public function join(string $pageUrl): ?array
    {
        $host = SiteMatcher::host($pageUrl);
        if (null === $host) {
            return null;
        }

        $candidates = $this->feeds->webringCandidates($host);
        $id = SiteMatcher::best($candidates, $pageUrl);
        if (null === $id) {
            return null;
        }

        $feed = $this->feeds->find($id);
        if (null === $feed?->getSlug()) {
            return null;
        }

        $now = new \DateTimeImmutable();
        $this->feeds->touchWebring((int) $id, $now, $now->modify(self::TOUCH_INTERVAL));

        return ['id' => (int) $id, 'slug' => $feed->getSlug()];
    }

    /**
     * Endereço para onde mandar quem clicou em "anterior", "próximo" ou
     * "aleatório" no site $slug. Null se não houver para onde ir.
     */
    public function target(string $slug, string $direction): ?string
    {
        $since = $this->since();
        $id = $this->feeds->webringMemberId($slug, $since);

        $url = match (true) {
            null === $id => null,
            'random' === $direction => $this->feeds->webringRandom($id, $since),
            default => $this->feeds->webringNeighbor($id, 'next' === $direction, $since),
        };

        return null !== $url && UrlValidator::validateRedirectUrl($url) ? $url : null;
    }

    public function random(): ?string
    {
        $url = $this->feeds->webringRandom(null, $this->since());

        return null !== $url && UrlValidator::validateRedirectUrl($url) ? $url : null;
    }

    /**
     * @return list<array{id: int, title: string, slug: string, site_url: string}>
     */
    public function members(): array
    {
        return $this->cache->get('webring:members', CacheKeys::TTL_POOLS, fn (): array => $this->feeds->webringMembers($this->since()));
    }

    private function since(): \DateTimeImmutable
    {
        return new \DateTimeImmutable("-{$this->ttlDays} days");
    }
}
