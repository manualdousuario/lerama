<?php

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\Tag;
use App\Enum\FeedStatus;
use App\Enum\FeedType;
use App\Service\FeedTypeDetector;
use App\Tests\BasicData;
use App\Twig\Component\SuggestFeedForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

final class SuggestFeedTest extends KernelTestCase
{
    use BasicData;
    use InteractsWithLiveComponents;

    private Feed $feed;
    private Category $category;
    private Tag $tag;

    protected function setUp(): void
    {
        [$this->feed, $this->category, $this->tag] = self::seedBasicData();
    }

    public function testCreatesAPendingFeed(): void
    {
        $html = $this->submit([]);

        self::assertStringContainsString('role="status"', $html);
        $feed = self::em()->getRepository(Feed::class)->findOneBy(['feedUrl' => 'https://novo.example.com/feed']);
        self::assertNotNull($feed);
        self::assertSame([FeedStatus::Pending, FeedType::Rss2, 'novo-example-com'], [$feed->getStatus(), $feed->getFeedType(), $feed->getSlug()]);
        self::assertSame(['Blogs'], $feed->getCategories()->map(static fn (Category $c): string => $c->getName())->getValues());
        self::assertSame(['Tecnologia'], $feed->getTags()->map(static fn (Tag $t): string => $t->getName())->getValues());
    }

    /**
     * @param array<string, string> $data
     */
    #[DataProvider('invalid')]
    public function testRejects(array $data, int $errors, ?string $type = 'rss2'): void
    {
        $html = $this->submit($data, $type);

        self::assertSame($errors, substr_count($html, 'class="form-error"'), $html);
        self::assertSame(1, self::em()->getRepository(Feed::class)->count());
    }

    public static function invalid(): iterable
    {
        yield 'campos vazios' => [['title' => '', 'feedUrl' => '', 'siteUrl' => ''], 3];
        yield 'título curto' => [['title' => 'ab'], 1];
        yield 'feed repetido' => [['feedUrl' => 'https://example.com/feed'], 1];
        yield 'não é feed' => [[], 1, null];
        yield 'rede interna' => [['feedUrl' => 'http://169.254.169.254/latest', 'siteUrl' => 'http://127.0.0.1/'], 2];
        yield 'mesma URL' => [['feedUrl' => 'https://novo.example.com', 'siteUrl' => 'https://novo.example.com'], 1];
        yield 'idioma e tag inválidos' => [['language' => 'xx', 'tag' => ''], 2];
    }

    public function testNotifiesTheAdmin(): void
    {
        $this->submit([]);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'admin@lerama.test');
        self::assertEmailHtmlBodyContains($email, 'Blog Novo');
        self::assertEmailHtmlBodyContains($email, 'https://novo.example.com/feed');
    }

    public function testRateLimit(): void
    {
        // Direto no componente: entre requisições do cliente de teste o cache em
        // memória, onde o limitador conta, é zerado.
        self::getContainer()->get(RequestStack::class)->push(Request::create('/'));
        $form = self::getContainer()->get(SuggestFeedForm::class);

        for ($i = 0; $i < 5; ++$i) {
            $form->errors = [];
            $form->submit();
            self::assertArrayNotHasKey('general', $form->errors);
        }

        $form->errors = [];
        $form->submit();
        self::assertSame(['general'], array_keys($form->errors));
    }

    public function testFeedBuilderListsTheSelectedSlugs(): void
    {
        $component = $this->createLiveComponent('FeedBuilder');
        $component->set('selectedCategories', [(string) $this->category->getId()])->set('selectedTags', [(string) $this->tag->getId()]);

        self::assertStringContainsString('/feed/rss?categories=blogs&amp;tags=tecnologia', (string) $component->render());
    }

    public function testShuffleOnlyOpensPublicUrls(): void
    {
        $component = $this->createLiveComponent('ShuffleBoard', ['currentUrl' => 'https://a.example', 'urlInput' => 'https://a.example']);

        $component->set('urlInput', 'javascript:alert(1)')->call('go');
        self::assertSame('https://a.example', $component->component()->currentUrl);

        $component->set('urlInput', 'https://b.example')->call('go');
        self::assertSame('https://b.example', $component->component()->currentUrl);

        $component->call('shuffle');
        self::assertSame('https://example.com', $component->component()->currentUrl);
    }

    /**
     * @param array<string, string> $data
     */
    private function submit(array $data, ?string $type = 'rss2'): string
    {
        $detector = $this->createStub(FeedTypeDetector::class);
        $detector->method('detectType')->willReturn($type);
        self::getContainer()->set(FeedTypeDetector::class, $detector);

        // Sem isto o cliente recria o container a cada requisição, e o detector
        // de verdade iria à rede.
        $client = self::getContainer()->get('test.client');
        $client->disableReboot();
        $component = $this->createLiveComponent('SuggestFeedForm', client: $client);

        foreach ($data + [
            'title' => 'Blog Novo',
            'feedUrl' => 'https://novo.example.com/feed',
            'siteUrl' => 'https://novo.example.com',
            'language' => 'pt_BR',
            'category' => (string) $this->category->getId(),
            'tag' => (string) $this->tag->getId(),
        ] as $field => $value) {
            $component->set($field, $value);
        }

        return (string) $component->call('submit')->render();
    }
}
