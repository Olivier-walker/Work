<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Bibliothèque juridique, coffre-fort, chronologie, préférences de notification, apprentissage (modules 03, 08, 10, 11, 12) — part d'Olivier.
 */
class ModulesRestantsCreateTables extends Migration
{
    public function up(): void
    {
        // ---- legal_sources
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 250, 'null' => false],
            'source_type' => ['type' => 'ENUM', 'constraint' => ['law', 'decree', 'convention', 'circular', 'other'], 'null' => false, 'default' => 'other'],
            'reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'published_on' => ['type' => 'DATE', 'null' => true],
            'url' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_current' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->createTable('legal_sources', true, ['ENGINE' => 'InnoDB']);

        // ---- legal_texts
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'source_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 250, 'null' => false],
            'version_label' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'published_on' => ['type' => 'DATE', 'null' => true],
            'body' => ['type' => 'LONGTEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('source_id', 'legal_sources', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('legal_texts', true, ['ENGINE' => 'InnoDB']);

        // ---- legal_articles
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'text_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'article_number' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 250, 'null' => true],
            'body' => ['type' => 'TEXT', 'null' => true],
            'theme' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['text_id', 'article_number']);
        $this->forge->addKey(['theme']);
        $this->forge->addForeignKey('text_id', 'legal_texts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('legal_articles', true, ['ENGINE' => 'InnoDB']);

        // ---- document_folders : coffre-fort documentaire (module 08)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'parent_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('parent_id', 'document_folders', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('document_folders', true, ['ENGINE' => 'InnoDB']);

        // ---- document_versions
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'version_number' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 1],
            'file_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => false],
            'sha256' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'file_size' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'uploaded_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'comment' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['document_id', 'version_number']);
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('document_versions', true, ['ENGINE' => 'InnoDB']);

        // ---- document_access_logs
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action' => ['type' => 'ENUM', 'constraint' => ['view', 'download', 'share', 'delete'], 'null' => false, 'default' => 'view'],
            'ip_address' => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('document_access_logs', true, ['ENGINE' => 'InnoDB']);

        // ---- professional_events : chronologie professionnelle (module 10)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'event_type' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'event_date' => ['type' => 'DATE', 'null' => false],
            'title' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => false],
            'description' => ['type' => 'TEXT', 'null' => true],
            'source_module' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'related_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'related_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'event_date']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('professional_events', true, ['ENGINE' => 'InnoDB']);

        // ---- notification_preferences
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'notification_type' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => false],
            'internal_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'email_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'notification_type']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('notification_preferences', true, ['ENGINE' => 'InnoDB']);

        // ---- quiz_results : apprentissage juridique (module 12)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'quiz_code' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => false],
            'score' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'max_score' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'answers' => ['type' => 'JSON', 'null' => true],
            'taken_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'quiz_code']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('quiz_results', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('quiz_results', true);
        $this->forge->dropTable('notification_preferences', true);
        $this->forge->dropTable('professional_events', true);
        $this->forge->dropTable('document_access_logs', true);
        $this->forge->dropTable('document_versions', true);
        $this->forge->dropTable('document_folders', true);
        $this->forge->dropTable('legal_articles', true);
        $this->forge->dropTable('legal_texts', true);
        $this->forge->dropTable('legal_sources', true);
        $this->db->enableForeignKeyChecks();
    }
}
