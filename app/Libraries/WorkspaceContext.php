<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

class WorkspaceContext
{
    private BaseConnection $db;
    private int $userId;
    private int $organizationId;

    public function __construct()
    {
        $this->db = db_connect();
        $this->userId = (int) session()->get('user_id');
        if ($this->userId < 1) {
            throw new \RuntimeException('Une session authentifiée est requise.');
        }

        $selected = (int) session()->get('organization_id');
        $membership = $this->db->table('organization_users')
            ->where('user_id', $this->userId)
            ->where('is_active', 1);
        if ($selected > 0) {
            $membership->where('organization_id', $selected);
        }
        $organization = $membership->orderBy('organization_id')->get()->getRowArray();

        if (! $organization) {
            throw new \RuntimeException('Aucune organisation active n’est associée à ce compte.');
        }

        $this->organizationId = (int) $organization['organization_id'];
    }

    public function db(): BaseConnection
    {
        return $this->db;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function organizationId(): int
    {
        return $this->organizationId;
    }

    public function can(string $permission): bool
    {
        return $this->db->table('user_roles ur')
            ->join('role_permissions rp', 'rp.role_id = ur.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->where('ur.user_id', $this->userId)
            ->groupStart()
                ->where('ur.organization_id', $this->organizationId)
                ->orWhere('ur.organization_id', null)
            ->groupEnd()
            ->where('p.code', $permission)
            ->countAllResults() > 0;
    }

    public function hasAnyRole(array $roles): bool
    {
        return $this->db->table('user_roles ur')
            ->select('ur.id')
            ->join('roles r', 'r.id = ur.role_id')
            ->where('ur.user_id', $this->userId)
            ->groupStart()
                ->where('ur.organization_id', $this->organizationId)
                ->orWhere('ur.organization_id', null)
            ->groupEnd()
            ->whereIn('r.code', $roles)
            ->countAllResults() > 0;
    }

    public function employeeId(): ?int
    {
        $employee = $this->db->table('employees')->select('id')->where('user_id', $this->userId)
            ->where('organization_id', $this->organizationId)->get()->getRowArray();
        return $employee ? (int) $employee['id'] : null;
    }

    public function audit(string $action, ?string $entityType = null, ?int $entityId = null, ?array $old = null, ?array $new = null): void
    {
        $agent = service('request')->getUserAgent()->getAgentString();
        $this->db->table('audit_logs')->insert([
            'user_id' => $this->userId,
            'organization_id' => $this->organizationId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR),
            'new_values' => $new === null ? null : json_encode($new, JSON_THROW_ON_ERROR),
            'ip_address' => service('request')->getIPAddress(),
            'user_agent' => substr((string) $agent, 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
