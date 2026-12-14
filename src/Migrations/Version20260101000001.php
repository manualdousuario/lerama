<?php

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Remove os triggers das versões 3.x: quem mantém os contadores é
 * App\Service\ItemCountService. Com os dois ativos, tudo contaria em dobro.
 */
final class Version20260101000001 extends AbstractMigration
{
    private const TRIGGERS = [
        'update_feed_item_count_on_insert',
        'update_feed_item_count_on_delete',
        'update_category_count_on_insert',
        'update_category_count_on_delete',
        'update_category_count_on_update',
        'update_tag_count_on_insert',
        'update_tag_count_on_delete',
        'update_tag_count_on_update',
        'update_category_count_on_feed_category_insert',
        'update_category_count_on_feed_category_delete',
        'update_tag_count_on_feed_tag_insert',
        'update_tag_count_on_feed_tag_delete',
    ];

    public function getDescription(): string
    {
        return 'Remove os triggers de contagem das versões 3.x e normaliza o idioma pt-BR';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (self::TRIGGERS as $trigger) {
            $this->addSql("DROP TRIGGER IF EXISTS `{$trigger}`");
        }

        $this->addSql("UPDATE feeds SET language = 'pt_BR' WHERE language = 'pt-BR'");
    }

    public function down(Schema $schema): void
    {
        // Os triggers não voltam: duplicariam as contagens.
    }
}
