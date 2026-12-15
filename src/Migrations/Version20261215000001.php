<?php

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Webring: guarda quando o script apareceu pela última vez no site
 */
final class Version20261215000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adiciona feeds.webring_seen_at para o webring';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$this->exists('COLUMNS', 'COLUMN_NAME', 'feeds', 'webring_seen_at')) {
            $this->addSql('ALTER TABLE feeds ADD webring_seen_at DATETIME DEFAULT NULL AFTER paused_at');
        }

        if (!$this->exists('STATISTICS', 'INDEX_NAME', 'feeds', 'idx_webring_seen_at')) {
            $this->addSql('CREATE INDEX idx_webring_seen_at ON feeds (webring_seen_at)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_webring_seen_at ON feeds');
        $this->addSql('ALTER TABLE feeds DROP webring_seen_at');
    }

    private function exists(string $view, string $column, string $table, string $name): bool
    {
        return (bool) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.{$view} WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND {$column} = ?",
            [$table, $name],
        );
    }
}
