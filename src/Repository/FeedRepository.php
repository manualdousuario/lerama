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
}
