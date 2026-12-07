<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207202751 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A submission can be handed in by a group: assessment_submission.student_id becomes the join table assessment_submission_student, existing submissions keep their student';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE assessment_submission_student (submission_id UUID NOT NULL, student_id UUID NOT NULL, PRIMARY KEY (submission_id, student_id))');
        $this->addSql('CREATE INDEX IDX_23CD3308E1FD4933 ON assessment_submission_student (submission_id)');
        $this->addSql('CREATE INDEX IDX_23CD3308CB944F1A ON assessment_submission_student (student_id)');
        $this->addSql('ALTER TABLE assessment_submission_student ADD CONSTRAINT FK_23CD3308E1FD4933 FOREIGN KEY (submission_id) REFERENCES assessment_submission (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE assessment_submission_student ADD CONSTRAINT FK_23CD3308CB944F1A FOREIGN KEY (student_id) REFERENCES school_student (id) ON DELETE CASCADE');
        // Every existing submission keeps its student, as a group of one.
        $this->addSql('INSERT INTO assessment_submission_student (submission_id, student_id) SELECT id, student_id FROM assessment_submission');
        // "One submission per student and test" is now checked by validation (Submission::validateOneSubmissionPerStudent()).
        $this->addSql('ALTER TABLE assessment_submission DROP CONSTRAINT fk_726b8553cb944f1a');
        $this->addSql('DROP INDEX uniq_726b85531e5d0459cb944f1a');
        $this->addSql('DROP INDEX idx_726b8553cb944f1a');
        $this->addSql('ALTER TABLE assessment_submission DROP student_id');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM assessment_submission s WHERE (SELECT COUNT(*) FROM assessment_submission_student ss WHERE ss.submission_id = s.id) <> 1') > 0,
            'Some submissions were handed in by a group (or have no student): they do not fit one student per submission.',
        );

        $this->addSql('ALTER TABLE assessment_submission ADD student_id UUID DEFAULT NULL');
        $this->addSql('UPDATE assessment_submission s SET student_id = (SELECT ss.student_id FROM assessment_submission_student ss WHERE ss.submission_id = s.id)');
        $this->addSql('ALTER TABLE assessment_submission ALTER student_id SET NOT NULL');
        $this->addSql('ALTER TABLE assessment_submission_student DROP CONSTRAINT FK_23CD3308E1FD4933');
        $this->addSql('ALTER TABLE assessment_submission_student DROP CONSTRAINT FK_23CD3308CB944F1A');
        $this->addSql('DROP TABLE assessment_submission_student');
        $this->addSql('ALTER TABLE assessment_submission ADD CONSTRAINT fk_726b8553cb944f1a FOREIGN KEY (student_id) REFERENCES school_student (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE UNIQUE INDEX uniq_726b85531e5d0459cb944f1a ON assessment_submission (test_id, student_id)');
        $this->addSql('CREATE INDEX idx_726b8553cb944f1a ON assessment_submission (student_id)');
    }
}
