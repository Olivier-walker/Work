<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;

class TerminationWorkflowService
{
    private BaseConnection $db;
    private int $organizationId;

    public function __construct(
        private readonly WorkspaceContext $context,
        private readonly ?LeaveService $leaveService = null
    ) {
        $this->db = $context->db();
        $this->organizationId = $context->organizationId();
    }

    public function employees(): array
    {
        return $this->db->table('employees')
            ->select("id, matricule, first_name, last_name, (SELECT COUNT(*) FROM contracts c WHERE c.employee_id = employees.id AND c.status IN ('active','suspended')) AS active_contracts", false)
            ->where('organization_id', $this->organizationId)
            ->whereIn('status', ['active', 'on_leave'])
            ->orderBy('last_name')->orderBy('first_name')
            ->get()->getResultArray();
    }

    public function terminations(): array
    {
        $rows = $this->db->table('contract_terminations t')
            ->select('t.*, e.matricule, e.first_name, e.last_name, e.hire_date, c.reference, c.salary_currency')
            ->join('employees e', 'e.id = t.employee_id')
            ->join('contracts c', 'c.id = t.contract_id')
            ->where('t.organization_id', $this->organizationId)
            ->orderBy('t.id', 'DESC')
            ->limit(100)->get()->getResultArray();

        foreach ($rows as &$row) {
            $seniorityMonths = self::completedMonths($row['hire_date'], $row['letter_received_on'] ?? $row['hire_date']);
            $groupIds = (int) $row['is_contested'] === 1
                ? [
                    'employer' => $row['scenario_employer_group_id'],
                    'employee' => $row['scenario_employee_group_id'],
                ]
                : ['standard' => $row['group_id_used']];
            $row['notice_estimates'] = [];
            foreach ($groupIds as $scenario => $groupId) {
                if (! $groupId) {
                    $row['notice_estimates'][$scenario] = ['configured' => false, 'to_confirm' => true];
                    continue;
                }
                $group = $this->db->table('category_groups')->where('id', $groupId)->get()->getRowArray();
                $rule = $group
                    ? $this->noticeRule((int) $group['group_number'], $seniorityMonths, 'resignation')
                    : null;
                $row['notice_estimates'][$scenario] = [
                    'configured' => $rule !== null,
                    'to_confirm' => $rule === null || (bool) $rule['to_confirm'],
                ];
            }
            $row['dispute'] = null;
            if ($row['dispute_id']) {
                $row['dispute'] = $this->db->table('classification_disputes d')
                    ->select('d.status, d.decided_on, d.decision_reference, d.decision_group_id, g.label AS decision_group_label, g.group_number AS decision_group_number')
                    ->join('category_groups g', 'g.id = d.decision_group_id', 'left')
                    ->where('d.id', $row['dispute_id'])->where('d.organization_id', $this->organizationId)
                    ->get()->getRowArray();
            }
            $row['recalculation_ready'] = $row['dispute'] !== null
                && $row['dispute']['status'] === 'decided'
                && $row['dispute']['decision_group_id']
                && $row['decision_group_id'] === null
                && ! in_array($row['status'], ['closed', 'cancelled'], true);
            $row['settlements'] = $this->db->table('final_settlements')
                ->where('termination_id', $row['id'])
                ->orderBy('scenario')
                ->get()->getResultArray();
            foreach ($row['settlements'] as &$settlement) {
                $settlement['lines'] = $this->settlementLines((int) $row['id'], (int) $settlement['id']);
            }
            unset($settlement);
            $row['documents'] = $this->db->table('termination_documents td')
                ->select('td.*, d.title')
                ->join('documents d', 'd.id = td.document_id', 'left')
                ->where('td.termination_id', $row['id'])
                ->orderBy('td.id')
                ->get()->getResultArray();
            foreach ($row['documents'] as &$termDoc) {
                $termDoc['signatures'] = $this->db->table('electronic_signatures')
                    ->where('signable_type', 'termination_document')->where('signable_id', $termDoc['id'])
                    ->orderBy('signed_at')->get()->getResultArray();
                $termDoc['signed_roles'] = array_column($termDoc['signatures'], 'signer_role');
            }
            unset($termDoc);
            $row['vault_documents'] = $this->db->table('documents')->select('id, title, doc_type')
                ->where('organization_id', $this->organizationId)->where('employee_id', $row['employee_id'])
                ->groupStart()->where('contract_id', $row['contract_id'])->orWhere('contract_id IS NULL', null, false)->groupEnd()
                ->orderBy('id', 'DESC')->limit(50)->get()->getResultArray();
        }
        unset($row);

        return $rows;
    }

