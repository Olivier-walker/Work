<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Socle commun (modules 01-02) : tables partagées entre Tsiory et Olivier. Figé au départ.
 */
class SocleCreateTables extends Migration
{
    public function up(): void
    {
        // ---- collective_agreements : convention / décret de classification en vigueur
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'reference' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'effective_from' => ['type' => 'DATE', 'null' => true],
            'effective_to' => ['type' => 'DATE', 'null' => true],
            'is_current' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('collective_agreements', true, ['ENGINE' => 'InnoDB']);

        // ---- organizations
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'legal_form' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'nif' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'stat' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'rcs' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'address' => ['type' => 'TEXT', 'null' => true],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'email' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'collective_agreement_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['nif']);
        $this->forge->addForeignKey('collective_agreement_id', 'collective_agreements', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('organizations', true, ['ENGINE' => 'InnoDB']);

        // ---- users
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'email' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'locale' => ['type' => 'VARCHAR', 'constraint' => 5, 'null' => false, 'default' => 'fr'],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'last_login_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['email']);
        $this->forge->createTable('users', true, ['ENGINE' => 'InnoDB']);

        // ---- roles
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->createTable('roles', true, ['ENGINE' => 'InnoDB']);

        // ---- permissions
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'module' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->createTable('permissions', true, ['ENGINE' => 'InnoDB']);

        // ---- role_permissions
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'role_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'permission_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['role_id', 'permission_id']);
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('permission_id', 'permissions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('role_permissions', true, ['ENGINE' => 'InnoDB']);

        // ---- user_roles
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'role_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'role_id', 'organization_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('role_id', 'roles', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_roles', true, ['ENGINE' => 'InnoDB']);

        // ---- organization_users
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'position_title' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'is_active' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['organization_id', 'user_id']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('organization_users', true, ['ENGINE' => 'InnoDB']);

        // ---- audit_logs
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'entity_type' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'entity_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'old_values' => ['type' => 'JSON', 'null' => true],
            'new_values' => ['type' => 'JSON', 'null' => true],
            'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'user_agent' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['entity_type', 'entity_id']);
        $this->forge->addKey(['action']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('audit_logs', true, ['ENGINE' => 'InnoDB']);

        // ---- professional_categories
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'sort_order' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->createTable('professional_categories', true, ['ENGINE' => 'InnoDB']);

        // ---- category_groups : groupes 1 à 5 par catégorie
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'group_number' => ['type' => 'TINYINT', 'constraint' => 4, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'collective_agreement_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['category_id', 'group_number']);
        $this->forge->addForeignKey('category_id', 'professional_categories', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('collective_agreement_id', 'collective_agreements', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('category_groups', true, ['ENGINE' => 'InnoDB']);

        // ---- employees
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'matricule' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'first_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'last_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'birth_date' => ['type' => 'DATE', 'null' => true],
            'email' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'phone' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'address' => ['type' => 'TEXT', 'null' => true],
            'job_title' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'department' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'hire_date' => ['type' => 'DATE', 'null' => false],
            'status' => ['type' => 'ENUM', 'constraint' => ['active', 'on_leave', 'resigned', 'terminated'], 'null' => false, 'default' => 'active'],
            'manager_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['organization_id', 'matricule']);
        $this->forge->addKey(['last_name', 'first_name']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('manager_id', 'employees', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('employees', true, ['ENGINE' => 'InnoDB']);

        // ---- contract_types
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
            'is_fixed_term' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'max_duration_months' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'trial_period_days' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'description' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->createTable('contract_types', true, ['ENGINE' => 'InnoDB']);

        // ---- contracts
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'reference' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'start_date' => ['type' => 'DATE', 'null' => false],
            'end_date' => ['type' => 'DATE', 'null' => true],
            'trial_end_date' => ['type' => 'DATE', 'null' => true],
            'job_title' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'base_salary' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => false, 'default' => 0],
            'salary_currency' => ['type' => 'VARCHAR', 'constraint' => 3, 'null' => false, 'default' => 'MGA'],
            'weekly_hours' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 40],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'pending_signature', 'active', 'suspended', 'ended'], 'null' => false, 'default' => 'draft'],
            'current_version_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'signed_at' => ['type' => 'DATETIME', 'null' => true],
            'ended_on' => ['type' => 'DATE', 'null' => true],
            'end_reason' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['reference']);
        $this->forge->addKey(['employee_id', 'status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_type_id', 'contract_types', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('category_id', 'professional_categories', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('group_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('contracts', true, ['ENGINE' => 'InnoDB']);

        // ---- documents : document partagé (PDF générés, pièces, lettres)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'uploaded_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'doc_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'file_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'mime_type' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'file_size' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'sha256' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'source_module' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'final', 'archived'], 'null' => false, 'default' => 'draft'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['doc_type']);
        $this->forge->addKey(['source_module']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('documents', true, ['ENGINE' => 'InnoDB']);

        // ---- contract_amendments : avenant signé à chaque changement de poste, salaire ou groupe
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'amendment_number' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 1],
            'change_type' => ['type' => 'ENUM', 'constraint' => ['position', 'salary', 'group', 'multiple', 'other'], 'null' => false, 'default' => 'other'],
            'effective_date' => ['type' => 'DATE', 'null' => false],
            'new_job_title' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'new_salary' => ['type' => 'DECIMAL', 'constraint' => '14,2', 'null' => true],
            'new_category_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'new_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'old_values' => ['type' => 'JSON', 'null' => true],
            'new_values' => ['type' => 'JSON', 'null' => true],
            'reason' => ['type' => 'TEXT', 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'pending_signature', 'signed_employer', 'signed_employee', 'signed', 'cancelled'], 'null' => false, 'default' => 'draft'],
            'signed_by_both_at' => ['type' => 'DATETIME', 'null' => true],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['contract_id', 'amendment_number']);
        $this->forge->addKey(['effective_date']);
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('new_category_id', 'professional_categories', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('new_group_id', 'category_groups', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('contract_amendments', true, ['ENGINE' => 'InnoDB']);

        // ---- notifications
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'type' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'message' => ['type' => 'TEXT', 'null' => false],
            'link' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'source_module' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'related_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'related_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'read_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'read_at']);
        $this->forge->addKey(['type']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('notifications', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('notifications', true);
        $this->forge->dropTable('contract_amendments', true);
        $this->forge->dropTable('documents', true);
        $this->forge->dropTable('contracts', true);
        $this->forge->dropTable('contract_types', true);
        $this->forge->dropTable('employees', true);
        $this->forge->dropTable('category_groups', true);
        $this->forge->dropTable('professional_categories', true);
        $this->forge->dropTable('audit_logs', true);
        $this->forge->dropTable('organization_users', true);
        $this->forge->dropTable('user_roles', true);
        $this->forge->dropTable('role_permissions', true);
        $this->forge->dropTable('permissions', true);
        $this->forge->dropTable('roles', true);
        $this->forge->dropTable('users', true);
        $this->forge->dropTable('organizations', true);
        $this->forge->dropTable('collective_agreements', true);
        $this->db->enableForeignKeyChecks();
    }
}
