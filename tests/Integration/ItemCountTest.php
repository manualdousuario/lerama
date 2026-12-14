<?php

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\FeedItem;
use App\Service\Catalog;
use App\Service\ItemCountService;
use App\Tests\BasicData;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ItemCountTest extends KernelTestCase
{
    use BasicData;

    public function testCountersFollowTheItemLifecycle(): void
    {
        [$feed, $category, $tag] = self::seedBasicData();
        $this->assertCounts(1, 1, $feed, $category, $tag);

        $item = self::newItem(self::fresh($feed), 'Hidden', 'guid-2')->setIsVisible(false);
        self::em()->persist($item);
        self::em()->flush();
        $this->assertCounts(2, 1, $feed, $category, $tag);

        foreach ([[true, 2], [false, 1], [true, 2]] as [$visible, $expected]) {
            self::fresh($item)->setIsVisible($visible);
            self::em()->flush();
            $this->assertCounts(2, $expected, $feed, $category, $tag);
        }

        self::em()->remove(self::fresh($item));
        self::em()->flush();
        $this->assertCounts(1, 1, $feed, $category, $tag);
    }

    public function testRecountRebuildsAfterBulkInserts(): void
    {
        [$feed, $category, $tag] = self::seedBasicData();

        foreach ([['guid-3', 1], ['guid-4', 0]] as [$guid, $visible]) {
            self::em()->getConnection()->insert('feed_items', ['feed_id' => $feed->getId(), 'title' => 'x', 'url' => 'https://example.com/x', 'guid' => $guid, 'is_visible' => $visible]);
        }
        self::getContainer()->get(ItemCountService::class)->recountFeedAndTaxonomy($feed->getId());

        $this->assertCounts(3, 2, $feed, $category, $tag);
    }

    public function testDeletingAFeedRecountsWhatItLeaves(): void
    {
        [$feed, $category, $tag] = self::seedBasicData();

        self::em()->remove(self::fresh($feed));
        self::em()->flush();

        self::assertSame(0, self::fresh($category)->getItemCount());
        self::assertSame(0, self::fresh($tag)->getItemCount());
        self::assertSame(0, self::em()->getRepository(FeedItem::class)->count());
    }

    public function testChangingCategoriesRecountsBothSides(): void
    {
        [$feed, $blogs] = self::seedBasicData();
        self::em()->persist($news = new Category('Notícias', 'noticias'));
        self::em()->flush();

        $feed = self::fresh($feed);
        $feed->removeCategory(self::em()->find(Category::class, $blogs->getId()));
        $feed->addCategory(self::em()->find(Category::class, $news->getId()));
        self::em()->flush();

        self::assertSame(0, self::fresh($blogs)->getItemCount());
        self::assertSame(1, self::fresh($news)->getItemCount());
    }

    public function testWritesClearTheContentCache(): void
    {
        self::seedBasicData();
        $catalog = self::getContainer()->get(Catalog::class);
        self::assertCount(1, $catalog->categories());

        self::em()->persist(new Category('Outra', 'outra'));
        self::em()->flush();

        self::assertCount(2, $catalog->categories());
    }

    public function testExcerptFollowsTheContent(): void
    {
        [$feed] = self::seedBasicData();
        $item = self::em()->getRepository(FeedItem::class)->findOneBy(['guid' => 'guid-1']);
        self::assertSame('Conteúdo do artigo de teste com mais de trinta caracteres.', $item->getExcerpt());

        $item->setContent('<p>Outro texto <strong>com tags</strong> e entidades &amp; decodificadas.</p>');
        self::em()->flush();
        self::assertSame('Outro texto com tags e entidades & decodificadas.', self::fresh($item)->getExcerpt());
    }

    private function assertCounts(int $all, int $visible, object $feed, object $category, object $tag): void
    {
        $feed = self::fresh($feed);

        self::assertSame([$all, $visible], [$feed->getItemCount(), $feed->getVisibleItemCount()]);
        self::assertSame($visible, self::fresh($category)->getItemCount());
        self::assertSame($visible, self::fresh($tag)->getItemCount());
    }
}
