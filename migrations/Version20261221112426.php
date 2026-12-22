<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add a stable slug per topic to exercises for idempotent content imports
 * (block 12: exercise import).
 *
 * The exercise table was introduced in block 11 and is still empty in all
 * environments, so adding the non-null column directly is safe.
 */
final class Version20261221112426 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add slug and unique (topic, slug) to exercise';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise ADD slug VARCHAR(120) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_exercise_topic_slug ON exercise (topic_id, slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_exercise_topic_slug ON exercise');
        $this->addSql('ALTER TABLE exercise DROP slug');
    }
}
