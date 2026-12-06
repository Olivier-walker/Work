<?php

namespace App\Controllers;

class Auth extends BaseController
{
    public function login()
    {
        if (session()->get('user_id')) return redirect()->to('/tableau-de-bord');
        return view('auth/login');
    }

    public function attempt()
    {
        $rules = ['email' => 'required|valid_email', 'password' => 'required'];
        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('error', 'Veuillez vérifier vos identifiants.');
        }

        $user = db_connect()->table('users')->where('email', strtolower(trim((string) $this->request->getPost('email'))))->where('is_active', 1)->get()->getRowArray();
        if (! $user || ! password_verify((string) $this->request->getPost('password'), $user['password_hash'])) {
            return redirect()->back()->withInput()->with('error', 'Adresse e-mail ou mot de passe incorrect.');
        }

        $roles = db_connect()->table('user_roles ur')
            ->select('r.code, r.label')->join('roles r', 'r.id = ur.role_id', 'left')
            ->where('ur.user_id', $user['id'])->get()->getResultArray();
        $organization = db_connect()->table('organization_users')
            ->where('user_id', $user['id'])->where('is_active', 1)
            ->orderBy('organization_id')->get()->getRowArray();
        if (! $organization) {
            return redirect()->back()->withInput()->with('error', 'Aucune organisation active n’est associée à ce compte.');
        }

        session()->regenerate(true);
        session()->set([
            'user_id' => (int) $user['id'],
            'user_name' => $user['name'],
            'user_email' => $user['email'],
            'user_roles' => array_column($roles, 'code'),
            'organization_id' => (int) $organization['organization_id'],
            'must_change_password' => (bool) ($user['must_change_password'] ?? false),
        ]);
        db_connect()->table('users')->where('id', $user['id'])->update(['last_login_at' => date('Y-m-d H:i:s')]);
        if (! empty($user['must_change_password'])) {
            return redirect()->to('/changer-mot-de-passe');
        }
        return redirect()->to('/tableau-de-bord');
    }

    public function changePassword()
    {
        return view('auth/change_password', ['title' => 'Changer le mot de passe']);
    }

    public function savePassword()
    {
        $userId = (int) session()->get('user_id');
        $currentPassword = (string) $this->request->getPost('current_password');
        $password = (string) $this->request->getPost('password');
        $confirmation = (string) $this->request->getPost('password_confirmation');
        $user = db_connect()->table('users')->where('id', $userId)->where('is_active', 1)->get()->getRowArray();

        if (! $user || ! password_verify($currentPassword, $user['password_hash'])) {
            return redirect()->back()->with('error', 'Le mot de passe provisoire est incorrect.');
        }
        if (strlen($password) < 12 || strlen($password) > 128 || $password !== $confirmation || password_verify($password, $user['password_hash'])) {
            return redirect()->back()->with('error', 'Choisissez un nouveau mot de passe de 12 à 128 caractères, différent du provisoire, et confirmez-le.');
        }

        db_connect()->table('users')->where('id', $userId)->update([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        session()->set('must_change_password', false);
        return redirect()->to('/tableau-de-bord')->with('success', 'Votre mot de passe a été modifié.');
    }

    public function logout()
    {
        session()->destroy();
        return redirect()->to('/connexion')->with('success', 'Vous êtes déconnecté.');
    }
}
