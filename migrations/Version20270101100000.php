<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add sample solution for free-text exercises (exercise and revision snapshots).
 */
final class Version20270101100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add sample_solution_markdown to exercise and exercise_revision';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise ADD sample_solution_markdown LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE exercise_revision ADD sample_solution_markdown LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise DROP sample_solution_markdown');
        $this->addSql('ALTER TABLE exercise_revision DROP sample_solution_markdown');
    }
}
