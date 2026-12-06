<?php

namespace App\Database\Seeds;

/**
 * Module 09 (Olivier) : un dossier de conciliation lié à la démission contestée d'EMP006
 * (désaccord de classification : groupe 1 selon l'employeur, groupe 2 selon l'employé).
 */
class LitigesSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $org1     = $this->orgId(self::ORG1);
        $rh       = $this->userId('rh@lexora.test');
        $juriste  = $this->userId('juriste@lexora.test');
        $e6       = $this->empId('EMP006');
        $term     = $this->one('contract_terminations', ['employee_id' => $e6]);

        $case = $this->put('legal_cases', [
            'organization_id' => $org1, 'case_number' => 'DOS-2026-001', 'title' => 'Désaccord de classification — EMP006', 'case_type' => 'classification',
            'status' => 'conciliation', 'employee_id' => $e6, 'description' => 'Groupe 1 (employeur) contre groupe 2 (employé) ; impact sur la durée du préavis de démission.',
            'opened_on' => '2026-11-29', 'assigned_to' => $juriste, 'created_by' => $rh,
        ]);

        $this->put('case_parties', ['case_id' => $case, 'party_type' => 'employer', 'name' => self::ORG1, 'contact' => 'rh@lexora.test']);
        $this->put('case_parties', ['case_id' => $case, 'party_type' => 'employee', 'name' => 'Tojo Razafy', 'employee_id' => $e6, 'contact' => 'tojo.razafy@entreprise-demo.test']);

        $this->put('case_events', ['case_id' => $case, 'event_date' => '2026-11-28', 'event_type' => 'resignation_letter', 'title' => 'Réception de la lettre de démission', 'created_by' => $rh]);
        $this->put('case_events', ['case_id' => $case, 'event_date' => '2026-11-29', 'event_type' => 'dispute_opened', 'title' => 'Ouverture du dossier de conciliation', 'created_by' => $rh]);
        $this->put('case_events', ['case_id' => $case, 'event_date' => '2026-12-04', 'event_type' => 'hearing', 'title' => 'Réunion de conciliation planifiée', 'description' => 'Date de test.', 'created_by' => $juriste]);

        $this->put('case_notes', ['case_id' => $case, 'user_id' => $juriste, 'note' => 'Vérifier la fiche de poste et le questionnaire de classification avant la réunion.', 'is_private' => 1]);

        $evidence = $this->put('documents', ['organization_id' => $org1, 'employee_id' => $e6, 'uploaded_by' => $rh, 'doc_type' => 'evidence', 'title' => 'Fiche de poste — Magasinier',
            'file_path' => 'writable/uploads/demo/fiche-poste-emp006.pdf', 'mime_type' => 'application/pdf', 'sha256' => $this->fingerprint('fiche-poste-emp006'), 'source_module' => 'litiges', 'status' => 'final']);
        $this->put('case_evidence', ['case_id' => $case, 'document_id' => $evidence, 'title' => 'Fiche de poste — Magasinier', 'submitted_by' => $rh, 'submitted_on' => '2026-11-30']);

        $this->put('case_status_history', ['case_id' => $case, 'old_status' => null, 'new_status' => 'open', 'changed_by' => $rh, 'comment' => 'Ouverture automatique (openDispute)'], 'created');
        $this->put('case_status_history', ['case_id' => $case, 'old_status' => 'open', 'new_status' => 'conciliation', 'changed_by' => $juriste, 'comment' => 'Passage en conciliation'], 'created');

        $dispute = $this->put('classification_disputes', [
            'organization_id' => $org1, 'employee_id' => $e6, 'contract_id' => $term->contract_id, 'legal_case_id' => $case,
            'group_employer_id' => $term->scenario_employer_group_id, 'group_employee_id' => $term->scenario_employee_group_id,
            'source' => 'termination', 'termination_id' => $term->id, 'status' => 'conciliation', 'opened_by' => $rh, 'opened_at' => '2026-11-29 09:00:00',
        ]);

        // Lien retour : la démission pointe sur le dossier ; Tsiory recalculera quand la décision arrivera.
        $this->db->table('contract_terminations')->where('id', $term->id)->update(['dispute_id' => $dispute]);
    }
}
