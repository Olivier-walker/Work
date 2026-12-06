<?php

namespace App\Database\Seeds;

/**
 * Faux employés (10, répartis sur 2 organisations) avec leur compte utilisateur.
 * Les dates d'embauche sont choisies pour couvrir les cas de test :
 * droit au congé ouvert / pas encore ouvert, CDD, démission, contestation de groupe.
 */
class EmployeesSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $rows = [
            // matricule, prénom, nom, poste, service, embauche, organisation
            ['EMP001', 'Jean', 'Rakoto', 'Comptable', 'Finance', '2019-03-01', self::ORG1],
            ['EMP002', 'Marie', 'Rasoa', 'Responsable RH adjointe', 'Ressources humaines', '2021-06-15', self::ORG1],
            ['EMP003', 'Andry', 'Rabe', 'Chauffeur', 'Logistique', '2022-09-01', self::ORG1],
            ['EMP004', 'Hery', 'Randria', 'Technicien', 'Production', '2023-01-16', self::ORG1],
            ['EMP005', 'Voahangy', 'Rasoanaivo', 'Secrétaire', 'Administration', '2024-02-01', self::ORG1],
            ['EMP006', 'Tojo', 'Razafy', 'Magasinier', 'Logistique', '2025-03-03', self::ORG1],
            ['EMP007', 'Lalaina', 'Rakotomalala', 'Commerciale', 'Ventes', '2026-03-02', self::ORG1],
            ['EMP008', 'Mamy', 'Andrianasolo', 'Agent d\'accueil', 'Administration', '2026-09-01', self::ORG1],
            ['EMP001', 'Fanja', 'Ravelo', 'Directrice générale', 'Direction', '2018-01-02', self::ORG2],
            ['EMP002', 'Nirina', 'Rabarison', 'Chargé de clientèle', 'Ventes', '2024-07-01', self::ORG2],
        ];

        $hash = password_hash(self::DEMO_PASSWORD, PASSWORD_DEFAULT);
        $roleEmployee = $this->roleId('employee');
        $managerIds = [];

        foreach ($rows as [$matricule, $first, $last, $job, $dept, $hire, $org]) {
            $orgId  = $this->orgId($org);
            $domain = $org === self::ORG1 ? 'entreprise-demo.test' : 'societe-test.test';
            $email  = strtolower($first) . '.' . strtolower($last) . '@' . $domain;

            $userId = $this->put('users', ['name' => "{$first} {$last}", 'email' => $email, 'password_hash' => $hash, 'locale' => 'fr', 'is_active' => 1]);
            $this->put('user_roles', ['user_id' => $userId, 'role_id' => $roleEmployee, 'organization_id' => $orgId], 'created');
            $this->put('organization_users', ['organization_id' => $orgId, 'user_id' => $userId, 'position_title' => $job, 'is_active' => 1]);

            $empId = $this->put('employees', [
                'organization_id' => $orgId, 'user_id' => $userId, 'matricule' => $matricule, 'first_name' => $first, 'last_name' => $last,
                'email' => $email, 'phone' => '+261 34 00 000 ' . substr($matricule, -2), 'job_title' => $job, 'department' => $dept,
                'hire_date' => $hire, 'status' => 'active', 'manager_id' => $managerIds[$orgId] ?? null,
            ]);
            // Le premier employé de chaque organisation sert de manager aux suivants.
            $managerIds[$orgId] ??= $empId;
        }
    }
}
