<?php

namespace App\Database\Seeds;

/**
 * Module 06 (Tsiory) : tableau de préavis (groupe × ancienneté) et exemples de calculs.
 * ATTENTION : les durées sont des VALEURS DE TEST (to_confirm = 1) — le tableau officiel reste « à confirmer ».
 */
class SimulateursSeeder extends LexoraSeeder
{
    /** Tranches d'ancienneté en mois : [min, max (null = sans limite)]. */
    public const BANDS = [[0, 11], [12, 59], [60, 119], [120, null]];

    /** Jours de préavis de test par groupe et par tranche. */
    public const GRID = [
        1 => [8, 15, 30, 30],
        2 => [15, 30, 30, 45],
        3 => [15, 30, 45, 45],
        4 => [30, 30, 45, 60],
        5 => [30, 45, 60, 90],
    ];

    public function run(): void
    {
        foreach (['resignation', 'dismissal'] as $appliesTo) {
            foreach (self::GRID as $group => $days) {
                foreach (self::BANDS as $idx => [$min, $max]) {
                    $this->put('notice_periods', [
                        'organization_id' => null, 'applies_to' => $appliesTo, 'group_number' => $group, 'seniority_min_months' => $min, 'seniority_max_months' => $max,
                        'notice_days' => $days[$idx], 'legal_reference' => 'Tableau du préavis — valeurs de test à confirmer', 'to_confirm' => 1,
                    ]);
                }
            }
        }

        $org1 = $this->orgId(self::ORG1);
        $rh   = $this->userId('rh@lexora.test');
        $this->put('calculation_results', [
            'organization_id' => $org1, 'employee_id' => $this->empId('EMP004'), 'user_id' => $rh, 'calculation_type' => 'notice_period', 'group_status' => 'confirmed',
            'inputs' => json_encode(['group' => 3, 'seniority_months' => 46, 'letter_received_on' => '2026-11-20']),
            'results' => json_encode(['notice_days' => 30, 'notice_end' => '2026-12-20']),
        ]);
        $this->put('calculation_results', [
            'organization_id' => $org1, 'employee_id' => $this->empId('EMP001'), 'user_id' => $rh, 'calculation_type' => 'leave_balance', 'group_status' => null,
            'inputs' => json_encode(['as_of' => '2026-12-06']),
            'results' => json_encode(['accrued' => 27.5, 'taken' => 5, 'balance' => 22.5]),
        ]);
    }
}
