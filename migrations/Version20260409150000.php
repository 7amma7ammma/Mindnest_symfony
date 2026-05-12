<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ensure `journal` table has `date` column.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('journal')) {
            $table = $schema->getTable('journal');
            if (!$table->hasColumn('date')) {
                $this->addSql('ALTER TABLE journal ADD date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('journal')) {
            $table = $schema->getTable('journal');
            if ($table->hasColumn('date')) {
                $this->addSql('ALTER TABLE journal DROP date');
            }
        }
    }
}
