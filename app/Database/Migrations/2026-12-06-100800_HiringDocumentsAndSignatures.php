<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class HiringDocumentsAndSignatures extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'is_required' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending', 'in_progress', 'submitted', 'verified', 'waived'], 'null' => false, 'default' => 'pending'],
            'due_date' => ['type' => 'DATE', 'null' => true],
            'assigned_to' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'verified_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'verified_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('assigned_to', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('updated_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('verified_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('onboarding_checklist_entries', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'entry_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'old_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'new_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'comment' => ['type' => 'TEXT', 'null' => true],
            'changed_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['entry_id', 'created_at']);
        $this->forge->addForeignKey('entry_id', 'onboarding_checklist_entries', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('changed_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('onboarding_checklist_history', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'leave_request_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'confirmation_text' => ['type' => 'TEXT', 'null' => false],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending_signature', 'signed', 'cancelled'], 'null' => false, 'default' => 'pending_signature'],
            'requested_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'signed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['leave_request_id']);
        $this->forge->addKey(['employee_id', 'status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('leave_request_id', 'leave_requests', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('requested_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('leave_confirmations', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'submitted_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'experience_years' => ['type' => 'DECIMAL', 'constraint' => '5,1', 'null' => true],
            'responsibilities' => ['type' => 'TEXT', 'null' => false],
            'skills' => ['type' => 'TEXT', 'null' => true],
            'training' => ['type' => 'TEXT', 'null' => true],
            'proposed_category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'proposed_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending', 'in_review', 'accepted', 'rejected'], 'null' => false, 'default' => 'pending'],
            'reviewed_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reviewed_at' => ['type' => 'DATETIME', 'null' => true],
            'review_comment' => ['type' => 'TEXT', 'null' => true],
            'classification_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['organization_id', 'status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('submitted_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('proposed_category_id', 'professional_categories', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('proposed_group_id', 'category_groups', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('reviewed_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('classification_id', 'employee_classifications', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('classification_suggestions', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_request_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'uploaded_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['employee_request_id', 'document_id']);
        $this->forge->addForeignKey('employee_request_id', 'employee_requests', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('employee_request_attachments', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addColumn('termination_documents', [
            'employer_signed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'signature_requested_at'],
            'employee_signed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'employer_signed_at'],
        ]);
    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('employee_request_attachments', true);
        $this->forge->dropTable('classification_suggestions', true);
        $this->forge->dropTable('leave_confirmations', true);
        $this->forge->dropTable('onboarding_checklist_history', true);
        $this->forge->dropTable('onboarding_checklist_entries', true);
        $this->forge->dropColumn('termination_documents', 'employer_signed_at');
        $this->forge->dropColumn('termination_documents', 'employee_signed_at');
        $this->db->enableForeignKeyChecks();
    }
}
