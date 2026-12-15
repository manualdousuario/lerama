<?php

namespace App\Tests\Functional;

use App\Entity\Feed;
use App\Enum\FeedStatus;
use App\Tests\BasicData;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebringTest extends WebTestCase
{
    use BasicData;

    private KernelBrowser $client;

    private Feed $feed;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        [$this->feed] = self::seedBasicData();
    }

    public function testTheScriptJoinsTheRing(): void
    {
        self::assertNull($this->seenAt($this->feed));

        $data = $this->check('https://www.example.com', 'https://www.example.com/post/1');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Access-Control-Allow-Origin', '*');
        self::assertSame('example-com', $data['slug']);
        self::assertSame('https://lerama.test/webring/example-com/next', $data['next']);
        self::assertSame('https://lerama.test/webring', $data['hub']);
        self::assertNotNull($this->seenAt($this->feed));
    }

    public function testUnknownSitesAreNotMembers(): void
    {
        $data = $this->check('https://desconhecido.com');

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Access-Control-Allow-Origin', '*');
        self::assertSame('not_a_member', $data['error']);
    }

    public function testThePageParameterCannotChooseAnotherHost(): void
    {
        $this->check('https://desconhecido.com', 'https://example.com/');

        self::assertResponseStatusCodeSame(404);
        self::assertNull($this->seenAt($this->feed));
    }

    public function testRejectedFeedsCannotJoin(): void
    {
        self::conn()->executeStatement('UPDATE feeds SET status = ? WHERE id = ?', [FeedStatus::Rejected->value, $this->feed->getId()]);

        $this->check('https://example.com');

        self::assertResponseStatusCodeSame(404);
    }

    public function testNeighborsWrapAround(): void
    {
        $b = $this->member('B', 'https://b.example.org');
        $this->member('Antigo', 'https://antigo.example.org', '-40 days');
        $c = $this->member('C', 'https://c.example.org');
        $this->member('Pendente', 'https://pendente.example.org', status: FeedStatus::Pending);
        $this->check('https://example.com');

        $this->assertGoesTo('/webring/example-com/next', 'https://b.example.org');
        $this->assertGoesTo('/webring/b-example-org/next', 'https://c.example.org');
        $this->assertGoesTo('/webring/c-example-org/next', 'https://example.com');
        $this->assertGoesTo('/webring/example-com/prev', 'https://c.example.org');
        $this->assertGoesTo('/webring/b-example-org/prev', 'https://example.com');

        $this->client->request('GET', '/webring/b-example-org/random');
        self::assertContains($this->client->getResponse()->headers->get('Location'), [$c->getSiteUrl(), $this->feed->getSiteUrl()]);
        self::assertNotSame($b->getSiteUrl(), $this->client->getResponse()->headers->get('Location'));
    }

    public function testNonMembersGoToTheHub(): void
    {
        $this->member('Antigo', 'https://antigo.example.org', '-40 days');

        $this->assertGoesTo('/webring/antigo-example-org/next', '/webring');
        $this->assertGoesTo('/webring/inexistente/next', '/webring');
        $this->assertGoesTo('/webring/random', '/webring');
    }

    public function testAMemberAloneGoesToTheHub(): void
    {
        $this->check('https://example.com');

        $this->assertGoesTo('/webring/example-com/next', '/webring');
    }

    public function testHubListsMembers(): void
    {
        $this->member('Blog Membro', 'https://membro.example.org');

        $this->client->request('GET', '/webring');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Blog Membro');
        self::assertSelectorTextNotContains('main', 'Blog de Teste');
        self::assertSelectorExists('#webringSnippet');
    }

    public function testRateLimit(): void
    {
        // O kernel zera o cache em memória do limitador entre requisições, então
        // a cota é gasta direto, antes da requisição.
        $limiter = self::getContainer()->get('limiter.webring')->create('127.0.0.1');
        self::assertTrue($limiter->consume(60)->isAccepted());

        $this->check('https://desconhecido.com');
        self::assertResponseStatusCodeSame(429);
    }

    /**
     * @return array<string, string>
     */
    private function check(string $origin, ?string $page = null): array
    {
        $this->client->request('GET', '/webring/check', null === $page ? [] : ['page' => $page], server: ['HTTP_ORIGIN' => $origin]);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    private function assertGoesTo(string $path, string $location): void
    {
        $this->client->request('GET', $path);

        self::assertResponseRedirects($location);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    private function member(string $title, string $siteUrl, string $seen = 'now', FeedStatus $status = FeedStatus::Online): Feed
    {
        $feed = self::newFeed($title, $siteUrl)->setStatus($status);
        self::em()->persist($feed);
        self::em()->flush();

        self::conn()->executeStatement('UPDATE feeds SET webring_seen_at = ? WHERE id = ?', [(new \DateTimeImmutable($seen))->format('Y-m-d H:i:s'), $feed->getId()]);

        return $feed;
    }

    private function seenAt(Feed $feed): ?string
    {
        $value = self::conn()->fetchOne('SELECT webring_seen_at FROM feeds WHERE id = ?', [$feed->getId()]);

        return false === $value ? null : $value;
    }

    private static function conn(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }
}
