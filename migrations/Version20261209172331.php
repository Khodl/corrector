<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209172331 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Submissions to review: when a submission was graded, when a test\'s instructions or grading scale last changed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_submission ADD graded_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE assessment_test ADD correction_changed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        // Best guess for the submissions already graded: their last update.
        $this->addSql("UPDATE assessment_submission SET graded_at = updated_at WHERE status = 'graded'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE assessment_submission SET status = 'graded' WHERE status = 'to_review'");
        $this->addSql('ALTER TABLE assessment_submission DROP graded_at');
        $this->addSql('ALTER TABLE assessment_test DROP correction_changed_at');
    }
}
