<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Search synonyms managed in the administration. Uses the Schema API to stay database agnostic. */
final class Version20261202160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the akawaka_search_synonym table';
    }

    public function up(Schema $schema): void
    {
        // On PostgreSQL, Sylius forces the SEQUENCE identity strategy: a plain integer id fed by a sequence.
        $usesSequence = $this->platform instanceof PostgreSQLPlatform;
        if ($usesSequence) {
            $schema->createSequence('akawaka_search_synonym_id_seq');
        }

        $table = $schema->createTable('akawaka_search_synonym');
        $table->addColumn('id', 'integer', ['autoincrement' => !$usesSequence]);
        $table->addColumn('terms', 'string', ['length' => 500]);
        $table->addColumn('targets', 'string', ['length' => 500, 'notnull' => false]);
        $table->addColumn('channel_code', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('locale_code', 'string', ['length' => 16, 'notnull' => false]);
        $table->addColumn('enabled', 'boolean');
        $table->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('akawaka_search_synonym');
        if ($schema->hasSequence('akawaka_search_synonym_id_seq')) {
            $schema->dropSequence('akawaka_search_synonym_id_seq');
        }
    }
}
