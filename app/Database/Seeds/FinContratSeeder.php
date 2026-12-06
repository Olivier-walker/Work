<?php

namespace App\Database\Seeds;

/**
 * Module 13 (Tsiory) : fin de contrat.
 *  - EMP004 : démission en cours de préavis (groupe lu depuis l'avenant/embauche : confirmé)
 *  - EMP006 : démission CONTESTÉE sur le groupe (deux scénarios) — le dossier de conciliation est créé par LitigesSeeder
 */
class FinContratSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $org1 = $this->orgId(self::ORG1);
        $rh   = $this->userId('rh@lexora.test');

        // ===== EMP004 : démission standard =====
        $e4 = $this->empId('EMP004');
        $c4 = $this->one('contracts', ['employee_id' => $e4]);
        $group = $this->groupNumber((int) $c4->group_id);
        $days  = $this->noticeDays($group, $this->monthsBetween('2023-01-16', '2026-11-20'));
        $start = '2026-11-20';
        $end   = date('Y-m-d', strtotime("{$start} +{$days} days"));

        $letter = $this->put('documents', ['organization_id' => $org1, 'employee_id' => $e4, 'contract_id' => $c4->id, 'uploaded_by' => $rh, 'doc_type' => 'resignation_letter',
            'title' => 'Lettre de démission — EMP004', 'file_path' => 'writable/uploads/demo/demission-emp004.pdf', 'mime_type' => 'application/pdf',
            'sha256' => $this->fingerprint('demission-emp004'), 'source_module' => 'fin-de-contrat', 'status' => 'final']);

        $t1 = $this->put('contract_terminations', [
            'organization_id' => $org1, 'employee_id' => $e4, 'contract_id' => $c4->id, 'termination_type' => 'resignation', 'letter_received_on' => $start,
            'letter_document_id' => $letter, 'group_id_used' => $c4->group_id, 'group_status' => 'confirmed', 'notice_days' => $days,
            'notice_start_date' => $start, 'notice_end_date' => $end, 'last_working_day' => $end, 'status' => 'notice_running', 'is_contested' => 0,
        ]);

        $salary   = (float) $c4->base_salary;
        $daily    = round($salary / 30, 2);
        $balance  = (float) $this->one('leave_balances', ['employee_id' => $e4, 'period_year' => 2026])->balance;
        $lines = [
            ['salary_due', 'Salaire du 1er au 20 décembre (prorata 20/30)', 20, $daily, 0],
            ['leave_payout', 'Indemnité compensatrice de congés payés', $balance, $daily, 0],
            ['deduction', 'Avance sur salaire à déduire', 1, 100000, 1],
        ];
        $this->settlement($t1, 'standard', $lines);

        $this->put('termination_documents', ['termination_id' => $t1, 'document_id' => $letter, 'doc_type' => 'resignation_letter', 'status' => 'signed', 'signature_requested_at' => '2026-11-20 09:00:00', 'signed_at' => '2026-11-20 09:30:00']);
        $this->put('termination_documents', ['termination_id' => $t1, 'doc_type' => 'work_certificate', 'status' => 'draft']);
        $this->put('termination_documents', ['termination_id' => $t1, 'doc_type' => 'settlement_statement', 'status' => 'draft']);

        // ===== EMP006 : groupe contesté, deux scénarios =====
        $e6 = $this->empId('EMP006');
        $c6 = $this->one('contracts', ['employee_id' => $e6]);
        $gEmployer = (int) $c6->group_id;                // groupe 1 (contrat)
        $gEmployee = $this->groupId('OUV', 2);           // groupe 2 (revendiqué par l'employé)
        $months    = $this->monthsBetween('2025-03-03', '2026-11-28');
        $dEmployer = $this->noticeDays($this->groupNumber($gEmployer), $months);
        $dEmployee = $this->noticeDays($this->groupNumber($gEmployee), $months);

        $t2 = $this->put('contract_terminations', [
            'organization_id' => $org1, 'employee_id' => $e6, 'contract_id' => $c6->id, 'termination_type' => 'resignation', 'letter_received_on' => '2026-11-28',
            'group_id_used' => $gEmployer, 'group_status' => 'estimated', 'notice_start_date' => '2026-11-28', 'status' => 'contested', 'is_contested' => 1,
            'scenario_employer_group_id' => $gEmployer, 'scenario_employee_group_id' => $gEmployee, 'notice_days_employer' => $dEmployer, 'notice_days_employee' => $dEmployee,
        ]);

        $daily6  = round((float) $c6->base_salary / 30, 2);
        $balance6 = (float) $this->one('leave_balances', ['employee_id' => $e6, 'period_year' => 2026])->balance;
        foreach (['employer' => $dEmployer, 'employee' => $dEmployee] as $scenario => $nd) {
            $this->settlement($t2, $scenario, [
                ['salary_due', "Salaire pendant le préavis ({$nd} jours)", $nd, $daily6, 0],
                ['leave_payout', 'Indemnité compensatrice de congés payés', $balance6, $daily6, 0],
            ]);
        }
        $this->put('termination_documents', ['termination_id' => $t2, 'doc_type' => 'resignation_letter', 'status' => 'awaiting_signature', 'signature_requested_at' => '2026-11-28 10:00:00']);
    }

    /** Jours de préavis (démission) pour un groupe et une ancienneté en mois, lus dans notice_periods. */
    private function noticeDays(int $group, int $months): int
    {
        $row = $this->db->table('notice_periods')->where(['applies_to' => 'resignation', 'group_number' => $group, 'seniority_min_months <=' => $months])
            ->groupStart()->where('seniority_max_months IS NULL', null, false)->orWhere('seniority_max_months >=', $months)->groupEnd()
            ->orderBy('seniority_min_months', 'DESC')->get()->getRow();

        return (int) ($row->notice_days ?? 0);
    }

    /** Crée un solde de tout compte avec ses lignes ; [type, libellé, quantité, montant unitaire, est une déduction]. */
    private function settlement(int $terminationId, string $scenario, array $lines): int
    {
        $gross = 0.0;
        $net   = 0.0;
        foreach ($lines as [, , $qty, $unit, $isDeduction]) {
            $amount = round($qty * $unit, 2);
            if ($isDeduction) {
                $net -= $amount;
            } else {
                $gross += $amount;
                $net   += $amount;
            }
        }
        $sid = $this->put('final_settlements', ['termination_id' => $terminationId, 'scenario' => $scenario, 'total_gross' => $gross, 'total_net' => $net, 'status' => 'draft', 'computed_at' => $this->now()]);
        foreach ($lines as $pos => [$type, $label, $qty, $unit, $isDeduction]) {
            $this->put('final_settlement_lines', ['settlement_id' => $sid, 'line_type' => $type, 'label' => $label, 'quantity' => $qty, 'unit_amount' => $unit,
                'amount' => round($qty * $unit, 2), 'is_deduction' => $isDeduction, 'position' => $pos + 1]);
        }

        return $sid;
    }
}
