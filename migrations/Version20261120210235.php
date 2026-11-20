<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create profession, topic and lesson tables (content model, phase 1b).
 */
final class Version20261120210235 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create profession, topic and lesson tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE profession (id BINARY(16) NOT NULL, slug VARCHAR(100) NOT NULL, name VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, active TINYINT NOT NULL, UNIQUE INDEX uniq_profession_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE topic (id BINARY(16) NOT NULL, area VARCHAR(255) NOT NULL, slug VARCHAR(100) NOT NULL, title VARCHAR(200) NOT NULL, description LONGTEXT DEFAULT NULL, lf_number INT DEFAULT NULL, sort_order INT NOT NULL, profession_id BINARY(16) NOT NULL, UNIQUE INDEX uniq_topic_profession_slug_area (profession_id, slug, area), INDEX IDX_9D40DE1BFDEF8996 (profession_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE lesson (id BINARY(16) NOT NULL, slug VARCHAR(120) NOT NULL, title VARCHAR(200) NOT NULL, body_markdown LONGTEXT NOT NULL, status VARCHAR(255) NOT NULL, source VARCHAR(255) NOT NULL, reviewed_at DATETIME DEFAULT NULL, sort_order INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, topic_id BINARY(16) NOT NULL, created_by_id BINARY(16) DEFAULT NULL, reviewed_by_id BINARY(16) DEFAULT NULL, UNIQUE INDEX uniq_lesson_topic_slug (topic_id, slug), INDEX IDX_F87474F31F55203D (topic_id), INDEX IDX_F87474F3B03A8386 (created_by_id), INDEX IDX_F87474F3FC6B21F1 (reviewed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE topic ADD CONSTRAINT FK_9D40DE1BFDEF8996 FOREIGN KEY (profession_id) REFERENCES profession (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE lesson ADD CONSTRAINT FK_F87474F31F55203D FOREIGN KEY (topic_id) REFERENCES topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE lesson ADD CONSTRAINT FK_F87474F3B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE lesson ADD CONSTRAINT FK_F87474F3FC6B21F1 FOREIGN KEY (reviewed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lesson DROP FOREIGN KEY FK_F87474F31F55203D');
        $this->addSql('ALTER TABLE lesson DROP FOREIGN KEY FK_F87474F3B03A8386');
        $this->addSql('ALTER TABLE lesson DROP FOREIGN KEY FK_F87474F3FC6B21F1');
        $this->addSql('ALTER TABLE topic DROP FOREIGN KEY FK_9D40DE1BFDEF8996');
        $this->addSql('DROP TABLE lesson');
        $this->addSql('DROP TABLE profession');
        $this->addSql('DROP TABLE topic');
    }
}
