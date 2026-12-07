<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'External AI connector: ai_stored_file (local bucket), ai_remote_file (provider copies), ai_question (requests, raw answers, usage, cost) and its files';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ai_question (provider VARCHAR(50) NOT NULL, model VARCHAR(100) NOT NULL, system_prompt TEXT DEFAULT NULL, prompt TEXT NOT NULL, input_data JSON DEFAULT NULL, output_schema JSON DEFAULT NULL, max_tokens INT NOT NULL, effort VARCHAR(10) DEFAULT NULL, fingerprint VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL, attempts INT NOT NULL, raw_request JSON DEFAULT NULL, raw_response JSON DEFAULT NULL, answer_text TEXT DEFAULT NULL, structured_output JSON DEFAULT NULL, answered_by VARCHAR(100) DEFAULT NULL, stop_reason VARCHAR(30) DEFAULT NULL, provider_request_id VARCHAR(255) DEFAULT NULL, input_tokens INT DEFAULT NULL, output_tokens INT DEFAULT NULL, cache_read_input_tokens INT DEFAULT NULL, cache_creation_input_tokens INT DEFAULT NULL, cost_usd NUMERIC(12, 6) DEFAULT NULL, error TEXT DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, duration_ms INT DEFAULT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_A911CF2EFC0B754A ON ai_question (fingerprint)');
        $this->addSql('CREATE INDEX IDX_A911CF2E7B00651C ON ai_question (status)');
        $this->addSql('CREATE TABLE ai_question_stored_file (question_id UUID NOT NULL, stored_file_id UUID NOT NULL, PRIMARY KEY (question_id, stored_file_id))');
        $this->addSql('CREATE INDEX IDX_DEBE5BB31E27F6BF ON ai_question_stored_file (question_id)');
        $this->addSql('CREATE INDEX IDX_DEBE5BB37590B9E4 ON ai_question_stored_file (stored_file_id)');
        $this->addSql('CREATE TABLE ai_remote_file (provider VARCHAR(50) NOT NULL, remote_id VARCHAR(255) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, raw_response JSON NOT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, stored_file_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_6501297692C4739C2A3E9C94 ON ai_remote_file (provider, remote_id)');
        $this->addSql('CREATE INDEX IDX_650129767590B9E4 ON ai_remote_file (stored_file_id)');
        $this->addSql('CREATE TABLE ai_stored_file (original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(127) NOT NULL, size INT NOT NULL, sha256 VARCHAR(64) NOT NULL, storage_path VARCHAR(255) NOT NULL, id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_AF5E54C35CC814F7 ON ai_stored_file (sha256)');
        $this->addSql('ALTER TABLE ai_question_stored_file ADD CONSTRAINT FK_DEBE5BB31E27F6BF FOREIGN KEY (question_id) REFERENCES ai_question (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ai_question_stored_file ADD CONSTRAINT FK_DEBE5BB37590B9E4 FOREIGN KEY (stored_file_id) REFERENCES ai_stored_file (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ai_remote_file ADD CONSTRAINT FK_650129767590B9E4 FOREIGN KEY (stored_file_id) REFERENCES ai_stored_file (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_question_stored_file DROP CONSTRAINT FK_DEBE5BB31E27F6BF');
        $this->addSql('ALTER TABLE ai_question_stored_file DROP CONSTRAINT FK_DEBE5BB37590B9E4');
        $this->addSql('ALTER TABLE ai_remote_file DROP CONSTRAINT FK_650129767590B9E4');
        $this->addSql('DROP TABLE ai_question_stored_file');
        $this->addSql('DROP TABLE ai_question');
        $this->addSql('DROP TABLE ai_remote_file');
        $this->addSql('DROP TABLE ai_stored_file');
    }
}
