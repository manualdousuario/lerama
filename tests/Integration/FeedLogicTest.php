<?php

namespace App\Tests\Integration;

use App\Service\Feed\FeedProcessor;
use App\Service\FeedSlugService;
use App\Service\FeedTypeDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FeedLogicTest extends KernelTestCase
{
    #[DataProvider('contents')]
    public function testDetectsTheType(string $content, ?string $type): void
    {
        self::assertSame($type, self::getContainer()->get(FeedTypeDetector::class)->detectTypeFromContent($content));
    }

    public static function contents(): iterable
    {
        yield 'json' => ['{"version":"https://jsonfeed.org/version/1","items":[]}', 'json'];
        yield 'csv' => ["title,url,guid\nA,http://x,1", 'csv'];
        yield 'rss2' => ['<?xml version="1.0"?><rss version="2.0"><channel><title>T</title><item><title>I</title></item></channel></rss>', 'rss2'];
        yield 'atom' => ['<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>T</title><entry><id>1</id></entry></feed>', 'atom'];
        yield 'rdf' => ['<?xml version="1.0"?><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"></rdf:RDF>', 'rdf'];
        yield 'nenhum' => ['plain text, no commas alone', null];
    }

    public function testNextLink(): void
    {
        $next = (new \ReflectionMethod(FeedProcessor::class, 'extractNextLink'))->getClosure(self::getContainer()->get(FeedProcessor::class));

        self::assertSame('http://example.com/feed?page=2', $next('<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><link rel="next" href="http://example.com/feed?page=2"/></feed>', 'http://example.com/feed'));
        self::assertSame('http://example.com/feed?page=3&x=1', $next('<?xml version="1.0"?><rss version="2.0"><channel></channel></rss>', 'http://example.com/feed?page=2&x=1'));
    }

    #[DataProvider('visibility')]
    public function testRealContent(?string $content, string $status): void
    {
        self::assertSame($status, self::getContainer()->get(FeedProcessor::class)->checkRealContent($content)['status']);
    }

    public static function visibility(): iterable
    {
        yield 'normal' => ['<p>Conteúdo normal</p>', 'visible'];
        yield 'vazio' => [null, 'visible'];
        yield 'senha do WordPress' => ['<p>wp-login.php?action=postpass</p>', 'invisible'];
        yield 'assinantes' => ['<p>Este conteúdo exclusivo para assinantes</p>', 'invisible'];
        yield 'Substack' => ['<p>resumo</p><p><a href="https://x.substack.com/p/1">Read more</a></p>', 'invisible'];
    }

    #[DataProvider('slugs')]
    public function testSlugFromUrl(string $url, string $slug): void
    {
        self::assertSame($slug, FeedSlugService::fromUrl($url));
    }

    public static function slugs(): iterable
    {
        yield ['https://example.com', 'example-com'];
        yield ['https://example.com/', 'example-com'];
        yield ['https://blog.example.com/posts', 'blog-example-com-posts'];
        yield ['https://example.com/feed.xml', 'example-com-feed-xml'];
        yield ['https://example.com/path?q=1', 'example-com-path-q-1'];
        yield ['https://Exemplo-Café.com.br/Ação', 'exemplo-cafe-com-br-acao'];
        yield ['', ''];
        yield ['notaurl', ''];
    }
}
