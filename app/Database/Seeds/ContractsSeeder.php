<?php

namespace App\Database\Seeds;

/**
 * Types de contrat, contrats, versions + clauses, historique de salaire,
 * avenants (signé par les deux / signé par l'employeur seulement),
 * signatures électroniques et historique de classification (groupes).
 */
class ContractsSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $types = [
            'CDI'   => ['Contrat à durée indéterminée', 0, null, 90],
            'CDD'   => ['Contrat à durée déterminée', 1, 24, 30],
            'STAGE' => ['Convention de stage', 1, 6, 0],
        ];
        $typeIds = [];
        foreach ($types as $code => [$label, $fixed, $max, $trial]) {
            $typeIds[$code] = $this->put('contract_types', [
                'code' => $code, 'label' => $label, 'is_fixed_term' => $fixed, 'max_duration_months' => $max, 'trial_period_days' => $trial,
                'description' => 'Donnée de test (durées à valider avec le cahier des charges)',
            ]);
        }

        // Paramètres de rémunération (valeurs de test à confirmer)
        foreach ([
            ['OT_RATE_1', 'Majoration heures supplémentaires — 1re tranche', 130],
            ['OT_RATE_2', 'Majoration heures supplémentaires — 2e tranche', 150],
            ['NIGHT_RATE', 'Majoration travail de nuit', 130],
            ['SUNDAY_RATE', 'Majoration travail du dimanche', 140],
        ] as [$code, $label, $value]) {
            $this->put('salary_parameters', [
                'organization_id' => null, 'code' => $code, 'label' => $label . ' (valeur de test)', 'value' => $value, 'unit' => '%',
                'effective_from' => '2026-01-01', 'to_confirm' => 1,
            ]);
        }

        // matricule, organisation, type, référence, début, fin, poste, catégorie, groupe, salaire (Ar), classification d'origine
        $contracts = [
            ['EMP001', self::ORG1, 'CDI', 'CT-2019-001', '2019-03-01', null, 'Comptable', 'EMP', 3, 1800000, 'confirmed'],
            ['EMP002', self::ORG1, 'CDI', 'CT-2021-001', '2021-06-15', null, 'Assistante RH', 'EMP', 2, 1000000, 'confirmed'],
            ['EMP003', self::ORG1, 'CDI', 'CT-2022-001', '2022-09-01', null, 'Chauffeur', 'OUV', 2, 700000, 'confirmed'],
            ['EMP004', self::ORG1, 'CDI', 'CT-2023-001', '2023-01-16', null, 'Technicien', 'MAI', 3, 1300000, 'confirmed'],
            ['EMP005', self::ORG1, 'CDI', 'CT-2024-001', '2024-02-01', null, 'Secrétaire', 'EMP', 2, 850000, 'confirmed'],
            ['EMP006', self::ORG1, 'CDI', 'CT-2025-001', '2025-03-03', null, 'Magasinier', 'OUV', 1, 650000, 'confirmed'],
            ['EMP007', self::ORG1, 'CDI', 'CT-2026-001', '2026-03-02', null, 'Commerciale', 'EMP', 3, 1200000, 'estimated'],
            ['EMP008', self::ORG1, 'CDD', 'CT-2026-002', '2026-09-01', '2027-02-28', 'Agent d\'accueil', 'EMP', 1, 600000, 'confirmed'],
            ['EMP001', self::ORG2, 'CDI', 'CT-S-2018-001', '2018-01-02', null, 'Directrice générale', 'CAD', 5, 4500000, 'confirmed'],
            ['EMP002', self::ORG2, 'CDI', 'CT-S-2024-001', '2024-07-01', null, 'Chargé de clientèle', 'EMP', 3, 1300000, 'confirmed'],
        ];

        $rhUser = $this->userId('rh@lexora.test');
        $contractIds = [];

        foreach ($contracts as [$mat, $org, $type, $ref, $start, $end, $job, $cat, $grp, $salary, $classStatus]) {
            $orgId = $this->orgId($org);
            $empId = $this->empId($mat, $org);

            $cid = $contractIds[$org . $mat] = $this->put('contracts', [
                'organization_id' => $orgId, 'employee_id' => $empId, 'contract_type_id' => $typeIds[$type], 'reference' => $ref,
                'start_date' => $start, 'end_date' => $end, 'trial_end_date' => date('Y-m-d', strtotime($start . ' +90 days')),
                'job_title' => $job, 'category_id' => $this->categoryId($cat), 'group_id' => $this->groupId($cat, $grp),
                'base_salary' => $salary, 'salary_currency' => 'MGA', 'weekly_hours' => 40, 'status' => 'active', 'signed_at' => $start . ' 09:00:00',
            ]);

            // Version 1 + clauses de base
            $vid = $this->put('contract_versions', [
                'contract_id' => $cid, 'version_number' => 1, 'template_code' => $type === 'CDD' ? 'CDD_STANDARD' : 'CDI_STANDARD',
                'content' => "Contrat {$ref} — {$job} (modèle de test, texte à remplacer par le modèle validé par le juriste).",
                'change_summary' => 'Création du contrat', 'created_by' => $rhUser, 'is_current' => 1,
            ]);
            $this->db->table('contracts')->where('id', $cid)->update(['current_version_id' => $vid]);
            foreach ([
                ['OBJET', 'Objet et fonctions', "L'employé exerce les fonctions de {$job}.", 1],
                ['REMUNERATION', 'Rémunération', 'Salaire de base mensuel selon fiche de poste (montant de test).', 2],
                ['DUREE_PREAVIS', 'Durée et préavis', 'Les conditions de durée et de préavis sont celles prévues par la loi (à valider).', 3],
            ] as [$code, $title, $body, $pos]) {
                $this->put('contract_clauses', ['contract_version_id' => $vid, 'clause_code' => $code, 'title' => $title, 'body' => $body, 'position' => $pos, 'is_mandatory' => 1]);
            }

            // Historique salaire + classification d'origine
            $this->put('salary_records', ['employee_id' => $empId, 'contract_id' => $cid, 'base_salary' => $salary, 'allowances' => 0, 'effective_date' => $start, 'reason' => 'Embauche', 'created_by' => $rhUser]);
            $this->put('employee_classifications', [
                'employee_id' => $empId, 'contract_id' => $cid, 'category_id' => $this->categoryId($cat), 'group_id' => $this->groupId($cat, $grp),
                'collective_agreement_id' => null, 'effective_date' => $start, 'status' => $classStatus,
                'source' => $classStatus === 'estimated' ? 'questionnaire' : 'hiring',
                'questionnaire_answers' => $classStatus === 'estimated' ? json_encode(['autonomie' => 'moyenne', 'encadrement' => 'non', 'diplome' => 'licence']) : null,
                'validated_by' => $classStatus === 'confirmed' ? $rhUser : null, 'validated_at' => $classStatus === 'confirmed' ? $start . ' 10:00:00' : null,
            ]);
        }

        // ---- Avenant signé par les deux parties : EMP002 (poste + salaire + groupe 2 → 3)
        $emp2 = $this->empId('EMP002');
        $c2   = $contractIds[self::ORG1 . 'EMP002'];
        $am1 = $this->put('contract_amendments', [
            'contract_id' => $c2, 'amendment_number' => 1, 'change_type' => 'multiple', 'effective_date' => '2025-01-01',
            'new_job_title' => 'Responsable RH adjointe', 'new_salary' => 1600000,
            'new_category_id' => $this->categoryId('MAI'), 'new_group_id' => $this->groupId('MAI', 3),
            'old_values' => json_encode(['job_title' => 'Assistante RH', 'salary' => 1000000, 'group' => 2]),
            'new_values' => json_encode(['job_title' => 'Responsable RH adjointe', 'salary' => 1600000, 'group' => 3]),
            'reason' => 'Promotion', 'status' => 'signed', 'signed_by_both_at' => '2024-12-20 10:30:00',
            'document_id' => $this->put('documents', [
                'organization_id' => $this->orgId(self::ORG1), 'employee_id' => $emp2, 'contract_id' => $c2, 'uploaded_by' => $rhUser, 'doc_type' => 'amendment',
                'title' => 'Avenant n°1 — EMP002', 'file_path' => 'writable/uploads/demo/avenant-emp002-1.pdf', 'mime_type' => 'application/pdf',
                'sha256' => $this->fingerprint('avenant-emp002-1'), 'source_module' => 'contrats', 'status' => 'final',
            ]),
        ]);
        $this->signAmendment($am1, 'employer', $rhUser, '2024-12-20 09:15:00');
        $this->signAmendment($am1, 'employee', $this->userId('marie.rasoa@entreprise-demo.test'), '2024-12-20 10:30:00');
        $this->put('salary_records', ['employee_id' => $emp2, 'contract_id' => $c2, 'base_salary' => 1600000, 'allowances' => 0, 'effective_date' => '2025-01-01', 'reason' => 'Avenant n°1', 'amendment_id' => $am1, 'created_by' => $rhUser]);
        $this->put('employee_classifications', [
            'employee_id' => $emp2, 'contract_id' => $c2, 'category_id' => $this->categoryId('MAI'), 'group_id' => $this->groupId('MAI', 3), 'amendment_id' => $am1,
            'effective_date' => '2025-01-01', 'status' => 'confirmed', 'source' => 'amendment', 'validated_by' => $rhUser, 'validated_at' => '2024-12-20 10:30:00',
        ]);
        $this->db->table('contracts')->where('id', $c2)->update([
            'job_title' => 'Responsable RH adjointe', 'base_salary' => 1600000, 'category_id' => $this->categoryId('MAI'), 'group_id' => $this->groupId('MAI', 3),
        ]);
        $v2 = $this->put('contract_versions', ['contract_id' => $c2, 'version_number' => 2, 'template_code' => 'CDI_STANDARD', 'content' => 'Version 2 — après avenant n°1 (modèle de test).', 'change_summary' => 'Avenant n°1', 'created_by' => $rhUser, 'is_current' => 1]);
        $this->db->table('contract_versions')->where(['contract_id' => $c2, 'version_number' => 1])->update(['is_current' => 0]);
        $this->db->table('contracts')->where('id', $c2)->update(['current_version_id' => $v2]);

        // ---- Avenant en attente : EMP005 (groupe 2 → 3 au 1er janvier 2027), signé par l'employeur seulement
        $c5 = $contractIds[self::ORG1 . 'EMP005'];
        $am2 = $this->put('contract_amendments', [
            'contract_id' => $c5, 'amendment_number' => 1, 'change_type' => 'multiple', 'effective_date' => '2027-01-01',
            'new_salary' => 950000, 'new_category_id' => $this->categoryId('EMP'), 'new_group_id' => $this->groupId('EMP', 3),
            'reason' => 'Évolution de poste', 'status' => 'signed_employer',
        ]);
        $this->signAmendment($am2, 'employer', $rhUser, '2026-11-25 14:00:00');
        $this->put('amendment_signatures', ['amendment_id' => $am2, 'party' => 'employee', 'signer_user_id' => $this->userId('voahangy.rasoanaivo@entreprise-demo.test')]);
        $this->put('employee_classifications', [
            'employee_id' => $this->empId('EMP005'), 'contract_id' => $c5, 'category_id' => $this->categoryId('EMP'), 'group_id' => $this->groupId('EMP', 3), 'amendment_id' => $am2,
            'effective_date' => '2027-01-01', 'status' => 'validated', 'source' => 'amendment', 'validated_by' => $rhUser, 'validated_at' => '2026-11-25 14:00:00',
        ]);

        // ---- Heures supplémentaires (exemples)
        $e3 = $this->empId('EMP003');
        $this->put('overtime_records', ['employee_id' => $e3, 'work_date' => '2026-11-14', 'hours' => 3, 'overtime_type' => 'overtime', 'rate_percent' => 130, 'amount' => 38000, 'status' => 'approved', 'approved_by' => $rhUser]);
        $this->put('overtime_records', ['employee_id' => $e3, 'work_date' => '2026-11-29', 'hours' => 4, 'overtime_type' => 'sunday', 'rate_percent' => 140, 'status' => 'pending']);
    }

    /** Une signature d'avenant : signature électronique horodatée + ligne amendment_signatures. */
    private function signAmendment(int $amendmentId, string $party, int $userId, string $signedAt): void
    {
        $sig = $this->put('electronic_signatures', [
            'signable_type' => 'contract_amendment', 'signable_id' => $amendmentId, 'signer_user_id' => $userId, 'signer_role' => $party,
            'method' => 'typed', 'signed_at' => $signedAt, 'document_hash' => $this->fingerprint("amendment-{$amendmentId}"),
            'signature_hash' => $this->fingerprint("{$amendmentId}|{$party}|{$userId}|{$signedAt}"), 'ip_address' => '127.0.0.1', 'user_agent' => 'seeder',
        ], 'created');
        $this->put('amendment_signatures', ['amendment_id' => $amendmentId, 'party' => $party, 'signer_user_id' => $userId, 'electronic_signature_id' => $sig, 'signed_at' => $signedAt]);
    }
}
