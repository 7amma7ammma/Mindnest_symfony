<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409154500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add player_name to quiz_result if missing.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('quiz_result')) {
            $table = $schema->getTable('quiz_result');
            if (!$table->hasColumn('player_name')) {
                $this->addSql("ALTER TABLE quiz_result ADD player_name VARCHAR(120) DEFAULT NULL");
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('quiz_result')) {
            $table = $schema->getTable('quiz_result');
            if ($table->hasColumn('player_name')) {
                $this->addSql('ALTER TABLE quiz_result DROP player_name');
            }
        }
    }
}
