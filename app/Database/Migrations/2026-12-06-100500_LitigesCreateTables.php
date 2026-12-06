<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Litiges et dossiers de conciliation (module 09) — part d'Olivier.
 */
class LitigesCreateTables extends Migration
{
    public function up(): void
    {
        // ---- legal_cases
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'case_number' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'case_type' => ['type' => 'ENUM', 'constraint' => ['classification', 'dismissal', 'leave', 'salary', 'other'], 'null' => false, 'default' => 'other'],
            'status' => ['type' => 'ENUM', 'constraint' => ['open', 'conciliation', 'decided', 'closed'], 'null' => false, 'default' => 'open'],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'description' => ['type' => 'TEXT', 'null' => true],
            'opened_on' => ['type' => 'DATE', 'null' => false],
            'closed_on' => ['type' => 'DATE', 'null' => true],
            'assigned_to' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['case_number']);
        $this->forge->addKey(['status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('assigned_to', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('legal_cases', true, ['ENGINE' => 'InnoDB']);

        // ---- case_parties
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'party_type' => ['type' => 'ENUM', 'constraint' => ['employer', 'employee', 'lawyer', 'labour_inspector', 'other'], 'null' => false, 'default' => 'other'],
            'name' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'contact' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('case_id', 'legal_cases', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('case_parties', true, ['ENGINE' => 'InnoDB']);

        // ---- case_events
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'event_date' => ['type' => 'DATE', 'null' => false],
            'event_type' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['case_id', 'event_date']);
        $this->forge->addForeignKey('case_id', 'legal_cases', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('case_events', true, ['ENGINE' => 'InnoDB']);

        // ---- case_notes
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'note' => ['type' => 'TEXT', 'null' => false],
            'is_private' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('case_id', 'legal_cases', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('case_notes', true, ['ENGINE' => 'InnoDB']);

        // ---- case_evidence
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'submitted_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'submitted_on' => ['type' => 'DATE', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('case_id', 'legal_cases', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('submitted_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('case_evidence', true, ['ENGINE' => 'InnoDB']);

        // ---- case_status_history
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'old_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'new_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'changed_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'comment' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('case_id', 'legal_cases', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('changed_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('case_status_history', true, ['ENGINE' => 'InnoDB']);

        // ---- classification_disputes : désaccord sur la classification → dossier de conciliation → décision officielle
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'legal_case_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'group_employer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'group_employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'source' => ['type' => 'ENUM', 'constraint' => ['termination', 'hiring', 'amendment', 'manual'], 'null' => false, 'default' => 'manual'],
            'termination_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['open', 'conciliation', 'decided', 'closed'], 'null' => false, 'default' => 'open'],
            'opened_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'opened_at' => ['type' => 'DATETIME', 'null' => true],
            'decision_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'decided_on' => ['type' => 'DATE', 'null' => true],
            'decision_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'decision_document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('legal_case_id', 'legal_cases', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('group_employer_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('group_employee_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('opened_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('decision_group_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('decision_document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('classification_disputes', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('classification_disputes', true);
        $this->forge->dropTable('case_status_history', true);
        $this->forge->dropTable('case_evidence', true);
        $this->forge->dropTable('case_notes', true);
        $this->forge->dropTable('case_events', true);
        $this->forge->dropTable('case_parties', true);
        $this->forge->dropTable('legal_cases', true);
        $this->db->enableForeignKeyChecks();
    }
}
