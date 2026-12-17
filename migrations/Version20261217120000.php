<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Store the review note (e.g. rejection reason) for lessons and daily facts
 * (block 10: admin/workflow UI).
 */
final class Version20261217120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add review_note to lesson and daily_fact';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lesson ADD review_note VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE daily_fact ADD review_note VARCHAR(500) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lesson DROP review_note');
        $this->addSql('ALTER TABLE daily_fact DROP review_note');
    }
}
