<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207204716 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tests: instructions (renamed from description), grading instructions and grading scale (assessment_grading_section); submissions: notes, files (assessment_submission_stored_file) and points per section (assessment_section_score)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE assessment_grading_section (title VARCHAR(200) NOT NULL, weight NUMERIC(6, 2) NOT NULL, position INT NOT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, test_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_2EEC89611E5D0459 ON assessment_grading_section (test_id)');
        $this->addSql('CREATE TABLE assessment_section_score (points NUMERIC(6, 2) NOT NULL, id UUID NOT NULL, submission_id UUID NOT NULL, section_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_D01C9873E1FD4933D823E37A ON assessment_section_score (submission_id, section_id)');
        $this->addSql('CREATE INDEX IDX_D01C9873E1FD4933 ON assessment_section_score (submission_id)');
        $this->addSql('CREATE INDEX IDX_D01C9873D823E37A ON assessment_section_score (section_id)');
        $this->addSql('CREATE TABLE assessment_submission_stored_file (submission_id UUID NOT NULL, stored_file_id UUID NOT NULL, PRIMARY KEY (submission_id, stored_file_id))');
        $this->addSql('CREATE INDEX IDX_27855077E1FD4933 ON assessment_submission_stored_file (submission_id)');
        $this->addSql('CREATE INDEX IDX_278550777590B9E4 ON assessment_submission_stored_file (stored_file_id)');
        $this->addSql('ALTER TABLE assessment_grading_section ADD CONSTRAINT FK_2EEC89611E5D0459 FOREIGN KEY (test_id) REFERENCES assessment_test (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assessment_section_score ADD CONSTRAINT FK_D01C9873E1FD4933 FOREIGN KEY (submission_id) REFERENCES assessment_submission (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assessment_section_score ADD CONSTRAINT FK_D01C9873D823E37A FOREIGN KEY (section_id) REFERENCES assessment_grading_section (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assessment_submission_stored_file ADD CONSTRAINT FK_27855077E1FD4933 FOREIGN KEY (submission_id) REFERENCES assessment_submission (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE assessment_submission_stored_file ADD CONSTRAINT FK_278550777590B9E4 FOREIGN KEY (stored_file_id) REFERENCES ai_stored_file (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE assessment_submission ADD notes TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_test ADD grading_instructions TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_test RENAME COLUMN description TO instructions');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_grading_section DROP CONSTRAINT FK_2EEC89611E5D0459');
        $this->addSql('ALTER TABLE assessment_section_score DROP CONSTRAINT FK_D01C9873E1FD4933');
        $this->addSql('ALTER TABLE assessment_section_score DROP CONSTRAINT FK_D01C9873D823E37A');
        $this->addSql('ALTER TABLE assessment_submission_stored_file DROP CONSTRAINT FK_27855077E1FD4933');
        $this->addSql('ALTER TABLE assessment_submission_stored_file DROP CONSTRAINT FK_278550777590B9E4');
        $this->addSql('DROP TABLE assessment_grading_section');
        $this->addSql('DROP TABLE assessment_section_score');
        $this->addSql('DROP TABLE assessment_submission_stored_file');
        $this->addSql('ALTER TABLE assessment_submission DROP notes');
        $this->addSql('ALTER TABLE assessment_test RENAME COLUMN instructions TO description');
        $this->addSql('ALTER TABLE assessment_test DROP grading_instructions');
    }
}
