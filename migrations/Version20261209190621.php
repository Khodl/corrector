<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209190621 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grades sent out: "submitted" status and when the grade was sent';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_submission ADD submitted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE assessment_submission SET status = 'graded' WHERE status = 'submitted'");
        $this->addSql('ALTER TABLE assessment_submission DROP submitted_at');
    }
}
