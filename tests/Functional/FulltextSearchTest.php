<?php

namespace App\Tests\Functional;

use App\Tests\BasicData;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * O índice FULLTEXT do InnoDB só enxerga linhas já confirmadas, por isso estes
 * testes rodam fora da transação e limpam o que criaram.
 */
#[SkipDatabaseRollback]
final class FulltextSearchTest extends WebTestCase
{
    use BasicData;

    protected function tearDown(): void
    {
        foreach (['feeds', 'categories', 'tags', 'users'] as $table) {
            self::em()->getConnection()->executeStatement("DELETE FROM {$table}");
        }

        parent::tearDown();
    }

    public function testPublicAndAdminSearch(): void
    {
        $client = self::createClient();
        [$feed] = self::seedBasicData();
        self::em()->persist(self::newItem($feed, 'Receita de confeitaria', 'guid-bolo')->setContent('<p>Açúcar</p>'));
        self::em()->flush();

        $client->request('GET', '/?search=confeitaria');
        self::assertSelectorTextContains('main', 'Receita de confeitaria');
        self::assertSelectorTextNotContains('main', 'Artigo de Teste');

        $client->loginUser(self::createAdmin());
        $client->request('GET', '/admin/feed-items?query=confeitaria');
        self::assertSelectorTextContains('table', 'Receita de confeitaria');
        self::assertSelectorTextNotContains('table', 'Artigo de Teste');
    }
}
