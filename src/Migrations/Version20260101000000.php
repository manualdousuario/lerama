<?php

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Esquema base. O SQL é escrito à mão porque índices com prefixo, FULLTEXT e
 * ENUM não sobrevivem ao diff do Doctrine, e é idempotente porque os bancos das
 * versões 4.x (Laravel) já têm estas tabelas.
 */
final class Version20260101000000 extends AbstractMigration
{
    private const TABLE_OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    public function getDescription(): string
    {
        return 'Esquema base do Lerama';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE IF NOT EXISTS users (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) NOT NULL,
            email_verified_at TIMESTAMP NULL DEFAULT NULL,
            password VARCHAR(255) NOT NULL,
            remember_token VARCHAR(100) DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY users_email_unique (email)
        ) '.self::TABLE_OPTIONS);

        $this->addSql("CREATE TABLE IF NOT EXISTS feeds (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            feed_url VARCHAR(512) NOT NULL,
            site_url VARCHAR(512) NOT NULL,
            slug VARCHAR(255) DEFAULT NULL,
            feed_type ENUM('rss1','rss2','atom','rdf','csv','json','xml') NOT NULL,
            last_post_id VARCHAR(255) DEFAULT NULL,
            last_checked DATETIME DEFAULT NULL,
            last_updated DATETIME DEFAULT NULL,
            next_fetch_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
            etag VARCHAR(255) DEFAULT NULL,
            last_modified VARCHAR(64) DEFAULT NULL,
            status ENUM('online','offline','paused','pending','rejected') DEFAULT 'online',
            last_error TEXT DEFAULT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            language VARCHAR(5) DEFAULT NULL,
            submitter_email VARCHAR(255) DEFAULT NULL,
            retry_count INT UNSIGNED NOT NULL DEFAULT 0,
            retry_proxy TINYINT(1) NOT NULL DEFAULT 0,
            paused_at DATETIME DEFAULT NULL,
            proxy_only TINYINT(1) NOT NULL DEFAULT 0,
            shuffle TINYINT(1) NOT NULL DEFAULT 1,
            last_feed_item_id INT UNSIGNED DEFAULT NULL,
            item_count INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY feed_url (feed_url(255)),
            UNIQUE KEY idx_feed_slug_unique (slug),
            KEY idx_feed_status (status),
            KEY idx_feed_type (feed_type),
            KEY idx_last_checked (last_checked),
            KEY idx_last_updated (last_updated),
            KEY idx_status_checked (status, last_checked),
            KEY idx_language (language),
            KEY idx_status_next_fetch (status, next_fetch_at),
            KEY idx_shuffle (shuffle),
            KEY idx_status_shuffle (status, shuffle),
            KEY idx_last_feed_item_id (last_feed_item_id),
            KEY idx_title (title(100))
        ) ".self::TABLE_OPTIONS);

        $this->addSql('CREATE TABLE IF NOT EXISTS feed_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            feed_id INT UNSIGNED NOT NULL,
            title VARCHAR(512) NOT NULL,
            author VARCHAR(255) DEFAULT NULL,
            content MEDIUMTEXT DEFAULT NULL,
            url VARCHAR(512) NOT NULL,
            image_url VARCHAR(512) DEFAULT NULL,
            image_fetched_at DATETIME DEFAULT NULL,
            guid VARCHAR(255) NOT NULL,
            published_at DATETIME DEFAULT NULL,
            is_visible TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_item (feed_id, guid),
            KEY idx_published_at (published_at),
            KEY idx_is_visible (is_visible),
            KEY idx_feed_published (feed_id, published_at),
            KEY idx_feed_visible (feed_id, is_visible),
            KEY idx_visible_published (is_visible, published_at),
            KEY idx_feed_visible_published (feed_id, is_visible, published_at),
            KEY idx_guid (guid),
            KEY idx_image_fetched_at (image_fetched_at),
            FULLTEXT KEY idx_title_content (title, content),
            CONSTRAINT feed_items_ibfk_1 FOREIGN KEY (feed_id) REFERENCES feeds (id) ON DELETE CASCADE
        ) '.self::TABLE_OPTIONS);

        foreach (['categories', 'tags'] as $table) {
            $this->addSql("CREATE TABLE IF NOT EXISTS {$table} (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(100) NOT NULL,
                slug VARCHAR(100) NOT NULL,
                item_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY slug (slug)
            ) ".self::TABLE_OPTIONS);
        }

        foreach ([['feed_categories', 'category', 'categories'], ['feed_tags', 'tag', 'tags']] as [$pivot, $name, $target]) {
            $this->addSql("CREATE TABLE IF NOT EXISTS {$pivot} (
                feed_id INT UNSIGNED NOT NULL,
                {$name}_id INT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (feed_id, {$name}_id),
                KEY idx_{$name}_id ({$name}_id),
                KEY idx_feed_{$name}_lookup ({$name}_id, feed_id),
                CONSTRAINT {$pivot}_ibfk_1 FOREIGN KEY (feed_id) REFERENCES feeds (id) ON DELETE CASCADE,
                CONSTRAINT {$pivot}_ibfk_2 FOREIGN KEY ({$name}_id) REFERENCES {$target} (id) ON DELETE CASCADE
            ) ".self::TABLE_OPTIONS);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Desfazer o esquema base apagaria todos os dados.');
    }
}
