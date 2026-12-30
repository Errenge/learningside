<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add invite table for e-mail invitations of apprentices (block 18).
 */
final class Version20261229180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create invite table for e-mail invitations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE invite (id BINARY(16) NOT NULL, invited_by_id BINARY(16) NOT NULL, learning_group_id BINARY(16) DEFAULT NULL, email VARCHAR(180) NOT NULL, display_name VARCHAR(100) DEFAULT NULL, token_hash VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, expires_at DATETIME NOT NULL, accepted_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_invite_token_hash (token_hash), INDEX idx_invite_invited_by (invited_by_id), INDEX idx_invite_learning_group (learning_group_id), INDEX idx_invite_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE invite ADD CONSTRAINT fk_invite_invited_by FOREIGN KEY (invited_by_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE invite ADD CONSTRAINT fk_invite_learning_group FOREIGN KEY (learning_group_id) REFERENCES learning_group (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invite DROP FOREIGN KEY fk_invite_learning_group');
        $this->addSql('ALTER TABLE invite DROP FOREIGN KEY fk_invite_invited_by');
        $this->addSql('DROP TABLE invite');
    }
}
