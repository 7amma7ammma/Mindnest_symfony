<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop difficulty column from quiz table.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('quiz')) {
            $table = $schema->getTable('quiz');
            if ($table->hasColumn('difficulty')) {
                $this->addSql('ALTER TABLE quiz DROP difficulty');
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('quiz')) {
            $table = $schema->getTable('quiz');
            if (!$table->hasColumn('difficulty')) {
                $this->addSql("ALTER TABLE quiz ADD difficulty VARCHAR(20) NOT NULL DEFAULT 'Beginner'");
            }
        }
    }
}
