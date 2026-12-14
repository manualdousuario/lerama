<?php

namespace App\Tests;

use App\Entity\Category;
use App\Entity\Feed;
use App\Entity\FeedItem;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\FeedStatus;
use App\Enum\FeedType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Para uso em KernelTestCase e derivadas.
 */
trait BasicData
{
    protected static function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @return array{Feed, Category, Tag}
     */
    protected static function seedBasicData(): array
    {
        $category = new Category('Blogs', 'blogs');
        $tag = new Tag('Tecnologia', 'tecnologia');
        $feed = self::newFeed('Blog de Teste', 'https://example.com')->addCategory($category)->addTag($tag);

        foreach ([$category, $tag, $feed] as $entity) {
            self::em()->persist($entity);
        }
        self::em()->flush();

        self::em()->persist(self::newItem($feed, 'Artigo de Teste', 'guid-1')
            ->setAuthor('Autor')
            ->setContent('<p>Conteúdo do artigo de teste com mais de trinta caracteres.</p>'));
        self::em()->flush();

        return [$feed, $category, $tag];
    }

    protected static function newFeed(string $title, string $siteUrl): Feed
    {
        return (new Feed())
            ->setTitle($title)
            ->setSiteUrl($siteUrl)
            ->setFeedUrl($siteUrl.'/feed')
            ->setSlug(str_replace('.', '-', (string) parse_url($siteUrl, \PHP_URL_HOST)))
            ->setFeedType(FeedType::Rss2)
            ->setLanguage('pt_BR')
            ->setStatus(FeedStatus::Online);
    }

    protected static function newItem(Feed $feed, string $title, string $guid): FeedItem
    {
        return (new FeedItem())
            ->setFeed($feed)
            ->setTitle($title)
            ->setGuid($guid)
            ->setUrl($feed->getSiteUrl().'/'.$guid)
            ->setPublishedAt(new \DateTimeImmutable());
    }

    protected static function createAdmin(string $password = 'strong-password-123'): User
    {
        $user = (new User())->setName('admin')->setEmail('admin@lerama.local');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));

        self::em()->persist($user);
        self::em()->flush();

        return $user;
    }

    /**
     * Relê do banco: os contadores são escritos por SQL, sem passar pelo ORM.
     *
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected static function fresh(object $entity): object
    {
        self::em()->clear();

        return self::em()->find($entity::class, $entity->getId());
    }
}
