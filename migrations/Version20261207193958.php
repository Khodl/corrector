<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207193958 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A class follows zero, one or several courses: school_school_class.course_id becomes the join table school_school_class_course, existing links kept';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE school_school_class_course (school_class_id UUID NOT NULL, course_id UUID NOT NULL, PRIMARY KEY (school_class_id, course_id))');
        $this->addSql('CREATE INDEX IDX_5210AC6514463F54 ON school_school_class_course (school_class_id)');
        $this->addSql('CREATE INDEX IDX_5210AC65591CC992 ON school_school_class_course (course_id)');
        $this->addSql('ALTER TABLE school_school_class_course ADD CONSTRAINT FK_5210AC6514463F54 FOREIGN KEY (school_class_id) REFERENCES school_school_class (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE school_school_class_course ADD CONSTRAINT FK_5210AC65591CC992 FOREIGN KEY (course_id) REFERENCES course_course (id) ON DELETE CASCADE');
        // Keep the course each class followed until now.
        $this->addSql('INSERT INTO school_school_class_course (school_class_id, course_id) SELECT id, course_id FROM school_school_class WHERE course_id IS NOT NULL');
        $this->addSql('ALTER TABLE school_school_class DROP CONSTRAINT fk_f8831a3b591cc992');
        $this->addSql('DROP INDEX idx_f8831a3b591cc992');
        $this->addSql('ALTER TABLE school_school_class DROP course_id');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM school_school_class c WHERE NOT EXISTS (SELECT 1 FROM school_school_class_course cc WHERE cc.school_class_id = c.id)') > 0,
            'Some classes follow no course: they cannot go back to exactly one course.',
        );

        // Only one course per class fits the old schema: keep the first by title, the other links are lost.
        $this->addSql('ALTER TABLE school_school_class ADD course_id UUID DEFAULT NULL');
        $this->addSql('UPDATE school_school_class c SET course_id = (SELECT cc.course_id FROM school_school_class_course cc JOIN course_course co ON co.id = cc.course_id WHERE cc.school_class_id = c.id ORDER BY co.title LIMIT 1)');
        $this->addSql('ALTER TABLE school_school_class ALTER course_id SET NOT NULL');
        $this->addSql('ALTER TABLE school_school_class_course DROP CONSTRAINT FK_5210AC6514463F54');
        $this->addSql('ALTER TABLE school_school_class_course DROP CONSTRAINT FK_5210AC65591CC992');
        $this->addSql('DROP TABLE school_school_class_course');
        $this->addSql('ALTER TABLE school_school_class ADD CONSTRAINT fk_f8831a3b591cc992 FOREIGN KEY (course_id) REFERENCES course_course (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_f8831a3b591cc992 ON school_school_class (course_id)');
    }
}
