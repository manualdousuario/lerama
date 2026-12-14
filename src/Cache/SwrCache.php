<?php

namespace App\Cache;

use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Lock\LockFactory;

/**
 * Stale-while-revalidate: até $ttl[0] segundos o valor é fresco; dali até
 * $ttl[1] ele ainda é entregue na hora, e o recálculo fica para depois da
 * resposta. O contrato de cache do Symfony só recalcula durante a requisição
 * ou em um worker do Messenger, por isso esta classe.
 */
final readonly class SwrCache
{
    public function __construct(
        #[Target('cache.content')]
        private CacheItemPoolInterface $pool,
        private LockFactory $lockFactory,
        private DeferredTasks $deferred,
    ) {
    }

    /**
     * @template T
     *
     * @param array{0: int, 1: int} $ttl
     * @param \Closure(): T         $compute
     *
     * @return T
     */
    public function get(string $key, array $ttl, \Closure $compute): mixed
    {
        $item = $this->item($key);

        if (!$item->isHit()) {
            return $this->store($item, $ttl, $compute());
        }

        ['value' => $value, 'fresh_until' => $freshUntil] = $item->get();

        if ($freshUntil <= time()) {
            $this->deferred->add('swr.'.$key, fn () => $this->refresh($key, $ttl, $compute, $freshUntil));
        }

        return $value;
    }

    public function clear(): void
    {
        $this->pool->clear();
    }

    /**
     * @param array{0: int, 1: int} $ttl
     */
    private function refresh(string $key, array $ttl, \Closure $compute, int $staleSince): void
    {
        $lock = $this->lockFactory->createLock('swr.'.$key);

        if (!$lock->acquire()) {
            return;
        }

        try {
            $item = $this->item($key);

            // Limpo ou já renovado por outro processo enquanto isto esperava.
            if (!$item->isHit() || $item->get()['fresh_until'] !== $staleSince) {
                return;
            }

            $this->store($item, $ttl, $compute());
        } finally {
            $lock->release();
        }
    }

    /**
     * @param array{0: int, 1: int} $ttl
     */
    private function store(CacheItemInterface $item, array $ttl, mixed $value): mixed
    {
        $item->set(['value' => $value, 'fresh_until' => time() + $ttl[0]]);
        $item->expiresAfter($ttl[1]);
        $this->pool->save($item);

        return $value;
    }

    private function item(string $key): CacheItemInterface
    {
        // ":" é reservado na PSR-6.
        return $this->pool->getItem(strtr($key, ':', '.'));
    }
}
