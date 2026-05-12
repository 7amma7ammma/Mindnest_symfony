<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409153000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add difficulty column to quiz table if missing.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('quiz')) {
            $table = $schema->getTable('quiz');
            if (!$table->hasColumn('difficulty')) {
                $this->addSql("ALTER TABLE quiz ADD difficulty VARCHAR(20) NOT NULL DEFAULT 'Beginner'");
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('quiz')) {
            $table = $schema->getTable('quiz');
            if ($table->hasColumn('difficulty')) {
                $this->addSql('ALTER TABLE quiz DROP difficulty');
            }
        }
    }
}
