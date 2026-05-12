<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add active status to users.';
    }

    public function up(Schema $schema): void
    {
        if ($schema->hasTable('users')) {
            $table = $schema->getTable('users');
            if (!$table->hasColumn('status')) {
                $this->addSql('ALTER TABLE users ADD status TINYINT(1) NOT NULL DEFAULT 1');
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP status');
    }
}