<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Congés, absences, calendrier, congés spéciaux (module 07) — part de Tsiory.
 */
class CongesCreateTables extends Migration
{
    public function up(): void
    {
        // ---- leave_types
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'code' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
            'is_paid' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'deducts_balance' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'is_special' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'max_days_per_event' => ['type' => 'DECIMAL', 'constraint' => '5,1', 'null' => true],
            'color' => ['type' => 'VARCHAR', 'constraint' => 9, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->createTable('leave_types', true, ['ENGINE' => 'InnoDB']);

        // ---- leave_rules : solde 2,5 j/mois ; droit ouvert après 12 mois (art. 130 à confirmer)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'accrual_days_per_month' => ['type' => 'DECIMAL', 'constraint' => '4,2', 'null' => false, 'default' => 2.5],
            'min_months_before_right' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 12],
            'max_carryover_days' => ['type' => 'DECIMAL', 'constraint' => '5,1', 'null' => true],
            'effective_from' => ['type' => 'DATE', 'null' => false],
            'effective_to' => ['type' => 'DATE', 'null' => true],
            'legal_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('leave_rules', true, ['ENGINE' => 'InnoDB']);

        // ---- leave_policies
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'insufficient_balance_action' => ['type' => 'ENUM', 'constraint' => ['refuse', 'advance', 'unpaid'], 'null' => false, 'default' => 'refuse'],
            'max_advance_days' => ['type' => 'DECIMAL', 'constraint' => '5,1', 'null' => false, 'default' => 0],
            'auto_split_paid_unpaid' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'requires_manager_approval' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'notice_days_before_request' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['organization_id']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('leave_policies', true, ['ENGINE' => 'InnoDB']);

        // ---- leave_requests
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'leave_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'start_date' => ['type' => 'DATE', 'null' => false],
            'end_date' => ['type' => 'DATE', 'null' => false],
            'requested_days' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'days_paid' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'days_unpaid' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'reason' => ['type' => 'TEXT', 'null' => true],
            'is_exceptional_permission' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'exceptional_reason' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'status' => ['type' => 'ENUM', 'constraint' => ['draft', 'pending', 'approved', 'rejected', 'cancelled', 'taken'], 'null' => false, 'default' => 'pending'],
            'decided_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'decided_at' => ['type' => 'DATETIME', 'null' => true],
            'decision_comment' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'start_date']);
        $this->forge->addKey(['status']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('leave_type_id', 'leave_types', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('decided_by', 'users', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('leave_requests', true, ['ENGINE' => 'InnoDB']);

        // ---- leave_request_segments
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'leave_request_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'segment_type' => ['type' => 'ENUM', 'constraint' => ['paid', 'unpaid', 'special', 'advance'], 'null' => false, 'default' => 'paid'],
            'start_date' => ['type' => 'DATE', 'null' => false],
            'end_date' => ['type' => 'DATE', 'null' => false],
            'working_days' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'excluded_holidays' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'excluded_rest_days' => ['type' => 'INT', 'constraint' => 11, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('leave_request_id', 'leave_requests', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('leave_request_segments', true, ['ENGINE' => 'InnoDB']);

        // ---- leave_balances
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'period_year' => ['type' => 'INT', 'constraint' => 11, 'null' => false],
            'accrued' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => false, 'default' => 0],
            'taken' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => false, 'default' => 0],
            'advance' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => false, 'default' => 0],
            'adjustments' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => false, 'default' => 0],
            'carried_over' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => false, 'default' => 0],
            'balance' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'null' => false, 'default' => 0],
            'right_opens_on' => ['type' => 'DATE', 'null' => true],
            'computed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['employee_id', 'period_year']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('leave_balances', true, ['ENGINE' => 'InnoDB']);

        // ---- leave_confirmations : confirmation signée avant l'ouverture du droit
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'contract_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'right_opens_on' => ['type' => 'DATE', 'null' => false],
            'status' => ['type' => 'ENUM', 'constraint' => ['pending', 'signed_employee', 'signed_employer', 'confirmed', 'refused'], 'null' => false, 'default' => 'pending'],
            'document_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'requested_at' => ['type' => 'DATETIME', 'null' => true],
            'confirmed_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['employee_id', 'status']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('contract_id', 'contracts', 'id', 'CASCADE', 'SET NULL');
        $this->forge->addForeignKey('document_id', 'documents', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('leave_confirmations', true, ['ENGINE' => 'InnoDB']);

        // ---- attendance_records
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'employee_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'work_date' => ['type' => 'DATE', 'null' => false],
            'status' => ['type' => 'ENUM', 'constraint' => ['present', 'absent_justified', 'absent_unjustified', 'leave', 'holiday', 'rest'], 'null' => false, 'default' => 'present'],
            'check_in' => ['type' => 'TIME', 'null' => true],
            'check_out' => ['type' => 'TIME', 'null' => true],
            'worked_hours' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'leave_request_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'notes' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['employee_id', 'work_date']);
        $this->forge->addForeignKey('employee_id', 'employees', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->addForeignKey('leave_request_id', 'leave_requests', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('attendance_records', true, ['ENGINE' => 'InnoDB']);

        // ---- public_holidays
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'holiday_date' => ['type' => 'DATE', 'null' => false],
            'name' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'year' => ['type' => 'INT', 'constraint' => 11, 'null' => false],
            'worked_premium_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'source_decree' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['organization_id', 'holiday_date']);
        $this->forge->addKey(['year']);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('public_holidays', true, ['ENGINE' => 'InnoDB']);

        // ---- work_calendars : jours de repos paramétrables (dimanche par défaut = 0)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'organization_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => false],
            'rest_days' => ['type' => 'JSON', 'null' => true],
            'hours_per_day' => ['type' => 'DECIMAL', 'constraint' => '4,2', 'null' => false, 'default' => 8],
            'hours_per_week' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 40],
            'is_default' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('organization_id', 'organizations', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('work_calendars', true, ['ENGINE' => 'InnoDB']);

        // ---- special_leave_rules : maternité, paternité, allaitement (10.10)
        $this->forge->addField([
            'id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'leave_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => false],
            'code' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => false],
            'label' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => false],
            'weeks_before_birth' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'weeks_after_birth' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'total_days' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'cnaps_share_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'employer_share_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => 0],
            'counts_as_effective_service' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'nursing_minutes_per_day' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'nursing_max_months' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'legal_reference' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'to_confirm' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['code']);
        $this->forge->addForeignKey('leave_type_id', 'leave_types', 'id', 'CASCADE', 'RESTRICT');
        $this->forge->createTable('special_leave_rules', true, ['ENGINE' => 'InnoDB']);

    }

    public function down(): void
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('special_leave_rules', true);
        $this->forge->dropTable('work_calendars', true);
        $this->forge->dropTable('public_holidays', true);
        $this->forge->dropTable('attendance_records', true);
        $this->forge->dropTable('leave_confirmations', true);
        $this->forge->dropTable('leave_balances', true);
        $this->forge->dropTable('leave_request_segments', true);
        $this->forge->dropTable('leave_requests', true);
        $this->forge->dropTable('leave_policies', true);
        $this->forge->dropTable('leave_rules', true);
        $this->forge->dropTable('leave_types', true);
        $this->db->enableForeignKeyChecks();
    }
}
