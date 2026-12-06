<?php

namespace App\Controllers;

use App\Libraries\WorkspaceContext;

class AccessManagement extends BaseController
{
    public function organizations()
    {
        $context = new WorkspaceContext();
        $organizations = $context->db()->table('organization_users ou')
            ->select('o.*')
            ->join('organizations o', 'o.id = ou.organization_id')
            ->where('ou.user_id', $context->userId())->where('ou.is_active', 1)
            ->orderBy('o.name')->get()->getResultArray();
        return view('access/organizations', [
            'title' => 'Organisations',
            'organizations' => $organizations,
            'canManage' => $context->can('users.manage'),
            'activeOrganizationId' => $context->organizationId(),
        ]);
    }

    public function saveOrganization()
    {
        $context = new WorkspaceContext();
        if (! $context->can('users.manage')) {
            return redirect()->to('/organisations')->with('error', 'Accès réservé à un administrateur.');
        }

        $id = (int) $this->request->getPost('organization_id');
        $name = trim((string) $this->request->getPost('name'));
        $email = strtolower(trim((string) $this->request->getPost('email')));
        if ($name === '' || mb_strlen($name) > 190 || strlen($email) > 190 || ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL))
            || ! $this->validate([
                'legal_form' => 'permit_empty|max_length[60]',
                'nif' => 'permit_empty|max_length[60]',
                'stat' => 'permit_empty|max_length[60]',
                'rcs' => 'permit_empty|max_length[60]',
                'phone' => 'permit_empty|max_length[40]',
            ])) {
            $errors = implode(' ', $this->validator->getErrors());
            return redirect()->back()->withInput()->with('error', $errors ?: 'Nom ou adresse e-mail d’organisation invalide.');
        }
        if ($id > 0 && $id !== $context->organizationId()) {
            return redirect()->to('/organisations')->with('error', 'Activez cette organisation avant de la modifier.');
        }
        $nif = $this->nullablePost('nif');
        if ($nif !== null) {
            $duplicateNif = $context->db()->table('organizations')->where('nif', $nif);
            if ($id > 0) $duplicateNif->where('id !=', $id);
            if ($duplicateNif->countAllResults()) {
                return redirect()->back()->withInput()->with('error', 'Ce NIF est déjà utilisé par une autre organisation.');
            }
        }

        $data = [
            'name' => $name,
            'legal_form' => $this->nullablePost('legal_form'),
            'nif' => $nif,
            'stat' => $this->nullablePost('stat'),
            'rcs' => $this->nullablePost('rcs'),
            'address' => $this->nullablePost('address'),
            'phone' => $this->nullablePost('phone'),
            'email' => $email === '' ? null : $email,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id > 0) {
            $context->db()->table('organizations')->where('id', $id)->update($data);
            $context->audit('organization.updated', 'organizations', $id);
            return redirect()->to('/organisations')->with('success', 'Organisation mise à jour.');
        }

        $adminRole = $context->db()->table('roles')->where('code', 'admin')->get()->getRowArray();
        if (! $adminRole) {
            return redirect()->back()->withInput()->with('error', 'Le rôle administrateur doit être initialisé avant de créer une organisation.');
        }
        $context->db()->transStart();
        $context->db()->table('organizations')->insert($data + ['is_active' => 1, 'created_at' => date('Y-m-d H:i:s')]);
        $newId = (int) $context->db()->insertID();
        $context->db()->table('organization_users')->insert([
            'organization_id' => $newId,
            'user_id' => $context->userId(),
            'position_title' => 'Administrateur',
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $context->db()->table('user_roles')->insert([
            'user_id' => $context->userId(),
            'role_id' => $adminRole['id'],
            'organization_id' => $newId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->back()->withInput()->with('error', 'L’organisation n’a pas pu être créée.');
        }
        session()->set('organization_id', $newId);
        $context->audit('organization.created', 'organizations', $newId);
        return redirect()->to('/organisations')->with('success', 'Organisation créée et activée.');
    }

    public function switchOrganization(int $id)
    {
        $userId = (int) session()->get('user_id');
        $membership = db_connect()->table('organization_users')->where('organization_id', $id)
            ->where('user_id', $userId)->where('is_active', 1)->countAllResults();
        if (! $membership) {
            return redirect()->to('/organisations')->with('error', 'Vous n’êtes pas membre de cette organisation.');
        }
        session()->set('organization_id', $id);
        return redirect()->to('/organisations')->with('success', 'Organisation active modifiée.');
    }

    public function index()
    {
        $context = new WorkspaceContext();
        if (! $context->can('users.manage')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Accès réservé à un administrateur.');
        }

        $users = $context->db()->table('organization_users ou')
            ->select('u.id, u.name, u.email, u.is_active, MAX(ur.role_id) AS role_id, GROUP_CONCAT(r.label ORDER BY r.label SEPARATOR ", ") AS role_labels')
            ->join('users u', 'u.id = ou.user_id')
            ->join('user_roles ur', 'ur.user_id = u.id AND (ur.organization_id = ou.organization_id OR ur.organization_id IS NULL)', 'left')
            ->join('roles r', 'r.id = ur.role_id', 'left')
            ->where('ou.organization_id', $context->organizationId())
            ->groupBy('u.id')->orderBy('u.name')->get()->getResultArray();
        $roles = $context->db()->table('roles')->orderBy('label')->get()->getResultArray();
        $permissions = $context->db()->table('permissions')->orderBy('module')->orderBy('code')->get()->getResultArray();
        $grants = [];
        foreach ($context->db()->table('role_permissions')->get()->getResultArray() as $grant) {
            $grants[(int) $grant['role_id']][] = (int) $grant['permission_id'];
        }

        return view('access/index', compact('users', 'roles', 'permissions', 'grants') + ['title' => 'Utilisateurs et permissions']);
    }

    public function saveUser()
    {
        $context = new WorkspaceContext();
        if (! $context->can('users.manage')) {
            return redirect()->to('/utilisateurs')->with('error', 'Accès réservé à un administrateur.');
        }

        $id = (int) $this->request->getPost('user_id');
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $name = trim((string) $this->request->getPost('name'));
        $roleId = (int) $this->request->getPost('role_id');
        $password = (string) $this->request->getPost('password');
        if ($name === '' || mb_strlen($name) > 150 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            return redirect()->back()->withInput()->with('error', 'Nom ou adresse e-mail invalide.');
        }
        if ($roleId < 1 || ! $context->db()->table('roles')->where('id', $roleId)->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Rôle invalide.');
        }
        if ($id === 0 && (strlen($password) < 12 || strlen($password) > 128)) {
            return redirect()->back()->withInput()->with('error', 'Le mot de passe initial doit comporter entre 12 et 128 caractères.');
        }
        if ($password !== '' && (strlen($password) < 12 || strlen($password) > 128)) {
            return redirect()->back()->withInput()->with('error', 'Le nouveau mot de passe doit comporter entre 12 et 128 caractères.');
        }

        $duplicate = $context->db()->table('users')->where('email', $email);
        if ($id > 0) {
            $duplicate->where('id !=', $id);
        }
        if ($duplicate->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Cette adresse e-mail est déjà utilisée.');
        }
        if ($id === $context->userId() && (! $this->request->getPost('is_active') || ! $context->db()->table('roles')
            ->where('id', $roleId)->where('code', 'admin')->countAllResults())) {
            return redirect()->back()->with('error', 'Vous ne pouvez pas désactiver votre propre compte ni retirer votre rôle administrateur.');
        }
        $globalRole = $id > 0
            ? $context->db()->table('user_roles')->where('user_id', $id)->where('organization_id', null)->get()->getRowArray()
            : null;
        if ($globalRole && (int) $globalRole['role_id'] !== $roleId) {
            return redirect()->back()->with('error', 'Le rôle global de cet utilisateur ne peut pas être modifié depuis une organisation.');
        }

        $context->db()->transStart();
        if ($id > 0) {
            $existing = $context->db()->table('organization_users')
                ->where('user_id', $id)->where('organization_id', $context->organizationId())->get()->getRowArray();
            if (! $existing) {
                $context->db()->transComplete();
                return redirect()->back()->with('error', 'Utilisateur introuvable dans l’organisation active.');
            }
            $userData = ['name' => $name, 'email' => $email, 'is_active' => $this->request->getPost('is_active') ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')];
            if ($password !== '') {
                $userData['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $context->db()->table('users')->where('id', $id)->update($userData);
            $targetUserId = $id;
        } else {
            $context->db()->table('users')->insert([
                'name' => $name,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'locale' => 'fr',
                'is_active' => 1,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $targetUserId = (int) $context->db()->insertID();
            $context->db()->table('organization_users')->insert([
                'organization_id' => $context->organizationId(),
                'user_id' => $targetUserId,
                'is_active' => 1,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        if (! $globalRole) {
            $roleAssignment = $context->db()->table('user_roles')->where('user_id', $targetUserId)
                ->where('organization_id', $context->organizationId())->get()->getRowArray();
            if ($roleAssignment) {
                $context->db()->table('user_roles')->where('id', $roleAssignment['id'])->update(['role_id' => $roleId]);
            } else {
                $context->db()->table('user_roles')->insert([
                    'user_id' => $targetUserId,
                    'role_id' => $roleId,
                    'organization_id' => $context->organizationId(),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->back()->withInput()->with('error', 'Le compte n’a pas pu être enregistré.');
        }

        $context->audit($id > 0 ? 'user.updated' : 'user.created', 'users', $targetUserId);
        return redirect()->to('/utilisateurs')->with('success', 'Compte et rôle enregistrés.');
    }

    public function saveRolePermissions(int $roleId)
    {
        $context = new WorkspaceContext();
        if (! $context->can('users.manage')) {
            return redirect()->to('/utilisateurs')->with('error', 'Accès réservé à un administrateur.');
        }
        $role = $context->db()->table('roles')->where('id', $roleId)->get()->getRowArray();
        if (! $role) {
            return redirect()->to('/utilisateurs')->with('error', 'Rôle introuvable.');
        }
        $selected = $this->request->getPost('permission_ids');
        $selected = is_array($selected) ? array_values(array_unique(array_filter(array_map('intval', $selected)))) : [];
        $known = array_map('intval', array_column($context->db()->table('permissions')->select('id')->get()->getResultArray(), 'id'));
        if (array_diff($selected, $known)) {
            return redirect()->to('/utilisateurs')->with('error', 'La sélection contient une permission inconnue.');
        }
        $adminPermission = $context->db()->table('permissions')->select('id')->where('code', 'users.manage')->get()->getRowArray();
        if ($role['code'] === 'admin' && $adminPermission && ! in_array((int) $adminPermission['id'], $selected, true)) {
            return redirect()->to('/utilisateurs')->with('error', 'Le rôle administrateur doit conserver la permission de gestion des comptes.');
        }

        $context->db()->transStart();
        $context->db()->table('role_permissions')->where('role_id', $roleId)->delete();
        foreach ($selected as $permissionId) {
            $context->db()->table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            return redirect()->to('/utilisateurs')->with('error', 'Les permissions du rôle n’ont pas pu être mises à jour.');
        }
        $context->audit('role.permissions_updated', 'roles', $roleId, null, ['permission_ids' => $selected]);
        return redirect()->to('/utilisateurs')->with('success', 'Permissions mises à jour pour ce rôle.');
    }

    private function nullablePost(string $name): ?string
    {
        $value = trim((string) $this->request->getPost($name));
        return $value === '' ? null : $value;
    }
}
