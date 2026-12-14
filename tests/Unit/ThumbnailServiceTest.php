<?php

namespace App\Tests\Unit;

use App\Cache\DeferredTasks;
use App\Service\ProxyService;
use App\Service\ThumbnailService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

final class ThumbnailServiceTest extends TestCase
{
    private const BROKEN = 'http://127.0.0.1:1/broken.jpg';

    private string $dir;
    private ThumbnailService $service;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/lerama-test-'.bin2hex(random_bytes(6));
        $this->service = new ThumbnailService(new ProxyService(), new DeferredTasks(new NullLogger()), new Filesystem(), $this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testFailureIsMarkedAndSkippedAfterwards(): void
    {
        self::assertFalse($this->service->recentlyFailed(self::BROKEN, 180, 100));
        self::assertSame(self::BROKEN, $this->service->getThumbnail(self::BROKEN, 180, 100));
        self::assertTrue($this->service->recentlyFailed(self::BROKEN, 180, 100));
        self::assertFalse($this->service->recentlyFailed(self::BROKEN, 360, 200));
        self::assertSame(self::BROKEN, $this->service->getThumbnailDeferred(self::BROKEN, 180, 100));
    }

    public function testRetriesOnceTheMarkerExpires(): void
    {
        $this->service->getThumbnail(self::BROKEN, 180, 100);
        touch($this->dir.'/thumbnails/'.md5(self::BROKEN.'180100').'.fail', time() - ThumbnailService::FAILURE_TTL_SECONDS - 1);
        clearstatcache();

        self::assertFalse($this->service->recentlyFailed(self::BROKEN, 180, 100));
    }

    public function testMemoryGuard(): void
    {
        $mb = 1024 ** 2;

        self::assertTrue(ThumbnailService::fitsInMemory(2000, 1500, 256 * $mb, 20 * $mb));
        self::assertFalse(ThumbnailService::fitsInMemory(12000, 9000, 256 * $mb, 20 * $mb));
        self::assertFalse(ThumbnailService::fitsInMemory(4000, 3000, 256 * $mb, 230 * $mb));
        self::assertTrue(ThumbnailService::fitsInMemory(50000, 50000, -1));
    }

    public function testPngBudgetsTheLibpngBuffer(): void
    {
        self::assertSame(6.0, ThumbnailService::decodeBytesPerPixel(['mime' => 'image/jpeg', 'bits' => 8]));
        self::assertSame(12.0, ThumbnailService::decodeBytesPerPixel(['mime' => 'image/png', 'bits' => 8]));
        self::assertSame(18.0, $png16 = ThumbnailService::decodeBytesPerPixel(['mime' => 'image/png', 'bits' => 16]));

        // RGBA de 16 bits com ~6,4 MP: só o buffer da libpng passa de 50 MB.
        $limit = 128 * 1024 ** 2;
        $used = 40 * 1024 ** 2;
        self::assertTrue(ThumbnailService::fitsInMemory(2530, 2530, $limit, $used));
        self::assertFalse(ThumbnailService::fitsInMemory(2530, 2530, $limit, $used, $png16));
    }
}
