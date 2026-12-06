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
        ]);
        db_connect()->table('users')->where('id', $user['id'])->update(['last_login_at' => date('Y-m-d H:i:s')]);
        return redirect()->to('/tableau-de-bord');
    }

    public function logout()
    {
        session()->destroy();
        return redirect()->to('/connexion')->with('success', 'Vous êtes déconnecté.');
    }
}
