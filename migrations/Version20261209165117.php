<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209165117 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Submission assessment: the teacher\'s private review (good, bad, missing, extra) and the feedback for the student (intro, good, bad, missing, extra, outro)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_submission ADD review_good TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD review_bad TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD review_missing TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD review_extra TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD feedback_intro TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD feedback_good TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD feedback_bad TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD feedback_missing TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD feedback_extra TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_submission ADD feedback_outro TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_submission DROP review_good');
        $this->addSql('ALTER TABLE assessment_submission DROP review_bad');
        $this->addSql('ALTER TABLE assessment_submission DROP review_missing');
        $this->addSql('ALTER TABLE assessment_submission DROP review_extra');
        $this->addSql('ALTER TABLE assessment_submission DROP feedback_intro');
        $this->addSql('ALTER TABLE assessment_submission DROP feedback_good');
        $this->addSql('ALTER TABLE assessment_submission DROP feedback_bad');
        $this->addSql('ALTER TABLE assessment_submission DROP feedback_missing');
        $this->addSql('ALTER TABLE assessment_submission DROP feedback_extra');
        $this->addSql('ALTER TABLE assessment_submission DROP feedback_outro');
    }
}
