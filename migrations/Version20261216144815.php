<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create the daily_fact table (block 8: daily facts).
 */
final class Version20261216144815 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create daily_fact table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE daily_fact (id BINARY(16) NOT NULL, fact_key VARCHAR(80) NOT NULL, text VARCHAR(300) NOT NULL, source VARCHAR(255) NOT NULL, source_url VARCHAR(255) DEFAULT NULL, origin VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, reviewed_at DATETIME DEFAULT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, profession_id BINARY(16) DEFAULT NULL, created_by_id BINARY(16) DEFAULT NULL, reviewed_by_id BINARY(16) DEFAULT NULL, UNIQUE INDEX uniq_daily_fact_key (fact_key), INDEX IDX_2BA24400FDEF8996 (profession_id), INDEX IDX_2BA24400B03A8386 (created_by_id), INDEX IDX_2BA24400FC6B21F1 (reviewed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE daily_fact ADD CONSTRAINT FK_2BA24400FDEF8996 FOREIGN KEY (profession_id) REFERENCES profession (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE daily_fact ADD CONSTRAINT FK_2BA24400B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE daily_fact ADD CONSTRAINT FK_2BA24400FC6B21F1 FOREIGN KEY (reviewed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE daily_fact DROP FOREIGN KEY FK_2BA24400FDEF8996');
        $this->addSql('ALTER TABLE daily_fact DROP FOREIGN KEY FK_2BA24400B03A8386');
        $this->addSql('ALTER TABLE daily_fact DROP FOREIGN KEY FK_2BA24400FC6B21F1');
        $this->addSql('DROP TABLE daily_fact');
    }
}
