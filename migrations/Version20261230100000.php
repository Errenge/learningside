<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create upload table for the private file inbox (block 20).
 */
final class Version20261230100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create upload table for private file uploads';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE upload (id BINARY(16) NOT NULL, uploaded_by_id BINARY(16) NOT NULL, assigned_to_id BINARY(16) DEFAULT NULL, original_name VARCHAR(255) NOT NULL, stored_path VARCHAR(64) NOT NULL, mime_type VARCHAR(100) NOT NULL, size_bytes INT NOT NULL, note LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, review_note VARCHAR(500) DEFAULT NULL, rights_confirmed_at DATETIME NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX idx_upload_uploaded_by (uploaded_by_id), INDEX idx_upload_assigned_to (assigned_to_id), INDEX idx_upload_status (status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE upload ADD CONSTRAINT fk_upload_uploaded_by FOREIGN KEY (uploaded_by_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE upload ADD CONSTRAINT fk_upload_assigned_to FOREIGN KEY (assigned_to_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE upload DROP FOREIGN KEY fk_upload_assigned_to');
        $this->addSql('ALTER TABLE upload DROP FOREIGN KEY fk_upload_uploaded_by');
        $this->addSql('DROP TABLE upload');
    }
}
