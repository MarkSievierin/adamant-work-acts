<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Before this version only the import processed messages. Such rows exist after a rollback.
 */
final class Version20261213100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Who processed a chat message';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_message ADD processed_by VARCHAR(16) DEFAULT NULL');
        $this->addSql("UPDATE chat_message SET processed_by = 'import' WHERE extraction_status = 'done'");
        $this->addSql(<<<'SQL'
            ALTER TABLE chat_message
                ADD CONSTRAINT chk_chat_message_processed_by CHECK (processed_by IN ('import', 'model', 'engineer')),
                ADD CONSTRAINT chk_chat_message_processed_by_done CHECK ((extraction_status = 'done') = (processed_by IS NOT NULL))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_message DROP processed_by');
    }
}
