<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Simulateurs de solde de congés et de préavis (module 06) — part de Tsiory.
 */
class SimulateursCreateTables extends Migration
{
    public function up(): void
    {
        // ---- notice_periods : tableau du préavis groupe × ancienneté (à confirmer)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'applies_to' => ['type' => 'ENUM', 'constraint' => ['resignation', 'dismissal'], 'null' => false, 'default' => 'resignation'],
            'group_number' => ['type' => 'TINYINT', 'constraint' => 4, 'null' => false],
            'seniority_min_months' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'seniority_max_months' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'notice_days' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'legal_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['group_number', 'seniority_min_months']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('notice_periods', true, ['ENGINE' => 'InnoDB']);

        // ---- calculation_results
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'calculation_type' => ['type' => 'ENUM', 'constraint' => ['leave_balance', 'notice_period'], 'null' => false, 'default' => 'leave_balance'],
            'group_status' => ['type' => 'ENUM', 'constraint' => ['estimated', 'validated', 'confirmed'], 'null' => true],
            'inputs' => ['type' => 'JSON', 'null' => true],
            'results' => ['type' => 'JSON', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['calculation_type']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('calculation_results', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('calculation_results', true);
        $this->forge->dropTable('notice_periods', true);
        $this->db->enableForeignKeyChecks();
    }
}
