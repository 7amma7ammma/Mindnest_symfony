<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260422183000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add indexed therapy-session owner/date lookups for smart scheduling conflict prevention.';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('therapysession')) {
            return;
        }

        $table = $schema->getTable('therapysession');

        if (!$table->hasIndex('idx_therapy_session_therapist_time')) {
            $this->addSql('CREATE INDEX idx_therapy_session_therapist_time ON therapysession (psychologist_id, session_date)');
        }

        if (!$table->hasIndex('idx_therapy_session_patient_time')) {
            $this->addSql('CREATE INDEX idx_therapy_session_patient_time ON therapysession (user_id, session_date)');
        }
    }

    public function down(Schema $schema): void
    {
        if (!$schema->hasTable('therapysession')) {
            return;
        }

        $table = $schema->getTable('therapysession');

        if ($table->hasIndex('idx_therapy_session_therapist_time')) {
            $this->addSql('DROP INDEX idx_therapy_session_therapist_time ON therapysession');
        }

        if ($table->hasIndex('idx_therapy_session_patient_time')) {
            $this->addSql('DROP INDEX idx_therapy_session_patient_time ON therapysession');
        }
    }
}
