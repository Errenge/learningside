<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Topic slugs are unique per profession (drop area from the unique key).
 *
 * The new index is created first so the foreign key on profession_id never
 * loses its backing index.
 */
final class Version20261217104134 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Make topic slug unique per profession (profession_id, slug)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX uniq_topic_profession_slug ON topic (profession_id, slug)');
        $this->addSql('DROP INDEX uniq_topic_profession_slug_area ON topic');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE UNIQUE INDEX uniq_topic_profession_slug_area ON topic (profession_id, slug, area)');
        $this->addSql('DROP INDEX uniq_topic_profession_slug ON topic');
    }
}
