<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Extraction runs are a queue';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE extraction_run
                ALTER model DROP NOT NULL,
                ADD started_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                ADD finished_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                DROP CONSTRAINT chk_extraction_run_status,
                ADD CONSTRAINT chk_extraction_run_status CHECK (status IN ('queued', 'running', 'ok', 'partial', 'failed', 'invalid'))
            SQL);
        // Earlier runs were saved at the end, so this is the only time that they have.
        $this->addSql('UPDATE extraction_run SET started_at = created_at, finished_at = created_at');
        $this->addSql(<<<'SQL'
            ALTER TABLE extraction_run
                ADD CONSTRAINT chk_extraction_run_started CHECK (
                    (status = 'queued') = (started_at IS NULL) AND (status = 'queued') = (model IS NULL)
                ),
                ADD CONSTRAINT chk_extraction_run_finished CHECK ((status IN ('queued', 'running')) = (finished_at IS NULL))
            SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_extraction_run_active ON extraction_run (estimate_id) WHERE (finished_at IS NULL)');
    }

    public function down(Schema $schema): void
    {
        // The older version knows only finished runs. A queued one has done nothing yet.
        $this->addSql("DELETE FROM extraction_run WHERE status = 'queued'");
        $this->addSql("UPDATE extraction_run SET status = 'failed', finished_at = started_at WHERE status = 'running'");
        $this->addSql('DROP INDEX uniq_extraction_run_active');
        $this->addSql(<<<'SQL'
            ALTER TABLE extraction_run
                DROP CONSTRAINT chk_extraction_run_started,
                DROP CONSTRAINT chk_extraction_run_finished,
                DROP CONSTRAINT chk_extraction_run_status,
                ADD CONSTRAINT chk_extraction_run_status CHECK (status IN ('ok', 'partial', 'failed', 'invalid')),
                DROP started_at,
                DROP finished_at,
                ALTER model SET NOT NULL
            SQL);
    }
}
