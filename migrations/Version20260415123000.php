<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260415123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add user-toggled vote tracking for content plus sentiment/moderation metadata for comments.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE content ADD COLUMN IF NOT EXISTS upvoters_json LONGTEXT DEFAULT NULL");
        $this->addSql("ALTER TABLE content ADD COLUMN IF NOT EXISTS downvoters_json LONGTEXT DEFAULT NULL");

        $this->addSql("ALTER TABLE comments ADD COLUMN IF NOT EXISTS sentiment_label VARCHAR(24) DEFAULT NULL");
        $this->addSql("ALTER TABLE comments ADD COLUMN IF NOT EXISTS sentiment_score DOUBLE PRECISION DEFAULT NULL");
        $this->addSql("ALTER TABLE comments ADD COLUMN IF NOT EXISTS moderation_status VARCHAR(24) NOT NULL DEFAULT 'approved'");
        $this->addSql("ALTER TABLE comments ADD COLUMN IF NOT EXISTS moderation_reason VARCHAR(255) DEFAULT NULL");
        $this->addSql("ALTER TABLE comments ADD COLUMN IF NOT EXISTS moderated_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");

        $this->addSql("UPDATE comments SET moderation_status = 'approved' WHERE moderation_status IS NULL OR moderation_status = ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE content DROP COLUMN IF EXISTS upvoters_json");
        $this->addSql("ALTER TABLE content DROP COLUMN IF EXISTS downvoters_json");

        $this->addSql("ALTER TABLE comments DROP COLUMN IF EXISTS sentiment_label");
        $this->addSql("ALTER TABLE comments DROP COLUMN IF EXISTS sentiment_score");
        $this->addSql("ALTER TABLE comments DROP COLUMN IF EXISTS moderation_status");
        $this->addSql("ALTER TABLE comments DROP COLUMN IF EXISTS moderation_reason");
        $this->addSql("ALTER TABLE comments DROP COLUMN IF EXISTS moderated_at");
    }
}
