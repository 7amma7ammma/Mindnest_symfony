<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260413100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create exercise_progress table for user-specific coaching progress if it does not already exist.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('exercise_progress')) {
            return;
        }

        $this->addSql('CREATE TABLE exercise_progress (progressId INT AUTO_INCREMENT NOT NULL, exerciseId INT NOT NULL, userId INT NOT NULL, status VARCHAR(20) NOT NULL, updatedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE INDEX uq_ex_user (exerciseId, userId), INDEX IDX_EXERCISE_PROGRESS_EXERCISE (exerciseId), INDEX IDX_EXERCISE_PROGRESS_USER (userId), PRIMARY KEY(progressId)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('exercise_progress')) {
            $this->addSql('DROP TABLE exercise_progress');
        }
    }
}
