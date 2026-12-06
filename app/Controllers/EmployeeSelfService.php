<?php

namespace App\Controllers;

use App\Libraries\NotificationService;
use App\Libraries\PrivateDocumentService;
use App\Libraries\WorkspaceContext;

class EmployeeSelfService extends BaseController
{
    private const REQUEST_LABELS = [
        'promotion' => 'Demande de promotion',
        'resignation' => 'Demande de démission',
        'dismissal_contest' => 'Contestation d’un licenciement',
    ];

    private const STATUS_LABELS = [
        'pending' => 'En attente',
        'in_review' => 'En cours d’examen',
        'processed' => 'Traitée / prise en compte',
        'rejected' => 'Refusée',
        'withdrawn' => 'Retirée',
    ];

    public function index()
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        if (! $employeeId) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Ce compte n’est pas lié à une fiche salarié.');
        }

        $db = $context->db();
        $employee = $db->table('employees')->where('id', $employeeId)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $employee) {
            return redirect()->to('/tableau-de-bord')->with('error', 'La fiche salarié liée à ce compte est introuvable.');
        }

        $requests = $db->table('employee_requests er')
            ->select('er.*, lc.case_number')
            ->join('legal_cases lc', 'lc.id = er.legal_case_id', 'left')
            ->where('er.organization_id', $context->organizationId())
            ->where('er.employee_id', $employeeId)
            ->orderBy('er.created_at', 'DESC')->get()->getResultArray();
        $dismissals = $db->table('contract_terminations')
            ->where('organization_id', $context->organizationId())
            ->where('employee_id', $employeeId)
            ->where('termination_type', 'dismissal')
            ->where('status', 'notice_running')
            ->where('letter_received_on IS NOT NULL', null, false)
            ->where('is_contested', 0)
            ->where('dispute_id IS NULL', null, false)
            ->orderBy('letter_received_on', 'DESC')->get()->getResultArray();
        $suggestions = $db->table('classification_suggestions cs')
            ->select('cs.*, pc.label AS proposed_category_label, cg.label AS proposed_group_label, cg.group_number AS proposed_group_number')
            ->join('professional_categories pc', 'pc.id = cs.proposed_category_id')
            ->join('category_groups cg', 'cg.id = cs.proposed_group_id')
            ->where('cs.organization_id', $context->organizationId())->where('cs.employee_id', $employeeId)
            ->orderBy('created_at', 'DESC')->get()->getResultArray();
        $categories = $db->table('professional_categories')->orderBy('sort_order')->orderBy('label')->get()->getResultArray();
        $groups = $db->table('category_groups')->orderBy('category_id')->orderBy('group_number')->get()->getResultArray();
        $terminations = $db->table('termination_documents td')
            ->select('td.id, td.doc_type, td.status, td.employee_signed_at, td.employer_signed_at, d.id AS document_id, d.title')
            ->join('contract_terminations ct', 'ct.id = td.termination_id')
            ->join('documents d', 'd.id = td.document_id')
            ->where('ct.organization_id', $context->organizationId())
            ->where('ct.employee_id', $employeeId)
            ->where('td.status', 'awaiting_signature')
            ->where('td.signature_requested_at IS NOT NULL', null, false)
            ->orderBy('td.created_at', 'DESC')->get()->getResultArray();
        $requestAttachments = $this->requestAttachments($db, array_column($requests, 'id'));

        return view('employee_self_service/index', [
            'title' => 'Mon espace salarié',
            'employee' => $employee,
            'requests' => $requests,
            'dismissals' => $dismissals,
            'requestLabels' => self::REQUEST_LABELS,
            'statusLabels' => self::STATUS_LABELS,
            'suggestions' => $suggestions,
            'categories' => $categories,
            'groups' => $groups,
            'terminations' => $terminations,
            'requestAttachments' => $requestAttachments,
        ]);
    }

    public function submit()
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        if (! $employeeId) {
            return $this->failure('Ce compte n’est pas lié à une fiche salarié.', '/mon-espace');
        }

        $type = trim((string) $this->request->getPost('request_type'));
        $details = trim((string) $this->request->getPost('details'));
        $effectiveDate = trim((string) $this->request->getPost('effective_date'));
        $terminationId = (int) $this->request->getPost('termination_id');
        if (! isset(self::REQUEST_LABELS[$type]) || $details === '' || mb_strlen($details) > 5000) {
            return $this->failure('Le type de demande ou les informations saisies sont invalides.', '/mon-espace', true);
        }
        if (in_array($type, ['promotion', 'resignation'], true)
            && ($effectiveDate !== '' && ! $this->isValidDate($effectiveDate))) {
            return $this->failure('La date souhaitée est invalide.', '/mon-espace', true);
        }
        if ($type === 'resignation' && $effectiveDate === '') {
            return $this->failure('Indiquez la date souhaitée de départ pour votre demande de démission.', '/mon-espace', true);
        }
        if ($type === 'dismissal_contest' && $terminationId < 1) {
            return $this->failure('Sélectionnez la décision de licenciement que vous contestez.', '/mon-espace', true);
        }

        $db = $context->db();
        $employee = $db->table('employees')->where('id', $employeeId)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $employee) {
            return $this->failure('La fiche salarié liée à ce compte est introuvable.', '/mon-espace');
        }

        $db->transBegin();
        try {
            $lockedEmployee = $db->query(
                'SELECT id FROM employees WHERE id = ? AND organization_id = ? FOR UPDATE',
                [$employeeId, $context->organizationId()]
            )->getRowArray();
            if (! $lockedEmployee) {
                throw new \InvalidArgumentException('La fiche salarié liée à ce compte est introuvable.');
            }
            if ($type !== 'dismissal_contest' && $db->table('employee_requests')
                ->where('organization_id', $context->organizationId())
                ->where('employee_id', $employeeId)
                ->where('request_type', $type)
                ->whereIn('status', ['pending', 'in_review'])
                ->countAllResults()) {
                throw new \InvalidArgumentException('Une demande du même type est déjà en cours de traitement.');
            }

            $termination = null;
            if ($type === 'dismissal_contest') {
                $termination = $db->query(
                    "SELECT * FROM contract_terminations
                     WHERE id = ? AND organization_id = ? AND employee_id = ?
                       AND termination_type = 'dismissal' AND status = 'notice_running'
                       AND letter_received_on IS NOT NULL AND is_contested = 0 AND dispute_id IS NULL
                     FOR UPDATE",
                    [$terminationId, $context->organizationId(), $employeeId]
                )->getRowArray();
                if (! $termination) {
                    throw new \InvalidArgumentException('La décision choisie n’est pas une décision de licenciement active et contestable pour votre dossier.');
                }
            }

            $now = date('Y-m-d H:i:s');
            $caseId = null;
            if ($type === 'dismissal_contest') {
                $organization = $db->table('organizations')->where('id', $context->organizationId())->get()->getRowArray();
                $caseNumber = 'DOS-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
                $db->table('legal_cases')->insert([
                    'organization_id' => $context->organizationId(),
                    'case_number' => $caseNumber,
                    'title' => 'Contestation de licenciement — ' . $employee['first_name'] . ' ' . $employee['last_name'],
                    'case_type' => 'dismissal',
                    'status' => 'open',
                    'employee_id' => $employeeId,
                    'description' => $details,
                    'opened_on' => date('Y-m-d'),
                    'created_by' => $context->userId(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $caseId = (int) $db->insertID();
                $db->table('case_parties')->insert([
                    'case_id' => $caseId,
                    'party_type' => 'employee',
                    'name' => $employee['first_name'] . ' ' . $employee['last_name'],
                    'employee_id' => $employeeId,
                    'contact' => $employee['email'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $db->table('case_parties')->insert([
                    'case_id' => $caseId,
                    'party_type' => 'employer',
                    'name' => $organization['name'] ?? 'Employeur',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $db->table('case_events')->insert([
                    'case_id' => $caseId,
                    'event_date' => date('Y-m-d'),
                    'event_type' => 'employee_contest',
                    'title' => 'Contestation déposée par le salarié',
                    'description' => 'La demande du salarié a été enregistrée. Aucune conclusion juridique n’est présumée.',
                    'created_by' => $context->userId(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $db->table('case_status_history')->insert([
                    'case_id' => $caseId,
                    'old_status' => null,
                    'new_status' => 'open',
                    'changed_by' => $context->userId(),
                    'comment' => 'Ouverture à la suite d’une contestation déposée par le salarié.',
                    'created_at' => $now,
                ]);
            }

            $db->table('employee_requests')->insert([
                'organization_id' => $context->organizationId(),
                'employee_id' => $employeeId,
                'requested_by' => $context->userId(),
                'request_type' => $type,
                'details' => $details,
                'effective_date' => $effectiveDate === '' ? null : $effectiveDate,
                'termination_id' => $terminationId > 0 && $type === 'dismissal_contest' ? $terminationId : null,
                'legal_case_id' => $caseId,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $requestId = (int) $db->insertID();
            if ($termination && $caseId) {
                $db->table('contract_terminations')->where('id', $terminationId)->update([
                    'is_contested' => 1,
                    'status' => 'contested',
                    'dispute_id' => $caseId,
                    'updated_at' => $now,
                ]);
            }
            if (! $db->transStatus()) {
                throw new \RuntimeException('La demande n’a pas pu être enregistrée.');
            }
            $db->transCommit();
        } catch (\Throwable $error) {
            $db->transRollback();
            if ($error instanceof \InvalidArgumentException) {
                return $this->failure($error->getMessage(), '/mon-espace', true);
            }
            log_message('error', 'Employee request creation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure('Votre demande n’a pas pu être enregistrée. Réessayez ou contactez les RH.', '/mon-espace', true);
        }

        $context->audit('employee_request.submitted', 'employee_requests', $requestId, null, [
            'request_type' => $type,
            'status' => 'pending',
            'legal_case_id' => $caseId,
        ]);
        $this->notifyReviewers($context, $type, $requestId, $employee, $caseId);
        return redirect()->to('/mon-espace')->with('success', 'Votre demande a été transmise. Son enregistrement ne modifie pas automatiquement votre contrat.');
    }

    public function withdraw(int $id)
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        $request = $context->db()->table('employee_requests')
            ->where('id', $id)->where('organization_id', $context->organizationId())
            ->where('employee_id', $employeeId ?? 0)->where('status', 'pending')->get()->getRowArray();
        if (! $request) {
            return $this->failure('Seule une demande en attente de votre dossier peut être retirée.', '/mon-espace');
        }
        if ($request['request_type'] === 'dismissal_contest') {
            return $this->failure('Une contestation de licenciement ouvre un dossier juridique. Contactez le juriste pour signaler un retrait ; le dossier ne peut pas être fermé automatiquement.', '/mon-espace');
        }

        $context->db()->table('employee_requests')->where('id', $id)->update([
            'status' => 'withdrawn',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $context->audit('employee_request.withdrawn', 'employee_requests', $id, ['status' => 'pending'], ['status' => 'withdrawn']);
        return redirect()->to('/mon-espace')->with('success', 'Votre demande a été retirée.');
    }

    public function uploadAttachment(int $id)
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        $request = $context->db()->table('employee_requests')
            ->where('id', $id)->where('organization_id', $context->organizationId())
            ->where('employee_id', $employeeId ?? 0)->whereIn('status', ['pending', 'in_review'])
            ->get()->getRowArray();
        if (! $request) {
            return $this->failure('Cette demande n’est pas accessible pour un ajout de pièce.', '/mon-espace');
        }
        if (! $this->validate(['attachment' => 'uploaded[attachment]|max_size[attachment,10240]'])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), '/mon-espace', true);
        }
        $upload = $this->request->getFile('attachment');
        if (! $upload || ! $upload->isValid()) {
            return $this->failure('Le fichier transmis est invalide.', '/mon-espace');
        }
        $mime = (string) $upload->getMimeType();
        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            return $this->failure('Formats autorisés : PDF, JPEG et PNG.', '/mon-espace');
        }
        $contents = file_get_contents($upload->getTempName());
        if ($contents === false) {
            return $this->failure('Le fichier transmis ne peut pas être lu.', '/mon-espace');
        }
        try {
            $documentId = (new PrivateDocumentService($context->db()))->store(
                $context->organizationId(),
                $context->userId(),
                (int) $employeeId,
                null,
                'Pièce jointe — ' . self::REQUEST_LABELS[$request['request_type']],
                'employee_request_attachment',
                'employee-request',
                $mime,
                $contents
            );
            $context->db()->table('employee_request_attachments')->insert([
                'employee_request_id' => $id,
                'document_id' => $documentId,
                'uploaded_by' => $context->userId(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $context->audit('employee_request.attachment_added', 'employee_requests', $id, null, ['document_id' => $documentId]);
        } catch (\Throwable $error) {
            log_message('error', 'Employee request attachment failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error instanceof \InvalidArgumentException
                ? $error->getMessage()
                : 'La pièce jointe n’a pas pu être enregistrée. Réessayez ou contactez les RH.', '/mon-espace');
        }
        return redirect()->to('/mon-espace')->with('success', 'La pièce jointe a été ajoutée au coffre-fort privé.');
    }

    public function submitClassificationSuggestion()
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        if (! $employeeId) {
            return $this->failure('Ce compte n’est pas lié à une fiche salarié.', '/mon-espace');
        }
        if (! $this->validate([
            'experience_years' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[80]',
            'responsibilities' => 'required|max_length[5000]',
            'skills' => 'permit_empty|max_length[5000]',
            'training' => 'permit_empty|max_length[5000]',
            'proposed_category_id' => 'required|is_natural_no_zero',
            'proposed_group_id' => 'required|is_natural_no_zero',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), '/mon-espace', true);
        }
        $db = $context->db();
        $categoryId = (int) $this->request->getPost('proposed_category_id');
        $groupId = (int) $this->request->getPost('proposed_group_id');
        if (! $db->table('category_groups')->where('id', $groupId)->where('category_id', $categoryId)->countAllResults()) {
            return $this->failure('Le groupe proposé ne correspond pas à la catégorie choisie.', '/mon-espace', true);
        }
        if ($db->table('classification_suggestions')->where('organization_id', $context->organizationId())
            ->where('employee_id', $employeeId)->whereIn('status', ['pending', 'in_review'])->countAllResults()) {
            return $this->failure('Une suggestion de classification est déjà en cours d’examen.', '/mon-espace');
        }
        $now = date('Y-m-d H:i:s');
        $db->table('classification_suggestions')->insert([
            'organization_id' => $context->organizationId(),
            'employee_id' => $employeeId,
            'submitted_by' => $context->userId(),
            'experience_years' => $this->nullablePost('experience_years'),
            'responsibilities' => trim((string) $this->request->getPost('responsibilities')),
            'skills' => $this->nullablePost('skills'),
            'training' => $this->nullablePost('training'),
            'proposed_category_id' => $categoryId,
            'proposed_group_id' => $groupId,
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $db->insertID();
        $context->audit('classification_suggestion.submitted', 'classification_suggestions', $id);
        return redirect()->to('/mon-espace')->with('success', 'Votre suggestion a été transmise. Elle ne modifie pas votre classification avant validation par une personne habilitée.');
    }

    public function requests()
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.manage') && ! $context->can('disputes.manage') && ! $context->can('contracts.manage')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }

        $query = $context->db()->table('employee_requests er')
            ->select('er.*, e.first_name, e.last_name, e.matricule, u.name AS reviewer_name, lc.case_number')
            ->join('employees e', 'e.id = er.employee_id')
            ->join('users u', 'u.id = er.decision_by', 'left')
            ->join('legal_cases lc', 'lc.id = er.legal_case_id', 'left')
            ->where('er.organization_id', $context->organizationId());
        if (! $context->can('employees.manage')) {
            $query->where('er.request_type', 'dismissal_contest');
        } elseif (! $context->can('disputes.manage')) {
            $query->whereIn('er.request_type', ['promotion', 'resignation']);
        }
        $requests = $query->orderBy('er.created_at', 'DESC')->get()->getResultArray();
        $suggestions = [];
        if ($context->can('contracts.manage')) {
            $suggestions = $context->db()->table('classification_suggestions cs')
                ->select('cs.*, e.first_name, e.last_name, e.matricule, pc.label AS proposed_category_label, cg.label AS proposed_group_label, cg.group_number AS proposed_group_number')
                ->join('employees e', 'e.id = cs.employee_id')
                ->join('professional_categories pc', 'pc.id = cs.proposed_category_id')
                ->join('category_groups cg', 'cg.id = cs.proposed_group_id')
                ->where('cs.organization_id', $context->organizationId())
                ->whereIn('cs.status', ['pending', 'in_review'])->orderBy('cs.created_at')
                ->get()->getResultArray();
        }

        return view('employee_self_service/requests', [
            'title' => 'Demandes des salariés',
            'requests' => $requests,
            'requestLabels' => self::REQUEST_LABELS,
            'statusLabels' => self::STATUS_LABELS,
            'canManageEmployees' => $context->can('employees.manage'),
            'canManageDisputes' => $context->can('disputes.manage'),
            'userId' => $context->userId(),
            'requestAttachments' => $this->requestAttachments($context->db(), array_column($requests, 'id')),
            'suggestions' => $suggestions,
            'categories' => (new \App\Libraries\EmployeeContractService($context->db()))->categories(),
            'groups' => (new \App\Libraries\EmployeeContractService($context->db()))->groups(),
            'canReviewSuggestions' => $context->can('contracts.manage'),
        ]);
    }

    public function reviewClassificationSuggestion(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', '/demandes-salaries');
        }
        $db = $context->db();
        $suggestion = $db->table('classification_suggestions')
            ->where('id', $id)->where('organization_id', $context->organizationId())
            ->get()->getRowArray();
        if (! $suggestion || ! in_array($suggestion['status'], ['pending', 'in_review'], true)) {
            return $this->failure('Suggestion introuvable ou déjà traitée.', '/demandes-salaries');
        }
        $status = trim((string) $this->request->getPost('status'));
        $comment = trim((string) $this->request->getPost('review_comment'));
        if (! in_array($status, ['in_review', 'accepted', 'rejected'], true) || mb_strlen($comment) > 5000
            || ($status === 'rejected' && $comment === '')) {
            return $this->failure('Statut invalide ou commentaire manquant pour le refus.', '/demandes-salaries', true);
        }
        $now = date('Y-m-d H:i:s');
        $classificationId = null;
        if ($status === 'accepted') {
            $categoryId = (int) $this->request->getPost('category_id');
            $groupId = (int) $this->request->getPost('group_id');
            $effectiveDate = trim((string) $this->request->getPost('effective_date'));
            if ($categoryId < 1 || $groupId < 1 || ! $this->isValidDate($effectiveDate)
                || ! $db->table('category_groups')->where('id', $groupId)->where('category_id', $categoryId)->countAllResults()) {
                return $this->failure('Sélectionnez une catégorie, un groupe correspondant et une date d’effet valides.', '/demandes-salaries', true);
            }
        }
        $db->transBegin();
        try {
            if ($status === 'accepted') {
                $db->table('employee_classifications')->insert([
                    'employee_id' => $suggestion['employee_id'],
                    'category_id' => $categoryId,
                    'group_id' => $groupId,
                    'effective_date' => $effectiveDate,
                    'status' => 'validated',
                    'source' => 'questionnaire',
                    'questionnaire_answers' => json_encode([
                        'experience_years' => $suggestion['experience_years'],
                        'responsibilities' => $suggestion['responsibilities'],
                        'skills' => $suggestion['skills'],
                        'training' => $suggestion['training'],
                        'employee_proposal' => [
                            'category_id' => $suggestion['proposed_category_id'],
                            'group_id' => $suggestion['proposed_group_id'],
                        ],
                    ], JSON_THROW_ON_ERROR),
                    'validated_by' => $context->userId(),
                    'validated_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $classificationId = (int) $db->insertID();
            }
            $db->table('classification_suggestions')->where('id', $id)->where('organization_id', $context->organizationId())
                ->update([
                    'status' => $status,
                    'reviewed_by' => $context->userId(),
                    'reviewed_at' => $status === 'in_review' ? null : $now,
                    'review_comment' => $comment === '' ? null : $comment,
                    'classification_id' => $classificationId,
                    'updated_at' => $now,
                ]);
            if (! $db->transStatus()) {
                throw new \RuntimeException('La revue de la suggestion n’a pas pu être enregistrée.');
            }
            $db->transCommit();
        } catch (\Throwable $error) {
            $db->transRollback();
            log_message('error', 'Classification suggestion review failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure('La revue de la suggestion n’a pas pu être enregistrée.', '/demandes-salaries');
        }
        $context->audit('classification_suggestion.reviewed', 'classification_suggestions', $id, ['status' => $suggestion['status']], [
            'status' => $status,
            'classification_id' => $classificationId,
        ]);
        return redirect()->to('/demandes-salaries')->with('success', $status === 'accepted'
            ? 'Suggestion examinée et classification validée par une personne habilitée.'
            : ($status === 'rejected' ? 'Suggestion refusée.' : 'Suggestion placée en cours d’examen.'));
    }

    private function requestAttachments($db, array $requestIds): array
    {
        if (! $requestIds) {
            return [];
        }
        $rows = $db->table('employee_request_attachments ra')
            ->select('ra.employee_request_id, d.id AS document_id, d.title')
            ->join('documents d', 'd.id = ra.document_id')
            ->whereIn('ra.employee_request_id', $requestIds)->orderBy('ra.id')
            ->get()->getResultArray();
        $attachments = [];
        foreach ($rows as $row) {
            $attachments[(int) $row['employee_request_id']][] = $row;
        }
        return $attachments;
    }

    public function decide(int $id)
    {
        $context = new WorkspaceContext();
        $db = $context->db();
        $request = $db->table('employee_requests')
            ->where('id', $id)->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $request) {
            return $this->failure('Demande introuvable dans l’organisation active.', '/demandes-salaries');
        }

        $allowed = $request['request_type'] === 'dismissal_contest'
            ? $context->can('disputes.manage')
            : $context->can('employees.manage');
        if (! $allowed) {
            return $this->failure('Vous ne disposez pas des droits nécessaires pour traiter cette demande.', '/demandes-salaries');
        }
        if ((int) $request['requested_by'] === $context->userId()) {
            return $this->failure('Vous ne pouvez pas traiter une demande que vous avez vous-même déposée.', '/demandes-salaries');
        }
        if (! in_array($request['status'], ['pending', 'in_review'], true)) {
            return $this->failure('Cette demande a déjà été clôturée.', '/demandes-salaries');
        }

        $status = trim((string) $this->request->getPost('status'));
        $comment = trim((string) $this->request->getPost('decision_comment'));
        $allowedStatuses = $request['request_type'] === 'dismissal_contest'
            ? ['in_review', 'processed']
            : ['in_review', 'processed', 'rejected'];
        if (! in_array($status, $allowedStatuses, true)
            || mb_strlen($comment) > 5000
            || (in_array($status, ['processed', 'rejected'], true) && $comment === '')) {
            return $this->failure('Statut ou commentaire de traitement invalide. Un commentaire est requis pour clôturer une demande.', '/demandes-salaries', true);
        }

        $now = date('Y-m-d H:i:s');
        $db->table('employee_requests')->where('id', $id)->update([
            'status' => $status,
            'decision_by' => $context->userId(),
            'decided_at' => $now,
            'decision_comment' => $comment === '' ? null : $comment,
            'updated_at' => $now,
        ]);
        $context->audit('employee_request.status_changed', 'employee_requests', $id, [
            'status' => $request['status'],
        ], [
            'status' => $status,
            'decision_comment' => $comment,
        ]);

        $labels = [
            'in_review' => ['Demande en cours d’examen', 'Votre demande est en cours d’examen.'],
            'processed' => ['Demande prise en compte', 'Une réponse a été enregistrée pour votre demande. Consultez votre espace pour le détail.'],
            'rejected' => ['Réponse à votre demande', 'Une réponse a été enregistrée pour votre demande. Consultez votre espace pour le détail.'],
        ];
        [$title, $message] = $labels[$status];
        $this->notifyUser($context, (int) $request['requested_by'], 'employee_request.update', $message, $title, '/mon-espace', $id);
        return redirect()->to('/demandes-salaries')->with('success', 'Le suivi de la demande a été mis à jour. Aucun contrat ni statut de licenciement n’a été modifié automatiquement.');
    }

    private function notifyReviewers(WorkspaceContext $context, string $type, int $requestId, array $employee, ?int $caseId): void
    {
        $roleCodes = $type === 'dismissal_contest' ? ['admin', 'juriste'] : ['admin', 'rh'];
        $users = $context->db()->table('user_roles ur')->select('ur.user_id')
            ->join('roles r', 'r.id = ur.role_id')
            ->join('organization_users ou', 'ou.user_id = ur.user_id AND ou.organization_id = ' . (int) $context->organizationId() . ' AND ou.is_active = 1')
            ->whereIn('r.code', $roleCodes)
            ->groupStart()->where('ur.organization_id', $context->organizationId())->orWhere('ur.organization_id', null)->groupEnd()
            ->get()->getResultArray();
        $label = self::REQUEST_LABELS[$type];
        foreach (array_unique(array_column($users, 'user_id')) as $userId) {
            if ((int) $userId === $context->userId()) {
                continue;
            }
            $this->notifyUser(
                $context,
                (int) $userId,
                'employee_request.pending',
                $label . ' de ' . $employee['first_name'] . ' ' . $employee['last_name'] . ' à traiter.',
                'Nouvelle demande salarié',
                '/demandes-salaries',
                $requestId,
                $caseId ? 'legal_cases' : 'employee_requests'
            );
        }
    }

    private function notifyUser(
        WorkspaceContext $context,
        int $userId,
        string $type,
        string $message,
        string $title,
        string $path,
        int $relatedId,
        string $relatedType = 'employee_requests'
    ): void {
        try {
            (new NotificationService($context->db()))->notify(
                $userId,
                $type,
                $message,
                $context->organizationId(),
                $title,
                site_url(ltrim($path, '/')),
                $relatedType,
                $relatedId
            );
        } catch (\Throwable $error) {
            log_message('warning', 'Employee request notification failed: {message}', ['message' => $error->getMessage()]);
        }
    }

    private function isValidDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function nullablePost(string $key): ?string
    {
        $value = $this->request->getPost($key);
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private function failure(string $message, string $path, bool $withInput = false)
    {
        $response = redirect()->to($path)->with('error', $message);
        return $withInput ? $response->withInput() : $response;
    }
}
