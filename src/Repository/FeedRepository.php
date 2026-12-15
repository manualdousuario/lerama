<?php

namespace App\Repository;

use App\Entity\Feed;
use App\Enum\FeedStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Feed>
 */
class FeedRepository extends ServiceEntityRepository
{
    /** Membro do webring: online ou pausado, com o script visto no prazo. */
    private const WEBRING_MEMBER = 'status IN (?, ?) AND webring_seen_at >= ?';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Feed::class);
    }

    public function slugExists(string $slug, ?int $excludeFeedId = null): bool
    {
        $qb = $this->createQueryBuilder('f')
            ->select('COUNT(f.id)')
            ->where('f.slug = :slug')
            ->setParameter('slug', $slug);

        if (null !== $excludeFeedId) {
            $qb->andWhere('f.id != :id')->setParameter('id', $excludeFeedId);
        }

        return $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Escrita em massa, sem eventos: quem chama limpa o cache.
     *
     * @param list<int> $ids
     */
    public function updateStatus(array $ids, FeedStatus $status): void
    {
        $this->createQueryBuilder('f')
            ->update()
            ->set('f.status', ':status')
            ->set('f.updatedAt', ':now')
            ->where('f.id IN (:ids)')
            ->setParameter('status', $status)
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('ids', $ids)
            ->getQuery()
            ->execute();
    }

    /**
     * @return list<string>
     */
    public function shuffleableSiteUrls(): array
    {
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT site_url FROM feeds WHERE status = ? AND shuffle = 1',
            [FeedStatus::Online->value],
        );
    }

    /**
     * Feeds que podem entrar no webring cujo site_url menciona o host. Quem
     * chama confere o host de fato com App\Support\SiteMatcher.
     *
     * @return array<int, string> id => site_url
     */
    public function webringCandidates(string $host): array
    {
        return $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            'SELECT id, site_url FROM feeds WHERE status IN (?, ?) AND site_url LIKE ? ORDER BY id',
            [...self::webringStatuses(), '%'.addcslashes($host, '%_\\').'%'],
        );
    }

    /**
     * Sem eventos do ORM, para não limpar o cache de conteúdo a cada visita.
     */
    public function touchWebring(int $id, \DateTimeImmutable $now, \DateTimeImmutable $staleBefore): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE feeds SET webring_seen_at = ? WHERE id = ? AND (webring_seen_at IS NULL OR webring_seen_at < ?)',
            [$now->format('Y-m-d H:i:s'), $id, $staleBefore->format('Y-m-d H:i:s')],
        );
    }

    /**
     * @return list<array{id: int, title: string, slug: string, site_url: string}>
     */
    public function webringMembers(\DateTimeImmutable $since): array
    {
        return $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT id, title, slug, site_url FROM feeds WHERE '.self::WEBRING_MEMBER.' ORDER BY id',
            [...self::webringStatuses(), $since->format('Y-m-d H:i:s')],
        );
    }

    public function webringMemberId(string $slug, \DateTimeImmutable $since): ?int
    {
        $id = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM feeds WHERE '.self::WEBRING_MEMBER.' AND slug = ?',
            [...self::webringStatuses(), $since->format('Y-m-d H:i:s'), $slug],
        );

        return false === $id ? null : (int) $id;
    }

    /**
     * O vizinho no anel, ordenado por id e com volta ao início. Null se o
     * membro estiver sozinho.
     */
    public function webringNeighbor(int $id, bool $next, \DateTimeImmutable $since): ?string
    {
        $connection = $this->getEntityManager()->getConnection();
        $params = [...self::webringStatuses(), $since->format('Y-m-d H:i:s')];
        $order = $next ? 'ASC' : 'DESC';

        $url = $connection->fetchOne(
            'SELECT site_url FROM feeds WHERE '.self::WEBRING_MEMBER.' AND id '.($next ? '>' : '<')." ? ORDER BY id {$order} LIMIT 1",
            [...$params, $id],
        );

        $url = false !== $url ? $url : $connection->fetchOne(
            'SELECT site_url FROM feeds WHERE '.self::WEBRING_MEMBER." AND id <> ? ORDER BY id {$order} LIMIT 1",
            [...$params, $id],
        );

        return false === $url ? null : (string) $url;
    }

    public function webringRandom(?int $excludeId, \DateTimeImmutable $since): ?string
    {
        $url = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT site_url FROM feeds WHERE '.self::WEBRING_MEMBER.' AND id <> ? ORDER BY RAND() LIMIT 1',
            [...self::webringStatuses(), $since->format('Y-m-d H:i:s'), $excludeId ?? 0],
        );

        return false === $url ? null : (string) $url;
    }

    /**
     * Pausado é temporário: o site não sai do anel por uma queda curta.
     *
     * @return list<string>
     */
    private static function webringStatuses(): array
    {
        return [FeedStatus::Online->value, FeedStatus::Paused->value];
    }
}
