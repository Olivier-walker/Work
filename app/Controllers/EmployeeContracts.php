<?php

namespace App\Controllers;

use App\Libraries\EmployeeContractService;
use App\Libraries\NotificationService;
use App\Libraries\WorkspaceContext;

class EmployeeContracts extends BaseController
{
    public function employees()
    {
        $context = new WorkspaceContext();
        \App\Libraries\StatusSync::run($context);
        $employeeId = $context->employeeId();
        if (! $context->can('employees.view') && ! $employeeId) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $rows = (new EmployeeContractService($context->db()))->employees($context->organizationId());
        if (! $context->can('employees.view')) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['id'] === $employeeId));
        }

        $service = new EmployeeContractService($context->db());
        $canHire = $context->can('employees.manage') && $context->can('contracts.manage');

        return view('employees/index', [
            'title' => 'Employés',
            'employees' => $rows,
            'canManage' => $context->can('employees.manage'),
            'canHire' => $canHire,
            'contractTypes' => $canHire ? $service->contractTypes() : [],
            'categories' => $canHire ? $service->categories() : [],
            'groups' => $canHire ? $service->groups() : [],
        ]);
    }

    public function employee(int $id)
    {
        $context = new WorkspaceContext();
        \App\Libraries\StatusSync::run($context);
        $canManage = $context->can('employees.manage');
        if (! $context->can('employees.view') && $context->employeeId() !== $id) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        try {
            $service = new EmployeeContractService($context->db());
            $employee = $service->employee($id, $context->organizationId());
            return view('employees/show', [
                'title' => 'Dossier salarié — ' . $employee['first_name'] . ' ' . $employee['last_name'],
                'employee' => $employee,
                'context' => $service->employeeContext($id, $context->organizationId()),
                'canManage' => $canManage,
                'canManageContracts' => $context->can('contracts.manage'),
                'canSign' => $context->can('contracts.sign') || $context->employeeId() === $id,
                'canApproveOvertime' => $context->can('contracts.manage'),
                'categories' => $service->categories(),
                'groups' => $service->groups(),
                'contractTypes' => $service->contractTypes(),
            ]);
        } catch (\Throwable $error) {
            return redirect()->to('/employes')->with('error', $error->getMessage());
        }
    }

    public function saveEmployee()
    {
        $context = new WorkspaceContext();
        if (! $context->can('employees.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        $withContract = (int) $this->request->getPost('contract_type_id') > 0;
        if ($withContract && ! $context->can('contracts.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires pour créer le contrat.');
        }
        $rules = $this->employeeRules();
        if ($withContract) {
            // L'embauche se fait dans la même saisie : le contrat commence à la date d'embauche.
            $rules += [
                'contract_type_id' => 'required|is_natural_no_zero', 'end_date' => 'permit_empty|valid_date[Y-m-d]',
                'trial_end_date' => 'permit_empty|valid_date[Y-m-d]', 'category_id' => 'permit_empty|is_natural_no_zero',
                'group_id' => 'permit_empty|is_natural_no_zero', 'base_salary' => 'required|decimal|greater_than_equal_to[0]',
                'weekly_hours' => 'permit_empty|decimal|greater_than[0]|less_than_equal_to[168]',
            ];
        }
        if (! $this->validate($rules)) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true);
        }
        if ($withContract && (($this->request->getPost('category_id') ? 1 : 0) !== ($this->request->getPost('group_id') ? 1 : 0))) {
            return $this->failure('Choisissez la catégorie et le groupe ensemble, ou aucun des deux.', true);
        }
        if ($withContract) {
            try {
                $this->contractData(trim((string) $this->request->getPost('hire_date')));
            } catch (\InvalidArgumentException $error) {
                return $this->failure($error->getMessage(), true);
            }
        }
        try {
            $service = new EmployeeContractService($context->db());
            $id = $service->createEmployee($context->organizationId(), $this->employeeData());
            $context->audit('employee.created', 'employees', $id);
        } catch (\Throwable $error) {
            log_message('error', 'Employee creation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure('Création impossible. Vérifiez le matricule (déjà utilisé ?) et les données saisies.', true);
        }
        if (! $withContract) {
            return redirect()->to('/employes/' . $id)->with('success', 'Fiche salarié créée. Complétez le dossier d’embauche depuis cette fiche.');
        }
        try {
            $data = $this->contractData(trim((string) $this->request->getPost('hire_date')));
            if ($data['reference'] === '') {
                $data['reference'] = 'CT-' . substr($data['start_date'], 0, 4) . '-' . trim((string) $this->request->getPost('matricule'));
            }
            if (! $data['job_title']) {
                $data['job_title'] = $this->nullablePost('job_title');
            }
            $contractId = $service->onboard($id, $context->organizationId(), $context->userId(), $data);
            $context->audit('employee.onboarded', 'contracts', $contractId);
            return redirect()->to('/contrats/' . $contractId)->with('success', 'Salarié créé avec son contrat brouillon, son salaire et son groupe. Le contrat est à signer par les deux parties.');
        } catch (\Throwable $error) {
            log_message('error', 'Onboarding at creation failed: {message}', ['message' => $error->getMessage()]);
            return redirect()->to('/employes/' . $id)->with('error', 'La fiche est créée, mais le contrat n’a pas pu l’être : ' . $error->getMessage() . ' Complétez le dossier d’embauche ci-dessous.');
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
            $this->notifyEmployee($context, $id, 'contract.signature.requested', 'Un contrat vous attend pour signature.', 'Contrat à signer', '/contrats/' . $contractId, 'contract', $contractId);
            return redirect()->to('/contrats/' . $contractId)->with('success', 'Dossier d’embauche créé avec un contrat brouillon.');
        } catch (\Throwable $error) {
            log_message('error', 'Onboarding failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error->getMessage(), false, '/employes/' . $id);
        }
    }

    /** Crée le compte de connexion d'un salarié (rôle Employé) et le lie à sa fiche. */
    public function createAccess(int $id)
    {
        $context = new WorkspaceContext();
        $back = '/employes/' . $id;
        if (! $context->can('employees.manage')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.', false, $back);
        }
        $db = $context->db();
        $employee = $db->table('employees')->where('id', $id)->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $employee) {
            return $this->failure('Employé introuvable dans cette organisation.', false, '/employes');
        }
        if (! empty($employee['user_id'])) {
            return $this->failure('Ce salarié a déjà un compte de connexion.', false, $back);
        }
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            return $this->failure('Adresse e-mail invalide.', true, $back);
        }
        if (strlen($password) < 12 || strlen($password) > 128) {
            return $this->failure('Le mot de passe temporaire doit comporter entre 12 et 128 caractères.', true, $back);
        }
        if ($db->table('users')->where('email', $email)->countAllResults()) {
            return $this->failure('Cette adresse e-mail est déjà utilisée par un compte.', true, $back);
        }
        $role = $db->table('roles')->where('code', 'employee')->get()->getRowArray();
        if (! $role) {
            return $this->failure('Le rôle « Employé » n’est pas initialisé (lancer le seeder de référence).', false, $back);
        }
        $now = date('Y-m-d H:i:s');
        $db->transStart();
        $db->table('users')->insert([
            'name' => trim($employee['first_name'] . ' ' . $employee['last_name']), 'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'locale' => 'fr', 'is_active' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $userId = (int) $db->insertID();
        $db->table('organization_users')->insert([
            'organization_id' => $context->organizationId(), 'user_id' => $userId, 'position_title' => $employee['job_title'],
            'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $db->table('user_roles')->insert(['user_id' => $userId, 'role_id' => $role['id'], 'organization_id' => $context->organizationId(), 'created_at' => $now]);
        $db->table('employees')->where('id', $id)->update(['user_id' => $userId, 'updated_at' => $now]);
        $db->transComplete();
        if (! $db->transStatus()) {
            return $this->failure('Le compte n’a pas pu être créé.', false, $back);
        }
        $context->audit('employee.access.created', 'employees', $id);
        return redirect()->to($back)->with('success', 'Compte créé : le salarié peut se connecter avec cet e-mail et le mot de passe temporaire.');
    }

    public function contracts()
    {
        $context = new WorkspaceContext();
        \App\Libraries\StatusSync::run($context);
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
        \App\Libraries\StatusSync::run($context);
        if (! $context->can('contracts.view') && ! $context->employeeId()) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        try {
            $service = new EmployeeContractService($context->db());
            $contract = $service->contract($id, $context->organizationId());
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
            $this->notifyEmployee($context, $employeeId, 'contract.signature.requested', 'Un contrat vous attend pour signature.', 'Contrat à signer', '/contrats/' . $id, 'contract', $id);
            return redirect()->to('/contrats/' . $id)->with('success', 'Contrat créé en brouillon.');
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
            $this->notifyEmployee($context, (int) $contract['employee_id'], 'amendment.signature.requested', 'Un avenant vous attend pour signature.', 'Avenant à signer', '/contrats/' . $id, 'contract_amendments', $amendmentId);
            return redirect()->to('/contrats/' . $id)->with('success', 'Avenant créé, en attente des signatures.');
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
            $visible = \App\Libraries\SignatureImage::fromRequest($this->request);
            (new EmployeeContractService($context->db()))->sign(
                $id, $type, $party, $context->organizationId(), $context->userId(), $context->employeeId(),
                service('request')->getIPAddress(), substr((string) service('request')->getUserAgent(), 0, 255),
                $visible['name'], $visible['image']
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
        if ($this->request->getPost('source') === 'amendment') {
            return $this->failure('Un changement de groupe passe par un avenant signé : ouvrez le contrat et créez l’avenant.', true, '/employes/' . $id);
        }
        if (! $this->validate([
            'category_id' => 'required|is_natural_no_zero', 'group_id' => 'required|is_natural_no_zero',
            'effective_date' => 'required|valid_date[Y-m-d]', 'status' => 'required|in_list[estimated,validated,confirmed]',
            'source' => 'required|in_list[hiring,questionnaire,dispute_decision]',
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
            'hire_date' => 'required|valid_date[Y-m-d]',
            'manager_id' => 'permit_empty|is_natural_no_zero',
        ];
        if ($creating) {
            $rules['matricule'] = 'required|max_length[30]';
        }
        return $rules;
    }

    private function employeeData(bool $creating = true): array
    {
        $fields = ['first_name', 'last_name', 'email', 'phone', 'birth_date', 'address', 'job_title', 'department', 'hire_date'];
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
            $data['status'] = 'active'; // le statut évolue ensuite automatiquement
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

    private function contractData(?string $startOverride = null): array
    {
        $typeId = (int) $this->request->getPost('contract_type_id');
        $type = db_connect()->table('contract_types')->where('id', $typeId)->get()->getRowArray();
        if (! $type) {
            throw new \InvalidArgumentException('Type de contrat inconnu.');
        }
        $start = $startOverride ?? trim((string) $this->request->getPost('start_date'));
        $end = $this->nullablePost('end_date');
        if ((int) $type['is_fixed_term'] === 1) {
            if ($end === null) {
                throw new \InvalidArgumentException('La date de fin est obligatoire pour un contrat à durée déterminée (' . $type['label'] . ').');
            }
            if ($start !== '' && $end <= $start) {
                throw new \InvalidArgumentException('La date de fin doit être postérieure à la date de début.');
            }
        } else {
            $end = null; // contrat à durée indéterminée : pas de date de fin
        }

        return [
            'contract_type_id' => $typeId,
            'reference' => trim((string) $this->request->getPost('reference')),
            'start_date' => $start,
            'end_date' => $end,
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
