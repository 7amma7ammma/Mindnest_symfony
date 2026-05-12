<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260409123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add journal and quiz tables imported from the maloka module.';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('journal')) {
            $this->addSql('CREATE TABLE journal (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, content LONGTEXT NOT NULL, mood VARCHAR(50) DEFAULT NULL, date DATETIME NOT NULL, PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        }

        if (!$schema->hasTable('quiz')) {
            $this->addSql("CREATE TABLE quiz (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, category VARCHAR(120) DEFAULT NULL, difficulty VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        }

        if (!$schema->hasTable('quiz_question')) {
            $this->addSql('CREATE TABLE quiz_question (id INT AUTO_INCREMENT NOT NULL, quiz_id INT NOT NULL, question VARCHAR(255) NOT NULL, option_a VARCHAR(255) NOT NULL, option_b VARCHAR(255) NOT NULL, option_c VARCHAR(255) NOT NULL, option_d VARCHAR(255) NOT NULL, INDEX IDX_6033B00B853CD175 (quiz_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        }

        if (!$schema->hasTable('quiz_result')) {
            $this->addSql("CREATE TABLE quiz_result (id INT AUTO_INCREMENT NOT NULL, quiz_id INT NOT NULL, player_name VARCHAR(120) DEFAULT NULL, score INT NOT NULL, total_questions INT NOT NULL, completed_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)', INDEX IDX_1CBA8E4E853CD175 (quiz_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB");
        }

        if ($schema->hasTable('quiz_question')) {
            $table = $schema->getTable('quiz_question');
            if ($table->hasColumn('quiz_id') && $schema->hasTable('quiz')) {
                $hasFk = false;
                foreach ($table->getForeignKeys() as $fk) {
                    if ($fk->getForeignTableName() === 'quiz' && $fk->getLocalColumns() === ['quiz_id']) {
                        $hasFk = true;
                        break;
                    }
                }
                if (!$hasFk) {
                    $this->addSql('ALTER TABLE quiz_question ADD CONSTRAINT FK_6033B00B853CD175 FOREIGN KEY (quiz_id) REFERENCES quiz (id) ON DELETE CASCADE');
                }
            }
        }

        if ($schema->hasTable('quiz_result')) {
            $table = $schema->getTable('quiz_result');
            if ($table->hasColumn('quiz_id') && $schema->hasTable('quiz')) {
                $hasFk = false;
                foreach ($table->getForeignKeys() as $fk) {
                    if ($fk->getForeignTableName() === 'quiz' && $fk->getLocalColumns() === ['quiz_id']) {
                        $hasFk = true;
                        break;
                    }
                }
                if (!$hasFk) {
                    $this->addSql('ALTER TABLE quiz_result ADD CONSTRAINT FK_1CBA8E4E853CD175 FOREIGN KEY (quiz_id) REFERENCES quiz (id) ON DELETE CASCADE');
                }
            }
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('quiz_question')) {
            $table = $schema->getTable('quiz_question');
            foreach ($table->getForeignKeys() as $fk) {
                if ($fk->getForeignTableName() === 'quiz' && $fk->getLocalColumns() === ['quiz_id']) {
                    $this->addSql('ALTER TABLE quiz_question DROP FOREIGN KEY '. $fk->getName());
                    break;
                }
            }
        }

        if ($schema->hasTable('quiz_result')) {
            $table = $schema->getTable('quiz_result');
            foreach ($table->getForeignKeys() as $fk) {
                if ($fk->getForeignTableName() === 'quiz' && $fk->getLocalColumns() === ['quiz_id']) {
                    $this->addSql('ALTER TABLE quiz_result DROP FOREIGN KEY '. $fk->getName());
                    break;
                }
            }
        }
        $this->addSql('DROP TABLE journal');
        $this->addSql('DROP TABLE quiz_question');
        $this->addSql('DROP TABLE quiz_result');
        $this->addSql('DROP TABLE quiz');
    }
}
