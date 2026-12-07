<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207220625 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grading sections can be optional (extra points), not by default';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_grading_section ADD optional BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assessment_grading_section DROP optional');
    }
}
