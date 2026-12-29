<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add learning groups and managed (pseudonymous) user accounts (block 17).
 */
final class Version20261229160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add learning_group table and managed account fields to app_user';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE learning_group (id BINARY(16) NOT NULL, manager_id BINARY(16) NOT NULL, name VARCHAR(120) NOT NULL, kind VARCHAR(20) NOT NULL, school_year VARCHAR(40) DEFAULT NULL, created_at DATETIME NOT NULL, archived_at DATETIME DEFAULT NULL, INDEX idx_learning_group_manager (manager_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE learning_group ADD CONSTRAINT fk_learning_group_manager FOREIGN KEY (manager_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE app_user CHANGE email email VARCHAR(180) DEFAULT NULL, ADD username VARCHAR(60) DEFAULT NULL, ADD managed_by_id BINARY(16) DEFAULT NULL, ADD learning_group_id BINARY(16) DEFAULT NULL, ADD must_change_password TINYINT(1) NOT NULL DEFAULT 0, ADD initial_password_shown_at DATETIME DEFAULT NULL, ADD active TINYINT(1) NOT NULL DEFAULT 1');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_username ON app_user (username)');
        $this->addSql('CREATE INDEX idx_user_managed_by ON app_user (managed_by_id)');
        $this->addSql('CREATE INDEX idx_user_learning_group ON app_user (learning_group_id)');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT fk_user_managed_by FOREIGN KEY (managed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT fk_user_learning_group FOREIGN KEY (learning_group_id) REFERENCES learning_group (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP FOREIGN KEY fk_user_learning_group');
        $this->addSql('ALTER TABLE app_user DROP FOREIGN KEY fk_user_managed_by');
        $this->addSql('DROP INDEX idx_user_learning_group ON app_user');
        $this->addSql('DROP INDEX idx_user_managed_by ON app_user');
        $this->addSql('DROP INDEX uniq_user_username ON app_user');
        $this->addSql('ALTER TABLE app_user DROP managed_by_id, DROP learning_group_id, DROP username, DROP must_change_password, DROP initial_password_shown_at, DROP active, CHANGE email email VARCHAR(180) NOT NULL');
        $this->addSql('ALTER TABLE learning_group DROP FOREIGN KEY fk_learning_group_manager');
        $this->addSql('DROP TABLE learning_group');
    }
}
