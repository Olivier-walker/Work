<?php

namespace App\Controllers;

use App\Libraries\WorkspaceContext;

class OlivierModules extends BaseController
{
    public function legal()
    {
        $context = new WorkspaceContext();
        if (! $context->can('legal.library.view')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $articles = $context->db()->table('legal_articles a')
            ->select('a.*, t.title AS text_title, s.title AS source_title')
            ->join('legal_texts t', 't.id = a.text_id')
            ->join('legal_sources s', 's.id = t.source_id')
            ->orderBy('s.title')->orderBy('a.article_number')
            ->get()->getResultArray();
        $texts = $context->db()->table('legal_texts t')
            ->select('t.*, s.title AS source_title')
            ->join('legal_sources s', 's.id = t.source_id')
            ->orderBy('s.title')->get()->getResultArray();
        $sources = $context->db()->table('legal_sources')->orderBy('title')->get()->getResultArray();

        return $this->page('legal', 'Bibliothèque juridique', compact('articles', 'texts', 'sources') + [
            'canManage' => $context->can('legal.library.manage'),
        ]);
    }

    public function saveLegalSource()
    {
        $context = new WorkspaceContext();
        if (! $context->can('legal.library.manage')) {
            return redirect()->to('/bibliotheque-juridique')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate([
            'code' => 'required|alpha_numeric_punct|max_length[60]',
            'title' => 'required|max_length[250]',
            'source_type' => 'required|in_list[law,decree,convention,circular,other]',
            'reference' => 'permit_empty|max_length[120]',
            'published_on' => 'permit_empty|valid_date[Y-m-d]',
            'url' => 'permit_empty|valid_url|max_length[255]',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }
        $code = strtoupper(trim((string) $this->request->getPost('code')));
        $sourceId = (int) $this->request->getPost('source_id');
        $duplicate = $context->db()->table('legal_sources')->where('code', $code);
        if ($sourceId > 0) $duplicate->where('id !=', $sourceId);
        if ($duplicate->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Le code de source existe déjà.');
        }
        $data = [
            'code' => $code,
            'title' => trim((string) $this->request->getPost('title')),
            'source_type' => $this->request->getPost('source_type'),
            'reference' => $this->nullablePost('reference'),
            'published_on' => $this->nullablePost('published_on'),
            'url' => $this->nullablePost('url'),
            'is_current' => $this->request->getPost('is_current') ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($sourceId > 0) {
            $existing = $context->db()->table('legal_sources')->where('id', $sourceId)->get()->getRowArray();
            if (! $existing) return redirect()->to('/bibliotheque-juridique')->with('error', 'Source juridique introuvable.');
            $context->db()->table('legal_sources')->where('id', $sourceId)->update($data);
            $context->audit('legal.source.updated', 'legal_sources', $sourceId, $existing, $data);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $context->db()->table('legal_sources')->insert($data);
            $context->audit('legal.source.created', 'legal_sources', (int) $context->db()->insertID());
        }
        return redirect()->to('/bibliotheque-juridique')->with('success', 'Source juridique ajoutée.');
    }

    public function saveLegalText()
    {
        $context = new WorkspaceContext();
        if (! $context->can('legal.library.manage')) {
            return redirect()->to('/bibliotheque-juridique')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate([
            'source_id' => 'required|is_natural_no_zero',
            'title' => 'required|max_length[250]',
            'version_label' => 'permit_empty|max_length[60]',
            'published_on' => 'permit_empty|valid_date[Y-m-d]',
            'body' => 'permit_empty',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }
        $sourceId = (int) $this->request->getPost('source_id');
        if (! $context->db()->table('legal_sources')->where('id', $sourceId)->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'La source juridique sélectionnée est introuvable.');
        }
        $textId = (int) $this->request->getPost('text_id');
        $data = [
            'source_id' => $sourceId,
            'title' => trim((string) $this->request->getPost('title')),
            'version_label' => $this->nullablePost('version_label'),
            'published_on' => $this->nullablePost('published_on'),
            'body' => $this->nullablePost('body'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($textId > 0) {
            $existing = $context->db()->table('legal_texts')->where('id', $textId)->get()->getRowArray();
            if (! $existing) return redirect()->to('/bibliotheque-juridique')->with('error', 'Texte juridique introuvable.');
            $context->db()->table('legal_texts')->where('id', $textId)->update($data);
            $context->audit('legal.text.updated', 'legal_texts', $textId, $existing, $data);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $context->db()->table('legal_texts')->insert($data);
            $context->audit('legal.text.created', 'legal_texts', (int) $context->db()->insertID());
        }
        return redirect()->to('/bibliotheque-juridique')->with('success', 'Texte juridique ajouté.');
    }

    public function saveArticle()
    {
        $context = new WorkspaceContext();
        if (! $context->can('legal.library.manage')) {
            return redirect()->to('/bibliotheque-juridique')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }

        $rules = [
            'text_id' => 'required|is_natural_no_zero',
            'article_number' => 'required|max_length[20]',
            'title' => 'permit_empty|max_length[250]',
            'body' => 'permit_empty',
            'theme' => 'permit_empty|max_length[100]',
        ];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $textId = (int) $this->request->getPost('text_id');
        if (! $context->db()->table('legal_texts')->where('id', $textId)->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Le texte juridique sélectionné est introuvable.');
        }

        $articleId = (int) $this->request->getPost('article_id');
        $articleNumber = trim((string) $this->request->getPost('article_number'));
        $duplicate = $context->db()->table('legal_articles')->where('text_id', $textId)->where('article_number', $articleNumber);
        if ($articleId > 0) $duplicate->where('id !=', $articleId);
        if ($duplicate->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Cet article existe déjà dans le texte sélectionné.');
        }
        $data = [
            'text_id' => $textId,
            'article_number' => $articleNumber,
            'title' => $this->nullablePost('title'),
            'body' => $this->nullablePost('body'),
            'theme' => $this->nullablePost('theme'),
            'to_confirm' => $this->request->getPost('to_confirm') ? 1 : 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($articleId > 0) {
            $existing = $context->db()->table('legal_articles')->where('id', $articleId)->get()->getRowArray();
            if (! $existing) return redirect()->to('/bibliotheque-juridique')->with('error', 'Article introuvable.');
            $context->db()->table('legal_articles')->where('id', $articleId)->update($data);
            $context->audit('legal.article.updated', 'legal_articles', $articleId, $existing, $data);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $context->db()->table('legal_articles')->insert($data);
            $context->audit('legal.article.created', 'legal_articles', (int) $context->db()->insertID(), null, $data);
        }

        return redirect()->to('/bibliotheque-juridique')->with('success', 'Article enregistré.');
    }

    public function timeline()
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.view')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $eventQuery = $context->db()->table('professional_events e')
            ->select('e.*, CONCAT(emp.first_name, " ", emp.last_name) AS employee_name')
            ->join('employees emp', 'emp.id = e.employee_id')
            ->where('e.organization_id', $context->organizationId())
            ->orderBy('e.event_date', 'DESC')->orderBy('e.id', 'DESC');
        if (! $context->hasAnyRole(['admin', 'rh', 'manager', 'juriste'])) {
            $employeeId = $context->employeeId();
            $eventQuery->where('e.employee_id', $employeeId ?? 0);
        }
        $events = $eventQuery->get()->getResultArray();
        $employees = $context->db()->table('employees')
            ->select('id, matricule, first_name, last_name')
            ->where('organization_id', $context->organizationId())
            ->orderBy('last_name')->get()->getResultArray();

        return $this->page('timeline', 'Chronologie professionnelle', compact('events', 'employees'));
    }

    public function saveEvent()
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.manage')) {
            return redirect()->to('/evenements')->with('error', 'Vous ne disposez pas des droits nécessaires pour ajouter un événement.');
        }
        if (! $this->validate([
            'employee_id' => 'required|is_natural_no_zero',
            'event_type' => 'required|max_length[60]',
            'event_date' => 'required|valid_date[Y-m-d]',
            'title' => 'required|max_length[190]',
            'description' => 'permit_empty',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $employeeId = (int) $this->request->getPost('employee_id');
        if (! $context->db()->table('employees')
            ->where('id', $employeeId)->where('organization_id', $context->organizationId())->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Employé introuvable dans l’organisation active.');
        }

        $data = [
            'organization_id' => $context->organizationId(),
            'employee_id' => $employeeId,
            'event_type' => trim((string) $this->request->getPost('event_type')),
            'event_date' => $this->request->getPost('event_date'),
            'title' => trim((string) $this->request->getPost('title')),
            'description' => $this->nullablePost('description'),
            'source_module' => 'chronologie',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $context->db()->table('professional_events')->insert($data);
        $context->audit('professional_event.created', 'professional_events', (int) $context->db()->insertID(), null, $data);

        return redirect()->to('/evenements')->with('success', 'Événement ajouté à la chronologie.');
    }

    public function disputes()
    {
        $context = new WorkspaceContext();
        if (! $context->can('disputes.manage')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $cases = $context->db()->table('legal_cases c')
            ->select('c.*, CONCAT(e.first_name, " ", e.last_name) AS employee_name')
            ->join('employees e', 'e.id = c.employee_id', 'left')
            ->where('c.organization_id', $context->organizationId())
            ->orderBy('c.opened_on', 'DESC')->get()->getResultArray();
        $employees = $context->db()->table('employees')
            ->select('id, matricule, first_name, last_name')
            ->where('organization_id', $context->organizationId())
            ->orderBy('last_name')->get()->getResultArray();
        $groups = $context->db()->table('category_groups g')
            ->select('g.id, g.group_number, g.label, c.label AS category_label')
            ->join('professional_categories c', 'c.id = g.category_id')
            ->orderBy('c.sort_order')->orderBy('g.group_number')->get()->getResultArray();
        $classificationDisputes = $context->db()->table('classification_disputes d')
            ->select('d.*, c.case_number, c.title, CONCAT(e.first_name, " ", e.last_name) AS employee_name, ge.label AS employer_group, gx.label AS employee_group, gd.label AS decision_group')
            ->join('legal_cases c', 'c.id = d.legal_case_id')
            ->join('employees e', 'e.id = d.employee_id')
            ->join('category_groups ge', 'ge.id = d.group_employer_id', 'left')
            ->join('category_groups gx', 'gx.id = d.group_employee_id', 'left')
            ->join('category_groups gd', 'gd.id = d.decision_group_id', 'left')
            ->where('d.organization_id', $context->organizationId())
            ->orderBy('d.opened_at', 'DESC')->get()->getResultArray();

        return $this->page('disputes', 'Litiges et conciliations', compact('cases', 'employees', 'groups', 'classificationDisputes'));
    }

    public function openClassificationDispute()
    {
        $context = new WorkspaceContext();
        if (! $context->can('disputes.manage')) {
            return redirect()->to('/litiges')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate([
            'employee_id' => 'required|is_natural_no_zero',
            'group_employer_id' => 'required|is_natural_no_zero',
            'group_employee_id' => 'required|is_natural_no_zero',
            'description' => 'required',
            'source' => 'required|in_list[termination,hiring,amendment,manual]',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }
        $employeeId = (int) $this->request->getPost('employee_id');
        $employee = $context->db()->table('employees')->where('id', $employeeId)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        $employerGroupId = (int) $this->request->getPost('group_employer_id');
        $employeeGroupId = (int) $this->request->getPost('group_employee_id');
        $groups = $context->db()->table('category_groups')
            ->whereIn('id', [$employerGroupId, $employeeGroupId])->get()->getResultArray();
        if (! $employee || count($groups) !== 2 || $employerGroupId === $employeeGroupId
            || (int) $groups[0]['category_id'] !== (int) $groups[1]['category_id']) {
            return redirect()->back()->withInput()->with('error', 'Employé ou groupes de classification invalides.');
        }
        $contract = $context->db()->table('contracts')->where('employee_id', $employeeId)
            ->where('organization_id', $context->organizationId())->orderBy('start_date', 'DESC')->get()->getRowArray();
        $organization = $context->db()->table('organizations')->where('id', $context->organizationId())->get()->getRowArray();
        $now = date('Y-m-d H:i:s');
        $openedOn = date('Y-m-d');
        $caseNumber = 'DOS-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(6)));

        $context->db()->transStart();
        $context->db()->table('legal_cases')->insert([
            'organization_id' => $context->organizationId(),
            'case_number' => $caseNumber,
            'title' => 'Désaccord de classification — ' . $employee['matricule'],
            'case_type' => 'classification',
            'status' => 'conciliation',
            'employee_id' => $employeeId,
            'description' => trim((string) $this->request->getPost('description')),
            'opened_on' => $openedOn,
            'created_by' => $context->userId(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $caseId = (int) $context->db()->insertID();
        $context->db()->table('case_parties')->insertBatch([
            ['case_id' => $caseId, 'party_type' => 'employer', 'name' => $organization['name'], 'created_at' => $now, 'updated_at' => $now],
            ['case_id' => $caseId, 'party_type' => 'employee', 'name' => $employee['first_name'] . ' ' . $employee['last_name'], 'employee_id' => $employeeId, 'contact' => $employee['email'], 'created_at' => $now, 'updated_at' => $now],
        ]);
        $context->db()->table('case_status_history')->insert([
            'case_id' => $caseId, 'old_status' => null, 'new_status' => 'conciliation',
            'changed_by' => $context->userId(), 'comment' => 'Ouverture d’un désaccord de classification',
            'created_at' => $now,
        ]);
        $context->db()->table('case_events')->insert([
            'case_id' => $caseId, 'event_date' => $openedOn, 'event_type' => 'dispute_opened',
            'title' => 'Désaccord de classification transmis en conciliation',
            'created_by' => $context->userId(), 'created_at' => $now,
        ]);
        $context->db()->table('classification_disputes')->insert([
            'organization_id' => $context->organizationId(),
            'employee_id' => $employeeId,
            'contract_id' => $contract['id'] ?? null,
            'legal_case_id' => $caseId,
            'group_employer_id' => $employerGroupId,
            'group_employee_id' => $employeeGroupId,
            'source' => $this->request->getPost('source'),
            'status' => 'conciliation',
            'opened_by' => $context->userId(),
            'opened_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->to('/litiges')->with('error', 'Le dossier de désaccord n’a pas pu être ouvert.');
        }

        $context->audit('classification_dispute.opened', 'legal_cases', $caseId);
        $jurists = $context->db()->table('user_roles ur')->select('ur.user_id')
            ->join('roles r', 'r.id = ur.role_id')
            ->join('organization_users ou', 'ou.user_id = ur.user_id')
            ->where('r.code', 'juriste')->where('ou.organization_id', $context->organizationId())
            ->where('ou.is_active', 1)->groupBy('ur.user_id')->get()->getResultArray();
        $notifier = new \App\Libraries\NotificationService($context->db());
        foreach ($jurists as $jurist) {
            $notifier->notify((int) $jurist['user_id'], 'dispute.update', 'Un désaccord de classification demande une conciliation : ' . $caseNumber,
                $context->organizationId(), 'Nouveau dossier de conciliation', '/litiges', 'legal_cases', $caseId);
        }
        return redirect()->to('/litiges')->with('success', 'Dossier de conciliation ouvert et juristes notifiés.');
    }

    public function decideClassificationDispute(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('disputes.manage')) {
            return redirect()->to('/litiges')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate([
            'decision_group_id' => 'required|is_natural_no_zero',
            'decided_on' => 'required|valid_date[Y-m-d]',
            'decision_reference' => 'required|max_length[120]',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }
        $dispute = $context->db()->table('classification_disputes')->where('id', $id)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        $groupId = (int) $this->request->getPost('decision_group_id');
        $decisionGroup = $context->db()->table('category_groups')->where('id', $groupId)->get()->getRowArray();
        $employerGroup = $dispute
            ? $context->db()->table('category_groups')->where('id', $dispute['group_employer_id'])->get()->getRowArray()
            : null;
        if (! $dispute || ! $decisionGroup || ! $employerGroup
            || (int) $decisionGroup['category_id'] !== (int) $employerGroup['category_id']) {
            return redirect()->to('/litiges')->with('error', 'Dossier ou groupe de décision introuvable.');
        }
        if ($dispute['status'] !== 'conciliation') {
            return redirect()->to('/litiges')->with('error', 'Seul un dossier en conciliation peut recevoir une décision.');
        }
        $case = $context->db()->table('legal_cases')->where('id', $dispute['legal_case_id'])
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $case) return redirect()->to('/litiges')->with('error', 'Dossier juridique associé introuvable.');
        $date = (string) $this->request->getPost('decided_on');
        $reference = trim((string) $this->request->getPost('decision_reference'));
        $now = date('Y-m-d H:i:s');

        $context->db()->transStart();
        $classificationId = (new \App\Libraries\EmployeeContractService($context->db()))->classify(
            (int) $dispute['employee_id'],
            $context->organizationId(),
            $context->userId(),
            [
                'category_id' => (int) $decisionGroup['category_id'],
                'group_id' => $groupId,
                'effective_date' => $date,
                'status' => 'confirmed',
                'source' => 'dispute_decision',
                'contract_id' => $dispute['contract_id'],
                'collective_agreement_id' => null,
                'questionnaire_answers' => null,
            ]
        );
        $context->db()->table('classification_disputes')->where('id', $id)->update([
            'decision_group_id' => $groupId,
            'decided_on' => $date,
            'decision_reference' => $reference,
            'status' => 'decided',
            'updated_at' => $now,
        ]);
        $context->db()->table('legal_cases')->where('id', $case['id'])->update(['status' => 'decided', 'updated_at' => $now]);
        $context->db()->table('case_status_history')->insert([
            'case_id' => $case['id'], 'old_status' => $case['status'], 'new_status' => 'decided',
            'changed_by' => $context->userId(), 'comment' => 'Décision : ' . $reference,
            'created_at' => $now,
        ]);
        $context->db()->table('case_events')->insert([
            'case_id' => $case['id'], 'event_date' => $date, 'event_type' => 'official_decision',
            'title' => 'Décision de classification — ' . $reference,
            'created_by' => $context->userId(), 'created_at' => $now,
        ]);
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->to('/litiges')->with('error', 'La décision n’a pas pu être enregistrée.');
        }
        $context->audit('classification_dispute.decided', 'classification_disputes', $id,
            ['status' => $dispute['status']], [
                'status' => 'decided',
                'decision_group_id' => $groupId,
                'classification_id' => $classificationId,
            ]);
        return redirect()->to('/litiges')->with('success', 'Décision enregistrée et classification effective mise à jour à la date de décision.');
    }

    public function createCase()
    {
        $context = new WorkspaceContext();
        if (! $context->can('disputes.manage')) {
            return redirect()->to('/litiges')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate([
            'title' => 'required|max_length[190]',
            'case_type' => 'required|in_list[classification,dismissal,leave,salary,other]',
            'employee_id' => 'permit_empty|is_natural_no_zero',
            'opened_on' => 'required|valid_date[Y-m-d]',
            'description' => 'permit_empty',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $employeeId = $this->request->getPost('employee_id') ? (int) $this->request->getPost('employee_id') : null;
        if ($employeeId && ! $context->db()->table('employees')
            ->where('id', $employeeId)->where('organization_id', $context->organizationId())->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Employé introuvable dans l’organisation active.');
        }

        $context->db()->transStart();
        $context->db()->table('legal_cases')->insert([
            'organization_id' => $context->organizationId(),
            'case_number' => 'DOS-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'title' => trim((string) $this->request->getPost('title')),
            'case_type' => $this->request->getPost('case_type'),
            'status' => 'open',
            'employee_id' => $employeeId,
            'description' => $this->nullablePost('description'),
            'opened_on' => $this->request->getPost('opened_on'),
            'created_by' => $context->userId(),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $caseId = (int) $context->db()->insertID();
        $context->db()->table('case_status_history')->insert([
            'case_id' => $caseId,
            'old_status' => null,
            'new_status' => 'open',
            'changed_by' => $context->userId(),
            'comment' => 'Ouverture du dossier',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $context->db()->table('case_events')->insert([
            'case_id' => $caseId,
            'event_date' => $this->request->getPost('opened_on'),
            'event_type' => 'case_opened',
            'title' => 'Ouverture du dossier',
            'created_by' => $context->userId(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->back()->withInput()->with('error', 'Le dossier n’a pas pu être enregistré.');
        }

        $context->audit('legal_case.created', 'legal_cases', $caseId);
        return redirect()->to('/litiges')->with('success', 'Dossier créé.');
    }

    public function changeCaseStatus(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('disputes.manage')) {
            return redirect()->to('/litiges')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $newStatus = (string) $this->request->getPost('status');
        if (! in_array($newStatus, ['open', 'conciliation', 'decided', 'closed'], true)) {
            return redirect()->to('/litiges')->with('error', 'Statut de dossier invalide.');
        }
        $case = $context->db()->table('legal_cases')->where('id', $id)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $case) {
            return redirect()->to('/litiges')->with('error', 'Dossier introuvable.');
        }
        $allowed = [
            'open' => ['conciliation', 'closed'],
            'conciliation' => ['closed'],
            'decided' => ['closed', 'conciliation'],
            'closed' => [],
        ];
        if (! in_array($newStatus, $allowed[$case['status']] ?? [], true)) {
            return redirect()->to('/litiges')->with('error', 'Transition de statut non autorisée.');
        }

        $now = date('Y-m-d H:i:s');
        $context->db()->transStart();
        $context->db()->table('legal_cases')->where('id', $id)->update([
            'status' => $newStatus,
            'closed_on' => $newStatus === 'closed' ? date('Y-m-d') : null,
            'updated_at' => $now,
        ]);
        $context->db()->table('case_status_history')->insert([
            'case_id' => $id,
            'old_status' => $case['status'],
            'new_status' => $newStatus,
            'changed_by' => $context->userId(),
            'comment' => $this->nullablePost('comment'),
            'created_at' => $now,
        ]);
        $context->db()->table('case_events')->insert([
            'case_id' => $id,
            'event_date' => date('Y-m-d'),
            'event_type' => 'status_changed',
            'title' => 'Statut : ' . $newStatus,
            'description' => $this->nullablePost('comment'),
            'created_by' => $context->userId(),
            'created_at' => $now,
        ]);
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->to('/litiges')->with('error', 'Le statut du dossier n’a pas pu être mis à jour.');
        }
        $context->audit('legal_case.status_changed', 'legal_cases', $id, ['status' => $case['status']], ['status' => $newStatus]);
        return redirect()->to('/litiges')->with('success', 'Statut du dossier mis à jour.');
    }

    public function compliance()
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.view')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $db = $context->db();
        $organizationId = $context->organizationId();
        $now = date('Y-m-d');
        $until = date('Y-m-d', strtotime('+60 days'));
        $items = [];

        foreach ($db->table('collective_agreements')->where('to_confirm', 1)->get()->getResultArray() as $row) {
            $items[] = ['level' => 'À valider', 'label' => $row['name'], 'detail' => 'Convention / classification marquée à confirmer.', 'date' => $row['effective_from']];
        }
        foreach ($db->table('leave_rules')->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()
            ->where('to_confirm', 1)->get()->getResultArray() as $row) {
            $items[] = ['level' => 'À valider', 'label' => 'Règle de congés', 'detail' => $row['legal_reference'] ?: 'Référence juridique non précisée.', 'date' => $row['effective_from']];
        }
        foreach ($db->table('notice_periods')->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()
            ->where('to_confirm', 1)->get()->getResultArray() as $row) {
            $items[] = ['level' => 'À valider', 'label' => 'Tableau de préavis — groupe ' . $row['group_number'], 'detail' => $row['notice_days'] . ' jours (valeur provisoire)', 'date' => null];
        }
        foreach ($db->table('contracts')->select('id, reference, end_date')
            ->where('organization_id', $organizationId)->where('status', 'active')
            ->where('end_date >=', $now)->where('end_date <=', $until)->orderBy('end_date')->get()->getResultArray() as $row) {
            $items[] = ['level' => 'Échéance', 'label' => 'Contrat ' . $row['reference'], 'detail' => 'Fin de contrat à préparer.', 'date' => $row['end_date']];
        }
        foreach ($db->table('leave_requests')->select('id, employee_id, start_date')
            ->where('organization_id', $organizationId)->where('status', 'pending')->orderBy('start_date')->get()->getResultArray() as $row) {
            $items[] = ['level' => 'En attente', 'label' => 'Demande de congé #' . $row['id'], 'detail' => 'Demande employé #' . $row['employee_id'], 'date' => $row['start_date']];
        }

        return $this->page('compliance', 'Radar de conformité', compact('items'));
    }

    public function notifications()
    {
        $context = new WorkspaceContext();
        $notifications = $context->db()->table('notifications')
            ->where('user_id', $context->userId())
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd()
            ->orderBy('created_at', 'DESC')->limit(200)->get()->getResultArray();
        $preferences = $context->db()->table('notification_preferences')
            ->where('user_id', $context->userId())->orderBy('notification_type')->get()->getResultArray();
        return $this->page('notifications', 'Notifications', compact('notifications', 'preferences'));
    }

    public function markNotification(int $id)
    {
        $context = new WorkspaceContext();
        $builder = $context->db()->table('notifications')
            ->where('id', $id)->where('user_id', $context->userId())
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd();
        if (! $builder->countAllResults()) {
            return redirect()->to('/notifications')->with('error', 'Notification introuvable.');
        }
        $context->db()->table('notifications')->where('id', $id)->where('user_id', $context->userId())
            ->update(['read_at' => date('Y-m-d H:i:s')]);
        return redirect()->to('/notifications')->with('success', 'Notification marquée comme lue.');
    }

    public function savePreferences()
    {
        $context = new WorkspaceContext();
        $types = $this->request->getPost('notification_type');
        $types = is_array($types) ? $types : [];
        $internal = $this->request->getPost('internal_enabled');
        $email = $this->request->getPost('email_enabled');
        $internal = is_array($internal) ? $internal : [];
        $email = is_array($email) ? $email : [];

        $context->db()->transStart();
        foreach ($types as $type) {
            if (! is_string($type) || ! preg_match('/^[a-z0-9._-]{1,100}$/', $type)) {
                $context->db()->transRollback();
                return redirect()->to('/notifications')->with('error', 'Type de notification invalide.');
            }
            $values = [
                'internal_enabled' => isset($internal[$type]) ? 1 : 0,
                'email_enabled' => isset($email[$type]) ? 1 : 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            $existing = $context->db()->table('notification_preferences')
                ->where('user_id', $context->userId())->where('notification_type', $type)->get()->getRowArray();
            if ($existing) {
                $context->db()->table('notification_preferences')->where('id', $existing['id'])->update($values);
            } else {
                $context->db()->table('notification_preferences')->insert($values + [
                    'user_id' => $context->userId(),
                    'notification_type' => $type,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->to('/notifications')->with('error', 'Les préférences n’ont pas pu être enregistrées.');
        }
        return redirect()->to('/notifications')->with('success', 'Préférences enregistrées.');
    }

    public function learning()
    {
        $context = new WorkspaceContext();
        $results = $context->db()->table('quiz_results')->where('user_id', $context->userId())
            ->orderBy('taken_at', 'DESC')->get()->getResultArray();
        return $this->page('learning', 'Apprentissage juridique', compact('results'));
    }

    public function submitQuiz()
    {
        $context = new WorkspaceContext();
        $answers = $this->request->getPost('answers');
        if (! is_array($answers)) {
            return redirect()->to('/apprentissage')->with('error', 'Réponses manquantes.');
        }
        $key = ['q1' => 'b', 'q2' => 'a', 'q3' => 'c'];
        $score = 0;
        $normalized = [];
        foreach ($key as $question => $correct) {
            $answer = $answers[$question] ?? '';
            if (! is_string($answer) || ! in_array($answer, ['a', 'b', 'c'], true)) {
                return redirect()->to('/apprentissage')->with('error', 'Toutes les réponses doivent être sélectionnées.');
            }
            $normalized[$question] = $answer;
            $score += $answer === $correct ? 1 : 0;
        }
        $context->db()->table('quiz_results')->insert([
            'user_id' => $context->userId(),
            'quiz_code' => 'LEXORA_USAGE',
            'score' => $score,
            'max_score' => count($key),
            'answers' => json_encode($normalized, JSON_THROW_ON_ERROR),
            'taken_at' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return redirect()->to('/apprentissage')->with('success', 'Auto-évaluation enregistrée : ' . $score . '/' . count($key) . '.');
    }

    public function audit()
    {
        $context = new WorkspaceContext();
        if (! $context->can('audit.view')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $logs = $context->db()->table('audit_logs')
            ->where('organization_id', $context->organizationId())
            ->orderBy('created_at', 'DESC')->limit(200)->get()->getResultArray();
        return $this->page('audit', 'Journal d’audit', compact('logs'));
    }

    private function page(string $section, string $title, array $data)
    {
        return view('workspace/page', $data + ['section' => $section, 'title' => $title]);
    }

    private function nullablePost(string $name): ?string
    {
        $value = trim((string) $this->request->getPost($name));
        return $value === '' ? null : $value;
    }
}
