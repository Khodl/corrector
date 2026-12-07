<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207165413 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tests (assessment_test, linked to lessons through assessment_test_lesson) and one submission per student and test (assessment_submission, with its grading status)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE assessment_submission (status VARCHAR(20) NOT NULL, content TEXT DEFAULT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, test_id UUID NOT NULL, student_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_726B85537B00651C ON assessment_submission (status)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_726B85531E5D0459CB944F1A ON assessment_submission (test_id, student_id)');
        $this->addSql('CREATE INDEX IDX_726B85531E5D0459 ON assessment_submission (test_id)');
        $this->addSql('CREATE INDEX IDX_726B8553CB944F1A ON assessment_submission (student_id)');
        $this->addSql('CREATE TABLE assessment_test (title VARCHAR(200) NOT NULL, description TEXT DEFAULT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE TABLE assessment_test_lesson (test_id UUID NOT NULL, lesson_id UUID NOT NULL, PRIMARY KEY (test_id, lesson_id))');
        $this->addSql('CREATE INDEX IDX_B9D2BEEA1E5D0459 ON assessment_test_lesson (test_id)');
        $this->addSql('CREATE INDEX IDX_B9D2BEEACDF80196 ON assessment_test_lesson (lesson_id)');
        $this->addSql('ALTER TABLE assessment_submission ADD CONSTRAINT FK_726B85531E5D0459 FOREIGN KEY (test_id) REFERENCES assessment_test (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assessment_submission ADD CONSTRAINT FK_726B8553CB944F1A FOREIGN KEY (student_id) REFERENCES school_student (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assessment_test_lesson ADD CONSTRAINT FK_B9D2BEEA1E5D0459 FOREIGN KEY (test_id) REFERENCES assessment_test (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE assessment_test_lesson ADD CONSTRAINT FK_B9D2BEEACDF80196 FOREIGN KEY (lesson_id) REFERENCES course_lesson (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_submission DROP CONSTRAINT FK_726B85531E5D0459');
        $this->addSql('ALTER TABLE assessment_submission DROP CONSTRAINT FK_726B8553CB944F1A');
        $this->addSql('ALTER TABLE assessment_test_lesson DROP CONSTRAINT FK_B9D2BEEA1E5D0459');
        $this->addSql('ALTER TABLE assessment_test_lesson DROP CONSTRAINT FK_B9D2BEEACDF80196');
        $this->addSql('DROP TABLE assessment_submission');
        $this->addSql('DROP TABLE assessment_test');
        $this->addSql('DROP TABLE assessment_test_lesson');
    }
}
