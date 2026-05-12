<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260420110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create coaching_reward_progress table for coaching-only XP and badge tracking.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('coaching_reward_progress')) {
            return;
        }

        $this->addSql("CREATE TABLE coaching_reward_progress (id INT AUTO_INCREMENT NOT NULL, userId INT NOT NULL, xp INT NOT NULL, unlocked_badges JSON NOT NULL, created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', updated_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', UNIQUE INDEX uq_coaching_reward_user (userId), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        $this->addSql('ALTER TABLE coaching_reward_progress ADD CONSTRAINT FK_COACHING_REWARD_PROGRESS_USER FOREIGN KEY (userId) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('coaching_reward_progress')) {
            $this->addSql('DROP TABLE coaching_reward_progress');
        }
    }
}
