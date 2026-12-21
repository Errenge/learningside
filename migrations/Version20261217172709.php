<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create exercise, exercise_option and attempt tables (block 11: exercise model).
 */
final class Version20261217172709 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create exercise, exercise_option and attempt tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE attempt (id BINARY(16) NOT NULL, answer JSON NOT NULL, score INT NOT NULL, passed TINYINT NOT NULL, created_at DATETIME NOT NULL, user_id BINARY(16) NOT NULL, exercise_id BINARY(16) NOT NULL, INDEX IDX_18EC0266A76ED395 (user_id), INDEX IDX_18EC0266E934951A (exercise_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE exercise (id BINARY(16) NOT NULL, type VARCHAR(255) NOT NULL, difficulty VARCHAR(255) NOT NULL, question_markdown LONGTEXT NOT NULL, explanation_markdown LONGTEXT NOT NULL, status VARCHAR(255) NOT NULL, source VARCHAR(255) NOT NULL, reviewed_at DATETIME DEFAULT NULL, review_note VARCHAR(500) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, topic_id BINARY(16) NOT NULL, lesson_id BINARY(16) DEFAULT NULL, created_by_id BINARY(16) DEFAULT NULL, reviewed_by_id BINARY(16) DEFAULT NULL, INDEX IDX_AEDAD51C1F55203D (topic_id), INDEX IDX_AEDAD51CCDF80196 (lesson_id), INDEX IDX_AEDAD51CB03A8386 (created_by_id), INDEX IDX_AEDAD51CFC6B21F1 (reviewed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE exercise_option (id BINARY(16) NOT NULL, text LONGTEXT NOT NULL, is_correct TINYINT NOT NULL, sort_order INT NOT NULL, exercise_id BINARY(16) NOT NULL, INDEX IDX_2FC995DBE934951A (exercise_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE attempt ADD CONSTRAINT FK_18EC0266A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE attempt ADD CONSTRAINT FK_18EC0266E934951A FOREIGN KEY (exercise_id) REFERENCES exercise (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT FK_AEDAD51C1F55203D FOREIGN KEY (topic_id) REFERENCES topic (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT FK_AEDAD51CCDF80196 FOREIGN KEY (lesson_id) REFERENCES lesson (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT FK_AEDAD51CB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE exercise ADD CONSTRAINT FK_AEDAD51CFC6B21F1 FOREIGN KEY (reviewed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE exercise_option ADD CONSTRAINT FK_2FC995DBE934951A FOREIGN KEY (exercise_id) REFERENCES exercise (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE attempt DROP FOREIGN KEY FK_18EC0266A76ED395');
        $this->addSql('ALTER TABLE attempt DROP FOREIGN KEY FK_18EC0266E934951A');
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY FK_AEDAD51C1F55203D');
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY FK_AEDAD51CCDF80196');
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY FK_AEDAD51CB03A8386');
        $this->addSql('ALTER TABLE exercise DROP FOREIGN KEY FK_AEDAD51CFC6B21F1');
        $this->addSql('ALTER TABLE exercise_option DROP FOREIGN KEY FK_2FC995DBE934951A');
        $this->addSql('DROP TABLE attempt');
        $this->addSql('DROP TABLE exercise');
        $this->addSql('DROP TABLE exercise_option');
    }
}
