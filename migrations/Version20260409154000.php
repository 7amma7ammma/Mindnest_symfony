<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409154000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add created_at column to quiz table if missing.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('quiz')) {
            $table = $schema->getTable('quiz');
            if (!$table->hasColumn('created_at')) {
                $this->addSql("ALTER TABLE quiz ADD created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)' DEFAULT CURRENT_TIMESTAMP");
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('quiz')) {
            $table = $schema->getTable('quiz');
            if ($table->hasColumn('created_at')) {
                $this->addSql('ALTER TABLE quiz DROP created_at');
            }
        }
    }
}
