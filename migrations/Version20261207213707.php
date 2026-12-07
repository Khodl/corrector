<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

final class Version20261207213707 extends AbstractMigration
{
    /** Where the files were kept before (LocalFileBucket). */
    private const OLD_BUCKET_DIR = __DIR__.'/../var/ai/files';

    public function getDescription(): string
    {
        return 'Files move into the database: ai_stored_file becomes file_stored_file (reusable everywhere), its bytes go to file_stored_file_content (copied from var/ai/files); tests get max_files (files per submission, 1 by default)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE file_stored_file_content (data BYTEA NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');

        // Renamed, not recreated: the files and their links (submissions, AI questions, remote copies) are kept.
        $this->addSql('ALTER TABLE ai_stored_file RENAME TO file_stored_file');
        $this->addSql('ALTER INDEX ai_stored_file_pkey RENAME TO file_stored_file_pkey');
        $this->addSql('ALTER INDEX uniq_af5e54c35cc814f7 RENAME TO UNIQ_E182191E5CC814F7');
        $this->addSql('ALTER TABLE file_stored_file ADD content_id UUID DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_E182191E84A0A3ED ON file_stored_file (content_id)');
        $this->addSql('ALTER TABLE file_stored_file ADD CONSTRAINT FK_E182191E84A0A3ED FOREIGN KEY (content_id) REFERENCES file_stored_file_content (id) ON DELETE SET NULL NOT DEFERRABLE');

        // Copies the bytes found on the disk. A file missing there (e.g. on Heroku, whose disk is wiped) keeps its
        // row without content: storing the same file again restores it (FileStorage).
        $rows = $this->connection->fetchAllAssociative('SELECT id, original_name, sha256, storage_path FROM ai_stored_file');
        $copied = 0;
        foreach ($rows as $row) {
            $path = self::OLD_BUCKET_DIR.'/'.$row['storage_path'];
            $data = is_file($path) ? file_get_contents($path) : false;
            if (false === $data || hash('sha256', $data) !== $row['sha256']) {
                $this->write(\sprintf('<comment>Content missing or altered on the disk, kept without content: %s (%s)</comment>', $row['original_name'], $row['storage_path']));
                continue;
            }
            $contentId = Uuid::v7()->toRfc4122();
            $this->addSql('INSERT INTO file_stored_file_content (id, data) VALUES (?, ?)', [$contentId, $data], [Types::GUID, Types::BLOB]);
            $this->addSql('UPDATE file_stored_file SET content_id = ? WHERE id = ?', [$contentId, $row['id']], [Types::GUID, Types::GUID]);
            ++$copied;
        }
        $this->write(\sprintf('%d of %d files copied into the database.', $copied, \count($rows)));

        $this->addSql('ALTER TABLE file_stored_file DROP storage_path');

        $this->addSql('ALTER TABLE assessment_test ADD max_files INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('File contents now live in the database: restore a backup taken before this migration to go back.');
    }
}
