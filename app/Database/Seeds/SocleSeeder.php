<?php

namespace App\Database\Seeds;

/**
 * Socle commun : convention, organisations, rôles, permissions, comptes de base,
 * catégories professionnelles et groupes 1 à 5.
 * Identique chez Tsiory et Olivier.
 */
class SocleSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $agreement = $this->put('collective_agreements', [
            'name'           => 'Classification des emplois (données de test)',
            'reference'      => 'À renseigner — décret de classification à confirmer',
            'effective_from' => '2026-01-01',
            'is_current'     => 1,
            'to_confirm'     => 1,
            'notes'          => 'Valeurs fictives pour le développement.',
        ]);

        // --- Rôles
        $roles = [
            'admin'    => ['Administrateur', 'Accès complet à la plateforme'],
            'rh'       => ['Responsable RH', 'Gère employés, contrats, congés et fins de contrat'],
            'manager'  => ['Manager', 'Valide les demandes de congé de son équipe'],
            'employee' => ['Employé', 'Consulte son dossier et fait ses demandes'],
            'juriste'  => ['Juriste', 'Bibliothèque juridique, litiges, conciliation'],
        ];
        $roleIds = [];
        foreach ($roles as $code => [$label, $desc]) {
            $roleIds[$code] = $this->put('roles', ['code' => $code, 'label' => $label, 'description' => $desc]);
        }

        // --- Permissions (code => [libellé, module])
        $permissions = [
            'users.manage'          => ['Gérer les utilisateurs et rôles', 'socle'],
            'audit.view'            => ['Consulter le journal d\'audit', 'socle'],
            'employees.view'        => ['Voir les employés', 'employes'],
            'employees.manage'      => ['Créer / modifier les employés', 'employes'],
            'contracts.view'        => ['Voir les contrats', 'contrats'],
            'contracts.manage'      => ['Créer / modifier les contrats et avenants', 'contrats'],
            'contracts.sign'        => ['Signer un contrat ou un avenant', 'contrats'],
            'leaves.request'        => ['Faire une demande de congé', 'conges'],
            'leaves.approve'        => ['Valider les demandes de congé', 'conges'],
            'leaves.settings'       => ['Paramétrer la politique de congés', 'conges'],
            'simulators.use'        => ['Utiliser les simulateurs', 'simulateurs'],
            'terminations.manage'   => ['Gérer les fins de contrat', 'fin-de-contrat'],
            'disputes.manage'       => ['Gérer litiges et conciliations', 'litiges'],
            'legal.library.view'    => ['Consulter la bibliothèque juridique', 'juridique'],
            'legal.library.manage'  => ['Alimenter la bibliothèque juridique', 'juridique'],
            'vault.view'            => ['Consulter le coffre-fort documentaire', 'coffre-fort'],
            'vault.manage'          => ['Gérer le coffre-fort documentaire', 'coffre-fort'],
        ];
        $permIds = [];
        foreach ($permissions as $code => [$label, $module]) {
            $permIds[$code] = $this->put('permissions', ['code' => $code, 'label' => $label, 'module' => $module]);
        }

        $grants = [
            'admin'    => array_keys($permissions),
            'rh'       => ['employees.view', 'employees.manage', 'contracts.view', 'contracts.manage', 'contracts.sign', 'leaves.request', 'leaves.approve',
                           'leaves.settings', 'simulators.use', 'terminations.manage', 'disputes.manage', 'legal.library.view', 'vault.view', 'vault.manage'],
            'manager'  => ['employees.view', 'leaves.request', 'leaves.approve', 'simulators.use', 'legal.library.view', 'vault.view'],
            'employee' => ['leaves.request', 'simulators.use', 'legal.library.view', 'vault.view'],
            'juriste'  => ['employees.view', 'contracts.view', 'disputes.manage', 'legal.library.view', 'legal.library.manage', 'audit.view', 'simulators.use'],
        ];
        foreach ($grants as $role => $codes) {
            foreach ($codes as $code) {
                $this->put('role_permissions', ['role_id' => $roleIds[$role], 'permission_id' => $permIds[$code]], null);
            }
        }

        // --- Organisations
        $org1 = $this->put('organizations', [
            'name' => self::ORG1, 'legal_form' => 'SARL', 'nif' => 'TEST-NIF-0001', 'stat' => 'TEST-STAT-0001', 'rcs' => 'TEST-RCS-0001',
            'address' => 'Lot 00, Antananarivo (donnée de test)', 'phone' => '+261 20 00 000 01', 'email' => 'contact@entreprise-demo.test',
            'collective_agreement_id' => $agreement, 'is_active' => 1,
        ]);
        $org2 = $this->put('organizations', [
            'name' => self::ORG2, 'legal_form' => 'SA', 'nif' => 'TEST-NIF-0002', 'stat' => 'TEST-STAT-0002', 'rcs' => 'TEST-RCS-0002',
            'address' => 'Lot 00, Toamasina (donnée de test)', 'phone' => '+261 20 00 000 02', 'email' => 'contact@societe-test.test',
            'collective_agreement_id' => $agreement, 'is_active' => 1,
        ]);

        // --- Comptes de base (mot de passe : voir LexoraSeeder::DEMO_PASSWORD)
        $hash = password_hash(self::DEMO_PASSWORD, PASSWORD_DEFAULT);
        $accounts = [
            // email => [nom, rôle, organisations liées, organisation du rôle (null = toutes)]
            'admin@lexora.test'   => ['Admin Lexora', 'admin', [$org1, $org2], null],
            'rh@lexora.test'      => ['Responsable RH', 'rh', [$org1], $org1],
            'juriste@lexora.test' => ['Juriste Lexora', 'juriste', [$org1, $org2], null],
            'manager@lexora.test' => ['Manager Démo', 'manager', [$org1], $org1],
        ];
        $userIds = [];
        foreach ($accounts as $email => [$name, $role, $orgs, $roleOrg]) {
            $uid = $userIds[$email] = $this->put('users', ['name' => $name, 'email' => $email, 'password_hash' => $hash, 'locale' => 'fr', 'is_active' => 1]);
            $this->put('user_roles', ['user_id' => $uid, 'role_id' => $roleIds[$role], 'organization_id' => $roleOrg], 'created');
            foreach ($orgs as $orgId) {
                $this->put('organization_users', ['organization_id' => $orgId, 'user_id' => $uid, 'position_title' => $name, 'is_active' => 1]);
            }
        }

        // --- Catégories professionnelles et groupes 1 à 5 (libellés génériques de test)
        $categories = [
            'OUV' => ['Ouvriers et manœuvres', 1],
            'EMP' => ['Employés', 2],
            'MAI' => ['Agents de maîtrise', 3],
            'CAD' => ['Cadres', 4],
        ];
        foreach ($categories as $code => [$label, $order]) {
            $catId = $this->put('professional_categories', ['code' => $code, 'label' => $label, 'description' => 'Libellé de test à remplacer par la classification officielle', 'sort_order' => $order]);
            for ($g = 1; $g <= 5; $g++) {
                $this->put('category_groups', [
                    'category_id' => $catId, 'group_number' => $g, 'label' => "{$label} — Groupe {$g}",
                    'description' => 'Donnée de test', 'collective_agreement_id' => $agreement,
                ]);
            }
        }

        // --- Journal d'audit (exemples)
        $this->put('audit_logs', ['user_id' => $userIds['admin@lexora.test'], 'organization_id' => $org1, 'action' => 'auth.login', 'ip_address' => '127.0.0.1', 'user_agent' => 'seeder'], 'created');
        $this->put('audit_logs', ['user_id' => $userIds['rh@lexora.test'], 'organization_id' => $org1, 'action' => 'organization.view', 'entity_type' => 'organizations', 'entity_id' => $org1, 'ip_address' => '127.0.0.1', 'user_agent' => 'seeder'], 'created');
    }
}
