<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208150844 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inbox: files uploaded in bulk (or unpacked from ZIP archives), waiting to be attached to submissions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE file_inbox_file (file_name VARCHAR(255) NOT NULL, origin VARCHAR(1000) DEFAULT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, stored_file_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_FCE8633C8B8E8428 ON file_inbox_file (created_at)');
        $this->addSql('CREATE INDEX IDX_FCE8633C7590B9E4 ON file_inbox_file (stored_file_id)');
        $this->addSql('ALTER TABLE file_inbox_file ADD CONSTRAINT FK_FCE8633C7590B9E4 FOREIGN KEY (stored_file_id) REFERENCES file_stored_file (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE file_inbox_file DROP CONSTRAINT FK_FCE8633C7590B9E4');
        $this->addSql('DROP TABLE file_inbox_file');
    }
}
