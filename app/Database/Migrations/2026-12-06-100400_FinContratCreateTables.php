<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Fin de contrat : démission, préavis, solde de tout compte (module 13) — part de Tsiory.
 */
class FinContratCreateTables extends Migration
{
    public function up(): void
    {
        // ---- contract_terminations : démission : préavis dès réception de la lettre, groupe lu via getGroupAtDate
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'termination_type' => ['type' => 'ENUM', 'constraint' => ['resignation', 'dismissal', 'mutual', 'fixed_term_end'], 'null' => false, 'default' => 'resignation'],
            'letter_received_on' => ['type' => 'DATE', 'null' => true],
            'letter_document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'group_id_used' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'group_status' => ['type' => 'ENUM', 'constraint' => ['estimated', 'validated', 'confirmed'], 'null' => true],
            'notice_days' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'notice_start_date' => ['type' => 'DATE', 'null' => true],
            'notice_end_date' => ['type' => 'DATE', 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'notice_running', 'contested', 'settled', 'closed', 'cancelled'], 'null' => false, 'default' => 'draft'],
            'is_contested' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'scenario_employer_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'scenario_employee_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'notice_days_employer' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'notice_days_employee' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'dispute_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'decision_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'last_working_day' => ['type' => 'DATE', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('letter_document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('group_id_used', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('scenario_employer_group_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('scenario_employee_group_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('decision_group_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('contract_terminations', true, ['ENGINE' => 'InnoDB']);

        // ---- final_settlements : solde de tout compte
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'termination_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'scenario' => ['type' => 'ENUM', 'constraint' => ['standard', 'employer', 'employee'], 'null' => false, 'default' => 'standard'],
            'total_gross' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'total_net' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'validated', 'signed', 'paid'], 'null' => false, 'default' => 'draft'],
            'computed_at' => ['type' => 'DATETIME', 'null' => true],
            'paid_on' => ['type' => 'DATE', 'null' => true],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['termination_id', 'scenario']);
        $this->forge->addForeignKey('termination_id', 'contract_terminations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('final_settlements', true, ['ENGINE' => 'InnoDB']);

        // ---- final_settlement_lines
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'settlement_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'line_type' => ['type' => 'ENUM', 'constraint' => ['salary_due', 'notice_indemnity', 'leave_payout', 'bonus', 'deduction', 'other'], 'null' => false, 'default' => 'other'],
            'label' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'quantity' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => false, 'default' => 1],
            'unit_amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'is_deduction' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'position' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('settlement_id', 'final_settlements', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('final_settlement_lines', true, ['ENGINE' => 'InnoDB']);

        // ---- termination_documents
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'termination_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'doc_type' => ['type' => 'ENUM', 'constraint' => ['resignation_letter', 'work_certificate', 'settlement_receipt', 'settlement_statement', 'other'], 'null' => false, 'default' => 'other'],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'awaiting_signature', 'signed'], 'null' => false, 'default' => 'draft'],
            'signature_requested_at' => ['type' => 'DATETIME', 'null' => true],
            'signed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('termination_id', 'contract_terminations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('termination_documents', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('termination_documents', true);
        $this->forge->dropTable('final_settlement_lines', true);
        $this->forge->dropTable('final_settlements', true);
        $this->forge->dropTable('contract_terminations', true);
        $this->db->enableForeignKeyChecks();
    }
}
