<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Chargement annuel des jours fériés : lots d'import, archivage et confirmation tracés (part de Tsiory).
 */
class JoursFeriesImport extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'year' => ['type' => 'INT', 'constraint' => 11, 'null' => false],
            'source_label' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'source_reference' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_count' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'skipped_count' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'imported_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['organization_id', 'year']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('holiday_imports', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addColumn('public_holidays', [
            'import_batch_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'confirmed_at' => ['type' => 'DATETIME', 'null' => true],
            'confirmed_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'archived_at' => ['type' => 'DATETIME', 'null' => true],
            'archived_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'archive_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('public_holidays', ['import_batch_id', 'confirmed_at', 'confirmed_by', 'archived_at', 'archived_by', 'archive_reason']);
        $this->forge->dropTable('holiday_imports', true);
    }
}
