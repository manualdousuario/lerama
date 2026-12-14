<?php

namespace App\Migrations;

use App\Support\Excerpt;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Colunas derivadas e índice de created_at. Só preenche o que acabou de criar,
 * então não mexe em bancos que já passaram por isso na versão 4.x.
 */
final class Version20260726000001 extends AbstractMigration
{
    private const BATCH = 500;

    private bool $fillExcerpt = false;

    public function getDescription(): string
    {
        return 'Adiciona excerpt, visible_item_count e o índice de created_at';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$this->exists('COLUMNS', 'COLUMN_NAME', 'feed_items', 'excerpt')) {
            $this->fillExcerpt = true;
            $this->addSql('ALTER TABLE feed_items ADD excerpt VARCHAR('.Excerpt::STORAGE_LENGTH.') DEFAULT NULL AFTER content');
        }

        if (!$this->exists('COLUMNS', 'COLUMN_NAME', 'feeds', 'visible_item_count')) {
            $this->addSql('ALTER TABLE feeds ADD visible_item_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER item_count');
            $this->addSql('UPDATE feeds f SET f.visible_item_count = (
                SELECT COUNT(*) FROM feed_items WHERE feed_id = f.id AND is_visible = 1
            ), f.updated_at = f.updated_at');
        }

        if (!$this->exists('STATISTICS', 'INDEX_NAME', 'feed_items', 'idx_created_at')) {
            $this->addSql('CREATE INDEX idx_created_at ON feed_items (created_at)');
        }
    }

    public function postUp(Schema $schema): void
    {
        if (!$this->fillExcerpt) {
            return;
        }

        $lastId = 0;

        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, content FROM feed_items WHERE id > ? ORDER BY id LIMIT '.self::BATCH,
                [$lastId],
            );

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $this->connection->executeStatement(
                    'UPDATE feed_items SET excerpt = ?, updated_at = updated_at WHERE id = ?',
                    [Excerpt::forStorage($row['content']), $lastId],
                );
            }
        } while (self::BATCH === \count($rows));
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_created_at ON feed_items');
        $this->addSql('ALTER TABLE feed_items DROP excerpt');
        $this->addSql('ALTER TABLE feeds DROP visible_item_count');
    }

    private function exists(string $view, string $column, string $table, string $name): bool
    {
        return (bool) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.{$view} WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND {$column} = ?",
            [$table, $name],
        );
    }
}
