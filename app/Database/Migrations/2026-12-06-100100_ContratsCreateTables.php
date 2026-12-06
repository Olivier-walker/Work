<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Contrats, employés, avenants, signatures, groupes (modules 04-05 et 13 embauche) — part d'Olivier.
 */
class ContratsCreateTables extends Migration
{
    public function up(): void
    {
        // ---- contract_versions
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'version_number' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 1],
            'template_code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'content' => ['type' => 'LONGTEXT', 'null' => true],
            'change_summary' => ['type' => 'TEXT', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'pdf_document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'is_current' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['contract_id', 'version_number']);
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('pdf_document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('contract_versions', true, ['ENGINE' => 'InnoDB']);

        // ---- contract_clauses
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'contract_version_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'clause_code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'body' => ['type' => 'TEXT', 'null' => false],
            'position' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'is_mandatory' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'legal_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['contract_version_id', 'position']);
        $this->forge->addForeignKey('contract_version_id', 'contract_versions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('contract_clauses', true, ['ENGINE' => 'InnoDB']);

        // ---- salary_parameters
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'value' => ['type' => 'DECIMAL', 'constraint' => '14,4', 'null' => false, 'default' => 0],
            'unit' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'effective_from' => ['type' => 'DATE', 'null' => false],
            'effective_to' => ['type' => 'DATE', 'null' => true],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['organization_id', 'code', 'effective_from']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('salary_parameters', true, ['ENGINE' => 'InnoDB']);

        // ---- salary_records
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'base_salary' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'allowances' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'effective_date' => ['type' => 'DATE', 'null' => false],
            'end_date' => ['type' => 'DATE', 'null' => true],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'amendment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'effective_date']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('amendment_id', 'contract_amendments', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('salary_records', true, ['ENGINE' => 'InnoDB']);

        // ---- overtime_records
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'work_date' => ['type' => 'DATE', 'null' => false],
            'hours' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'overtime_type' => ['type' => 'ENUM', 'constraint' => ['overtime', 'night', 'sunday', 'holiday'], 'null' => false, 'default' => 'overtime'],
            'rate_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'amount' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending', 'approved', 'rejected'], 'null' => false, 'default' => 'pending'],
            'approved_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'work_date']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('approved_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('overtime_records', true, ['ENGINE' => 'InnoDB']);

        // ---- electronic_signatures : signature horodatée + empreinte (valeur légale à confirmer)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'signable_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'signable_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'signer_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'signer_role' => ['type' => 'ENUM', 'constraint' => ['employer', 'employee', 'witness', 'legal_advisor'], 'null' => false, 'default' => 'employee'],
            'method' => ['type' => 'ENUM', 'constraint' => ['typed', 'drawn', 'otp'], 'null' => false, 'default' => 'typed'],
            'signed_at' => ['type' => 'DATETIME', 'null' => false],
            'document_hash' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'signature_hash' => ['type' => 'CHAR', 'constraint' => 64, 'null' => false],
            'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['signable_type', 'signable_id']);
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('signer_user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('electronic_signatures', true, ['ENGINE' => 'InnoDB']);

        // ---- amendment_signatures
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'amendment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'party' => ['type' => 'ENUM', 'constraint' => ['employer', 'employee'], 'null' => false],
            'signer_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'electronic_signature_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'signed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['amendment_id', 'party']);
        $this->forge->addForeignKey('amendment_id', 'contract_amendments', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('signer_user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('electronic_signature_id', 'electronic_signatures', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('amendment_signatures', true, ['ENGINE' => 'InnoDB']);

        // ---- employee_classifications : historique de classification (statut renvoyé par getGroupAtDate)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'amendment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'collective_agreement_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'effective_date' => ['type' => 'DATE', 'null' => false],
            'status' => ['type' => 'ENUM', 'constraint' => ['estimated', 'validated', 'confirmed'], 'null' => false, 'default' => 'estimated'],
            'source' => ['type' => 'ENUM', 'constraint' => ['hiring', 'amendment', 'questionnaire', 'dispute_decision'], 'null' => false, 'default' => 'hiring'],
            'questionnaire_answers' => ['type' => 'JSON', 'null' => true],
            'validated_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'validated_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'effective_date']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('category_id', 'professional_categories', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('group_id', 'category_groups', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('amendment_id', 'contract_amendments', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('collective_agreement_id', 'collective_agreements', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('validated_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('employee_classifications', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('employee_classifications', true);
        $this->forge->dropTable('amendment_signatures', true);
        $this->forge->dropTable('electronic_signatures', true);
        $this->forge->dropTable('overtime_records', true);
        $this->forge->dropTable('salary_records', true);
        $this->forge->dropTable('salary_parameters', true);
        $this->forge->dropTable('contract_clauses', true);
        $this->forge->dropTable('contract_versions', true);
        $this->db->enableForeignKeyChecks();
    }
}
