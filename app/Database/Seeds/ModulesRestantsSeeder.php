<?php

namespace App\Database\Seeds;

/**
 * Modules 03, 08, 10, 11, 12 (Olivier) : bibliothèque juridique, coffre-fort documentaire,
 * chronologie professionnelle, préférences de notification, apprentissage ; + notifications d'exemple.
 * Les textes juridiques sont VOLONTAIREMENT des coquilles à alimenter depuis les sources officielles.
 */
class ModulesRestantsSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $org1    = $this->orgId(self::ORG1);
        $rh      = $this->userId('rh@lexora.test');
        $juriste = $this->userId('juriste@lexora.test');

        // --- Module 03 : bibliothèque juridique
        $code = $this->put('legal_sources', ['code' => 'CODE_TRAVAIL', 'title' => 'Code du travail', 'source_type' => 'law', 'reference' => 'Référence officielle à vérifier', 'is_current' => 1]);
        $text = $this->put('legal_texts', ['source_id' => $code, 'title' => 'Code du travail — texte à importer', 'version_label' => 'v0 (coquille)']);
        $this->put('legal_articles', ['text_id' => $text, 'article_number' => '130', 'title' => 'Ouverture du droit au congé', 'body' => 'Texte à renseigner depuis la source officielle.', 'theme' => 'congés', 'to_confirm' => 1]);
        $this->put('legal_articles', ['text_id' => $text, 'article_number' => 'PREAVIS', 'title' => 'Préavis (article à identifier)', 'body' => 'Texte à renseigner depuis la source officielle.', 'theme' => 'rupture du contrat', 'to_confirm' => 1]);
        $this->put('legal_sources', ['code' => 'DECRET_CLASSIFICATION', 'title' => 'Décret de classification des emplois', 'source_type' => 'decree', 'reference' => 'Nouveau décret éventuel — à confirmer', 'is_current' => 1]);

        // --- Module 08 : coffre-fort (dossiers + versions + journal d'accès pour les documents déjà créés)
        $root = $this->put('document_folders', ['organization_id' => $org1, 'parent_id' => null, 'name' => 'Documents de l\'entreprise', 'created_by' => $rh]);
        foreach (['Contrats', 'Avenants', 'Fin de contrat', 'Litiges'] as $name) {
            $this->put('document_folders', ['organization_id' => $org1, 'parent_id' => $root, 'name' => $name, 'created_by' => $rh]);
        }
        foreach ($this->db->table('documents')->get()->getResult() as $doc) {
            $this->put('document_versions', ['document_id' => $doc->id, 'version_number' => 1, 'file_path' => $doc->file_path ?? 'writable/uploads/demo/inconnu.pdf', 'sha256' => $doc->sha256, 'uploaded_by' => $doc->uploaded_by, 'comment' => 'Version initiale'], 'created');
        }
        $firstDoc = $this->db->table('documents')->orderBy('id')->get()->getRow();
        if ($firstDoc) {
            $this->put('document_access_logs', ['document_id' => $firstDoc->id, 'user_id' => $rh, 'action' => 'view', 'ip_address' => '127.0.0.1'], 'created');
            $this->put('document_access_logs', ['document_id' => $firstDoc->id, 'user_id' => $juriste, 'action' => 'download', 'ip_address' => '127.0.0.1'], 'created');
        }

        // --- Module 10 : chronologie professionnelle (embauche de chacun + faits marquants)
        foreach ($this->db->table('employees')->get()->getResult() as $emp) {
            $this->put('professional_events', ['organization_id' => $emp->organization_id, 'employee_id' => $emp->id, 'event_type' => 'hiring', 'event_date' => $emp->hire_date,
                'title' => 'Embauche — ' . $emp->job_title, 'source_module' => 'contrats']);
        }
        $this->put('professional_events', ['organization_id' => $org1, 'employee_id' => $this->empId('EMP002'), 'event_type' => 'amendment', 'event_date' => '2025-01-01',
            'title' => 'Promotion : avenant n°1 (poste, salaire, groupe)', 'source_module' => 'contrats']);
        $this->put('professional_events', ['organization_id' => $org1, 'employee_id' => $this->empId('EMP004'), 'event_type' => 'resignation', 'event_date' => '2026-11-20',
            'title' => 'Lettre de démission reçue', 'source_module' => 'fin-de-contrat']);

        // --- Module 11 : préférences de notification (types alignés sur les alertes du cahier des charges)
        $types = ['leave.right_opening', 'leave.request_pending', 'termination.notice_end', 'contract.expiry', 'amendment.signature_pending', 'dispute.update'];
        foreach ([$rh, $juriste, $this->userId('manager@lexora.test')] as $userId) {
            foreach ($types as $type) {
                $this->put('notification_preferences', ['user_id' => $userId, 'notification_type' => $type, 'internal_enabled' => 1, 'email_enabled' => 0]);
            }
        }

        // --- Notifications d'exemple (celles que produirait notify(utilisateur, type, message))
        $this->put('notifications', ['organization_id' => $org1, 'user_id' => $rh, 'type' => 'leave.request_pending', 'title' => 'Demande de congé en attente',
            'message' => 'Hery Randria a une demande de congé en attente de validation.', 'source_module' => 'conges'], 'created');
        $this->put('notifications', ['organization_id' => $org1, 'user_id' => $rh, 'type' => 'termination.notice_end', 'title' => 'Fin de préavis proche',
            'message' => 'Le préavis de Hery Randria se termine le 20/12/2026.', 'source_module' => 'fin-de-contrat'], 'created');
        $this->put('notifications', ['organization_id' => $org1, 'user_id' => $juriste, 'type' => 'dispute.update', 'title' => 'Nouveau dossier de conciliation',
            'message' => 'Dossier DOS-2026-001 : désaccord de classification (EMP006).', 'source_module' => 'litiges'], 'created');

        // --- Module 12 : apprentissage juridique
        $this->put('quiz_results', ['user_id' => $rh, 'quiz_code' => 'CONGES_BASES', 'score' => 7, 'max_score' => 10, 'answers' => json_encode(['q1' => 'a', 'q2' => 'c']), 'taken_at' => '2026-12-01 16:00:00'], 'created');
        $this->put('quiz_results', ['user_id' => $juriste, 'quiz_code' => 'PREAVIS_BASES', 'score' => 9, 'max_score' => 10, 'answers' => json_encode(['q1' => 'b']), 'taken_at' => '2026-12-02 11:00:00'], 'created');
    }
}
