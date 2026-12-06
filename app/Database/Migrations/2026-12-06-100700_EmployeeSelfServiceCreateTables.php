<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class EmployeeSelfServiceCreateTables extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'must_change_password' => [
                'type' => 'TINYINT',
                'constraint' => 1,
                'null' => false,
                'default' => 0,
            ],
        ]);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'requested_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'request_type' => ['type' => 'ENUM', 'constraint' => ['promotion', 'resignation', 'dismissal_contest'], 'null' => false],
            'details' => ['type' => 'TEXT', 'null' => false],
            'effective_date' => ['type' => 'DATE', 'null' => true],
            'termination_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'legal_case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending', 'in_review', 'processed', 'rejected', 'withdrawn'], 'null' => false, 'default' => 'pending'],
            'decision_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'decided_at' => ['type' => 'DATETIME', 'null' => true],
            'decision_comment' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['organization_id', 'status']);
        $this->forge->addKey(['employee_id', 'created_at']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('requested_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('termination_id', 'contract_terminations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('legal_case_id', 'legal_cases', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('decision_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('employee_requests', true, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('employee_requests', true);
        $this->forge->dropColumn('users', 'must_change_password');
    }
}
