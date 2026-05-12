<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260415120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create favorite_plans table for patient coaching plan favorites if it does not already exist.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('favorite_plans')) {
            return;
        }

        $this->addSql("CREATE TABLE favorite_plans (userId INT NOT NULL, planId INT NOT NULL, createdAt DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_FAVORITE_PLANS_USER (userId), INDEX IDX_FAVORITE_PLANS_PLAN (planId), PRIMARY KEY(userId, planId)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE favorite_plans ADD CONSTRAINT FK_FAVORITE_PLANS_USER FOREIGN KEY (userId) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE favorite_plans ADD CONSTRAINT FK_FAVORITE_PLANS_PLAN FOREIGN KEY (planId) REFERENCES coaching_plan (planId) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('favorite_plans')) {
            $this->addSql('DROP TABLE favorite_plans');
        }
    }
}
