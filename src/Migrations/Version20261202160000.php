<?php

declare(strict_types=1);

namespace DoctrineMigrations;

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
        $table = $schema->createTable('akawaka_search_synonym');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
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
    }
}
