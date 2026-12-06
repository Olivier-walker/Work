<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Confirmation signée, par les deux parties, de l'ouverture du droit au congé.
 *
 * Parcours : pending → signed_employer / signed_employee → confirmed (les deux ont signé),
 * ou refused (refus explicite). Une confirmation dont la date d'ouverture est passée sans
 * double signature est affichée « en retard » (état calculé, pas stocké).
 * La valeur juridique de la signature électronique reste à confirmer.
 */
class LeaveConfirmationService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** @return array<int, array<string, mixed>> */
    public function list(int $organizationId, ?int $employeeId = null): array
    {
        $query = $this->db->table('leave_confirmations lc')
            ->select('lc.*, e.first_name, e.last_name, e.matricule, e.user_id AS employee_user_id')
            ->join('employees e', 'e.id = lc.employee_id')
            ->where('e.organization_id', $organizationId)
            ->orderBy('lc.right_opens_on', 'DESC')->orderBy('lc.id', 'DESC');
        if ($employeeId !== null) {
            $query->where('lc.employee_id', $employeeId);
        }
        $rows = $query->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['signatures'] = $this->db->table('electronic_signatures')
                ->where('signable_type', 'leave_confirmation')->where('signable_id', $row['id'])
                ->orderBy('signed_at')->get()->getResultArray();
            $row['signed_roles'] = array_column($row['signatures'], 'signer_role');
            $row['is_late'] = ! in_array($row['status'], ['confirmed', 'refused'], true) && $row['right_opens_on'] < date('Y-m-d');
        }
        unset($row);

        return $rows;
    }

    /** Employés de l'organisation qui n'ont aucune confirmation en cours ou validée. */
    public function employeesWithoutConfirmation(int $organizationId): array
    {
        $covered = $this->db->table('leave_confirmations')->select('employee_id')->whereIn('status', ['pending', 'signed_employee', 'signed_employer', 'confirmed']);

        return $this->db->table('employees')->select('id, matricule, first_name, last_name, hire_date')
            ->where('organization_id', $organizationId)->where('status', 'active')
            ->whereNotIn('id', $covered)->orderBy('last_name')->get()->getResultArray();
    }

    public function request(int $employeeId, int $organizationId, int $requesterUserId): int
    {
        $employee = $this->requireEmployee($employeeId, $organizationId);
        if ((int) ($employee['user_id'] ?? 0) === $requesterUserId) {
            throw new \InvalidArgumentException('Une confirmation ne peut pas être demandée pour soi-même.');
        }
        $open = $this->db->table('leave_confirmations')->where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'signed_employee', 'signed_employer', 'confirmed'])->countAllResults();
        if ($open) {
            throw new \InvalidArgumentException('Une confirmation est déjà en cours ou validée pour ce salarié.');
        }
        $balance = (new LeaveService($this->db))->balance($employeeId, $organizationId);
        $contract = $this->db->table('contracts')->select('id')->where('employee_id', $employeeId)
            ->where('organization_id', $organizationId)->whereIn('status', ['active', 'pending_signature'])
            ->orderBy('start_date', 'DESC')->get()->getRowArray();
        $now = date('Y-m-d H:i:s');
        $this->db->table('leave_confirmations')->insert([
            'employee_id' => $employeeId, 'contract_id' => $contract['id'] ?? null,
            'right_opens_on' => $balance['right_opens_on'], 'status' => 'pending',
            'requested_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();

        if (! empty($employee['user_id'])) {
            try {
                (new NotificationService($this->db))->notify(
                    (int) $employee['user_id'], 'leave.right_opening',
                    'Une confirmation de l’ouverture de votre droit au congé (le ' . date('d/m/Y', strtotime($balance['right_opens_on'])) . ') attend votre signature.',
                    $organizationId, 'Confirmation de droit au congé à signer', '/conges', 'leave_confirmation', $id
                );
            } catch (\Throwable $e) {
                log_message('warning', 'Notification de confirmation non envoyée : {m}', ['m' => $e->getMessage()]);
            }
        }

        return $id;
    }

    /** $party : 'employer' (RH / responsable) ou 'employee' (le salarié concerné). */
    public function sign(int $confirmationId, string $party, int $organizationId, int $userId, ?string $ip, ?string $agent, ?string $signerName = null, ?string $signatureImage = null): string
    {
        if (! in_array($party, ['employer', 'employee'], true)) {
            throw new \InvalidArgumentException('Partie de signature non valide.');
        }
        $confirmation = $this->requireOpen($confirmationId, $organizationId);
        $employee = $this->requireEmployee((int) $confirmation['employee_id'], $organizationId);
        if ($party === 'employee' && (int) ($employee['user_id'] ?? 0) !== $userId) {
            throw new \InvalidArgumentException('Seul le salarié concerné peut signer en tant que salarié.');
        }
        if ($party === 'employer' && (int) ($employee['user_id'] ?? 0) === $userId) {
            throw new \InvalidArgumentException('Le salarié ne peut pas signer pour l’employeur.');
        }
        if ($this->db->table('electronic_signatures')->where('signable_type', 'leave_confirmation')->where('signable_id', $confirmationId)
            ->where('signer_role', $party)->countAllResults()) {
            throw new \InvalidArgumentException('Cette partie a déjà signé.');
        }
        if ($this->db->table('electronic_signatures')->where('signable_type', 'leave_confirmation')->where('signable_id', $confirmationId)
            ->where('signer_user_id', $userId)->countAllResults()) {
            throw new \InvalidArgumentException('Les deux parties doivent être représentées par des comptes distincts.');
        }

        $now = date('Y-m-d H:i:s');
        $documentHash = hash('sha256', implode('|', ['leave_confirmation', $confirmationId, $confirmation['employee_id'], $confirmation['right_opens_on']]));
        $this->db->transStart();
        $this->db->table('electronic_signatures')->insert([
            'signable_type' => 'leave_confirmation', 'signable_id' => $confirmationId, 'signer_user_id' => $userId,
            'signer_role' => $party, 'method' => $signatureImage ? 'drawn' : 'typed', 'signed_at' => $now, 'document_hash' => $documentHash,
            'signer_name' => $signerName, 'signature_image' => $signatureImage,
            'signature_hash' => hash('sha256', implode('|', ['leave_confirmation', $confirmationId, $party, $userId, $now, $documentHash])),
            'ip_address' => $ip, 'user_agent' => $agent === null ? null : mb_substr($agent, 0, 255), 'created_at' => $now,
        ]);
        $roles = array_column($this->db->table('electronic_signatures')->select('signer_role')
            ->where('signable_type', 'leave_confirmation')->where('signable_id', $confirmationId)->get()->getResultArray(), 'signer_role');
        $both = in_array('employer', $roles, true) && in_array('employee', $roles, true);
        $status = $both ? 'confirmed' : ($party === 'employer' ? 'signed_employer' : 'signed_employee');
        $update = ['status' => $status, 'updated_at' => $now];
        if ($both) {
            $update['confirmed_at'] = $now;
        }
        $this->db->table('leave_confirmations')->where('id', $confirmationId)->update($update);
        $this->db->transComplete();
        if (! $this->db->transStatus()) {
            throw new \RuntimeException('La signature n’a pas pu être enregistrée.');
        }

        return $status;
    }

    public function refuse(int $confirmationId, int $organizationId, int $userId): void
    {
        $confirmation = $this->requireOpen($confirmationId, $organizationId);
        $this->requireEmployee((int) $confirmation['employee_id'], $organizationId);
        $this->db->table('leave_confirmations')->where('id', $confirmationId)->update(['status' => 'refused', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    /** @return array<string, mixed> */
    private function requireOpen(int $confirmationId, int $organizationId): array
    {
        $row = $this->db->table('leave_confirmations lc')->select('lc.*')
            ->join('employees e', 'e.id = lc.employee_id')
            ->where('lc.id', $confirmationId)->where('e.organization_id', $organizationId)->get()->getRowArray();
        if (! $row) {
            throw new \InvalidArgumentException('Confirmation introuvable dans cette organisation.');
        }
        if (in_array($row['status'], ['confirmed', 'refused'], true)) {
            throw new \InvalidArgumentException('Cette confirmation est déjà clôturée.');
        }

        return $row;
    }

    /** @return array<string, mixed> */
    private function requireEmployee(int $employeeId, int $organizationId): array
    {
        $employee = $this->db->table('employees')->where('id', $employeeId)->where('organization_id', $organizationId)->get()->getRowArray();
        if (! $employee) {
            throw new \InvalidArgumentException('Employé introuvable dans cette organisation.');
        }

        return $employee;
    }
}
