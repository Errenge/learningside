<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create exercise_revision table for pending changes and version history
 * (block 12: exercise revision safety/history).
 */
final class Version20261221130337 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create exercise_revision table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE exercise_revision (id BINARY(16) NOT NULL, version_number INT NOT NULL, slug VARCHAR(120) NOT NULL, type VARCHAR(255) NOT NULL, difficulty VARCHAR(255) NOT NULL, question_markdown LONGTEXT NOT NULL, explanation_markdown LONGTEXT NOT NULL, options JSON NOT NULL, source VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, reviewed_at DATETIME DEFAULT NULL, review_note VARCHAR(500) DEFAULT NULL, created_at DATETIME NOT NULL, exercise_id BINARY(16) NOT NULL, reviewed_by_id BINARY(16) DEFAULT NULL, UNIQUE INDEX uniq_exercise_revision_version (exercise_id, version_number), INDEX IDX_6B0FB524E934951A (exercise_id), INDEX IDX_6B0FB524FC6B21F1 (reviewed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE exercise_revision ADD CONSTRAINT FK_6B0FB524E934951A FOREIGN KEY (exercise_id) REFERENCES exercise (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE exercise_revision ADD CONSTRAINT FK_6B0FB524FC6B21F1 FOREIGN KEY (reviewed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise_revision DROP FOREIGN KEY FK_6B0FB524E934951A');
        $this->addSql('ALTER TABLE exercise_revision DROP FOREIGN KEY FK_6B0FB524FC6B21F1');
        $this->addSql('DROP TABLE exercise_revision');
    }
}
