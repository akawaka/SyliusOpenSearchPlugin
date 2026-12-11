<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Facet blocks of the search and taxon pages, managed in the administration. Uses the Schema API to stay database agnostic. */
final class Version20261203090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the akawaka_search_facet_block table';
    }

    public function up(Schema $schema): void
    {
        // On PostgreSQL, Sylius forces the SEQUENCE identity strategy: a plain integer id fed by a sequence.
        $usesSequence = $this->platform instanceof PostgreSQLPlatform;
        if ($usesSequence) {
            $schema->createSequence('akawaka_search_facet_block_id_seq');
        }

        $table = $schema->createTable('akawaka_search_facet_block');
        $table->addColumn('id', 'integer', ['autoincrement' => !$usesSequence]);
        $table->addColumn('type', 'string', ['length' => 32]);
        $table->addColumn('position', 'integer');
        $table->addColumn('enabled', 'boolean');
        $table->addColumn('taxon_id', 'integer', ['notnull' => false]);
        $table->addColumn('title', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('option_code', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('attribute_code', 'string', ['length' => 255, 'notnull' => false]);
        $table->addColumn('mode', 'string', ['length' => 16]);
        $table->addColumn('value_limit', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['taxon_id'], 'IDX_ABC8040ADE13F470');
        $table->addForeignKeyConstraint('sylius_taxon', ['taxon_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_akawaka_facet_block_taxon');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('akawaka_search_facet_block');
        if ($schema->hasSequence('akawaka_search_facet_block_id_seq')) {
            $schema->dropSequence('akawaka_search_facet_block_id_seq');
        }
    }
}
