<?php

namespace App\Database\Seeds;

/**
 * Module 07 (Tsiory) : types de congé, règles, politiques, calendrier, jours fériés,
 * congés spéciaux, soldes, demandes (avec découpage payé / sans solde), confirmations, présences.
 * Toutes les valeurs légales sont des valeurs de TEST marquées to_confirm = 1.
 */
class CongesSeeder extends LexoraSeeder
{
    public function run(): void
    {
        // --- Types de congé
        $types = [
            'PAID'        => ['Congé payé', 1, 1, 0, null, '#2e7d32'],
            'UNPAID'      => ['Congé sans solde', 0, 0, 0, null, '#757575'],
            'MATERNITY'   => ['Congé de maternité', 1, 0, 1, null, '#c2185b'],
            'PATERNITY'   => ['Congé de paternité', 1, 0, 1, 10, '#1565c0'],
            'NURSING'     => ['Allaitement', 1, 0, 1, null, '#ad1457'],
            'EXCEPTIONAL' => ['Permission exceptionnelle', 1, 0, 0, 5, '#ef6c00'],
        ];
        $typeIds = [];
        foreach ($types as $code => [$label, $paid, $deducts, $special, $maxDays, $color]) {
            $typeIds[$code] = $this->put('leave_types', [
                'code' => $code, 'label' => $label, 'is_paid' => $paid, 'deducts_balance' => $deducts, 'is_special' => $special, 'max_days_per_event' => $maxDays, 'color' => $color,
            ]);
        }

        // --- Règle générale (2,5 j/mois, droit après 12 mois) et politiques par entreprise
        $this->put('leave_rules', [
            'organization_id' => null, 'accrual_days_per_month' => 2.5, 'min_months_before_right' => 12, 'max_carryover_days' => null,
            'effective_from' => '2020-01-01', 'legal_reference' => 'Code du travail, art. 130 (à confirmer)', 'to_confirm' => 1,
        ]);
        $org1 = $this->orgId(self::ORG1);
        $org2 = $this->orgId(self::ORG2);
        $this->put('leave_policies', ['organization_id' => $org1, 'insufficient_balance_action' => 'unpaid', 'max_advance_days' => 5, 'auto_split_paid_unpaid' => 1, 'requires_manager_approval' => 1, 'notice_days_before_request' => 7]);
        $this->put('leave_policies', ['organization_id' => $org2, 'insufficient_balance_action' => 'refuse', 'max_advance_days' => 0, 'auto_split_paid_unpaid' => 1, 'requires_manager_approval' => 0, 'notice_days_before_request' => 0]);

        // --- Calendrier de travail : dimanche (0) = repos par défaut
        foreach ([$org1, $org2] as $orgId) {
            $this->put('work_calendars', ['organization_id' => $orgId, 'name' => 'Calendrier standard', 'rest_days' => json_encode([0]), 'hours_per_day' => 8, 'hours_per_week' => 40, 'is_default' => 1]);
        }

        // --- Jours fériés 2026-2027 (valeurs de test : à recharger chaque année depuis le décret)
        foreach ([2026, 2027] as $year) {
            foreach ($this->holidays($year) as $date => $name) {
                $this->put('public_holidays', [
                    'organization_id' => null, 'holiday_date' => $date, 'name' => $name, 'year' => $year, 'worked_premium_percent' => 100,
                    'source_decree' => 'Données de test — à remplacer par le décret annuel', 'to_confirm' => 1,
                ]);
            }
        }

        // --- Congés spéciaux (10.10) : valeurs de TEST
        $special = [
            ['MATERNITY', 'MATERNITE', 'Congé de maternité', 6, 8, null, 50, 50, null, null],
            ['PATERNITY', 'PATERNITE', 'Congé de paternité', null, null, 10, 0, 100, null, null],
            ['NURSING', 'ALLAITEMENT', 'Allaitement (temps quotidien)', null, null, null, 0, 100, 60, 15],
        ];
        foreach ($special as [$type, $code, $label, $before, $after, $total, $cnaps, $employer, $nursingMin, $nursingMonths]) {
            $this->put('special_leave_rules', [
                'leave_type_id' => $typeIds[$type], 'code' => $code, 'label' => $label . ' (valeurs de test)', 'weeks_before_birth' => $before, 'weeks_after_birth' => $after,
                'total_days' => $total, 'cnaps_share_percent' => $cnaps, 'employer_share_percent' => $employer, 'counts_as_effective_service' => 1,
                'nursing_minutes_per_day' => $nursingMin, 'nursing_max_months' => $nursingMonths, 'legal_reference' => 'À confirmer', 'to_confirm' => 1,
            ]);
        }

        // --- Soldes 2026 (2,5 j par mois complet travaillé dans l'année) + ouverture du droit
        $employees = $this->db->table('employees')->get()->getResult();
        $taken = ['EMP001' => 5];
        foreach ($employees as $emp) {
            $from     = max($emp->hire_date, '2026-01-01');
            $months   = min(12, $this->monthsBetween($from, '2026-12-06'));
            $accrued  = $months * 2.5;
            $took     = $taken[$emp->matricule] ?? 0;
            $this->put('leave_balances', [
                'employee_id' => $emp->id, 'period_year' => 2026, 'accrued' => $accrued, 'taken' => ($emp->organization_id == $org1 ? $took : 0), 'advance' => 0,
                'adjustments' => 0, 'carried_over' => 0, 'balance' => $accrued - ($emp->organization_id == $org1 ? $took : 0),
                'right_opens_on' => date('Y-m-d', strtotime($emp->hire_date . ' +12 months')), 'computed_at' => $this->now(),
            ]);
        }

        $rh = $this->userId('rh@lexora.test');
        $manager = $this->userId('manager@lexora.test');
        $e1 = $this->empId('EMP001');
        $e3 = $this->empId('EMP003');
        $e4 = $this->empId('EMP004');
        $e5 = $this->empId('EMP005');

        // --- Demandes
        // 1) Congé payé déjà pris
        $r1 = $this->put('leave_requests', ['organization_id' => $org1, 'employee_id' => $e1, 'leave_type_id' => $typeIds['PAID'], 'start_date' => '2026-07-13', 'end_date' => '2026-07-17',
            'requested_days' => 5, 'days_paid' => 5, 'days_unpaid' => 0, 'status' => 'taken', 'decided_by' => $manager, 'decided_at' => '2026-06-20 09:00:00']);
        $this->put('leave_request_segments', ['leave_request_id' => $r1, 'segment_type' => 'paid', 'start_date' => '2026-07-13', 'end_date' => '2026-07-17', 'working_days' => 5]);

        // 2) Demande en attente, solde suffisant
        $r2 = $this->put('leave_requests', ['organization_id' => $org1, 'employee_id' => $e4, 'leave_type_id' => $typeIds['PAID'], 'start_date' => '2026-12-14', 'end_date' => '2026-12-18',
            'requested_days' => 5, 'days_paid' => 5, 'days_unpaid' => 0, 'status' => 'pending']);
        $this->put('leave_request_segments', ['leave_request_id' => $r2, 'segment_type' => 'paid', 'start_date' => '2026-12-14', 'end_date' => '2026-12-18', 'working_days' => 5]);

        // 3) Découpage automatique payé / sans solde (le 1er janvier est férié, le dimanche 3 janvier est un jour de repos)
        $r3 = $this->put('leave_requests', ['organization_id' => $org1, 'employee_id' => $e3, 'leave_type_id' => $typeIds['PAID'], 'start_date' => '2026-12-28', 'end_date' => '2027-01-06',
            'requested_days' => 8, 'days_paid' => 5, 'days_unpaid' => 3, 'reason' => 'Fêtes de fin d\'année', 'status' => 'pending']);
        $this->put('leave_request_segments', ['leave_request_id' => $r3, 'segment_type' => 'paid', 'start_date' => '2026-12-28', 'end_date' => '2027-01-02', 'working_days' => 5, 'excluded_holidays' => 1]);
        $this->put('leave_request_segments', ['leave_request_id' => $r3, 'segment_type' => 'unpaid', 'start_date' => '2027-01-03', 'end_date' => '2027-01-06', 'working_days' => 3, 'excluded_rest_days' => 1]);

        // 4) Permission exceptionnelle (ne déduit pas le solde)
        $this->put('leave_requests', ['organization_id' => $org1, 'employee_id' => $e5, 'leave_type_id' => $typeIds['EXCEPTIONAL'], 'start_date' => '2026-10-08', 'end_date' => '2026-10-09',
            'requested_days' => 2, 'days_paid' => 2, 'days_unpaid' => 0, 'is_exceptional_permission' => 1, 'exceptional_reason' => 'Événement familial', 'status' => 'approved', 'decided_by' => $rh, 'decided_at' => '2026-10-05 08:30:00']);

        // --- Confirmations signées avant l'ouverture du droit
        $c6 = $this->put('documents', ['organization_id' => $org1, 'employee_id' => $this->empId('EMP006'), 'uploaded_by' => $rh, 'doc_type' => 'leave_confirmation', 'title' => 'Confirmation ouverture du droit au congé — EMP006',
            'file_path' => 'writable/uploads/demo/confirmation-conge-emp006.pdf', 'mime_type' => 'application/pdf', 'sha256' => $this->fingerprint('conf-emp006'), 'source_module' => 'conges', 'status' => 'final']);
        $this->put('leave_confirmations', ['employee_id' => $this->empId('EMP006'), 'right_opens_on' => '2026-03-03', 'status' => 'confirmed', 'document_id' => $c6, 'requested_at' => '2026-02-20 09:00:00', 'confirmed_at' => '2026-03-01 15:00:00']);
        $this->put('leave_confirmations', ['employee_id' => $this->empId('EMP007'), 'right_opens_on' => '2027-03-02', 'status' => 'pending', 'requested_at' => $this->now()]);
        $this->put('leave_confirmations', ['employee_id' => $this->empId('EMP008'), 'right_opens_on' => '2027-09-01', 'status' => 'pending', 'requested_at' => $this->now()]);

        // --- Présences (semaine du 30 novembre 2026)
        foreach (['2026-11-30' => 'present', '2026-12-01' => 'present', '2026-12-02' => 'absent_justified', '2026-12-03' => 'present', '2026-12-04' => 'present', '2026-12-06' => 'rest'] as $date => $status) {
            $this->put('attendance_records', ['employee_id' => $e1, 'work_date' => $date, 'status' => $status,
                'check_in' => $status === 'present' ? '08:00:00' : null, 'check_out' => $status === 'present' ? '17:00:00' : null, 'worked_hours' => $status === 'present' ? 8 : null]);
        }
    }

    /** Jours fériés de test : dates fixes + jours mobiles liés à Pâques. */
    private function holidays(int $year): array
    {
        $fixed = ["{$year}-01-01" => 'Jour de l\'An', "{$year}-03-29" => 'Commémoration de 1947', "{$year}-05-01" => 'Fête du Travail',
                  "{$year}-06-26" => 'Fête de l\'Indépendance', "{$year}-08-15" => 'Assomption', "{$year}-11-01" => 'Toussaint', "{$year}-12-25" => 'Noël'];

        // Pâques (algorithme de Meeus / Jones / Butcher)
        $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100;
        $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        $easter = new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day));

        foreach (['+1 day' => 'Lundi de Pâques', '+39 days' => 'Ascension', '+50 days' => 'Lundi de Pentecôte'] as $offset => $name) {
            $date = (clone $easter)->modify($offset)->format('Y-m-d');
            $fixed[$date] ??= $name; // évite le doublon si la date tombe sur un férié fixe
        }
        ksort($fixed);

        return $fixed;
    }
}