    public function simulateLeaveBalance(int $employeeId, string $asOf): array
    {
        $this->assertDate($asOf, 'Date de simulation');
        $result = ($this->leaveService ?? new LeaveService($this->db))
            ->balance($employeeId, $this->organizationId, $asOf);
        $this->saveCalculation($employeeId, 'leave_balance', [
            'employee_id' => $employeeId,
            'as_of' => $asOf,
        ], $result, ! empty($result['to_confirm']) ? 'estimated' : 'confirmed');

        return $result;
    }

    public function simulateNotice(
        int $employeeId,
        string $receivedOn,
        string $appliesTo = 'resignation',
        ?int $employerGroupNumber = null,
        ?int $employeeGroupNumber = null
    ): array {
        $this->assertDate($receivedOn, 'Date de réception');
        if (! in_array($appliesTo, ['resignation', 'dismissal'], true)) {
            throw new InvalidArgumentException('Type de préavis invalide.');
        }

        $context = $this->employeeContextAt($employeeId, $receivedOn);
        if ($receivedOn < $context['start_date']) {
            throw new InvalidArgumentException('La date de réception ne peut pas précéder le début du contrat.');
        }

        $months = self::completedMonths($context['hire_date'], $receivedOn);
        $resolved = $this->groupAtDate($employeeId, $context, $receivedOn);
        $employerGroupNumber ??= $resolved['group_number'];

        $isDisputed = $employeeGroupNumber !== null && $employeeGroupNumber !== $employerGroupNumber;
        $scenarios = [];
        if ($isDisputed) {
            $scenarios['employer'] = $this->noticeScenario($employerGroupNumber, $context['category_id'], $months, $receivedOn, $appliesTo);
            $scenarios['employee'] = $this->noticeScenario($employeeGroupNumber, $context['category_id'], $months, $receivedOn, $appliesTo);
        } else {
            $scenarios['standard'] = $this->noticeScenario($employerGroupNumber, $context['category_id'], $months, $receivedOn, $appliesTo);
        }

        $result = [
            'employee' => $context['employee'],
            'contract' => $context['contract'],
            'received_on' => $receivedOn,
            'applies_to' => $appliesTo,
            'seniority_months' => $months,
            'group_status' => $resolved['status'],
            'resolved_group' => $resolved,
            'contested' => $isDisputed,
            'scenarios' => $scenarios,
            'notice_disclaimer' => 'Estimation fondée uniquement sur les paramètres « notice_periods » configurés pour l’organisation. Les paramètres marqués « à confirmer » sont des estimations, pas un avis juridique. Vérifiez le délai et la méthode de décompte applicables.',
        ];

        $this->saveCalculation($employeeId, 'notice_period', [
            'employee_id' => $employeeId,
            'received_on' => $receivedOn,
            'applies_to' => $appliesTo,
            'employer_group_number' => $employerGroupNumber,
            'employee_group_number' => $employeeGroupNumber,
        ], $result, $resolved['status']);

        return $result;
    }

