<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Link uploads to profession/topic and exercises to their source upload (block 21).
 */
final class Version20261230110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add profession/topic to upload and created_from_upload to exercise';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE upload ADD profession_id BINARY(16) DEFAULT NULL, ADD topic_id BINARY(16) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_upload_profession ON upload (profession_id)');
        $this->addSql('CREATE INDEX idx_upload_topic ON upload (topic_id)');
        $this->addSql('ALTER TABLE upload ADD CONSTRAINT fk_upload_profession FOREIGN KEY (profession_id) REFERENCES profession (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE upload ADD CONSTRAINT fk_upload_topic FOREIGN KEY (topic_id) REFERENCES topic (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE exercise ADD created_from_upload_id BINARY(16) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_exercise_created_from_upload ON exercise (created_from_upload_id)');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT fk_exercise_created_from_upload FOREIGN KEY (created_from_upload_id) REFERENCES upload (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY fk_exercise_created_from_upload');
        $this->addSql('DROP INDEX idx_exercise_created_from_upload ON exercise');
        $this->addSql('ALTER TABLE exercise DROP created_from_upload_id');
        $this->addSql('ALTER TABLE upload DROP FOREIGN KEY fk_upload_topic');
        $this->addSql('ALTER TABLE upload DROP FOREIGN KEY fk_upload_profession');
        $this->addSql('DROP INDEX idx_upload_topic ON upload');
        $this->addSql('DROP INDEX idx_upload_profession ON upload');
        $this->addSql('ALTER TABLE upload DROP topic_id, DROP profession_id');
    }
}
