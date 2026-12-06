<?php

namespace App\Controllers;

use App\Libraries\WorkspaceContext;

class Dashboard extends BaseController
{
    public function index()
    {
        $context = new WorkspaceContext();
        $db = $context->db();
        $organizationId = $context->organizationId();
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
}