    public function createTermination(array $input): int
    {
        $employeeId = filter_var($input['employee_id'] ?? null, FILTER_VALIDATE_INT);
        if (! $employeeId || $employeeId < 1) {
            throw new InvalidArgumentException('Employé invalide.');
        }
        $receivedOn = trim((string) ($input['letter_received_on'] ?? ''));
        $this->assertDate($receivedOn, 'Date de réception de la lettre');
        $context = $this->employeeContract((int) $employeeId);
        if ($receivedOn < $context['start_date'] || $receivedOn > date('Y-m-d')) {
            throw new InvalidArgumentException('La date de réception doit être comprise entre le début du contrat et aujourd’hui.');
        }
        $contextAtReceipt = $this->employeeContextAt((int) $employeeId, $receivedOn);

        $letterDocumentId = $this->optionalPositiveInt($input['letter_document_id'] ?? null, 'Document');
        if ($letterDocumentId !== null) {
            $this->assertEmployeeDocument($letterDocumentId, (int) $employeeId, (int) $context['contract']['id']);
        }

        $employerGroupNumber = $this->optionalGroupNumber($input['employer_group_number'] ?? null, $contextAtReceipt['category_id']);
        $employeeGroupNumber = $this->optionalGroupNumber($input['employee_group_number'] ?? null, $contextAtReceipt['category_id']);
        $preview = $this->simulateNotice(
            (int) $employeeId,
            $receivedOn,
            'resignation',
            $employerGroupNumber,
            $employeeGroupNumber
        );
        $resolved = $preview['resolved_group'];
        $contested = $preview['contested'];
        $scenario = $preview['scenarios'][$contested ? 'employer' : 'standard'];
        $noticeDays = $scenario['notice_days'];
        $noticeEnd = $scenario['notice_end_date'];

        $this->db->transBegin();
        try {
            $termination = [
                'organization_id' => $this->organizationId,
                'employee_id' => (int) $employeeId,
                'contract_id' => (int) $context['contract']['id'],
                'termination_type' => 'resignation',
                'letter_received_on' => $receivedOn,
                'letter_document_id' => $letterDocumentId,
                'group_id_used' => $resolved['group_id'],
                'group_status' => $resolved['status'],
                'notice_days' => $contested ? null : $noticeDays,
                'notice_start_date' => $receivedOn,
                'notice_end_date' => $contested ? null : $noticeEnd,
                'last_working_day' => $contested ? null : $noticeEnd,
                'status' => $contested ? 'contested' : ($noticeDays === null ? 'draft' : 'notice_running'),
                'is_contested' => $contested ? 1 : 0,
                'scenario_employer_group_id' => $contested ? $preview['scenarios']['employer']['group_id'] : null,
                'scenario_employee_group_id' => $contested ? $preview['scenarios']['employee']['group_id'] : null,
                'notice_days_employer' => $contested ? $preview['scenarios']['employer']['notice_days'] : null,
                'notice_days_employee' => $contested ? $preview['scenarios']['employee']['notice_days'] : null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            $this->db->table('contract_terminations')->insert($termination);
            $terminationId = (int) $this->db->insertID();

            if ($contested) {
                $this->db->table('classification_disputes')->insert([
                    'organization_id' => $this->organizationId,
                    'employee_id' => (int) $employeeId,
                    'contract_id' => (int) $context['contract']['id'],
                    'group_employer_id' => $preview['scenarios']['employer']['group_id'],
                    'group_employee_id' => $preview['scenarios']['employee']['group_id'],
                    'source' => 'termination',
                    'termination_id' => $terminationId,
                    'status' => 'open',
                    'opened_by' => $this->context->userId(),
                    'opened_at' => date('Y-m-d H:i:s'),
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $this->db->table('contract_terminations')
                    ->where('id', $terminationId)
                    ->where('organization_id', $this->organizationId)
                    ->update(['dispute_id' => (int) $this->db->insertID()]);
            }

            if ($letterDocumentId !== null) {
                $this->db->table('termination_documents')->insert([
                    'termination_id' => $terminationId,
                    'document_id' => $letterDocumentId,
                    'doc_type' => 'resignation_letter',
                    'status' => 'draft',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            $this->context->audit('termination.created', 'contract_termination', $terminationId, null, [
                'employee_id' => (int) $employeeId,
                'letter_received_on' => $receivedOn,
                'is_contested' => $contested,
            ]);
            $this->db->transCommit();

            return $terminationId;
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    public function saveSettlement(int $terminationId, string $scenario, array $lines): int
    {
        $termination = $this->termination($terminationId);
        $allowedScenarios = (int) $termination['is_contested'] === 1
            ? ['employer', 'employee']
            : ['standard'];
        if (! in_array($scenario, $allowedScenarios, true)) {
            throw new InvalidArgumentException('Scénario de solde de tout compte invalide pour cette fin de contrat.');
        }
        if (count($lines) < 1 || count($lines) > 30) {
            throw new InvalidArgumentException('Ajoutez entre 1 et 30 lignes au solde de tout compte.');
        }

        $prepared = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                throw new InvalidArgumentException('Ligne de calcul invalide.');
            }
            if (trim((string) ($line['label'] ?? '')) === ''
                && trim((string) ($line['quantity'] ?? '')) === ''
                && trim((string) ($line['unit_amount'] ?? '')) === '') {
                continue;
            }
            $type = (string) ($line['line_type'] ?? 'other');
            $validTypes = ['salary_due', 'notice_indemnity', 'leave_payout', 'bonus', 'deduction', 'other'];
            if (! in_array($type, $validTypes, true)) {
                throw new InvalidArgumentException('Type de ligne invalide.');
            }
            $label = trim((string) ($line['label'] ?? ''));
            if ($label === '' || mb_strlen($label) > 190) {
                throw new InvalidArgumentException('Chaque ligne doit avoir un libellé de 1 à 190 caractères.');
            }
            $quantity = $this->nonNegativeNumber($line['quantity'] ?? null, 'Quantité', 999999.99);
            $unitAmount = $this->nonNegativeNumber($line['unit_amount'] ?? null, 'Montant unitaire', 999999999999.99);
            $amount = round($quantity * $unitAmount, 2);
            if ($amount > 999999999999.99) {
                throw new InvalidArgumentException('Le montant d’une ligne dépasse la capacité de stockage.');
            }
            $isDeduction = in_array($type, ['deduction'], true) || filter_var(
                $line['is_deduction'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );
            $prepared[] = [
                'line_type' => $type,
                'label' => $label,
                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'amount' => $amount,
                'is_deduction' => $isDeduction ? 1 : 0,
            ];
        }
        if ($prepared === []) {
            throw new InvalidArgumentException('Ajoutez au moins une ligne de calcul non vide.');
        }

        $gross = 0.0;
        $net = 0.0;
        foreach ($prepared as $line) {
            if ($line['is_deduction']) {
                $net -= $line['amount'];
            } else {
                $gross += $line['amount'];
                $net += $line['amount'];
            }
        }
        if ($gross > 999999999999.99 || abs($net) > 999999999999.99) {
            throw new InvalidArgumentException('Le total calculé dépasse la capacité de stockage.');
        }

        $this->db->transBegin();
        try {
            $termination = $this->termination($terminationId, true);
            $allowedScenarios = (int) $termination['is_contested'] === 1
                ? ['employer', 'employee']
                : ['standard'];
            if (! in_array($scenario, $allowedScenarios, true)) {
                throw new InvalidArgumentException('Le scénario du dossier a changé; rechargez la page et réessayez.');
            }
            $existing = $this->db->table('final_settlements')
                ->where('termination_id', $terminationId)
                ->where('scenario', $scenario)->get()->getRowArray();
            if ($existing && $existing['status'] !== 'draft') {
                throw new InvalidArgumentException('Un solde déjà validé ou payé ne peut pas être remplacé.');
            }

            $now = date('Y-m-d H:i:s');
            $settlementData = [
                'termination_id' => $terminationId,
                'scenario' => $scenario,
                'total_gross' => round($gross, 2),
                'total_net' => round($net, 2),
                'status' => 'draft',
                'computed_at' => $now,
                'updated_at' => $now,
            ];
            if ($existing) {
                $settlementId = (int) $existing['id'];
                $this->db->table('final_settlements')->where('id', $settlementId)->update($settlementData);
                $this->db->table('final_settlement_lines')->where('settlement_id', $settlementId)->delete();
            } else {
                $settlementData['created_at'] = $now;
                $this->db->table('final_settlements')->insert($settlementData);
                $settlementId = (int) $this->db->insertID();
            }
            foreach ($prepared as $position => $line) {
                $this->db->table('final_settlement_lines')->insert($line + [
                    'settlement_id' => $settlementId,
                    'position' => $position + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $this->context->audit('termination.settlement_computed', 'final_settlement', $settlementId, null, [
                'scenario' => $scenario,
                'total_gross' => round($gross, 2),
                'total_net' => round($net, 2),
            ]);
            $this->db->transCommit();

            return $settlementId;
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    public function addDocument(int $terminationId, array $input): int
    {
        $termination = $this->termination($terminationId);
        $documentId = $this->optionalPositiveInt($input['document_id'] ?? null, 'Document');
        if ($documentId !== null) {
            $this->assertEmployeeDocument($documentId, (int) $termination['employee_id'], (int) $termination['contract_id']);
        }
        $types = ['resignation_letter', 'work_certificate', 'settlement_receipt', 'settlement_statement', 'other'];
        $type = (string) ($input['doc_type'] ?? 'other');
        if (! in_array($type, $types, true)) {
            throw new InvalidArgumentException('Type de document invalide.');
        }
        $status = (string) ($input['status'] ?? 'draft');
        if ($status !== 'draft') {
            throw new InvalidArgumentException('Les signatures de documents de fin de contrat ne sont pas encore reliées à un service de signature.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->table('termination_documents')->insert([
            'termination_id' => $terminationId,
            'document_id' => $documentId,
            'doc_type' => $type,
            'status' => $status,
            'signature_requested_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();
        $this->context->audit('termination.document_recorded', 'termination_document', $id, null, [
            'termination_id' => $terminationId,
            'doc_type' => $type,
        ]);

        return $id;
    }

    /** Transitions autorisées entre statuts d'un dossier de fin de contrat. */
    public const TRANSITIONS = [
        'draft' => ['notice_running', 'cancelled'],
        'notice_running' => ['contested', 'settled', 'cancelled'],
        'contested' => ['notice_running', 'settled', 'cancelled'],
        'settled' => ['closed'],
        'closed' => [],
        'cancelled' => [],
    ];

    /** Clôturer ou annuler engage l'employeur : réservé aux personnes pouvant signer. */
    public static function allowedStatuses(string $current, bool $canFinalize): array
    {
        $list = self::TRANSITIONS[$current] ?? [];
        if (! $canFinalize) {
            $list = array_values(array_diff($list, ['closed', 'cancelled']));
        }

        return $list;
    }

    /**
     * Le statut d'un dossier est automatique (voir StatusSync). Seule l'annulation reste une décision humaine,
     * réservée aux personnes habilitées à signer.
     */
    public function updateStatus(int $terminationId, string $status, bool $canFinalize = false): void
    {
        $termination = $this->termination($terminationId);
        if ($status !== 'cancelled') {
            throw new InvalidArgumentException('Le statut du dossier est automatique : seule l’annulation peut être demandée.');
        }
        if (! $canFinalize) {
            throw new InvalidArgumentException('Seule une personne habilitée à signer peut annuler un dossier.');
        }
        if (in_array($termination['status'], ['closed', 'cancelled'], true)) {
            throw new InvalidArgumentException('Ce dossier est déjà ' . ($termination['status'] === 'closed' ? 'clôturé' : 'annulé') . '.');
        }
        $this->db->table('contract_terminations')->where('id', $terminationId)
            ->where('organization_id', $this->organizationId)
            ->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);
        $this->context->audit('termination.cancelled', 'contract_termination', $terminationId, ['status' => $termination['status']], ['status' => 'cancelled']);
    }

    /** Demande de signature : le document original du coffre-fort doit être associé. */
    public function requestDocumentSignature(int $termDocId): void
    {
        $doc = $this->terminationDocument($termDocId);
        if ($doc['status'] !== 'draft') {
            throw new InvalidArgumentException('La signature de ce document est déjà demandée ou terminée.');
        }
        if (! $doc['document_id']) {
            throw new InvalidArgumentException('Associez d’abord le document original du coffre-fort.');
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('termination_documents')->where('id', $termDocId)
            ->update(['status' => 'awaiting_signature', 'signature_requested_at' => $now, 'updated_at' => $now]);
        $this->context->audit('termination.signature_requested', 'termination_document', $termDocId);

        $employee = $this->db->table('employees')->where('id', $doc['employee_id'])->get()->getRowArray();
        if ($employee && ! empty($employee['user_id'])) {
            try {
                (new NotificationService($this->db))->notify(
                    (int) $employee['user_id'], 'termination.signature_requested',
                    'Un document de fin de contrat attend votre signature.',
                    $this->organizationId, 'Document de fin de contrat à signer', '/fins-contrat', 'termination_document', $termDocId
                );
            } catch (\Throwable $e) {
                log_message('warning', 'Notification de signature non envoyée : {m}', ['m' => $e->getMessage()]);
            }
        }
    }

    public function signDocument(int $termDocId, string $party, int $userId, ?string $ip, ?string $agent, ?string $signerName = null, ?string $signatureImage = null): string
    {
        if (! in_array($party, ['employer', 'employee'], true)) {
            throw new InvalidArgumentException('Partie de signature non valide.');
        }
        $doc = $this->terminationDocument($termDocId);
        if ($doc['status'] !== 'awaiting_signature') {
            throw new InvalidArgumentException('Ce document n’est pas en attente de signature.');
        }
        $employee = $this->db->table('employees')->where('id', $doc['employee_id'])->get()->getRowArray();
        $employeeUser = (int) ($employee['user_id'] ?? 0);
        if ($party === 'employee' && $employeeUser !== $userId) {
            throw new InvalidArgumentException('Seul le salarié concerné peut signer en tant que salarié.');
        }
        if ($party === 'employer' && $employeeUser === $userId) {
            throw new InvalidArgumentException('Le salarié ne peut pas signer pour l’employeur.');
        }
        $signatures = $this->db->table('electronic_signatures')
            ->where('signable_type', 'termination_document')->where('signable_id', $termDocId);
        if ((clone $signatures)->where('signer_role', $party)->countAllResults()) {
            throw new InvalidArgumentException('Cette partie a déjà signé.');
        }
        if ($this->db->table('electronic_signatures')->where('signable_type', 'termination_document')
            ->where('signable_id', $termDocId)->where('signer_user_id', $userId)->countAllResults()) {
            throw new InvalidArgumentException('Les deux parties doivent être représentées par des comptes distincts.');
        }

        $now = date('Y-m-d H:i:s');
        $original = $this->db->table('documents')->where('id', $doc['document_id'])->get()->getRowArray();
        $documentHash = (string) ($original['sha256'] ?? '') !== ''
            ? (string) $original['sha256']
            : hash('sha256', implode('|', ['termination_document', $termDocId, $doc['document_id'], $original['title'] ?? '']));
        $this->db->transStart();
        $this->db->table('electronic_signatures')->insert([
            'signable_type' => 'termination_document', 'signable_id' => $termDocId, 'document_id' => $doc['document_id'],
            'signer_user_id' => $userId, 'signer_role' => $party, 'method' => $signatureImage ? 'drawn' : 'typed', 'signed_at' => $now,
            'signer_name' => $signerName, 'signature_image' => $signatureImage,
            'document_hash' => $documentHash,
            'signature_hash' => hash('sha256', implode('|', ['termination_document', $termDocId, $party, $userId, $now, $documentHash])),
            'ip_address' => $ip, 'user_agent' => $agent === null ? null : mb_substr($agent, 0, 255), 'created_at' => $now,
        ]);
        $roles = array_column($this->db->table('electronic_signatures')->select('signer_role')
            ->where('signable_type', 'termination_document')->where('signable_id', $termDocId)->get()->getResultArray(), 'signer_role');
        $both = in_array('employer', $roles, true) && in_array('employee', $roles, true);
        if ($both) {
            $this->db->table('termination_documents')->where('id', $termDocId)
                ->update(['status' => 'signed', 'signed_at' => $now, 'updated_at' => $now]);
        }
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new RuntimeException('La signature n’a pas pu être enregistrée.');
        }
        $this->context->audit('termination.document_signed.' . $party, 'termination_document', $termDocId);

        return $both ? 'signed' : 'awaiting_signature';
    }

    /** Documents de fin de contrat à signer par ce salarié. */
    public function documentsToSignFor(int $employeeId): array
    {
        return $this->db->table('termination_documents td')
            ->select('td.id, td.doc_type, td.status, d.title, t.employee_id')
            ->join('contract_terminations t', 't.id = td.termination_id')
            ->join('documents d', 'd.id = td.document_id', 'left')
            ->where('t.organization_id', $this->organizationId)->where('t.employee_id', $employeeId)
            ->where('td.status', 'awaiting_signature')->get()->getResultArray();
    }

    /** @return array<string,mixed> */
    private function terminationDocument(int $termDocId): array
    {
        $doc = $this->db->table('termination_documents td')
            ->select('td.*, t.employee_id, t.organization_id')
            ->join('contract_terminations t', 't.id = td.termination_id')
            ->where('td.id', $termDocId)->where('t.organization_id', $this->organizationId)
            ->get()->getRowArray();
        if (! $doc) {
            throw new InvalidArgumentException('Document introuvable dans cette organisation.');
        }

        return $doc;
    }

    /**
     * Recalcul explicite du préavis après une décision officielle de classification.
     * Les valeurs d'avant la décision (scénarios employeur / salarié) restent sur le dossier ;
     * les valeurs précédentes sont aussi conservées dans le journal d'audit.
     */
    public function recalculateAfterDecision(int $terminationId): array
    {
        $this->db->transBegin();
        try {
            $termination = $this->termination($terminationId, true);
            if (in_array($termination['status'], ['closed', 'cancelled'], true)) {
                throw new InvalidArgumentException('Un dossier clôturé ou annulé ne peut plus être recalculé.');
            }
            if ($termination['decision_group_id'] !== null) {
                throw new InvalidArgumentException('Ce dossier a déjà été recalculé après la décision.');
            }
            $dispute = $termination['dispute_id']
                ? $this->db->table('classification_disputes')->where('id', $termination['dispute_id'])
                    ->where('organization_id', $this->organizationId)->get()->getRowArray()
                : null;
            if (! $dispute || $dispute['status'] !== 'decided' || ! $dispute['decision_group_id']) {
                throw new InvalidArgumentException('Aucune décision officielle enregistrée pour ce dossier : recalcul impossible.');
            }
            $group = $this->db->table('category_groups')->where('id', $dispute['decision_group_id'])->get()->getRowArray();
            if (! $group) {
                throw new InvalidArgumentException('Groupe de décision introuvable.');
            }
            $employee = $this->db->table('employees')->where('id', $termination['employee_id'])
                ->where('organization_id', $this->organizationId)->get()->getRowArray();
            if (! $employee || ! $termination['letter_received_on']) {
                throw new InvalidArgumentException('Données du dossier incomplètes pour recalculer.');
            }
            $months = self::completedMonths($employee['hire_date'], $termination['letter_received_on']);
            $scenario = $this->noticeScenario((int) $group['group_number'], (int) $group['category_id'], $months, $termination['letter_received_on'], 'resignation');
            if ($scenario['notice_days'] === null) {
                throw new InvalidArgumentException('Aucune règle de préavis n’est configurée pour le groupe décidé (' . $group['label'] . ') : recalcul impossible.');
            }

            $old = [
                'group_id_used' => $termination['group_id_used'], 'group_status' => $termination['group_status'],
                'notice_days' => $termination['notice_days'], 'notice_end_date' => $termination['notice_end_date'],
                'notice_days_employer' => $termination['notice_days_employer'], 'notice_days_employee' => $termination['notice_days_employee'],
                'status' => $termination['status'],
            ];
            $new = [
                'decision_group_id' => (int) $group['id'], 'group_id_used' => (int) $group['id'], 'group_status' => 'confirmed',
                'notice_days' => $scenario['notice_days'], 'notice_end_date' => $scenario['notice_end_date'],
                'last_working_day' => $scenario['notice_end_date'],
                'status' => $termination['status'] === 'contested' ? 'notice_running' : $termination['status'],
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            $this->db->table('contract_terminations')->where('id', $terminationId)
                ->where('organization_id', $this->organizationId)->update($new);
            $this->saveCalculation((int) $termination['employee_id'], 'notice_period', [
                'termination_id' => $terminationId, 'recalculated_after_decision' => true,
                'decision_reference' => $dispute['decision_reference'], 'group_number' => (int) $group['group_number'],
            ], ['previous' => $old, 'recalculated' => $new, 'scenario' => $scenario], 'confirmed');
            $this->context->audit('termination.recalculated_after_decision', 'contract_termination', $terminationId, $old, $new);
            $this->db->transCommit();

            return ['notice_days' => $scenario['notice_days'], 'notice_end_date' => $scenario['notice_end_date'], 'to_confirm' => $scenario['to_confirm'], 'group_label' => $group['label']];
        } catch (\Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }

    public function settlementLines(int $terminationId, int $settlementId): array
    {
        $this->termination($terminationId);
        return $this->db->table('final_settlement_lines l')
            ->select('l.*')
            ->join('final_settlements s', 's.id = l.settlement_id')
            ->where('s.id', $settlementId)
            ->where('s.termination_id', $terminationId)
            ->orderBy('l.position')
            ->get()->getResultArray();
    }

    private function employeeContract(int $employeeId): array
    {
        $employee = $this->db->table('employees')
            ->where('id', $employeeId)
            ->where('organization_id', $this->organizationId)
            ->get()->getRowArray();
        if (! $employee) {
            throw new InvalidArgumentException('Employé introuvable dans cette organisation.');
        }
        $contract = $this->db->table('contracts')
            ->where('employee_id', $employeeId)
            ->where('organization_id', $this->organizationId)
            ->whereIn('status', ['active', 'suspended'])
            ->orderBy('start_date', 'DESC')
            ->get()->getRowArray();
        if (! $contract) {
            throw new InvalidArgumentException('Aucun contrat actif pour cet employé : son contrat doit d’abord être signé par les deux parties (menu Contrats, bloc « Signatures du contrat »).');
        }

        return [
            'employee' => $employee,
            'contract' => $contract,
            'start_date' => $contract['start_date'],
            'hire_date' => $employee['hire_date'],
            'category_id' => (int) $contract['category_id'],
        ];
    }

    private function employeeContextAt(int $employeeId, string $date): array
    {
        $employeeContext = (new EmployeeContractService($this->db))
            ->employeeContext($employeeId, $this->organizationId, $date);
        if (empty($employeeContext['contract'])) {
            throw new InvalidArgumentException('Aucun contrat ne couvre la date de réception indiquée.');
        }

        return [
            'employee' => $employeeContext['employee'],
            'contract' => $employeeContext['contract'],
            'start_date' => $employeeContext['contract']['start_date'],
            'hire_date' => $employeeContext['hire_date'],
            'category_id' => (int) ($employeeContext['group']['category_id'] ?? $employeeContext['contract']['category_id']),
            'group' => $employeeContext['group'],
        ];
    }

    private function groupAtDate(int $employeeId, array $context, string $date): array
    {
        $classification = (new EmployeeContractService($this->db))
            ->getGroupAtDate($employeeId, $this->organizationId, $date);
        $group = ! empty($classification['group_id'])
            ? $this->db->table('category_groups')->where('id', $classification['group_id'])->get()->getRowArray()
            : null;
        if (! $group || (int) $group['category_id'] !== $context['category_id']) {
            throw new InvalidArgumentException('Aucun groupe de classification exploitable à la date choisie.');
        }

        return [
            'group_id' => (int) $group['id'],
            'group_number' => (int) $classification['group_number'],
            'status' => (string) $classification['status'],
        ];
    }

    private function noticeScenario(int $groupNumber, int $categoryId, int $months, string $startDate, string $appliesTo): array
    {
        $group = $this->db->table('category_groups g')
            ->select('g.id, g.group_number')
            ->where('g.category_id', $categoryId)
            ->where('g.group_number', $groupNumber)
            ->get()->getRowArray();
        if (! $group) {
            throw new InvalidArgumentException('Le groupe sélectionné ne correspond à aucune catégorie de l’organisation.');
        }

        $rule = $this->noticeRule($groupNumber, $months, $appliesTo);
        $days = $rule ? (int) $rule['notice_days'] : null;
        if ($days !== null && ($days < 0 || $days > 3650)) {
            throw new RuntimeException('Le délai configuré est hors plage exploitable; vérifiez la règle.');
        }
        $toConfirm = $rule === null || (bool) $rule['to_confirm'];

        return [
            'group_id' => (int) $group['id'],
            'group_number' => $groupNumber,
            'notice_days' => $days,
            'notice_end_date' => $days === null ? null : self::noticeEndDate($startDate, $days),
            'to_confirm' => $toConfirm,
            'label' => $rule === null
                ? 'Aucune règle configurée pour ce groupe et cette ancienneté'
                : ((bool) $rule['to_confirm'] ? 'Estimation — règle à confirmer' : 'Règle configurée'),
            'legal_reference' => $rule['legal_reference'] ?? null,
        ];
    }

    private function noticeRule(int $group, int $months, string $appliesTo): ?array
    {
        $query = $this->db->table('notice_periods')
            ->where('applies_to', $appliesTo)
            ->where('group_number', $group)
            ->where('seniority_min_months <=', $months)
            ->groupStart()
                ->where('seniority_max_months IS NULL', null, false)
                ->orWhere('seniority_max_months >=', $months)
            ->groupEnd()
            ->orderBy('seniority_min_months', 'DESC');

        $specific = (clone $query)->where('organization_id', $this->organizationId)->get()->getRowArray();
        if ($specific) {
            return $specific;
        }

        return $query->where('organization_id IS NULL', null, false)->get()->getRowArray() ?: null;
    }

    private function optionalGroupNumber(mixed $value, int $categoryId): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < 1 || $number > 5) {
            throw new InvalidArgumentException('Le groupe doit être un nombre de 1 à 5.');
        }
        $exists = $this->db->table('category_groups')
            ->where('category_id', $categoryId)
            ->where('group_number', $number)->countAllResults();
        if (! $exists) {
            throw new InvalidArgumentException('Le groupe choisi n’existe pas dans la catégorie de cet employé.');
        }

        return (int) $number;
    }

    private function saveCalculation(int $employeeId, string $type, array $inputs, array $results, string $groupStatus): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('calculation_results')->insert([
            'organization_id' => $this->organizationId,
            'employee_id' => $employeeId,
            'user_id' => $this->context->userId(),
            'calculation_type' => $type,
            'group_status' => in_array($groupStatus, ['estimated', 'validated', 'confirmed'], true) ? $groupStatus : 'estimated',
            'inputs' => json_encode($inputs, JSON_THROW_ON_ERROR),
            'results' => json_encode($results, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function termination(int $id, bool $forUpdate = false): array
    {
        $query = $this->db->table('contract_terminations')
            ->where('id', $id)
            ->where('organization_id', $this->organizationId);
        if ($forUpdate) {
            $row = $this->db->query(
                'SELECT * FROM contract_terminations WHERE id = ? AND organization_id = ? FOR UPDATE',
                [$id, $this->organizationId]
            )->getRowArray();
        } else {
            $row = $query->get()->getRowArray();
        }
        if (! $row) {
            throw new InvalidArgumentException('Dossier de fin de contrat introuvable dans cette organisation.');
        }

        return $row;
    }

    private function assertEmployeeDocument(int $documentId, int $employeeId, int $contractId): void
    {
        $document = $this->db->table('documents')
            ->where('id', $documentId)
            ->where('organization_id', $this->organizationId)
            ->where('employee_id', $employeeId)
            ->groupStart()
                ->where('contract_id', $contractId)
                ->orWhere('contract_id IS NULL', null, false)
            ->groupEnd()->get()->getRowArray();
        if (! $document) {
            throw new InvalidArgumentException('Le document doit appartenir à cet employé, ce contrat et cette organisation.');
        }
    }

    private function assertDate(string $value, string $label): void
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (! $date || ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($label . ' invalide.');
        }
    }

    private function optionalPositiveInt(mixed $value, string $label): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            throw new InvalidArgumentException($label . ' invalide.');
        }

        return (int) $id;
    }

    private function nonNegativeNumber(mixed $value, string $label, float $maximum): float
    {
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > $maximum) {
            throw new InvalidArgumentException($label . ' invalide.');
        }

        return round((float) $value, 2);
    }

    public static function completedMonths(string $startDate, string $endDate): int
    {
        $start = new DateTimeImmutable($startDate);
        $end = new DateTimeImmutable($endDate);
        if ($end < $start) {
            throw new InvalidArgumentException('La date de fin ne peut pas précéder la date de début.');
        }
        $difference = $start->diff($end);

        return max(0, $difference->y * 12 + $difference->m);
    }

    public static function noticeEndDate(string $startDate, int $noticeDays): string
    {
        if ($noticeDays < 0 || $noticeDays > 3650) {
            throw new InvalidArgumentException('Délai de préavis invalide.');
        }
        $date = new DateTimeImmutable($startDate);

        return $date->modify('+' . $noticeDays . ' days')->format('Y-m-d');
    }
}
