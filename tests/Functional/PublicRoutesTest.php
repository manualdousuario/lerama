<?php

namespace App\Tests\Functional;

use App\Tests\BasicData;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicRoutesTest extends WebTestCase
{
    use BasicData;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::seedBasicData();
    }

    #[DataProvider('listings')]
    public function testListingsShowTheItem(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Artigo de Teste');
    }

    public static function listings(): iterable
    {
        foreach (['/', '/page/1', '/tag/tecnologia', '/tag/tecnologia/page/1', '/category/blogs', '/category/blogs/page/1', '/feeds/example-com', '/feeds/example-com/page/1'] as $url) {
            yield $url => [$url];
        }
    }

    #[DataProvider('pages')]
    public function testOtherPagesRespond(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public static function pages(): iterable
    {
        foreach (['/feeds', '/feeds/page/1', '/categories', '/tags', '/feed-builder', '/suggest-feed', '/shuffle', '/feed', '/up'] as $url) {
            yield $url => [$url];
        }
    }

    public function testUnknownFiltersAreEmpty(): void
    {
        foreach (['/tag/inexistente', '/category/inexistente'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextNotContains('main', 'Artigo de Teste');
        }
    }

    public function testHomeShowsTheStoredExcerpt(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorTextContains('main', 'Conteúdo do artigo de teste');
        self::assertSelectorExists('html[lang="pt-BR"]');
    }

    public function testRedirects(): void
    {
        $this->client->request('GET', '/?category=blogs');
        self::assertResponseRedirects('/category/blogs', 301);

        $this->client->request('GET', '/feeds/nao-existe');
        self::assertResponseRedirects('/feeds', 302);

        $this->client->request('GET', '/random');
        self::assertResponseRedirects('https://example.com/guid-1', 302);
    }

    public function testShuffleAjax(): void
    {
        $this->client->request('GET', '/shuffle?ajax=1');

        self::assertResponseHeaderSame('Access-Control-Allow-Origin', '*');
        self::assertSame('{"url":"https:\/\/example.com"}', $this->client->getResponse()->getContent());
    }

    public function testJsonContract(): void
    {
        $data = $this->json('/feed/json');

        self::assertSame(['items', 'pagination'], array_keys($data));
        self::assertSame(['total_items', 'total_pages', 'current_page', 'per_page'], array_keys($data['pagination']));
        self::assertSame(['id', 'title', 'author', 'content', 'url', 'image_url', 'published_at', 'feed'], array_keys($data['items'][0]));
        self::assertSame(['title', 'site_url'], array_keys($data['items'][0]['feed']));
        self::assertSame('Autor em Blog de Teste', $data['items'][0]['author']);
        self::assertStringContainsString('Leia no <a href=', $data['items'][0]['content']);
        self::assertStringContainsString('<p>', $this->client->getResponse()->getContent(), 'O JSON não pode ganhar escapes que os consumidores não conheciam.');

        self::assertCount(1, $this->json('/feed/json?category=blogs')['items']);
        self::assertCount(1, $this->json('/feed/json?tag=tecnologia')['items']);
        self::assertCount(0, $this->json('/feed/json?category=nao-existe')['items']);
    }

    public function testRss(): void
    {
        $this->client->request('GET', '/feed/rss');
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string((string) $this->client->getResponse()->getContent());
        self::assertSame('Lerama', (string) $xml->channel->title);
        self::assertCount(1, $xml->channel->item);
        self::assertSame('Artigo de Teste', (string) $xml->channel->item[0]->title);
    }

    public function testSecurityHeaders(): void
    {
        $this->client->request('GET', '/');
        $home = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self' https: 'unsafe-inline' 'unsafe-eval';", $home);
        self::assertStringContainsString("connect-src 'self' https:;", $home);
        self::assertStringContainsString("frame-src 'self';", $home);

        $this->client->request('GET', '/shuffle');
        self::assertStringContainsString("frame-src 'self' https: http:;", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    public function testRybbitScriptIsOffByDefault(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('script[src*="siteId"]');
    }

    public function testRybbitScriptUsesTheConfiguredUrl(): void
    {
        $url = 'https://rybbit.example.com/api/script.js?siteId=abc123';
        $_ENV['RYBBIT_SCRIPT_URL'] = $url;

        try {
            $script = $this->client->request('GET', '/')->filter('head script[src*="siteId"]');
        } finally {
            unset($_ENV['RYBBIT_SCRIPT_URL']);
        }

        self::assertCount(1, $script);
        self::assertSame($url, $script->attr('src'));
        self::assertNotNull($script->attr('defer'));
    }

    /**
     * Um módulo data: é bloqueado pelo script-src e derruba todos os outros.
     */
    public function testImportMapRespectsTheCsp(): void
    {
        foreach (['/feed-builder', '/shuffle', '/suggest-feed'] as $url) {
            $importMap = $this->client->request('GET', $url)->filter('script[type="importmap"]')->text();
            self::assertStringContainsString('"app"', $importMap);
            self::assertStringNotContainsString('data:', $importMap);
            self::assertStringNotContainsString('/vendor/', str_replace('\\/', '/', $importMap));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
