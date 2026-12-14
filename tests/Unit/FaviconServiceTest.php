<?php

namespace App\Tests\Unit;

use App\Cache\FaviconPoolFactory;
use App\Service\FaviconService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class FaviconServiceTest extends TestCase
{
    public function testDomain(): void
    {
        $service = $this->service(new MockHandler());

        self::assertSame('exemplo.com', $service->domain('https://www.Exemplo.com/blog'));
        self::assertSame('blog.exemplo.com.br', $service->domain('https://blog.exemplo.com.br'));
        self::assertNull($service->domain('not a url'));
        self::assertNull($service->domain(''));
    }

    public function testExistingFaviconIsCachedAcrossRequests(): void
    {
        $mock = new MockHandler([new Response(200)]);
        $service = $this->service($mock);

        self::assertSame('https://icons.duckduckgo.com/ip3/exemplo.com.ico', $service->url('https://www.exemplo.com/x'));

        // Vem do cache: o mock não tem mais respostas.
        $service->reset();
        self::assertSame('https://icons.duckduckgo.com/ip3/exemplo.com.ico', $service->url('https://exemplo.com'));
        self::assertCount(0, $mock);
    }

    public function testMissIsCached(): void
    {
        $mock = new MockHandler([new Response(404)]);
        $service = $this->service($mock);

        self::assertNull($service->url('https://semicone.com'));
        $service->reset();
        self::assertNull($service->url('https://semicone.com'));
        self::assertCount(0, $mock);
    }

    public function testUnreachable(): void
    {
        self::assertNull($this->service(new MockHandler([
            new ConnectException('timeout', new Request('HEAD', 'https://icons.duckduckgo.com')),
        ]))->url('https://exemplo.com'));
    }

    private function service(MockHandler $mock): FaviconService
    {
        return new FaviconService(
            new FaviconPoolFactory(new ArrayAdapter(), new NullLogger(), '', '', 6379, '', 2),
            client: new Client(['handler' => HandlerStack::create($mock), 'http_errors' => false]),
        );
    }
}
