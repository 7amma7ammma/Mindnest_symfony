<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260416113000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add stored AI summaries, takeaways, and embeddings for content enrichment.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE content ADD COLUMN IF NOT EXISTS ai_summary LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE content ADD COLUMN IF NOT EXISTS ai_takeaways_json LONGTEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE content ADD COLUMN IF NOT EXISTS embedding_json LONGTEXT DEFAULT NULL');
        $this->addSql("ALTER TABLE content ADD COLUMN IF NOT EXISTS ai_summary_updated_at DATETIME DEFAULT NULL COMMENT '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE content DROP COLUMN IF EXISTS ai_summary');
        $this->addSql('ALTER TABLE content DROP COLUMN IF EXISTS ai_takeaways_json');
        $this->addSql('ALTER TABLE content DROP COLUMN IF EXISTS embedding_json');
        $this->addSql('ALTER TABLE content DROP COLUMN IF EXISTS ai_summary_updated_at');
    }
}
