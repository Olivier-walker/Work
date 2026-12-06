<?php

namespace App\Controllers;

use App\Libraries\EmployeeContractService;
use App\Libraries\LeaveService;
use App\Libraries\WorkspaceContext;

class Dashboard extends BaseController
{
    public function index()
    {
        $context = new WorkspaceContext();
        \App\Libraries\StatusSync::run($context);
        $db = $context->db();
        $organizationId = $context->organizationId();
        $isStaff = $context->can('employees.view') || $context->can('contracts.view') || $context->can('users.manage');
        if (! $isStaff && $context->employeeId()) {
            return $this->employeeDashboard($context);
        }
        $stats = [
            'employees' => $context->can('employees.view')
                ? $db->table('employees')->where('organization_id', $organizationId)->countAllResults() : 0,
            'contracts' => $context->can('contracts.view')
                ? $db->table('contracts')->where('organization_id', $organizationId)->countAllResults() : 0,
            'leave_requests' => $context->can('leaves.approve')
                ? $db->table('leave_requests')->where('organization_id', $organizationId)->countAllResults()
                : $db->table('leave_requests')->where('organization_id', $organizationId)->where('employee_id', $context->employeeId() ?? 0)->countAllResults(),
            'legal_cases' => $context->can('disputes.manage')
                ? $db->table('legal_cases')->where('organization_id', $organizationId)->countAllResults() : 0,
            'documents' => $context->can('vault.view')
                ? $db->table('documents')->where('organization_id', $organizationId)->countAllResults()
                : $db->table('documents')->where('organization_id', $organizationId)->where('employee_id', $context->employeeId() ?? 0)->countAllResults(),
            'notifications' => $db->table('notifications')->where('user_id', $context->userId())
                ->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()->countAllResults(),
        ];
        $recentCases = $context->can('disputes.manage')
            ? $db->table('legal_cases')->select('case_number,title,status,opened_on')
                ->where('organization_id', $organizationId)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray()
            : [];
        $leaveQuery = $db->table('leave_requests')->where('organization_id', $organizationId);
        if (! $context->can('leaves.approve')) $leaveQuery->where('employee_id', $context->employeeId() ?? 0);
        $recentLeaves = $leaveQuery->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
        return view('dashboard/index', compact('stats', 'recentCases', 'recentLeaves'));
    }

    /** Tableau de bord personnel du salarié : uniquement ses propres données. */
    private function employeeDashboard(WorkspaceContext $context)
    {
        $db = $context->db();
        $organizationId = $context->organizationId();
        $employeeId = (int) $context->employeeId();
        $contracts = new EmployeeContractService($db);
        $overview = $contracts->employeeContext($employeeId, $organizationId);
        $balance = (new LeaveService($db))->balance($employeeId, $organizationId);

        // Avenants et contrats en attente de signature du salarié
        $pendingSignatures = [];
        $myContracts = $db->table('contracts')->select('id, reference, status')
            ->where('employee_id', $employeeId)->where('organization_id', $organizationId)->get()->getResultArray();
        foreach ($myContracts as $contract) {
            $contractSigned = $db->table('electronic_signatures')->where('signable_type', 'contract')
                ->where('signable_id', $contract['id'])->where('signer_role', 'employee')->countAllResults();
            if ($contract['status'] !== 'ended' && ! $contractSigned) {
                $pendingSignatures[] = ['label' => 'Contrat ' . $contract['reference'], 'url' => 'contrats/' . (int) $contract['id'], 'link_text' => 'ouvrir le contrat pour signer'];
            }
            $amendments = $db->table('contract_amendments')->where('contract_id', $contract['id'])
                ->whereNotIn('status', ['signed', 'cancelled'])->get()->getResultArray();
            foreach ($amendments as $amendment) {
                $signed = $db->table('amendment_signatures')->where('amendment_id', $amendment['id'])->where('party', 'employee')->countAllResults();
                if (! $signed) {
                    $pendingSignatures[] = ['label' => 'Avenant n°' . $amendment['amendment_number'] . ' du contrat ' . $contract['reference'], 'url' => 'contrats/' . (int) $contract['id'], 'link_text' => 'ouvrir le contrat pour signer'];
                }
            }
        }

        $confirmationsToSign = $db->table('leave_confirmations')->where('employee_id', $employeeId)
            ->whereIn('status', ['pending', 'signed_employer'])->get()->getResultArray();
        foreach ($confirmationsToSign as $confirmation) {
            $pendingSignatures[] = ['label' => 'Confirmation de l’ouverture du droit au congé (' . date('d/m/Y', strtotime($confirmation['right_opens_on'])) . ')', 'url' => 'conges', 'link_text' => 'ouvrir Congés pour signer'];
        }

        $leaves = $db->table('leave_requests lr')->select('lr.*, lt.label AS leave_type_label')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id')
            ->where('lr.employee_id', $employeeId)->where('lr.organization_id', $organizationId)
            ->orderBy('lr.id', 'DESC')->limit(5)->get()->getResultArray();
        $notifications = $db->table('notifications')->where('user_id', $context->userId())
            ->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()
            ->where('read_at', null)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
        $documents = $db->table('documents')->where('organization_id', $organizationId)->where('employee_id', $employeeId)->countAllResults();

        return view('dashboard/employee', [
            'title' => 'Mon tableau de bord',
            'overview' => $overview,
            'balance' => $balance,
            'pendingSignatures' => $pendingSignatures,
            'leaves' => $leaves,
            'notifications' => $notifications,
            'documents' => $documents,
            'employeeId' => $employeeId,
        ]);
    }
}
