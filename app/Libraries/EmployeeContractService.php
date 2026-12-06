<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class EmployeeContractService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function employees(int $organizationId): array
    {
        return $this->db->table('employees')
            ->where('organization_id', $organizationId)
            ->orderBy('last_name')->orderBy('first_name')
            ->get()->getResultArray();
    }

    public function employee(int $employeeId, int $organizationId): array
    {
        $employee = $this->db->table('employees e')
            ->select('e.*, m.first_name AS manager_first_name, m.last_name AS manager_last_name')
            ->join('employees m', 'm.id = e.manager_id', 'left')
            ->where('e.id', $employeeId)->where('e.organization_id', $organizationId)
            ->get()->getRowArray();
        if (! $employee) {
            throw new \InvalidArgumentException('Employé introuvable dans cette organisation.');
        }

        $employee['contracts'] = $this->db->table('contracts c')
            ->select('c.*, ct.label AS contract_type_label')
            ->join('contract_types ct', 'ct.id = c.contract_type_id')
            ->where('c.employee_id', $employeeId)->where('c.organization_id', $organizationId)
            ->orderBy('c.start_date', 'DESC')->get()->getResultArray();
        foreach ($employee['contracts'] as &$contract) {
            $contract = $this->applyCurrentTerms($contract);
        }
        unset($contract);
        $employee['salaries'] = $this->db->table('salary_records')
            ->where('employee_id', $employeeId)->orderBy('effective_date', 'DESC')->get()->getResultArray();
        $employee['classifications'] = $this->db->table('employee_classifications ec')
            ->select('ec.*, pc.label AS category_label, cg.label AS group_label, cg.group_number')
            ->join('professional_categories pc', 'pc.id = ec.category_id')
            ->join('category_groups cg', 'cg.id = ec.group_id')
            ->where('ec.employee_id', $employeeId)
            ->orderBy('ec.effective_date', 'DESC')->orderBy('ec.id', 'DESC')->get()->getResultArray();
        $employee['overtime'] = $this->db->table('overtime_records')
            ->where('employee_id', $employeeId)->orderBy('work_date', 'DESC')->limit(30)->get()->getResultArray();

        return $employee;
    }

    public function contracts(int $organizationId, ?int $employeeId = null): array
    {
        $query = $this->db->table('contracts c')
            ->select('c.*, e.first_name, e.last_name, e.matricule, ct.label AS contract_type_label')
            ->join('employees e', 'e.id = c.employee_id')
            ->join('contract_types ct', 'ct.id = c.contract_type_id')
            ->where('c.organization_id', $organizationId)
            ->orderBy('c.start_date', 'DESC');
        if ($employeeId !== null) {
            $query->where('c.employee_id', $employeeId);
        }
        $contracts = $query->get()->getResultArray();
        foreach ($contracts as &$contract) {
            $contract = $this->applyCurrentTerms($contract);
        }
        unset($contract);
        return $contracts;
    }

    public function contract(int $contractId, int $organizationId): array
    {
        $contract = $this->db->table('contracts c')
            ->select('c.*, e.first_name, e.last_name, e.matricule, e.user_id AS employee_user_id, ct.label AS contract_type_label, pc.label AS category_label, cg.label AS group_label, cg.group_number')
            ->join('employees e', 'e.id = c.employee_id')
            ->join('contract_types ct', 'ct.id = c.contract_type_id')
            ->join('professional_categories pc', 'pc.id = c.category_id', 'left')
            ->join('category_groups cg', 'cg.id = c.group_id', 'left')
            ->where('c.id', $contractId)->where('c.organization_id', $organizationId)
            ->get()->getRowArray();
        if (! $contract) {
            throw new \InvalidArgumentException('Contrat introuvable dans cette organisation.');
        }
        $contract = $this->applyCurrentTerms($contract);

        $contract['versions'] = $this->db->table('contract_versions')
            ->where('contract_id', $contractId)->orderBy('version_number', 'DESC')->get()->getResultArray();
        $contract['clauses'] = [];
        if (! empty($contract['current_version_id'])) {
            $contract['clauses'] = $this->db->table('contract_clauses')
                ->where('contract_version_id', $contract['current_version_id'])->orderBy('position')
                ->get()->getResultArray();
        }
        $contract['amendments'] = $this->db->table('contract_amendments')
            ->where('contract_id', $contractId)->orderBy('amendment_number', 'DESC')->get()->getResultArray();
        foreach ($contract['amendments'] as &$amendment) {
            $amendment['signatures'] = $this->db->table('amendment_signatures')
                ->where('amendment_id', $amendment['id'])->get()->getResultArray();
        }
        unset($amendment);
        $contract['signatures'] = $this->db->table('electronic_signatures')
            ->where('signable_type', 'contract')->where('signable_id', $contractId)
            ->orderBy('signed_at')->get()->getResultArray();
        return $contract;
    }

    public function categories(): array
    {
        return $this->db->table('professional_categories')->orderBy('sort_order')->orderBy('label')->get()->getResultArray();
    }

    public function groups(?int $categoryId = null): array
    {
        $query = $this->db->table('category_groups')->orderBy('category_id')->orderBy('group_number');
        if ($categoryId !== null && $categoryId > 0) {
            $query->where('category_id', $categoryId);
        }
        return $query->get()->getResultArray();
    }

    public function contractTypes(): array
    {
        return $this->db->table('contract_types')->orderBy('label')->get()->getResultArray();
    }

    public function createEmployee(int $organizationId, array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $data['organization_id'] = $organizationId;
        $data['created_at'] = $now;
        $data['updated_at'] = $now;
        $this->db->table('employees')->insert($data);
        return (int) $this->db->insertID();
    }

    public function updateEmployee(int $employeeId, int $organizationId, array $data): void
    {
        $this->requireEmployee($employeeId, $organizationId);
        $data['updated_at'] = date('Y-m-d H:i:s');
        $this->db->table('employees')->where('id', $employeeId)->where('organization_id', $organizationId)->update($data);
    }

    public function onboard(int $employeeId, int $organizationId, int $userId, array $data): int
    {
        $this->requireEmployee($employeeId, $organizationId);
        $this->begin();
        try {
            $contractId = $this->createContractRow($employeeId, $organizationId, $data);
            $versionId = $this->createVersionRow($contractId, $userId, $data['version_content'] ?? null, 'Version initiale');
            $this->db->table('contracts')->where('id', $contractId)->update(['current_version_id' => $versionId]);
            $this->db->table('salary_records')->insert([
                'employee_id' => $employeeId, 'contract_id' => $contractId, 'base_salary' => $data['base_salary'],
                'allowances' => 0, 'effective_date' => $data['start_date'], 'reason' => 'Embauche',
                'created_by' => $userId, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (! empty($data['category_id']) && ! empty($data['group_id'])) {
                $this->db->table('employee_classifications')->insert([
                    'employee_id' => $employeeId, 'contract_id' => $contractId,
                    'category_id' => $data['category_id'], 'group_id' => $data['group_id'],
                    'effective_date' => $data['start_date'], 'status' => 'estimated', 'source' => 'hiring',
                    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->commit();
            return $contractId;
        } catch (\Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    public function createContract(int $employeeId, int $organizationId, int $userId, array $data): int
    {
        $this->requireEmployee($employeeId, $organizationId);
        $this->begin();
        try {
            $contractId = $this->createContractRow($employeeId, $organizationId, $data);
            $versionId = $this->createVersionRow($contractId, $userId, $data['version_content'] ?? null, 'Création du contrat');
            $this->db->table('contracts')->where('id', $contractId)->update(['current_version_id' => $versionId]);
            $this->db->table('salary_records')->insert([
                'employee_id' => $employeeId, 'contract_id' => $contractId, 'base_salary' => $data['base_salary'],
                'allowances' => 0, 'effective_date' => $data['start_date'], 'reason' => 'Création du contrat',
                'created_by' => $userId, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (! empty($data['category_id']) && ! empty($data['group_id'])) {
                $this->db->table('employee_classifications')->insert([
                    'employee_id' => $employeeId, 'contract_id' => $contractId,
                    'category_id' => $data['category_id'], 'group_id' => $data['group_id'],
                    'effective_date' => $data['start_date'], 'status' => 'estimated', 'source' => 'hiring',
                    'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            $this->commit();
            return $contractId;
        } catch (\Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    public function createVersion(int $contractId, int $organizationId, int $userId, string $content, ?string $summary): int
    {
        $this->contract($contractId, $organizationId);
        $this->begin();
        try {
            if ($this->db->table('electronic_signatures')->where('signable_type', 'contract')
                ->where('signable_id', $contractId)->countAllResults()) {
                throw new \InvalidArgumentException('Le contrat a déjà été signé. Utilisez un avenant pour modifier ses termes.');
            }
            $versionId = $this->createVersionRow($contractId, $userId, $content, $summary);
            $this->db->table('contracts')->where('id', $contractId)->where('organization_id', $organizationId)
                ->update(['current_version_id' => $versionId, 'updated_at' => date('Y-m-d H:i:s')]);
            $this->commit();
            return $versionId;
        } catch (\Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    public function addClause(int $contractId, int $versionId, int $organizationId, array $clause): void
    {
        $contract = $this->contract($contractId, $organizationId);
        $version = $this->db->table('contract_versions')->where('id', $versionId)->where('contract_id', $contractId)->get()->getRowArray();
        if (! $version) {
            throw new \InvalidArgumentException('Version de contrat introuvable.');
        }
        if ((int) ($contract['current_version_id'] ?? 0) !== $versionId) {
            throw new \InvalidArgumentException('Les clauses ne peuvent être ajoutées qu’à la version courante.');
        }
        if (! empty($version['pdf_document_id'])) {
            throw new \InvalidArgumentException('Cette version possède déjà un PDF immuable. Créez une nouvelle version pour ajouter ou modifier des clauses.');
        }
        $clause['contract_version_id'] = $versionId;
        $clause['created_at'] = date('Y-m-d H:i:s');
        $clause['updated_at'] = date('Y-m-d H:i:s');
        $this->db->table('contract_clauses')->insert($clause);
    }

    public function createAmendment(int $contractId, int $organizationId, array $data): int
    {
        $contract = $this->contract($contractId, $organizationId);
        $number = (int) $this->db->table('contract_amendments')->selectMax('amendment_number', 'max_number')
            ->where('contract_id', $contractId)->get()->getRow('max_number');
        $effectiveTerms = $this->contractTermsAtDate($contractId, $organizationId, $data['effective_date']);
        $new = [
            'job_title' => $data['new_job_title'] ?: $effectiveTerms['job_title'],
            'salary' => $data['new_salary'] !== null ? (float) $data['new_salary'] : (float) $effectiveTerms['base_salary'],
            'category_id' => $data['new_category_id'] ?: $effectiveTerms['category_id'],
            'group_id' => $data['new_group_id'] ?: $effectiveTerms['group_id'],
        ];
        if (($data['new_category_id'] || $data['new_group_id']) && (! $new['category_id'] || ! $new['group_id'])) {
            throw new \InvalidArgumentException('Une classification nécessite une catégorie et un groupe.');
        }
        if ($new['category_id'] && $new['group_id']) {
            $this->assertGroupBelongsToCategory((int) $new['group_id'], (int) $new['category_id']);
        }
        $this->db->table('contract_amendments')->insert([
            'contract_id' => $contractId,
            'amendment_number' => $number + 1,
            'change_type' => $data['change_type'],
            'effective_date' => $data['effective_date'],
            'new_job_title' => $data['new_job_title'],
            'new_salary' => $data['new_salary'],
            'new_category_id' => $data['new_category_id'],
            'new_group_id' => $data['new_group_id'],
            'old_values' => json_encode(['job_title' => $effectiveTerms['job_title'], 'salary' => $effectiveTerms['base_salary'], 'category_id' => $effectiveTerms['category_id'], 'group_id' => $effectiveTerms['group_id']], JSON_THROW_ON_ERROR),
            'new_values' => json_encode($new, JSON_THROW_ON_ERROR),
            'reason' => $data['reason'],
            'status' => 'pending_signature',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return (int) $this->db->insertID();
    }

    public function sign(int $signableId, string $type, string $party, int $organizationId, int $userId, ?int $employeeId, ?string $ip, ?string $agent): void
    {
        if (! in_array($type, ['contract', 'amendment', 'termination_document', 'leave_confirmation'], true)
            || ! in_array($party, ['employer', 'employee'], true)
            || ($type === 'leave_confirmation' && $party !== 'employee')) {
            throw new \InvalidArgumentException('Type de signature non valide.');
        }
        $signerRole = $party;
        $signingDocumentId = null;
        if ($type === 'contract') {
            $contract = $this->contract($signableId, $organizationId);
            $targetEmployeeId = (int) $contract['employee_id'];
            $version = $this->db->table('contract_versions')->where('id', $contract['current_version_id'] ?? 0)
                ->where('contract_id', $signableId)->get()->getRowArray();
            $signingDocumentId = (int) ($version['pdf_document_id'] ?? 0);
            if ($signingDocumentId < 1) {
                throw new \InvalidArgumentException('Générez le PDF de la version courante avant toute signature.');
            }
        } elseif ($type === 'amendment') {
            $targetEmployeeId = $this->amendmentEmployee($signableId, $organizationId);
            $amendmentDocument = $this->db->table('contract_amendments a')
                ->select('a.document_id')->join('contracts c', 'c.id = a.contract_id')
                ->where('a.id', $signableId)->where('c.organization_id', $organizationId)
                ->get()->getRowArray();
            $signingDocumentId = (int) ($amendmentDocument['document_id'] ?? 0);
            if ($signingDocumentId < 1) {
                throw new \InvalidArgumentException('Générez le PDF de l’avenant avant toute signature.');
            }
        } elseif ($type === 'termination_document') {
            $document = $this->db->table('termination_documents td')
                ->select('ct.employee_id, td.status, td.signature_requested_at, td.document_id')
                ->join('contract_terminations ct', 'ct.id = td.termination_id')
                ->where('td.id', $signableId)->where('ct.organization_id', $organizationId)
                ->get()->getRowArray();
            if (! $document || $document['status'] !== 'awaiting_signature'
                || empty($document['signature_requested_at']) || empty($document['document_id'])) {
                throw new \InvalidArgumentException('Ce document de fin de contrat n’est pas prêt à être signé.');
            }
            $targetEmployeeId = (int) $document['employee_id'];
            $signingDocumentId = (int) $document['document_id'];
        } else {
            $confirmation = $this->db->table('leave_confirmations lc')
                ->select('lc.employee_id, lc.status, lr.status AS leave_status')
                ->join('leave_requests lr', 'lr.id = lc.leave_request_id')
                ->where('lc.id', $signableId)->where('lc.organization_id', $organizationId)
                ->get()->getRowArray();
            if (! $confirmation || $confirmation['status'] !== 'pending_signature'
                || $confirmation['leave_status'] !== 'approved') {
                throw new \InvalidArgumentException('Cette confirmation de congé n’est pas disponible pour signature.');
            }
            $targetEmployeeId = (int) $confirmation['employee_id'];
        }
        if ($party === 'employee') {
            if (! $employeeId) {
                throw new \InvalidArgumentException('Aucun dossier salarié n’est lié à votre compte.');
            }
            if ($targetEmployeeId !== $employeeId) {
                throw new \InvalidArgumentException('Ce document ne concerne pas votre dossier salarié.');
            }
        }
        $target = $this->requireEmployee($targetEmployeeId, $organizationId);
        if ($party === 'employee' && (int) ($target['user_id'] ?? 0) !== $userId) {
            throw new \InvalidArgumentException('Seul le compte lié à ce dossier salarié peut signer en tant que salarié.');
        }
        if ($party === 'employer' && ! in_array($type, ['contract', 'amendment', 'termination_document'], true)) {
            throw new \InvalidArgumentException('Cette partie ne peut pas signer ce document.');
        }
        if ($type === 'contract') {
            $contract = $this->contract($signableId, $organizationId);
            if ((int) $contract['employee_id'] !== $targetEmployeeId || $contract['status'] === 'ended') {
                throw new \InvalidArgumentException('Ce contrat ne peut pas être signé dans ce contexte.');
            }
        } elseif ($type === 'amendment') {
            $this->requirePendingAmendment($signableId, $organizationId, $targetEmployeeId);
        }

        $this->begin();
        try {
            $alreadySigned = $this->db->table('electronic_signatures')
                ->where('signable_type', $type)->where('signable_id', $signableId)->where('signer_role', $signerRole)
                ->countAllResults();
            if ($alreadySigned) {
                throw new \InvalidArgumentException('Cette partie a déjà enregistré sa signature.');
            }
            if (in_array($type, ['contract', 'amendment', 'termination_document'], true)
                && $this->db->table('electronic_signatures')
                ->where('signable_type', $type)->where('signable_id', $signableId)
                ->where('signer_user_id', $userId)->countAllResults()) {
                throw new \InvalidArgumentException('Les deux parties doivent être représentées par des comptes distincts.');
            }
            $documentHash = $this->signableHash($type, $signableId, $organizationId);
            if (! $documentHash) {
                throw new \InvalidArgumentException('Le contenu du document à signer est introuvable.');
            }
            $existingSignatures = $this->db->table('electronic_signatures')
                ->select('document_hash')->where('signable_type', $type)->where('signable_id', $signableId)
                ->get()->getResultArray();
            foreach ($existingSignatures as $existingSignature) {
                if (! hash_equals((string) $existingSignature['document_hash'], $documentHash)) {
                    throw new \InvalidArgumentException('Le document a changé depuis une signature précédente. Créez une nouvelle version avant de poursuivre.');
                }
            }
            $signedAt = date('Y-m-d H:i:s');
            $signatureHash = hash('sha256', implode('|', [$type, $signableId, $party, $userId, $signedAt, $documentHash ?? '']));
            $this->db->table('electronic_signatures')->insert([
                'signable_type' => $type, 'signable_id' => $signableId, 'signer_user_id' => $userId,
                'document_id' => $signingDocumentId,
                'signer_role' => $signerRole, 'method' => 'typed', 'signed_at' => $signedAt,
                'document_hash' => $documentHash, 'signature_hash' => $signatureHash,
                'ip_address' => $ip, 'user_agent' => $agent, 'created_at' => $signedAt,
            ]);
            $signatureId = (int) $this->db->insertID();

            if ($type === 'contract') {
                $signatureCount = $this->db->table('electronic_signatures')->where('signable_type', 'contract')
                    ->where('signable_id', $signableId)->whereIn('signer_role', ['employer', 'employee'])->countAllResults();
                if ($signatureCount >= 2) {
                    $this->db->table('contracts')->where('id', $signableId)->update(['status' => 'active', 'signed_at' => $signedAt, 'updated_at' => $signedAt]);
                }
            } elseif ($type === 'amendment') {
                $this->db->table('amendment_signatures')->insert([
                    'amendment_id' => $signableId, 'party' => $party, 'signer_user_id' => $userId,
                    'electronic_signature_id' => $signatureId, 'signed_at' => $signedAt,
                    'created_at' => $signedAt, 'updated_at' => $signedAt,
                ]);
                $signedParties = $this->db->table('amendment_signatures')->select('party')
                    ->where('amendment_id', $signableId)->get()->getResultArray();
                $parties = array_unique(array_column($signedParties, 'party'));
                $status = in_array('employer', $parties, true)
                    ? (in_array('employee', $parties, true) ? 'signed' : 'signed_employer')
                    : 'pending_signature';
                $amendment = $this->db->table('contract_amendments')->where('id', $signableId)->get()->getRowArray();
                $update = ['status' => $status, 'updated_at' => $signedAt];
                if ($status === 'signed') {
                    $update['signed_by_both_at'] = $signedAt;
                }
                $this->db->table('contract_amendments')->where('id', $signableId)->update($update);
                if ($status === 'signed') {
                    $this->applyAmendment($amendment, $targetEmployeeId, $organizationId, $userId);
                }
            } elseif ($type === 'termination_document') {
                $field = $party === 'employer' ? 'employer_signed_at' : 'employee_signed_at';
                $this->db->table('termination_documents')->where('id', $signableId)->update([
                    $field => $signedAt,
                    'updated_at' => $signedAt,
                ]);
                $parties = $this->db->table('electronic_signatures')->select('signer_role')
                    ->where('signable_type', $type)->where('signable_id', $signableId)
                    ->get()->getResultArray();
                $signedParties = array_unique(array_column($parties, 'signer_role'));
                if (in_array('employer', $signedParties, true) && in_array('employee', $signedParties, true)) {
                    $this->db->table('termination_documents')->where('id', $signableId)->update([
                        'status' => 'signed',
                        'signed_at' => $signedAt,
                        'updated_at' => $signedAt,
                    ]);
                }
            } else {
                $this->db->table('leave_confirmations')->where('id', $signableId)->update([
                    'status' => 'signed',
                    'signed_at' => $signedAt,
                    'updated_at' => $signedAt,
                ]);
            }
            $this->commit();
        } catch (\Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    public function classify(int $employeeId, int $organizationId, int $userId, array $data): int
    {
        $this->requireEmployee($employeeId, $organizationId);
        $this->assertGroupBelongsToCategory((int) $data['group_id'], (int) $data['category_id']);
        $now = date('Y-m-d H:i:s');
        $row = [
            'employee_id' => $employeeId, 'category_id' => $data['category_id'], 'group_id' => $data['group_id'],
            'effective_date' => $data['effective_date'], 'status' => $data['status'], 'source' => $data['source'],
            'questionnaire_answers' => $data['questionnaire_answers'] ? json_encode($data['questionnaire_answers'], JSON_THROW_ON_ERROR) : null,
            'validated_by' => in_array($data['status'], ['validated', 'confirmed'], true) ? $userId : null,
            'validated_at' => in_array($data['status'], ['validated', 'confirmed'], true) ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ];
        if (! empty($data['contract_id'])) {
            $this->requireContract((int) $data['contract_id'], $employeeId, $organizationId);
            $row['contract_id'] = $data['contract_id'];
        }
        if (! empty($data['collective_agreement_id'])) {
            $row['collective_agreement_id'] = $data['collective_agreement_id'];
        }
        $this->db->table('employee_classifications')->insert($row);
        return (int) $this->db->insertID();
    }

    public function getGroupAtDate(int $employeeId, int $organizationId, string $date): array
    {
        $this->requireEmployee($employeeId, $organizationId);
        $row = $this->db->table('employee_classifications ec')
            ->select('ec.*, pc.label AS category_label, cg.label AS group_label, cg.group_number')
            ->join('professional_categories pc', 'pc.id = ec.category_id')
            ->join('category_groups cg', 'cg.id = ec.group_id')
            ->where('ec.employee_id', $employeeId)->where('ec.effective_date <=', $date)
            ->where(
                "(ec.source = 'hiring'
                  OR (ec.source = 'amendment' AND EXISTS (
                      SELECT 1 FROM contract_amendments a
                      WHERE a.id = ec.amendment_id AND a.status = 'signed'
                        AND a.effective_date = ec.effective_date
                  ))
                  OR (ec.source IN ('questionnaire', 'dispute_decision') AND ec.status IN ('validated', 'confirmed')))",
                null,
                false
            )
            ->orderBy('ec.effective_date', 'DESC')->orderBy('ec.id', 'DESC')->get()->getRowArray();
        if ($row) {
            return $row;
        }
        $contract = $this->db->table('contracts c')
            ->select('c.category_id, c.group_id, c.start_date AS effective_date, pc.label AS category_label, cg.label AS group_label, cg.group_number')
            ->join('professional_categories pc', 'pc.id = c.category_id', 'left')
            ->join('category_groups cg', 'cg.id = c.group_id', 'left')
            ->where('c.employee_id', $employeeId)->where('c.organization_id', $organizationId)
            ->where('c.start_date <=', $date)->groupStart()->where('c.end_date >=', $date)->orWhere('c.end_date', null)->groupEnd()
            ->orderBy('c.start_date', 'DESC')->get()->getRowArray();
        if ($contract) {
            $contract['status'] = 'estimated';
            $contract['source'] = 'contract_fallback';
            return $contract;
        }
        return ['status' => 'estimated', 'source' => 'missing', 'group_id' => null, 'group_label' => null, 'category_id' => null, 'category_label' => null];
    }

    public function employeeContext(int $employeeId, int $organizationId, ?string $date = null): array
    {
        $employee = $this->requireEmployee($employeeId, $organizationId);
        $date ??= date('Y-m-d');
        $contract = $this->db->table('contracts c')
            ->select('c.*, ct.label AS contract_type_label')
            ->join('contract_types ct', 'ct.id = c.contract_type_id')
            ->where('c.employee_id', $employeeId)->where('c.organization_id', $organizationId)
            ->where('c.start_date <=', $date)->groupStart()->where('c.end_date >=', $date)->orWhere('c.end_date', null)->groupEnd()
            ->orderBy('c.start_date', 'DESC')->get()->getRowArray();
        $salary = $this->db->table('salary_records')
            ->where('employee_id', $employeeId)->where('effective_date <=', $date)
            ->groupStart()->where('end_date >=', $date)->orWhere('end_date', null)->groupEnd()
            ->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')->get()->getRowArray();
        $hire = new \DateTimeImmutable($employee['hire_date']);
        $asOf = new \DateTimeImmutable($date);
        return [
            'employee' => $employee, 'as_of' => $date,
            'hire_date' => $employee['hire_date'],
            'tenure_months' => $hire > $asOf ? 0 : (($asOf->diff($hire)->y * 12) + $asOf->diff($hire)->m),
            'contract' => $contract,
            'contract_type' => $contract['contract_type_label'] ?? null,
            'salary' => $salary,
            'group' => $this->getGroupAtDate($employeeId, $organizationId, $date),
        ];
    }

    public function addSalary(int $employeeId, int $organizationId, int $userId, array $data): int
    {
        $this->requireEmployee($employeeId, $organizationId);
        if (! empty($data['contract_id'])) {
            $this->requireContract((int) $data['contract_id'], $employeeId, $organizationId);
        }
        $this->begin();
        try {
            $salaryEnd = $this->nextSalaryStart($employeeId, $data['effective_date']);
            $this->db->table('salary_records')->where('employee_id', $employeeId)->where('end_date', null)
                ->where('effective_date <', $data['effective_date'])->update(['end_date' => date('Y-m-d', strtotime($data['effective_date'] . ' -1 day')), 'updated_at' => date('Y-m-d H:i:s')]);
            $this->db->table('salary_records')->insert([
                'employee_id' => $employeeId, 'contract_id' => $data['contract_id'] ?: null,
                'base_salary' => $data['base_salary'], 'allowances' => $data['allowances'] ?: 0,
                'effective_date' => $data['effective_date'], 'end_date' => $salaryEnd ? date('Y-m-d', strtotime($salaryEnd . ' -1 day')) : null,
                'reason' => $data['reason'],
                'created_by' => $userId, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->commit();
            return (int) $this->db->insertID();
        } catch (\Throwable $error) {
            $this->rollback();
            throw $error;
        }
    }

    public function requestOvertime(int $employeeId, int $organizationId, array $data): int
    {
        $this->requireEmployee($employeeId, $organizationId);
        $this->db->table('overtime_records')->insert([
            'employee_id' => $employeeId, 'work_date' => $data['work_date'], 'hours' => $data['hours'],
            'overtime_type' => $data['overtime_type'], 'rate_percent' => $data['rate_percent'] ?: null,
            'notes' => $data['notes'], 'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return (int) $this->db->insertID();
    }

    public function decideOvertime(int $overtimeId, int $organizationId, int $userId, string $decision, ?string $notes, ?int $expectedEmployeeId = null): int
    {
        $record = $this->db->table('overtime_records ot')
            ->select('ot.*, e.organization_id, e.user_id')
            ->join('employees e', 'e.id = ot.employee_id')
            ->where('ot.id', $overtimeId)->where('e.organization_id', $organizationId)->get()->getRowArray();
        if (! $record || $record['status'] !== 'pending'
            || ($expectedEmployeeId !== null && (int) $record['employee_id'] !== $expectedEmployeeId)) {
            throw new \InvalidArgumentException('Heures supplémentaires introuvables ou déjà traitées.');
        }
        $this->db->table('overtime_records')->where('id', $overtimeId)->update([
            'status' => $decision, 'approved_by' => $userId, 'notes' => $notes,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return (int) $record['employee_id'];
    }

    private function createContractRow(int $employeeId, int $organizationId, array $data): int
    {
        $type = $this->db->table('contract_types')->where('id', $data['contract_type_id'])->get()->getRowArray();
        if (! $type) {
            throw new \InvalidArgumentException('Type de contrat inconnu.');
        }
        $categoryId = $data['category_id'] ?: null;
        $groupId = $data['group_id'] ?: null;
        if (($groupId && ! $categoryId) || ($categoryId && ! $groupId)) {
            throw new \InvalidArgumentException('Une classification nécessite une catégorie et un groupe.');
        }
        if ($groupId && $categoryId) {
            $this->assertGroupBelongsToCategory((int) $groupId, (int) $categoryId);
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('contracts')->insert([
            'organization_id' => $organizationId, 'employee_id' => $employeeId,
            'contract_type_id' => $data['contract_type_id'], 'reference' => $data['reference'],
            'start_date' => $data['start_date'], 'end_date' => $data['end_date'] ?: null,
            'trial_end_date' => $data['trial_end_date'] ?: null, 'job_title' => $data['job_title'],
            'category_id' => $categoryId, 'group_id' => $groupId, 'base_salary' => $data['base_salary'],
            'salary_currency' => 'MGA', 'weekly_hours' => $data['weekly_hours'] ?: 40,
            'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return (int) $this->db->insertID();
    }

    private function createVersionRow(int $contractId, int $userId, ?string $content, ?string $summary): int
    {
        $max = (int) $this->db->table('contract_versions')->selectMax('version_number', 'max_version')
            ->where('contract_id', $contractId)->get()->getRow('max_version');
        $now = date('Y-m-d H:i:s');
        $this->db->table('contract_versions')->where('contract_id', $contractId)->update(['is_current' => 0, 'updated_at' => $now]);
        $this->db->table('contract_versions')->insert([
            'contract_id' => $contractId, 'version_number' => $max + 1, 'content' => $content,
            'change_summary' => $summary, 'created_by' => $userId, 'is_current' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return (int) $this->db->insertID();
    }

    private function applyAmendment(array $amendment, int $employeeId, int $organizationId, int $userId): void
    {
        $contract = $this->db->table('contracts')->where('id', $amendment['contract_id'])
            ->where('organization_id', $organizationId)->get()->getRowArray();
        $effectiveClassification = $this->getGroupAtDate($employeeId, $organizationId, $amendment['effective_date']);
        $newSalary = $amendment['new_salary'];
        $newCategory = $amendment['new_category_id'] ?? ($effectiveClassification['category_id'] ?? $contract['category_id']);
        $newGroup = $amendment['new_group_id'] ?? ($effectiveClassification['group_id'] ?? $contract['group_id']);

        if ($newSalary !== null) {
            $salaryEnd = $this->nextSalaryStart($employeeId, $amendment['effective_date']);
            $this->db->table('salary_records')->where('employee_id', $employeeId)->where('end_date', null)
                ->where('effective_date <', $amendment['effective_date'])->update([
                    'end_date' => date('Y-m-d', strtotime($amendment['effective_date'] . ' -1 day')),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            $this->db->table('salary_records')->insert([
                'employee_id' => $employeeId, 'contract_id' => $contract['id'], 'base_salary' => $newSalary,
                'allowances' => 0, 'effective_date' => $amendment['effective_date'],
                'end_date' => $salaryEnd ? date('Y-m-d', strtotime($salaryEnd . ' -1 day')) : null,
                'reason' => 'Avenant n°' . $amendment['amendment_number'], 'amendment_id' => $amendment['id'],
                'created_by' => $userId, 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if (($amendment['new_category_id'] !== null || $amendment['new_group_id'] !== null)
            && $newCategory !== null && $newGroup !== null) {
            $this->db->table('employee_classifications')->insert([
                'employee_id' => $employeeId, 'contract_id' => $contract['id'],
                'category_id' => $newCategory, 'group_id' => $newGroup, 'amendment_id' => $amendment['id'],
                'effective_date' => $amendment['effective_date'], 'status' => 'confirmed', 'source' => 'amendment',
                'validated_by' => $userId, 'validated_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function requireEmployee(int $employeeId, int $organizationId): array
    {
        $employee = $this->db->table('employees')->where('id', $employeeId)->where('organization_id', $organizationId)->get()->getRowArray();
        if (! $employee) {
            throw new \InvalidArgumentException('Employé introuvable dans cette organisation.');
        }
        return $employee;
    }

    private function requireContract(int $contractId, int $employeeId, int $organizationId): void
    {
        if (! $this->db->table('contracts')->where('id', $contractId)->where('employee_id', $employeeId)->where('organization_id', $organizationId)->countAllResults()) {
            throw new \InvalidArgumentException('Contrat introuvable dans cette organisation.');
        }
    }

    private function requirePendingAmendment(int $amendmentId, int $organizationId, int $employeeId): void
    {
        $row = $this->db->table('contract_amendments a')
            ->join('contracts c', 'c.id = a.contract_id')
            ->where('a.id', $amendmentId)->where('c.organization_id', $organizationId)
            ->where('c.employee_id', $employeeId)->whereIn('a.status', ['draft', 'pending_signature', 'signed_employer', 'signed_employee'])
            ->get()->getRowArray();
        if (! $row) {
            throw new \InvalidArgumentException('Avenant introuvable ou déjà signé par les deux parties.');
        }
    }

    private function amendmentEmployee(int $amendmentId, int $organizationId): int
    {
        $row = $this->db->table('contract_amendments a')->select('c.employee_id')
            ->join('contracts c', 'c.id = a.contract_id')
            ->where('a.id', $amendmentId)->where('c.organization_id', $organizationId)->get()->getRowArray();
        if (! $row) {
            throw new \InvalidArgumentException('Avenant introuvable dans cette organisation.');
        }
        return (int) $row['employee_id'];
    }

    private function signableHash(string $type, int $id, int $organizationId): ?string
    {
        if ($type === 'amendment') {
            $row = $this->db->table('contract_amendments a')->select('d.sha256')
                ->join('contracts c', 'c.id = a.contract_id')->join('documents d', 'd.id = a.document_id', 'left')
                ->where('a.id', $id)->where('c.organization_id', $organizationId)->get()->getRowArray();
            return $row && preg_match('/^[a-f0-9]{64}$/i', (string) $row['sha256'])
                ? (string) $row['sha256']
                : null;
        }
        if ($type === 'termination_document') {
            $row = $this->db->table('termination_documents td')
                ->select('d.sha256, d.file_path')
                ->join('contract_terminations ct', 'ct.id = td.termination_id')
                ->join('documents d', 'd.id = td.document_id')
                ->where('td.id', $id)->where('ct.organization_id', $organizationId)
                ->get()->getRowArray();
            return $row['sha256'] ?? null;
        }
        if ($type === 'leave_confirmation') {
            $row = $this->db->table('leave_confirmations lc')
                ->select('lc.confirmation_text, lr.start_date, lr.end_date')
                ->join('leave_requests lr', 'lr.id = lc.leave_request_id')
                ->where('lc.id', $id)->where('lc.organization_id', $organizationId)
                ->get()->getRowArray();
            return $row ? hash('sha256', $row['confirmation_text'] . '|' . $row['start_date'] . '|' . $row['end_date']) : null;
        }
        $row = $this->db->table('contracts c')->select('d.sha256')
            ->join('contract_versions v', 'v.id = c.current_version_id', 'left')
            ->join('documents d', 'd.id = v.pdf_document_id', 'left')
            ->where('c.id', $id)->where('c.organization_id', $organizationId)->get()->getRowArray();
        return $row && preg_match('/^[a-f0-9]{64}$/i', (string) $row['sha256'])
            ? (string) $row['sha256']
            : null;
    }

    private function assertGroupBelongsToCategory(int $groupId, int $categoryId): void
    {
        if (! $this->db->table('category_groups')->where('id', $groupId)->where('category_id', $categoryId)->countAllResults()) {
            throw new \InvalidArgumentException('Le groupe sélectionné ne correspond pas à la catégorie.');
        }
    }

    private function nextSalaryStart(int $employeeId, string $effectiveDate): ?string
    {
        $row = $this->db->table('salary_records')->selectMin('effective_date', 'next_date')
            ->where('employee_id', $employeeId)->where('effective_date >', $effectiveDate)->get()->getRowArray();
        return $row['next_date'] ?? null;
    }

    private function applyCurrentTerms(array $contract): array
    {
        $terms = $this->contractTermsAtDate((int) $contract['id'], (int) $contract['organization_id'], date('Y-m-d'));
        return array_merge($contract, $terms);
    }

    public function contractTermsAtDate(int $contractId, int $organizationId, string $date): array
    {
        $contract = $this->db->table('contracts c')
            ->select('c.*, pc.label AS category_label, cg.label AS group_label')
            ->join('professional_categories pc', 'pc.id = c.category_id', 'left')
            ->join('category_groups cg', 'cg.id = c.group_id', 'left')
            ->where('c.id', $contractId)->where('c.organization_id', $organizationId)
            ->get()->getRowArray();
        if (! $contract) {
            throw new \InvalidArgumentException('Contrat introuvable dans cette organisation.');
        }

        $amendments = $this->db->table('contract_amendments')
            ->where('contract_id', $contractId)->where('status', 'signed')
            ->where('effective_date <=', $date)
            ->orderBy('effective_date')->orderBy('amendment_number')
            ->get()->getResultArray();
        foreach ($amendments as $amendment) {
            foreach ([
                'job_title' => 'new_job_title',
                'base_salary' => 'new_salary',
                'category_id' => 'new_category_id',
                'group_id' => 'new_group_id',
            ] as $target => $source) {
                if ($amendment[$source] !== null) {
                    $contract[$target] = $amendment[$source];
                }
            }
        }

        $salary = $this->db->table('salary_records')
            ->where('employee_id', $contract['employee_id'])->where('effective_date <=', $date)
            ->groupStart()->where('end_date >=', $date)->orWhere('end_date', null)->groupEnd()
            ->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')->get()->getRowArray();
        if ($salary) {
            $contract['base_salary'] = $salary['base_salary'];
        }
        $classification = $this->getGroupAtDate((int) $contract['employee_id'], $organizationId, $date);
        foreach (['category_id', 'category_label', 'group_id', 'group_label'] as $key) {
            if (! empty($classification[$key])) {
                $contract[$key] = $classification[$key];
            }
        }
        return $contract;
    }

    private function begin(): void
    {
        $this->db->transBegin();
        if (! $this->db->transStatus()) {
            throw new RuntimeException('Impossible de démarrer la transaction.');
        }
    }

    private function commit(): void
    {
        if (! $this->db->transStatus()) {
            throw new RuntimeException('La transaction a échoué.');
        }
        $this->db->transCommit();
    }

    private function rollback(): void
    {
        $this->db->transRollback();
    }
}
