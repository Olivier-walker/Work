<?php

namespace App\Libraries;

/**
 * Statuts automatiques : aucun statut de contrat, de salarié ou de dossier de fin de contrat n'est choisi à la main.
 * Ils découlent des faits (signatures, dates, congés approuvés, documents signés) et sont recalculés à l'ouverture des pages.
 */
class StatusSync
{
    public static function run(WorkspaceContext $context): void
    {
        try {
            (new self($context))->sync();
        } catch (\Throwable $error) {
            log_message('error', 'Synchronisation des statuts impossible : {m}', ['m' => $error->getMessage()]);
        }
    }

    private function __construct(private readonly WorkspaceContext $context)
    {
    }

    private function sync(): void
    {
        $db = $this->context->db();
        $org = $this->context->organizationId();
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');

        // 1) Dossiers de fin de contrat : le statut découle du préavis, du litige et des documents signés.
        $terminations = $db->table('contract_terminations')->where('organization_id', $org)
            ->whereIn('status', ['draft', 'notice_running', 'contested', 'settled'])->get()->getResultArray();
        foreach ($terminations as $t) {
            $target = $this->terminationTarget($t, $today);
            if ($target !== $t['status']) {
                $update = ['status' => $target, 'updated_at' => $now];
                $db->table('contract_terminations')->where('id', $t['id'])->update($update);
                $this->context->audit('termination.status_auto', 'contract_termination', (int) $t['id'], ['status' => $t['status']], ['status' => $target]);
            }
            if ($target === 'closed') {
                $this->closeContractAndEmployee($t, $now);
            }
        }

        // 2) Contrats à durée déterminée arrivés à échéance.
        $expired = $db->table('contracts')->where('organization_id', $org)->whereIn('status', ['active', 'suspended'])
            ->where('end_date IS NOT NULL', null, false)->where('end_date <', $today)->get()->getResultArray();
        foreach ($expired as $contract) {
            $db->table('contracts')->where('id', $contract['id'])->update(['status' => 'ended', 'updated_at' => $now]);
            $this->context->audit('contract.status_auto', 'contracts', (int) $contract['id'], ['status' => $contract['status']], ['status' => 'ended', 'reason' => 'end_date_reached']);
        }

        // 3) Salariés : fin de contrat (tous les contrats terminés) et congé en cours.
        $employees = $db->table('employees')->where('organization_id', $org)->whereIn('status', ['active', 'on_leave'])->get()->getResultArray();
        foreach ($employees as $employee) {
            $contracts = array_column($db->table('contracts')->select('status')->where('employee_id', $employee['id'])->get()->getResultArray(), 'status');
            $hasEnded = in_array('ended', $contracts, true);
            $hasOther = (bool) array_diff($contracts, ['ended']);
            $target = $employee['status'];
            if ($hasEnded && ! $hasOther) {
                $target = 'terminated';
            } else {
                $onLeave = $db->table('leave_requests')->where('employee_id', $employee['id'])->whereIn('status', ['approved', 'taken'])
                    ->where('start_date <=', $today)->where('end_date >=', $today)->countAllResults() > 0;
                $target = $onLeave ? 'on_leave' : 'active';
            }
            if ($target !== $employee['status']) {
                $db->table('employees')->where('id', $employee['id'])->update(['status' => $target, 'updated_at' => $now]);
                $this->context->audit('employee.status_auto', 'employees', (int) $employee['id'], ['status' => $employee['status']], ['status' => $target]);
            }
        }
    }

    /** @param array<string,mixed> $t */
    private function terminationTarget(array $t, string $today): string
    {
        $db = $this->context->db();
        if ((int) $t['is_contested'] === 1 && $t['decision_group_id'] === null) {
            return 'contested';
        }
        if (empty($t['notice_end_date'])) {
            return 'draft';
        }
        if ($today <= $t['notice_end_date']) {
            return 'notice_running';
        }
        $documents = $db->table('termination_documents')->where('termination_id', $t['id'])->countAllResults();
        $unsigned = $db->table('termination_documents')->where('termination_id', $t['id'])->where('status !=', 'signed')->countAllResults();

        return ($documents > 0 && $unsigned === 0) ? 'closed' : 'settled';
    }

    /** @param array<string,mixed> $t */
    private function closeContractAndEmployee(array $t, string $now): void
    {
        $db = $this->context->db();
        $contract = $db->table('contracts')->where('id', $t['contract_id'])->get()->getRowArray();
        if ($contract && $contract['status'] !== 'ended') {
            $db->table('contracts')->where('id', $contract['id'])->update([
                'status' => 'ended', 'end_date' => $contract['end_date'] ?: ($t['last_working_day'] ?: $t['notice_end_date']), 'updated_at' => $now,
            ]);
            $this->context->audit('contract.status_auto', 'contracts', (int) $contract['id'], ['status' => $contract['status']], ['status' => 'ended', 'reason' => 'termination_closed']);
        }
        $employee = $db->table('employees')->where('id', $t['employee_id'])->get()->getRowArray();
        $final = $t['termination_type'] === 'resignation' ? 'resigned' : 'terminated';
        if ($employee && $employee['status'] !== $final) {
            $db->table('employees')->where('id', $employee['id'])->update(['status' => $final, 'updated_at' => $now]);
            $this->context->audit('employee.status_auto', 'employees', (int) $employee['id'], ['status' => $employee['status']], ['status' => $final, 'reason' => 'termination_closed']);
        }
    }
}
