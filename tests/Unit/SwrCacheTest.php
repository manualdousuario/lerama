<?php

namespace App\Tests\Unit;

use App\Cache\DeferredTasks;
use App\Cache\SwrCache;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class SwrCacheTest extends TestCase
{
    private DeferredTasks $deferred;
    private SwrCache $cache;
    private int $computed = 0;

    protected function setUp(): void
    {
        $this->deferred = new DeferredTasks(new NullLogger());
        $this->cache = new SwrCache(new ArrayAdapter(), new LockFactory(new InMemoryStore()), $this->deferred);
    }

    public function testFreshValueIsNotRecomputed(): void
    {
        self::assertSame([1, 1], [$this->read([60, 120]), $this->read([60, 120])]);
        $this->deferred->run();
        self::assertSame(1, $this->read([60, 120]));
    }

    public function testStaleValueIsServedAndRefreshedLater(): void
    {
        self::assertSame(1, $this->read([0, 120]));
        self::assertSame(1, $this->read([0, 120]), 'O valor vencido sai na hora.');
        self::assertSame(1, $this->computed);

        $this->deferred->run();
        self::assertSame(2, $this->read([0, 120]));
    }

    public function testClearDiscardsPendingRefresh(): void
    {
        $this->read([0, 120]);
        $this->read([0, 120]);
        $this->cache->clear();
        $this->deferred->run();

        self::assertSame(1, $this->computed, 'Recalcular aqui guardaria um valor lido antes da escrita.');
    }

    /**
     * @param array{0: int, 1: int} $ttl
     */
    private function read(array $ttl): int
    {
        return $this->cache->get('chave:com:dois-pontos', $ttl, fn (): int => ++$this->computed);
    }
}
