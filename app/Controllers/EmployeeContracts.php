<?php

namespace App\Controllers;

use App\Libraries\EmployeeContractService;
use App\Libraries\ContractPdfService;
use App\Libraries\NotificationService;
use App\Libraries\WorkspaceContext;

class EmployeeContracts extends BaseController
{
    public function employees()
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        if (! $context->can('employees.view') && ! $employeeId) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $rows = (new EmployeeContractService($context->db()))->employees($context->organizationId());
        if (! $context->can('employees.view')) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['id'] === $employeeId));
        }

        return view('employees/index', [
            'title' => 'Employés',
            'employees' => $rows,
            'canManage' => $context->can('employees.manage'),
        ]);
    }

    public function employee(int $id)
    {
        $context = new WorkspaceContext();
        $canManage = $context->can('employees.manage');
        if (! $context->can('employees.view') && $context->employeeId() !== $id) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        try {
            $service = new EmployeeContractService($context->db());
            $employee = $service->employee($id, $context->organizationId());
            $linkedUser = ! empty($employee['user_id'])
                ? $context->db()->table('users')->select('id, name, email, is_active')
                    ->where('id', $employee['user_id'])->get()->getRowArray()
                : null;
            $employee['checklist'] = $context->db()->table('onboarding_checklist_entries ce')
                ->select('ce.*, u.name AS assigned_name, d.title AS document_title')
                ->join('users u', 'u.id = ce.assigned_to', 'left')
                ->join('documents d', 'd.id = ce.document_id', 'left')
                ->where('ce.employee_id', $id)->where('ce.organization_id', $context->organizationId())
                ->orderBy('ce.created_at')->get()->getResultArray();
            $employee['checklist_history'] = $context->db()->table('onboarding_checklist_history h')
                ->select('h.*, u.name AS changed_by_name')
                ->join('onboarding_checklist_entries e', 'e.id = h.entry_id')
                ->join('users u', 'u.id = h.changed_by')
                ->where('e.employee_id', $id)->where('e.organization_id', $context->organizationId())
                ->orderBy('h.created_at', 'DESC')->limit(100)->get()->getResultArray();
            $employeeDocuments = $context->db()->table('documents')
                ->select('id, title, doc_type')
                ->where('organization_id', $context->organizationId())->where('employee_id', $id)
                ->orderBy('created_at', 'DESC')->get()->getResultArray();
            $organizationUsers = $context->db()->table('organization_users ou')
                ->select('u.id, u.name')
                ->join('users u', 'u.id = ou.user_id')
                ->where('ou.organization_id', $context->organizationId())->where('ou.is_active', 1)
                ->orderBy('u.name')->get()->getResultArray();
            return view('employees/show', [
                'title' => 'Dossier salarié — ' . $employee['first_name'] . ' ' . $employee['last_name'],
                'employee' => $employee,
                'linkedUser' => $linkedUser,
                'context' => $service->employeeContext($id, $context->organizationId()),
                'canManage' => $canManage,
                'canManageContracts' => $context->can('contracts.manage'),
                'canSign' => $context->can('contracts.sign') || $context->employeeId() === $id,
                'canApproveOvertime' => $context->can('contracts.manage'),
                'categories' => $service->categories(),
                'groups' => $service->groups(),
                'contractTypes' => $service->contractTypes(),
                'employeeDocuments' => $employeeDocuments,
                'organizationUsers' => $organizationUsers,
            ]);
        } catch (\Throwable $error) {
            return redirect()->to('/employes')->with('error', $error->getMessage());
        }
    }

    public function createEmployeeAccount(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/employes/' . $id);
        }

        $db = $context->db();
        $employee = $db->table('employees')->where('id', $id)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $employee) {
            return $this->failure('Fiche salarié introuvable dans l’organisation active.', false, '/employes');
        }
        if (! empty($employee['user_id'])) {
            return $this->failure('Cette fiche est déjà liée à un compte utilisateur.', false, '/employes/' . $id);
        }

        $email = strtolower(trim((string) $this->request->getPost('account_email')));
        $password = (string) $this->request->getPost('temporary_password');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            return $this->failure('Une adresse e-mail valide est requise pour le compte salarié.', true, '/employes/' . $id);
        }
        if (strlen($password) < 12 || strlen($password) > 128) {
            return $this->failure('Le mot de passe provisoire doit comporter entre 12 et 128 caractères.', true, '/employes/' . $id);
        }
        if ($db->table('users')->where('email', $email)->countAllResults()) {
            return $this->failure('Cette adresse e-mail est déjà associée à un compte. Aucun compte existant n’a été lié automatiquement.', true, '/employes/' . $id);
        }

        $employeeRole = $db->table('roles')->where('code', 'employee')->get()->getRowArray();
        if (! $employeeRole) {
            return $this->failure('Le rôle salarié n’est pas initialisé. Exécutez les seeders de rôles avant de créer ce compte.', false, '/employes/' . $id);
        }

        $now = date('Y-m-d H:i:s');
        $db->transBegin();
        try {
            $lockedEmployee = $db->query(
                'SELECT user_id FROM employees WHERE id = ? AND organization_id = ? FOR UPDATE',
                [$id, $context->organizationId()]
            )->getRowArray();
            if (! $lockedEmployee || ! empty($lockedEmployee['user_id'])) {
                throw new \InvalidArgumentException('Cette fiche salarié est déjà liée à un compte ou n’existe plus.');
            }
            $db->table('users')->insert([
                'name' => trim($employee['first_name'] . ' ' . $employee['last_name']),
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'locale' => 'fr',
                'is_active' => 1,
                'must_change_password' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $userId = (int) $db->insertID();
            $db->table('organization_users')->insert([
                'organization_id' => $context->organizationId(),
                'user_id' => $userId,
                'position_title' => mb_substr((string) ($employee['job_title'] ?? 'Salarié'), 0, 120),
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $db->table('user_roles')->insert([
                'user_id' => $userId,
                'role_id' => $employeeRole['id'],
                'organization_id' => $context->organizationId(),
                'created_at' => $now,
            ]);
            $db->table('employees')->where('id', $id)->where('organization_id', $context->organizationId())->update([
                'user_id' => $userId,
                'email' => $email,
                'updated_at' => $now,
            ]);
            if (! $db->transStatus()) {
                throw new \RuntimeException('La création du compte salarié a échoué.');
            }
            $db->transCommit();
        } catch (\Throwable $error) {
            $db->transRollback();
            if ($error instanceof \InvalidArgumentException) {
                return $this->failure($error->getMessage(), false, '/employes/' . $id);
            }
            log_message('error', 'Employee account provisioning failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure('Le compte n’a pas pu être créé. Vérifiez l’adresse e-mail et réessayez.', true, '/employes/' . $id);
        }

        $context->audit('employee.account_created', 'employees', $id, null, ['user_id' => $userId]);
        return redirect()->to('/employes/' . $id)->with('success', 'Compte salarié créé. Transmettez l’adresse e-mail et le mot de passe provisoire par un canal sécurisé ; son remplacement sera obligatoire à la première connexion.');
    }

    public function saveEmployee()
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate($this->employeeRules())) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true);
        }
        try {
            $id = (new EmployeeContractService($context->db()))->createEmployee($context->organizationId(), $this->employeeData());
            $context->audit('employee.created', 'employees', $id);
            return redirect()->to('/employes/' . $id)->with('success', 'Fiche salarié créée. Complétez le dossier d’embauche depuis cette fiche.');
        } catch (\Throwable $error) {
            log_message('error', 'Employee creation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure('Création impossible. Vérifiez le matricule et les données saisies.');
        }
    }

    public function updateEmployee(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if (! $this->validate($this->employeeRules(false))) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/employes/' . $id);
        }
        try {
            (new EmployeeContractService($context->db()))->updateEmployee($id, $context->organizationId(), $this->employeeData(false));
            $context->audit('employee.updated', 'employees', $id);
            return redirect()->to('/employes/' . $id)->with('success', 'Fiche salarié mise à jour.');
        } catch (\Throwable $error) {
            log_message('error', 'Employee update failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error->getMessage(), false, '/employes/' . $id);
        }
    }

    public function onboard(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/employes/' . $id);
        }
        if (! $this->validate($this->contractRules())) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/employes/' . $id);
        }
        try {
            $service = new EmployeeContractService($context->db());
            $contractId = $service->onboard($id, $context->organizationId(), $context->userId(), $this->contractData());
            $context->audit('employee.onboarded', 'contracts', $contractId);
            return redirect()->to('/contrats/' . $contractId)->with('success', 'Dossier d’embauche créé. Après vérification des clauses, générez le PDF avant d’ouvrir les signatures.');
        } catch (\Throwable $error) {
            log_message('error', 'Onboarding failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error->getMessage(), false, '/employes/' . $id);
        }
    }

        public function addChecklistEntry(int $employeeId)
        {
            $context = new WorkspaceContext();
            $path = '/employes/' . $employeeId;
            if (! $context->can('contracts.manage')) {
                return $this->failure('Vous ne disposez pas des droits nécessaires.', false, $path);
            }
            if (! $this->validate([
                'title' => 'required|max_length[190]',
                'description' => 'permit_empty|max_length[5000]',
                'is_required' => 'permit_empty|in_list[0,1]',
                'due_date' => 'permit_empty|valid_date[Y-m-d]',
                'assigned_to' => 'permit_empty|is_natural_no_zero',
                'contract_id' => 'permit_empty|is_natural_no_zero',
                'document_id' => 'permit_empty|is_natural_no_zero',
            ])) {
                return $this->failure(implode(' ', $this->validator->getErrors()), true, $path);
            }
            $db = $context->db();
            $employee = $db->table('employees')->where('id', $employeeId)
                ->where('organization_id', $context->organizationId())->get()->getRowArray();
            if (! $employee) {
                return $this->failure('Fiche salarié introuvable dans l’organisation active.', false, '/employes');
            }
            $assignedTo = $this->nullablePost('assigned_to');
            $contractId = $this->nullablePost('contract_id');
            $documentId = $this->nullablePost('document_id');
            if ($assignedTo && ! $db->table('organization_users')->where('organization_id', $context->organizationId())
                ->where('user_id', $assignedTo)->where('is_active', 1)->countAllResults()) {
                return $this->failure('Le responsable sélectionné n’est pas membre actif de l’organisation.', true, $path);
            }
            if ($contractId && ! $db->table('contracts')->where('id', $contractId)->where('employee_id', $employeeId)
                ->where('organization_id', $context->organizationId())->countAllResults()) {
                return $this->failure('Le contrat sélectionné n’appartient pas à cette fiche salarié.', true, $path);
            }
            if ($documentId && ! $db->table('documents')->where('id', $documentId)->where('employee_id', $employeeId)
                ->where('organization_id', $context->organizationId())->countAllResults()) {
                return $this->failure('La pièce sélectionnée n’appartient pas à cette fiche salarié.', true, $path);
            }
            $now = date('Y-m-d H:i:s');
            $db->transBegin();
            try {
                $db->table('onboarding_checklist_entries')->insert([
                    'organization_id' => $context->organizationId(),
                    'employee_id' => $employeeId,
                    'contract_id' => $contractId,
                    'title' => trim((string) $this->request->getPost('title')),
                    'description' => $this->nullablePost('description'),
                    'is_required' => (int) ($this->request->getPost('is_required') ?? 0),
                    'status' => 'pending',
                    'due_date' => $this->nullablePost('due_date'),
                    'assigned_to' => $assignedTo,
                    'document_id' => $documentId,
                    'created_by' => $context->userId(),
                    'updated_by' => $context->userId(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $entryId = (int) $db->insertID();
                $db->table('onboarding_checklist_history')->insert([
                    'entry_id' => $entryId,
                    'old_status' => null,
                    'new_status' => 'pending',
                    'comment' => 'Entrée de checklist créée.',
                    'changed_by' => $context->userId(),
                    'created_at' => $now,
                ]);
                if (! $db->transStatus()) {
                    throw new \RuntimeException('La checklist n’a pas pu être enregistrée.');
                }
                $db->transCommit();
            } catch (\Throwable $error) {
                $db->transRollback();
                log_message('error', 'Onboarding checklist creation failed: {message}', ['message' => $error->getMessage()]);
                return $this->failure('La checklist n’a pas pu être enregistrée.', false, $path);
            }
            $context->audit('onboarding.checklist.created', 'onboarding_checklist_entries', $entryId);
            return redirect()->to($path)->with('success', 'Élément ajouté à la checklist d’intégration.');
        }

        public function updateChecklistEntry(int $employeeId, int $entryId)
        {
            $context = new WorkspaceContext();
            $path = '/employes/' . $employeeId;
            if (! $context->can('contracts.manage')) {
                return $this->failure('Vous ne disposez pas des droits nécessaires.', false, $path);
            }
            if (! $this->validate([
                'title' => 'required|max_length[190]',
                'description' => 'permit_empty|max_length[5000]',
                'is_required' => 'permit_empty|in_list[0,1]',
                'status' => 'required|in_list[pending,in_progress,submitted,verified,waived]',
                'due_date' => 'permit_empty|valid_date[Y-m-d]',
                'assigned_to' => 'permit_empty|is_natural_no_zero',
                'contract_id' => 'permit_empty|is_natural_no_zero',
                'document_id' => 'permit_empty|is_natural_no_zero',
                'comment' => 'permit_empty|max_length[2000]',
            ])) {
                return $this->failure(implode(' ', $this->validator->getErrors()), true, $path);
            }
            $db = $context->db();
            $entry = $db->table('onboarding_checklist_entries')->where('id', $entryId)
                ->where('employee_id', $employeeId)->where('organization_id', $context->organizationId())
                ->get()->getRowArray();
            if (! $entry) {
                return $this->failure('Élément de checklist introuvable dans l’organisation active.', false, $path);
            }
            $assignedTo = $this->nullablePost('assigned_to');
            $contractId = $this->nullablePost('contract_id');
            $documentId = $this->nullablePost('document_id');
            if ($assignedTo && ! $db->table('organization_users')->where('organization_id', $context->organizationId())
                ->where('user_id', $assignedTo)->where('is_active', 1)->countAllResults()) {
                return $this->failure('Le responsable sélectionné n’est pas membre actif de l’organisation.', true, $path);
            }
            if ($contractId && ! $db->table('contracts')->where('id', $contractId)->where('employee_id', $employeeId)
                ->where('organization_id', $context->organizationId())->countAllResults()) {
                return $this->failure('Le contrat sélectionné n’appartient pas à cette fiche salarié.', true, $path);
            }
            if ($documentId && ! $db->table('documents')->where('id', $documentId)->where('employee_id', $employeeId)
                ->where('organization_id', $context->organizationId())->countAllResults()) {
                return $this->failure('La pièce sélectionnée n’appartient pas à cette fiche salarié.', true, $path);
            }
            $status = (string) $this->request->getPost('status');
            $now = date('Y-m-d H:i:s');
            $comment = trim((string) $this->request->getPost('comment'));
            $db->transBegin();
            try {
                $db->table('onboarding_checklist_entries')->where('id', $entryId)->update([
                    'title' => trim((string) $this->request->getPost('title')),
                    'description' => $this->nullablePost('description'),
                    'is_required' => (int) ($this->request->getPost('is_required') ?? 0),
                    'status' => $status,
                    'due_date' => $this->nullablePost('due_date'),
                    'assigned_to' => $assignedTo,
                    'contract_id' => $contractId,
                    'document_id' => $documentId,
                    'updated_by' => $context->userId(),
                    'verified_by' => $status === 'verified' ? $context->userId() : null,
                    'verified_at' => $status === 'verified' ? $now : null,
                    'updated_at' => $now,
                ]);
                $summary = $comment;
                if ($entry['status'] !== $status) {
                    $summary = trim('État : ' . $entry['status'] . ' → ' . $status . '. ' . $summary);
                }
                $db->table('onboarding_checklist_history')->insert([
                    'entry_id' => $entryId,
                    'old_status' => $entry['status'],
                    'new_status' => $status,
                    'comment' => $summary === '' ? 'Élément de checklist mis à jour.' : $summary,
                    'changed_by' => $context->userId(),
                    'created_at' => $now,
                ]);
                if (! $db->transStatus()) {
                    throw new \RuntimeException('La mise à jour de la checklist a échoué.');
                }
                $db->transCommit();
            } catch (\Throwable $error) {
                $db->transRollback();
                log_message('error', 'Onboarding checklist update failed: {message}', ['message' => $error->getMessage()]);
                return $this->failure('La mise à jour de la checklist a échoué.', false, $path);
            }
            $context->audit('onboarding.checklist.updated', 'onboarding_checklist_entries', $entryId, ['status' => $entry['status']], ['status' => $status]);
            return redirect()->to($path)->with('success', 'Checklist mise à jour et historique conservé.');
    }

    public function contracts()
    {
        $context = new WorkspaceContext();
        $employeeId = $context->employeeId();
        if (! $context->can('contracts.view') && ! $employeeId) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $service = new EmployeeContractService($context->db());
        $contracts = $service->contracts($context->organizationId(), $context->can('contracts.view') ? null : $employeeId);
        return view('contracts/index', [
            'title' => 'Contrats',
            'contracts' => $contracts,
            'employees' => $context->can('contracts.manage') ? $service->employees($context->organizationId()) : [],
            'types' => $context->can('contracts.manage') ? $service->contractTypes() : [],
            'categories' => $service->categories(),
            'groups' => $service->groups(),
            'canManage' => $context->can('contracts.manage'),
        ]);
    }

    public function contract(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.view') && ! $context->employeeId()) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        try {
            $service = new EmployeeContractService($context->db());
            $service->contract($id, $context->organizationId());
            if (! $context->can('contracts.view') && (int) $contract['employee_id'] !== $context->employeeId()) {
                return redirect()->to('/contrats')->with('error', 'Contrat introuvable.');
            }
            return view('contracts/show', [
                'title' => 'Contrat ' . $contract['reference'],
                'contract' => $contract,
                'canManage' => $context->can('contracts.manage'),
                'canSignAsEmployer' => $context->can('contracts.sign'),
                'canSignAsEmployee' => $context->employeeId() === (int) $contract['employee_id'],
                'userId' => $context->userId(),
                'categories' => $service->categories(),
                'groups' => $service->groups(),
            ]);
        } catch (\Throwable $error) {
            return redirect()->to('/contrats')->with('error', $error->getMessage());
        }
    }

    public function contractPdf(int $contractId, int $versionId)
    {
        $context = new WorkspaceContext();
        $back = '/contrats/' . $contractId;
        try {
            $contract = (new EmployeeContractService($context->db()))->contract($contractId, $context->organizationId());
            if (! $context->can('contracts.view') && $context->employeeId() !== (int) $contract['employee_id']) {
                return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/contrats');
            }
            $version = $context->db()->table('contract_versions')->where('id', $versionId)
                ->where('contract_id', $contractId)->get()->getRowArray();
            if (! $version) {
                return $this->failure('Version de contrat introuvable.', false, $back);
            }
            if (empty($version['pdf_document_id']) && ! $context->can('contracts.manage')) {
                return $this->failure('Seules les personnes habilitées peuvent générer le PDF d’une version.', false, $back);
            }
            $generated = empty($version['pdf_document_id']);
            $documentId = ! $generated
                ? (int) $version['pdf_document_id']
                : (new ContractPdfService($context->db()))->generateContract(
                    $contractId,
                    $versionId,
                    $context->organizationId(),
                    $context->userId()
                );
            $context->audit('contract.version.pdf_accessed', 'documents', $documentId);
            if ($generated) {
                $this->notifyEmployee(
                    $context,
                    (int) $contract['employee_id'],
                    'contract.signature.requested',
                    'Le PDF du contrat est prêt. Vous pouvez le consulter et le signer dans votre espace.',
                    'Contrat à signer',
                    '/contrats/' . $contractId,
                    'contract',
                    $contractId
                );
            }
            return redirect()->to('/coffre-fort/' . $documentId . '/telecharger');
        } catch (\Throwable $error) {
            log_message('error', 'Contract PDF generation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error instanceof \InvalidArgumentException
                ? $error->getMessage()
                : 'Le PDF ne peut pas être généré pour le moment.', false, $back);
        }
    }

    public function amendmentPdf(int $amendmentId)
    {
        $context = new WorkspaceContext();
        $amendment = $context->db()->table('contract_amendments a')
            ->select('a.contract_id, a.document_id, c.employee_id')
            ->join('contracts c', 'c.id = a.contract_id')
            ->where('a.id', $amendmentId)->where('c.organization_id', $context->organizationId())
            ->get()->getRowArray();
        if (! $amendment) {
            return $this->failure('Avenant introuvable dans l’organisation active.', false, '/contrats');
        }
        $back = '/contrats/' . (int) $amendment['contract_id'];
        if (! $context->can('contracts.view') && $context->employeeId() !== (int) $amendment['employee_id']) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/contrats');
        }
        if (empty($amendment['document_id']) && ! $context->can('contracts.manage')) {
            return $this->failure('Seules les personnes habilitées peuvent générer le PDF d’un avenant.', false, $back);
        }
        try {
            $generated = empty($amendment['document_id']);
            $documentId = ! $generated
                ? (int) $amendment['document_id']
                : (new ContractPdfService($context->db()))->generateAmendment(
                    $amendmentId,
                    $context->organizationId(),
                    $context->userId()
                );
            $context->audit('contract.amendment.pdf_accessed', 'documents', $documentId);
            if ($generated) {
                $this->notifyEmployee(
                    $context,
                    (int) $amendment['employee_id'],
                    'amendment.signature.requested',
                    'Le PDF de l’avenant est prêt. Vous pouvez le consulter et le signer dans votre espace.',
                    'Avenant à signer',
                    $back,
                    'contract_amendments',
                    $amendmentId
                );
            }
            return redirect()->to('/coffre-fort/' . $documentId . '/telecharger');
        } catch (\Throwable $error) {
            log_message('error', 'Amendment PDF generation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error instanceof \InvalidArgumentException
                ? $error->getMessage()
                : 'Le PDF ne peut pas être généré pour le moment.', false, $back);
        }
    }

    public function createContract()
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/contrats');
        }
        if (! $this->validate($this->contractRules())) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/contrats');
        }
        if (! $this->request->getPost('employee_id')) {
            return $this->failure('Sélectionnez un employé.', true, '/contrats');
        }
        try {
            $data = $this->contractData();
            $employeeId = (int) $this->request->getPost('employee_id');
            $id = (new EmployeeContractService($context->db()))->createContract($employeeId, $context->organizationId(), $context->userId(), $data);
            $context->audit('contract.created', 'contracts', $id);
            return redirect()->to('/contrats/' . $id)->with('success', 'Contrat créé en brouillon. Générez son PDF après vérification des clauses pour ouvrir les signatures.');
        } catch (\Throwable $error) {
            log_message('error', 'Contract creation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error->getMessage(), false, '/contrats');
        }
    }

    public function createVersion(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/contrats/' . $id);
        }
        if (! $this->validate(['content' => 'required|max_length[1000000]', 'change_summary' => 'permit_empty|max_length[5000]'])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/contrats/' . $id);
        }
        try {
            $service = new EmployeeContractService($context->db());
            $versionId = $service->createVersion($id, $context->organizationId(), $context->userId(), (string) $this->request->getPost('content'), $this->nullablePost('change_summary'));
            $context->audit('contract.version.created', 'contract_versions', $versionId);
            return redirect()->to('/contrats/' . $id)->with('success', 'Nouvelle version enregistrée.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/contrats/' . $id);
        }
    }

    public function addClause(int $id, int $versionId)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/contrats/' . $id);
        }
        if (! $this->validate(['title' => 'required|max_length[190]', 'body' => 'required|max_length[65535]', 'clause_code' => 'permit_empty|max_length[60]', 'position' => 'permit_empty|integer', 'is_mandatory' => 'permit_empty|in_list[0,1]', 'legal_reference' => 'permit_empty|max_length[120]'])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/contrats/' . $id);
        }
        try {
            (new EmployeeContractService($context->db()))->addClause($id, $versionId, $context->organizationId(), [
                'clause_code' => $this->nullablePost('clause_code'), 'title' => trim((string) $this->request->getPost('title')),
                'body' => trim((string) $this->request->getPost('body')), 'position' => (int) ($this->request->getPost('position') ?: 0),
                'is_mandatory' => (int) ($this->request->getPost('is_mandatory') ?: 0), 'legal_reference' => $this->nullablePost('legal_reference'),
            ]);
            $context->audit('contract.clause.created', 'contract_versions', $versionId);
            return redirect()->to('/contrats/' . $id)->with('success', 'Clause ajoutée à la version sélectionnée.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/contrats/' . $id);
        }
    }

    public function createAmendment(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/contrats/' . $id);
        }
        if (! $this->validate([
            'change_type' => 'required|in_list[position,salary,group,multiple,other]',
            'effective_date' => 'required|valid_date[Y-m-d]',
            'new_job_title' => 'permit_empty|max_length[150]',
            'new_salary' => 'permit_empty|decimal|greater_than_equal_to[0]',
            'new_category_id' => 'permit_empty|is_natural_no_zero',
            'new_group_id' => 'permit_empty|is_natural_no_zero',
            'reason' => 'required|max_length[5000]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/contrats/' . $id);
        }
        if (! $this->request->getPost('new_job_title') && ! $this->request->getPost('new_salary')
            && ! $this->request->getPost('new_category_id') && ! $this->request->getPost('new_group_id')) {
            return $this->failure('Renseignez au moins une modification pour l’avenant.', true, '/contrats/' . $id);
        }
        try {
            $service = new EmployeeContractService($context->db());
            $contract = $service->contract($id, $context->organizationId());
            $amendmentId = $service->createAmendment($id, $context->organizationId(), [
                'change_type' => $this->request->getPost('change_type'),
                'effective_date' => $this->request->getPost('effective_date'),
                'new_job_title' => $this->nullablePost('new_job_title'),
                'new_salary' => $this->nullablePost('new_salary'),
                'new_category_id' => $this->nullablePost('new_category_id'),
                'new_group_id' => $this->nullablePost('new_group_id'),
                'reason' => trim((string) $this->request->getPost('reason')),
            ]);
            $context->audit('contract.amendment.created', 'contract_amendments', $amendmentId);
            return redirect()->to('/contrats/' . $id)->with('success', 'Avenant créé. Générez son PDF pour le rendre disponible aux signatures.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/contrats/' . $id);
        }
    }

    public function sign(int $id, string $type, string $party)
    {
        $context = new WorkspaceContext();
        $target = '/contrats/' . $id;
        if ($type === 'amendment') {
            $amendmentContract = $context->db()->table('contract_amendments a')->select('c.id')
                ->join('contracts c', 'c.id = a.contract_id')->where('a.id', $id)
                ->where('c.organization_id', $context->organizationId())->get()->getRowArray();
            $target = $amendmentContract ? '/contrats/' . (int) $amendmentContract['id'] : '/contrats';
        }
        if (($party === 'employer' && ! $context->can('contracts.sign'))
            || ($party === 'employee' && $context->employeeId() === null)) {
            return $this->failure('Vous ne disposez pas des droits nécessaires pour cette signature.', false, $target ?: '/contrats');
        }
        if (! $this->validate(['acknowledgement' => 'required|in_list[yes]'])) {
            return $this->failure('Confirmez votre intention de signer.', true, $target ?: '/contrats');
        }
        try {
            (new EmployeeContractService($context->db()))->sign(
                $id, $type, $party, $context->organizationId(), $context->userId(), $context->employeeId(),
                service('request')->getIPAddress(), substr((string) service('request')->getUserAgent(), 0, 255)
            );
            $context->audit($type . '.signed.' . $party, $type === 'contract' ? 'contracts' : 'contract_amendments', $id);
            if ($party === 'employer') {
                $employeeId = $type === 'contract'
                    ? (int) (new EmployeeContractService($context->db()))->contract($id, $context->organizationId())['employee_id']
                    : (int) $context->db()->table('contract_amendments a')->select('c.employee_id')
                        ->join('contracts c', 'c.id = a.contract_id')->where('a.id', $id)
                        ->where('c.organization_id', $context->organizationId())->get()->getRow('employee_id');
                $this->notifyEmployee($context, $employeeId, $type . '.signature.updated', 'Une signature a été enregistrée sur votre ' . ($type === 'contract' ? 'contrat.' : 'avenant.'), 'Signature enregistrée', $target, $type, $id);
            } else {
                $this->notifyApprovers($context, $type . '.signature.updated', 'Une signature salariée a été enregistrée. Vérifiez la progression du document.', 'Signature enregistrée', $target, $type, $id);
            }
            return redirect()->to($target ?: '/contrats')->with('success', 'Signature horodatée et empreinte enregistrées. Cela ne constitue pas une attestation de suffisance juridique.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, $target ?: '/contrats');
        }
    }

    public function classification(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/employes/' . $id);
        }
        if (! $this->validate([
            'category_id' => 'required|is_natural_no_zero', 'group_id' => 'required|is_natural_no_zero',
            'effective_date' => 'required|valid_date[Y-m-d]', 'status' => 'required|in_list[estimated,validated,confirmed]',
            'source' => 'required|in_list[hiring]',
            'contract_id' => 'permit_empty|is_natural_no_zero',
            'collective_agreement_id' => 'permit_empty|is_natural_no_zero',
            'questionnaire_answers' => 'permit_empty|max_length[5000]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/employes/' . $id);
        }
        try {
            $answers = trim((string) $this->request->getPost('questionnaire_answers'));
            if ($answers !== '' && ! is_array(json_decode($answers, true))) {
                return $this->failure('Les réponses au questionnaire doivent être un objet JSON valide.', true, '/employes/' . $id);
            }
            $classificationId = (new EmployeeContractService($context->db()))->classify($id, $context->organizationId(), $context->userId(), [
                'category_id' => (int) $this->request->getPost('category_id'),
                'group_id' => (int) $this->request->getPost('group_id'),
                'effective_date' => $this->request->getPost('effective_date'),
                'status' => $this->request->getPost('status'),
                'source' => $this->request->getPost('source'),
                'contract_id' => $this->request->getPost('contract_id'),
                'collective_agreement_id' => $this->request->getPost('collective_agreement_id'),
                'questionnaire_answers' => $answers === '' ? null : json_decode($answers, true, 512, JSON_THROW_ON_ERROR),
            ]);
            $context->audit('employee.classification.created', 'employee_classifications', $classificationId);
            return redirect()->to('/employes/' . $id)->with('success', 'Historique de classification ajouté.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/employes/' . $id);
        }
    }

    public function groupAtDate(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.view') && $context->employeeId() !== $id) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $date = trim((string) $this->request->getGet('date'));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! strtotime($date) || date('Y-m-d', strtotime($date)) !== $date) {
            return redirect()->to('/employes/' . $id)->with('error', 'Date de consultation invalide.');
        }
        try {
            $result = (new EmployeeContractService($context->db()))->getGroupAtDate($id, $context->organizationId(), $date);
            return $this->response->setJSON($result);
        } catch (\Throwable $error) {
            return $this->response->setStatusCode(404)->setJSON(['error' => $error->getMessage()]);
        }
    }

    public function salary(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/employes/' . $id);
        }
        if (! $this->validate([
            'base_salary' => 'required|decimal|greater_than_equal_to[0]',
            'allowances' => 'permit_empty|decimal|greater_than_equal_to[0]',
            'effective_date' => 'required|valid_date[Y-m-d]',
            'contract_id' => 'permit_empty|is_natural_no_zero', 'reason' => 'required|max_length[190]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/employes/' . $id);
        }
        try {
            $salaryId = (new EmployeeContractService($context->db()))->addSalary($id, $context->organizationId(), $context->userId(), [
                'base_salary' => $this->request->getPost('base_salary'),
                'allowances' => $this->request->getPost('allowances'),
                'effective_date' => $this->request->getPost('effective_date'),
                'contract_id' => $this->request->getPost('contract_id'),
                'reason' => trim((string) $this->request->getPost('reason')),
            ]);
            $context->audit('employee.salary.created', 'salary_records', $salaryId);
            return redirect()->to('/employes/' . $id)->with('success', 'Historique salarial enregistré.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/employes/' . $id);
        }
    }

    public function overtime(int $id)
    {
        $context = new WorkspaceContext();
        if ($context->employeeId() !== $id && ! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/employes/' . $id);
        }
        if (! $this->validate([
            'work_date' => 'required|valid_date[Y-m-d]', 'hours' => 'required|decimal|greater_than[0]|less_than_equal_to[24]',
            'overtime_type' => 'required|in_list[overtime,night,sunday,holiday]',
            'rate_percent' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[1000]',
            'notes' => 'permit_empty|max_length[5000]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/employes/' . $id);
        }
        try {
            $overtimeId = (new EmployeeContractService($context->db()))->requestOvertime($id, $context->organizationId(), [
                'work_date' => $this->request->getPost('work_date'), 'hours' => $this->request->getPost('hours'),
                'overtime_type' => $this->request->getPost('overtime_type'), 'rate_percent' => $this->request->getPost('rate_percent'),
                'notes' => $this->nullablePost('notes'),
            ]);
            $context->audit('overtime.requested', 'overtime_records', $overtimeId);
            $this->notifyApprovers($context, 'overtime.pending', 'Une demande d’heures supplémentaires attend votre décision.', 'Heures supplémentaires à valider', '/employes/' . $id, 'overtime_records', $overtimeId);
            return redirect()->to('/employes/' . $id)->with('success', 'Demande d’heures supplémentaires enregistrée.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/employes/' . $id);
        }
    }

    public function overtimeDecision(int $employeeId, int $overtimeId)
    {
        $context = new WorkspaceContext();
        if (! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, '/employes/' . $employeeId);
        }
        if (! $this->validate(['decision' => 'required|in_list[approved,rejected]', 'notes' => 'permit_empty|max_length[5000]'])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true, '/employes/' . $employeeId);
        }
        try {
            $data = (string) $this->request->getPost('decision');
            (new EmployeeContractService($context->db()))->decideOvertime(
                $overtimeId, $context->organizationId(), $context->userId(), $data, $this->nullablePost('notes'), $employeeId
            );
            $context->audit('overtime.' . $data, 'overtime_records', $overtimeId);
            $this->notifyEmployee($context, $employeeId, 'overtime.' . $data, 'Votre demande d’heures supplémentaires a été traitée.', 'Décision sur les heures supplémentaires', '/employes/' . $employeeId, 'overtime_records', $overtimeId);
            return redirect()->to('/employes/' . $employeeId)->with('success', $data === 'approved' ? 'Heures supplémentaires approuvées.' : 'Demande refusée.');
        } catch (\Throwable $error) {
            return $this->failure($error->getMessage(), false, '/employes/' . $employeeId);
        }
    }

    private function employeeRules(bool $creating = true): array
    {
        $rules = [
            'first_name' => 'required|max_length[100]', 'last_name' => 'required|max_length[100]',
            'email' => 'permit_empty|valid_email|max_length[190]', 'phone' => 'permit_empty|max_length[40]',
            'birth_date' => 'permit_empty|valid_date[Y-m-d]', 'address' => 'permit_empty|max_length[5000]',
            'job_title' => 'permit_empty|max_length[150]', 'department' => 'permit_empty|max_length[120]',
            'hire_date' => 'required|valid_date[Y-m-d]', 'status' => 'required|in_list[active,on_leave,resigned,terminated]',
            'manager_id' => 'permit_empty|is_natural_no_zero',
        ];
        if ($creating) {
            $rules['matricule'] = 'required|max_length[30]';
        }
        return $rules;
    }

    private function employeeData(bool $creating = true): array
    {
        $fields = ['first_name', 'last_name', 'email', 'phone', 'birth_date', 'address', 'job_title', 'department', 'hire_date', 'status'];
        if ($creating) {
            $fields[] = 'matricule';
        }
        $data = [];
        foreach ($fields as $field) {
            $value = trim((string) $this->request->getPost($field));
            $data[$field] = $value === '' ? null : $value;
        }
        if ($creating) {
            $data['matricule'] = trim((string) $this->request->getPost('matricule'));
        }
        return $data;
    }

    private function contractRules(): array
    {
        return [
            'employee_id' => 'permit_empty|is_natural_no_zero',
            'contract_type_id' => 'required|is_natural_no_zero',
            'reference' => 'required|max_length[60]',
            'start_date' => 'required|valid_date[Y-m-d]',
            'end_date' => 'permit_empty|valid_date[Y-m-d]',
            'trial_end_date' => 'permit_empty|valid_date[Y-m-d]',
            'job_title' => 'permit_empty|max_length[150]',
            'category_id' => 'permit_empty|is_natural_no_zero',
            'group_id' => 'permit_empty|is_natural_no_zero',
            'base_salary' => 'required|decimal|greater_than_equal_to[0]',
            'weekly_hours' => 'permit_empty|decimal|greater_than[0]|less_than_equal_to[168]',
            'version_content' => 'permit_empty|max_length[1000000]',
        ];
    }

    private function contractData(): array
    {
        return [
            'contract_type_id' => (int) $this->request->getPost('contract_type_id'),
            'reference' => trim((string) $this->request->getPost('reference')),
            'start_date' => trim((string) $this->request->getPost('start_date')),
            'end_date' => $this->nullablePost('end_date'),
            'trial_end_date' => $this->nullablePost('trial_end_date'),
            'job_title' => $this->nullablePost('job_title'),
            'category_id' => $this->request->getPost('category_id') ?: null,
            'group_id' => $this->request->getPost('group_id') ?: null,
            'base_salary' => $this->request->getPost('base_salary'),
            'weekly_hours' => $this->request->getPost('weekly_hours') ?: 40,
            'version_content' => $this->nullablePost('version_content'),
        ];
    }

    private function nullablePost(string $name): ?string
    {
        $value = trim((string) $this->request->getPost($name));
        return $value === '' ? null : $value;
    }

    private function failure(string $message, bool $withInput = false, ?string $url = null)
    {
        $redirect = redirect()->to($url ?? previous_url() ?? '/tableau-de-bord')->with('error', $message);
        return $withInput ? $redirect->withInput() : $redirect;
    }

    private function notifyEmployee(WorkspaceContext $context, int $employeeId, string $type, string $message, string $title, string $link, string $relatedType, int $relatedId): void
    {
        $employee = $context->db()->table('employees')->where('id', $employeeId)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (empty($employee['user_id'])) {
            return;
        }
        try {
            (new NotificationService($context->db()))->notify(
                (int) $employee['user_id'], $type, $message, $context->organizationId(),
                $title, site_url(ltrim($link, '/')), $relatedType, $relatedId
            );
        } catch (\Throwable $error) {
            log_message('warning', 'Employee alert failed: {message}', ['message' => $error->getMessage()]);
        }
    }

    private function notifyApprovers(WorkspaceContext $context, string $type, string $message, string $title, string $link, string $relatedType, int $relatedId): void
    {
        $users = $context->db()->table('user_roles ur')->select('ur.user_id')
            ->join('roles r', 'r.id = ur.role_id')
            ->whereIn('r.code', ['admin', 'rh'])
            ->groupStart()->where('ur.organization_id', $context->organizationId())->orWhere('ur.organization_id', null)->groupEnd()
            ->get()->getResultArray();
        $notifier = new NotificationService($context->db());
        foreach (array_unique(array_column($users, 'user_id')) as $userId) {
            if ((int) $userId === $context->userId()) {
                continue;
            }
            try {
                $notifier->notify((int) $userId, $type, $message, $context->organizationId(), $title, site_url(ltrim($link, '/')), $relatedType, $relatedId);
            } catch (\Throwable $error) {
                log_message('warning', 'Approver alert failed: {message}', ['message' => $error->getMessage()]);
            }
        }
    }
}
