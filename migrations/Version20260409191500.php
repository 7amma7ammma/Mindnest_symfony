<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409191500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ensure quiz_result.id is INT AUTO_INCREMENT and has a PRIMARY KEY';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('quiz_result')) {
            $table = $schema->getTable('quiz_result');
            if ($table->hasColumn('id')) {
                // Ensure the id column is AUTO_INCREMENT
                $this->addSql('ALTER TABLE quiz_result MODIFY id INT NOT NULL AUTO_INCREMENT');

                // Add primary key if it's missing
                if ($table->getPrimaryKey() === null) {
                    $this->addSql('ALTER TABLE quiz_result ADD PRIMARY KEY (id)');
                }
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('quiz_result')) {
            $table = $schema->getTable('quiz_result');
            if ($table->hasColumn('id')) {
                // Remove AUTO_INCREMENT in down migration
                $this->addSql('ALTER TABLE quiz_result MODIFY id INT NOT NULL');
            }
        }
    }
}
