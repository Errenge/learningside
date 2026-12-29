<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add source_exercise_id to exercise to remember the origin when a pending
 * change was promoted into a new exercise.
 */
final class Version20261229120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add source_exercise_id to exercise (promoted origin)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise ADD source_exercise_id BINARY(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT FK_exercise_source_exercise FOREIGN KEY (source_exercise_id) REFERENCES exercise (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_AEDAD51CD54BC5BA ON exercise (source_exercise_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY FK_exercise_source_exercise');
        $this->addSql('DROP INDEX IDX_AEDAD51CD54BC5BA ON exercise');
        $this->addSql('ALTER TABLE exercise DROP source_exercise_id');
    }
}
