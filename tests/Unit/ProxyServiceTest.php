<?php

namespace App\Tests\Unit;

use App\Service\ProxyService;
use PHPUnit\Framework\TestCase;

final class ProxyServiceTest extends TestCase
{
    public function testOnlyDirectWithoutProxy(): void
    {
        $attempts = (new ProxyService(''))->buildAttemptConfigs(['timeout' => 5]);

        self::assertCount(1, $attempts);
        self::assertFalse($attempts[0]['usingProxy']);
        self::assertSame('direct', $attempts[0]['label']);
    }

    public function testProxiesComeBeforeTheDirectAttempt(): void
    {
        $attempts = (new ProxyService('http://proxy1:8080,http://user:pass@proxy2:3128'))->buildAttemptConfigs(['timeout' => 5]);

        self::assertCount(ProxyService::PROXY_ATTEMPTS + 1, $attempts);
        self::assertTrue($attempts[0]['usingProxy']);
        self::assertStringContainsString('proxy', $attempts[0]['config']['proxy']);
        self::assertFalse($attempts[2]['usingProxy']);
    }

    public function testParsesCredentials(): void
    {
        $proxy = (new ProxyService())->parseProxyUrl('https://user:p%40ss@proxy.example.com:8443');

        self::assertSame(['https', 'proxy.example.com', 8443, 'user', 'p@ss'], [$proxy['scheme'], $proxy['host'], $proxy['port'], $proxy['username'], $proxy['password']]);
    }

    public function testBuildsUrl(): void
    {
        $service = new ProxyService();

        self::assertSame('http://proxy:8080', $service->buildProxyUrl(['scheme' => 'http', 'host' => 'proxy', 'port' => 8080, 'username' => null, 'password' => null]));
        self::assertSame('https://u:p%40@proxy:3128', $service->buildProxyUrl(['scheme' => 'https', 'host' => 'proxy', 'port' => 3128, 'username' => 'u', 'password' => 'p@']));
    }
}
