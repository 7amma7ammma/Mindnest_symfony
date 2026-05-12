<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260418183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create coach_notifications table for in-app coach favorite alerts.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('coach_notifications')) {
            return;
        }

        $this->addSql("CREATE TABLE coach_notifications (id INT AUTO_INCREMENT NOT NULL, coachId INT NOT NULL, patientId INT DEFAULT NULL, planId INT DEFAULT NULL, message VARCHAR(255) NOT NULL, is_read TINYINT(1) NOT NULL, createdAt DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_COACH_NOTIFICATIONS_COACH (coachId), INDEX IDX_COACH_NOTIFICATIONS_PATIENT (patientId), INDEX IDX_COACH_NOTIFICATIONS_PLAN (planId), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE coach_notifications ADD CONSTRAINT FK_COACH_NOTIFICATIONS_COACH FOREIGN KEY (coachId) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE coach_notifications ADD CONSTRAINT FK_COACH_NOTIFICATIONS_PATIENT FOREIGN KEY (patientId) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE coach_notifications ADD CONSTRAINT FK_COACH_NOTIFICATIONS_PLAN FOREIGN KEY (planId) REFERENCES coaching_plan (planId) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('coach_notifications')) {
            $this->addSql('DROP TABLE coach_notifications');
        }
    }
}
