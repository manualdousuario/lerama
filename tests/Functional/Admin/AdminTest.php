<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\FeedItem;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\FeedStatus;
use App\Enum\FeedType;
use App\Tests\BasicData;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminTest extends WebTestCase
{
    use BasicData;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testGuestIsSentToLogin(): void
    {
        foreach (['/admin', '/admin/feeds', '/admin/categories'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/admin/login');
        }
    }

    public function testLoginAndLogout(): void
    {
        self::createAdmin();

        $this->login('errada');
        self::assertResponseRedirects('/admin/login');
        $this->client->request('GET', '/admin/feeds');
        self::assertResponseRedirects('/admin/login');

        $this->login('strong-password-123');
        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertResponseRedirects('/admin/feed-items');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/logout');
        self::assertResponseRedirects('/admin/login');
        $this->client->request('GET', '/admin/feeds');
        self::assertResponseRedirects('/admin/login');
    }

    /**
     * Hash gerado por Hash::make() do Laravel: quem já tem conta continua entrando.
     */
    public function testPasswordFromTheLaravelVersionStillWorks(): void
    {
        self::em()->persist((new User())->setName('antigo')->setEmail('admin@lerama.local')->setPassword(password_hash('strong-password-123', \PASSWORD_BCRYPT, ['cost' => 12])));
        self::em()->flush();

        $this->login('strong-password-123');

        self::assertResponseRedirects('/admin');
    }

    #[DataProvider('locales')]
    public function testPagesRenderWithoutRawTranslationKeys(string $url): void
    {
        [$feed] = $this->signIn();

        $this->client->request('GET', str_replace('{feed}', (string) $feed->getId(), $url));

        self::assertResponseIsSuccessful();
        self::assertDoesNotMatchRegularExpression('/>\s*(admin|common|nav|feeds|status|suggest)\.[a-z_.]+\s*</', (string) $this->client->getResponse()->getContent());
    }

    public static function locales(): iterable
    {
        foreach (['/admin/feed-items', '/admin/feeds', '/admin/feeds/new', '/admin/feeds/{feed}/edit', '/admin/categories', '/admin/categories/new', '/admin/tags', '/admin/tags/new'] as $url) {
            yield $url => [$url];
        }
    }

    public function testCreatingAFeedGeneratesSlugAndForcesOnline(): void
    {
        [, $category] = $this->signIn();

        $this->submit('/admin/feeds/new', 'Feed', [
            'title' => 'Blog Novo',
            'siteUrl' => 'https://novo.example.com/secao',
            'feedUrl' => 'https://novo.example.com/feed.xml',
            'language' => 'pt_BR',
            'feedType' => 'atom',
            'categories' => [(string) $category->getId()],
        ]);

        self::assertResponseRedirects();
        $feed = $this->feedByTitle('Blog Novo');
        self::assertNotNull($feed);
        self::assertSame(['novo-example-com-secao', FeedStatus::Online, FeedType::Atom], [$feed->getSlug(), $feed->getStatus(), $feed->getFeedType()]);
        self::assertCount(1, $feed->getCategories());
    }

    public function testPrivateUrlsAreRejected(): void
    {
        $this->signIn();

        $this->submit('/admin/feeds/new', 'Feed', [
            'title' => 'Interno',
            'siteUrl' => 'http://127.0.0.1/painel',
            'feedUrl' => 'http://127.0.0.1/feed.xml',
            'language' => 'pt_BR',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertAnySelectorTextContains('.invalid-feedback', 'A URL do site deve ser uma URL válida');
        self::assertAnySelectorTextContains('.invalid-feedback', 'A URL do feed deve ser uma URL válida');
        self::assertNull($this->feedByTitle('Interno'));
    }

    public function testSlugOnlyChangesWithTheSiteUrlAndBlankTypeIsKept(): void
    {
        [$feed] = $this->signIn();
        $url = '/admin/feeds/'.$feed->getId().'/edit';

        $this->submit($url, 'Feed', ['title' => 'Título Novo', 'feedType' => '']);
        self::assertResponseRedirects();
        $feed = self::fresh($feed);
        self::assertSame(['Título Novo', 'example-com', FeedType::Rss2], [$feed->getTitle(), $feed->getSlug(), $feed->getFeedType()]);

        $this->submit($url, 'Feed', ['siteUrl' => 'https://outro.example.org']);
        self::assertSame('outro-example-org', self::fresh($feed)->getSlug());
    }

    public function testFeedSearchCoversUrls(): void
    {
        $this->signIn();
        self::em()->persist(self::newFeed('Outro Blog', 'https://outro.test'));
        self::em()->flush();

        $this->client->request('GET', '/admin/feeds?query=outro.test');

        self::assertSelectorTextContains('table', 'Outro Blog');
        self::assertSelectorTextNotContains('table', 'Blog de Teste');
    }

    public function testInlineStatus(): void
    {
        [$feed] = $this->signIn();

        $form = $this->client->request('GET', '/admin/feeds')->filter('form[action$="/status"]')->form(['status' => 'rejected']);
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertSame(FeedStatus::Rejected, self::fresh($feed)->getStatus());
    }

    public function testInlineStatusRequiresTheToken(): void
    {
        [$feed] = $this->signIn();

        $this->client->request('POST', '/admin/feeds/'.$feed->getId().'/status', ['status' => 'rejected']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(FeedStatus::Online, self::fresh($feed)->getStatus());
    }

    public function testBulkStatus(): void
    {
        [$feed] = $this->signIn();

        $this->bulk('bulkStatus', $feed, 'paused');

        self::assertSame(FeedStatus::Paused, self::fresh($feed)->getStatus());
    }

    public function testBulkCategoriesReplaceAndRecount(): void
    {
        [$feed, $old] = $this->signIn();
        self::em()->persist($new = new Category('Notícias', 'noticias'));
        self::em()->flush();

        $this->bulk('bulkCategories', $feed, (string) $new->getId());

        self::assertSame(['Notícias'], self::fresh($feed)->getCategories()->map(static fn (Category $c): string => $c->getName())->getValues());
        self::assertSame(1, self::fresh($new)->getItemCount());
        self::assertSame(0, self::fresh($old)->getItemCount());
    }

    public function testBulkTagsReplaceAndRecount(): void
    {
        [$feed, , $old] = $this->signIn();
        self::em()->persist($new = new Tag('Cultura', 'cultura'));
        self::em()->flush();

        $this->bulk('bulkTags', $feed, (string) $new->getId());

        self::assertSame(1, self::fresh($new)->getItemCount());
        self::assertSame(0, self::fresh($old)->getItemCount());
    }

    public function testTogglingAnItemUpdatesTheCounters(): void
    {
        [$feed, $category] = $this->signIn();
        $url = $this->client->request('GET', '/admin/feed-items')->filter('[data-toggle-url]')->attr('data-toggle-url');

        $this->client->xmlHttpRequest('PATCH', $url.'&newValue=false');

        self::assertResponseIsSuccessful();
        self::assertFalse(self::em()->getRepository(FeedItem::class)->findOneBy(['guid' => 'guid-1'])->isVisible());
        self::assertSame(0, self::fresh($category)->getItemCount());
    }

    public function testItemsCannotBeCreatedOrDeleted(): void
    {
        $this->signIn();
        $this->client->request('GET', '/admin/feed-items/new');

        self::assertResponseStatusCodeSame(403);
    }

    public function testItemsFilteredByFeed(): void
    {
        $this->signIn();
        self::em()->persist($other = self::newFeed('Outro', 'https://outro.test'));
        self::em()->persist(self::newItem($other, 'Item do outro feed', 'guid-outro'));
        self::em()->flush();

        $this->client->request('GET', '/admin/feed-items?filters[feed][comparison]==&filters[feed][value]='.$other->getId());

        self::assertSelectorTextContains('table', 'Item do outro feed');
        self::assertSelectorTextNotContains('table', 'Artigo de Teste');
    }

    public function testTaxonomySlugIsGeneratedAndUnique(): void
    {
        $this->signIn();

        $this->submit('/admin/categories/new', 'Category', ['name' => 'Ciência & Tecnologia', 'slug' => '']);
        self::assertResponseRedirects();
        self::assertNotNull(self::em()->getRepository(Category::class)->findOneBy(['slug' => 'ciencia-tecnologia']));

        $this->submit('/admin/categories/new', 'Category', ['name' => 'Outros Blogs', 'slug' => 'blogs']);
        self::assertResponseStatusCodeSame(422);

        $this->submit('/admin/tags/new', 'Tag', ['name' => 'Programação', 'slug' => '']);
        self::assertNotNull(self::em()->getRepository(Tag::class)->findOneBy(['slug' => 'programacao']));
    }

    public function testEditingATaxonomyKeepsItsOwnSlug(): void
    {
        [, $category] = $this->signIn();

        $this->submit('/admin/categories/'.$category->getId().'/edit', 'Category', ['name' => 'Blogs Pessoais', 'slug' => 'blogs']);

        self::assertResponseRedirects();
        self::assertSame(['Blogs Pessoais', 'blogs'], [self::fresh($category)->getName(), self::fresh($category)->getSlug()]);
    }

    public function testDeletingATagKeepsTheFeeds(): void
    {
        [, , $tag] = $this->signIn();
        $token = $this->client->request('GET', '/admin/tags')->filter('input[name="token"]')->attr('value');

        $this->client->request('POST', '/admin/tags/'.$tag->getId().'/delete', ['token' => $token]);

        self::assertResponseRedirects();
        self::assertSame(0, self::em()->getRepository(Tag::class)->count());
        self::assertSame(1, self::em()->getRepository(Feed::class)->count());
    }

    /**
     * @return array{Feed, Category, Tag}
     */
    private function signIn(): array
    {
        $data = self::seedBasicData();
        $this->client->loginUser(self::createAdmin());

        return $data;
    }

    private function login(string $password): void
    {
        $form = $this->client->request('GET', '/admin/login')->filter('form')->form([
            '_username' => 'admin@lerama.local',
            '_password' => $password,
        ]);
        $this->client->submit($form);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submit(string $url, string $name, array $values): void
    {
        $form = $this->client->request('GET', $url)->filter('form[name="'.$name.'"]')->form();

        foreach ($values as $field => $value) {
            $form[$name.'['.$field.']'] = $value;
        }

        $this->client->submit($form);
    }

    /**
     * As duas etapas: escolher os feeds na lista e depois o novo valor.
     */
    private function bulk(string $action, Feed $feed, string $value): void
    {
        $button = $this->client->request('GET', '/admin/feeds')->filter('[data-action-name="'.$action.'"]');

        $page = $this->client->request('POST', $button->attr('data-action-url') ?? $button->attr('href'), [
            'batchActionName' => $action,
            'entityFqcn' => Feed::class,
            'batchActionCsrfToken' => $button->attr('data-action-csrf-token'),
            'batchActionEntityIds' => [(string) $feed->getId()],
        ]);
        self::assertResponseIsSuccessful();

        $form = $page->filter('form[action*="/bulk-"]')->form();
        $this->client->request('POST', $form->getUri(), $form->getPhpValues() + ['values' => [$value]]);
        self::assertResponseRedirects('/admin/feeds');
    }

    private function feedByTitle(string $title): ?Feed
    {
        return self::em()->getRepository(Feed::class)->findOneBy(['title' => $title]);
    }
}
