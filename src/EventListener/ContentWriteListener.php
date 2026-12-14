<?php

namespace App\EventListener;

use App\Cache\SwrCache;
use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\FeedItem;
use App\Entity\Tag;
use App\Service\ItemCountService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\PersistentCollection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Mantém os contadores e o cache em dia quando o conteúdo é escrito pelo ORM.
 * As escritas em massa do FeedProcessor não passam por aqui: ele chama
 * ItemCountService::recountFeedAndTaxonomy() por conta própria.
 *
 * O cache só é limpo depois do commit. Antes, outro processo poderia guardar
 * de novo os dados antigos.
 */
#[AsDoctrineListener(Events::onFlush)]
#[AsDoctrineListener(Events::postPersist)]
#[AsDoctrineListener(Events::postUpdate)]
#[AsDoctrineListener(Events::preRemove)]
#[AsDoctrineListener(Events::postRemove)]
#[AsDoctrineListener(Events::postFlush)]
final class ContentWriteListener implements ResetInterface
{
    private const CONTENT = [Feed::class, FeedItem::class, Category::class, Tag::class];

    private bool $dirty = false;

    /** @var array<int, true> */
    private array $categoryIds = [];

    /** @var array<int, true> */
    private array $tagIds = [];

    public function __construct(
        private readonly ItemCountService $counts,
        private readonly SwrCache $cache,
    ) {
    }

    /**
     * Categorias e tags ligadas a um feed, ou desligadas dele.
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        /** @var PersistentCollection $collection */
        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            if ($collection->getOwner() instanceof Feed) {
                $this->track([...$collection->getInsertDiff(), ...$collection->getDeleteDiff()]);
            }
        }
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $this->touch($args);

        if ($args->getObject() instanceof FeedItem) {
            $this->counts->itemCreated($args->getObject());
        }
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $this->touch($args);

        $entity = $args->getObject();

        if ($entity instanceof FeedItem && isset($args->getObjectManager()->getUnitOfWork()->getEntityChangeSet($entity)['isVisible'])) {
            $this->counts->itemVisibilityChanged($entity);
        }
    }

    /**
     * As ligações somem junto com o feed, então são anotadas antes.
     */
    public function preRemove(PreRemoveEventArgs $args): void
    {
        if ($args->getObject() instanceof Feed) {
            $this->track([...$args->getObject()->getCategories(), ...$args->getObject()->getTags()]);
        }
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $this->touch($args);

        if ($args->getObject() instanceof FeedItem) {
            $this->counts->itemDeleted($args->getObject());
        }
    }

    public function postFlush(): void
    {
        $categoryIds = array_keys($this->categoryIds);
        $tagIds = array_keys($this->tagIds);
        $dirty = $this->dirty || $categoryIds || $tagIds;
        $this->reset();

        if ($categoryIds || $tagIds) {
            $this->counts->recountTaxonomy($categoryIds, $tagIds);
        }

        if ($dirty) {
            $this->cache->clear();
        }
    }

    public function reset(): void
    {
        $this->dirty = false;
        $this->categoryIds = [];
        $this->tagIds = [];
    }

    private function touch(PostPersistEventArgs|PostUpdateEventArgs|PostRemoveEventArgs $args): void
    {
        foreach (self::CONTENT as $class) {
            $this->dirty = $this->dirty || $args->getObject() instanceof $class;
        }
    }

    /**
     * @param iterable<Category|Tag> $taxonomies
     */
    private function track(iterable $taxonomies): void
    {
        foreach ($taxonomies as $taxonomy) {
            if (null === $id = $taxonomy->getId()) {
                continue;
            }

            if ($taxonomy instanceof Category) {
                $this->categoryIds[$id] = true;
            } else {
                $this->tagIds[$id] = true;
            }
        }
    }
}
