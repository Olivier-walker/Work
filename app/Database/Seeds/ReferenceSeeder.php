<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;

/**
 * Données de RÉFÉRENCE : tout ce dont l'application a besoin pour fonctionner, sans aucune donnée fictive.
 *   php spark migrate
 *   php spark db:seed DatabaseSeeder      (ce seeder)
 *
 * Crée : rôles, permissions, catégories et groupes 1 à 5, types de contrat, types de congé, règle de congés
 * (2,5 j/mois), congés spéciaux, tableau du préavis, jours fériés de l'année en cours et de la suivante,
 * coquilles de la bibliothèque juridique, une organisation et un compte administrateur.
 * Les valeurs légales non confirmées gardent to_confirm = 1 : à faire valider par un juriste.
 *
 * Réglages facultatifs dans .env :
 *   lexora.organizationName = "Nom de l'entreprise"
 *   lexora.adminEmail       = admin@votre-entreprise.mg
 *   lexora.adminPassword    = (12 caractères min. ; sinon un mot de passe est généré et affiché)
 *
 * Pour des données de démonstration à la place : php spark db:seed DemoSeeder (jamais les deux).
 */
class ReferenceSeeder extends LexoraSeeder
{
    public const ROLES = [
            'admin'    => ['Administrateur', 'Accès complet à la plateforme'],
            'rh'       => ['Responsable RH', 'Gère employés, contrats, congés et fins de contrat'],
            'manager'  => ['Manager', 'Valide les demandes de congé de son équipe'],
            'employee' => ['Employé', 'Consulte son dossier et fait ses demandes'],
            'juriste'  => ['Juriste', 'Bibliothèque juridique, litiges, conciliation'],
        ];

    public const PERMISSIONS = [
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

    /** Droits par rôle (l'administrateur reçoit toutes les permissions). */
    public static function grants(): array
    {
        return [
            'admin'    => array_keys(self::PERMISSIONS),
            'rh'       => ['employees.view', 'employees.manage', 'contracts.view', 'contracts.manage', 'contracts.sign', 'leaves.request', 'leaves.approve',
                           'leaves.settings', 'simulators.use', 'terminations.manage', 'disputes.manage', 'legal.library.view', 'vault.view', 'vault.manage'],
            'manager'  => ['employees.view', 'leaves.request', 'leaves.approve', 'simulators.use', 'legal.library.view', 'vault.view'],
            'employee' => ['leaves.request', 'simulators.use', 'legal.library.view', 'vault.view'],
            'juriste'  => ['employees.view', 'contracts.view', 'disputes.manage', 'legal.library.view', 'legal.library.manage', 'audit.view', 'simulators.use'],
        ];
    }

    public function run(): void
    {
        if ($this->db->table('roles')->countAllResults() > 0) {
            CLI::error('La base contient déjà des données de référence : seeder interrompu (rien n\'a été modifié).');

            return;
        }

        $agreement = $this->put('collective_agreements', [
            'name' => 'Classification des emplois', 'reference' => 'Décret de classification à confirmer',
            'effective_from' => date('Y') . '-01-01', 'is_current' => 1, 'to_confirm' => 1,
            'notes' => 'Libellés génériques à remplacer par la classification officielle.',
        ]);

        // --- Rôles, permissions, droits
        $roleIds = [];
        foreach (self::ROLES as $code => [$label, $desc]) {
            $roleIds[$code] = $this->put('roles', ['code' => $code, 'label' => $label, 'description' => $desc]);
        }
        $permIds = [];
        foreach (self::PERMISSIONS as $code => [$label, $module]) {
            $permIds[$code] = $this->put('permissions', ['code' => $code, 'label' => $label, 'module' => $module]);
        }
        foreach (self::grants() as $role => $codes) {
            foreach ($codes as $code) {
                $this->put('role_permissions', ['role_id' => $roleIds[$role], 'permission_id' => $permIds[$code]], null);
            }
        }

        // --- Catégories professionnelles et groupes 1 à 5
        foreach (['OUV' => ['Ouvriers et manœuvres', 1], 'EMP' => ['Employés', 2], 'MAI' => ['Agents de maîtrise', 3], 'CAD' => ['Cadres', 4]] as $code => [$label, $order]) {
            $catId = $this->put('professional_categories', ['code' => $code, 'label' => $label, 'description' => 'Libellé à confirmer avec la classification officielle', 'sort_order' => $order]);
            for ($g = 1; $g <= 5; $g++) {
                $this->put('category_groups', ['category_id' => $catId, 'group_number' => $g, 'label' => "{$label} — Groupe {$g}", 'description' => null, 'collective_agreement_id' => $agreement]);
            }
        }

        // --- Contrats et rémunération
        foreach (['CDI' => ['Contrat à durée indéterminée', 0, null, 90], 'CDD' => ['Contrat à durée déterminée', 1, 24, 30], 'STAGE' => ['Convention de stage', 1, 6, 0]] as $code => [$label, $fixed, $max, $trial]) {
            $this->put('contract_types', ['code' => $code, 'label' => $label, 'is_fixed_term' => $fixed, 'max_duration_months' => $max, 'trial_period_days' => $trial, 'description' => 'Durées à valider']);
        }
        foreach ([['OT_RATE_1', 'Majoration heures supplémentaires — 1re tranche', 130], ['OT_RATE_2', 'Majoration heures supplémentaires — 2e tranche', 150],
                  ['NIGHT_RATE', 'Majoration travail de nuit', 130], ['SUNDAY_RATE', 'Majoration travail du dimanche', 140]] as [$code, $label, $value]) {
            $this->put('salary_parameters', ['organization_id' => null, 'code' => $code, 'label' => $label, 'value' => $value, 'unit' => '%', 'effective_from' => date('Y') . '-01-01', 'to_confirm' => 1]);
        }

        // --- Congés
        $typeIds = [];
        foreach (['PAID' => ['Congé payé', 1, 1, 0, null, '#2e7d32'], 'UNPAID' => ['Congé sans solde', 0, 0, 0, null, '#757575'], 'MATERNITY' => ['Congé de maternité', 1, 0, 1, null, '#c2185b'],
                  'PATERNITY' => ['Congé de paternité', 1, 0, 1, 10, '#1565c0'], 'NURSING' => ['Allaitement', 1, 0, 1, null, '#ad1457'], 'EXCEPTIONAL' => ['Permission exceptionnelle', 1, 0, 0, 5, '#ef6c00']] as $code => [$label, $paid, $deducts, $special, $maxDays, $color]) {
            $typeIds[$code] = $this->put('leave_types', ['code' => $code, 'label' => $label, 'is_paid' => $paid, 'deducts_balance' => $deducts, 'is_special' => $special, 'max_days_per_event' => $maxDays, 'color' => $color]);
        }
        $this->put('leave_rules', ['organization_id' => null, 'accrual_days_per_month' => 2.5, 'min_months_before_right' => 12, 'max_carryover_days' => null,
            'effective_from' => '2020-01-01', 'legal_reference' => 'Code du travail, art. 125 et 130 (à confirmer)', 'to_confirm' => 1]);
        foreach ([['MATERNITY', 'MATERNITE', 'Congé de maternité', 6, 8, null, 50, 50, null, null], ['PATERNITY', 'PATERNITE', 'Congé de paternité', null, null, 10, 0, 100, null, null],
                  ['NURSING', 'ALLAITEMENT', 'Allaitement (temps quotidien)', null, null, null, 0, 100, 60, 15]] as [$type, $code, $label, $before, $after, $total, $cnaps, $employer, $nursingMin, $nursingMonths]) {
            $this->put('special_leave_rules', ['leave_type_id' => $typeIds[$type], 'code' => $code, 'label' => $label, 'weeks_before_birth' => $before, 'weeks_after_birth' => $after,
                'total_days' => $total, 'cnaps_share_percent' => $cnaps, 'employer_share_percent' => $employer, 'counts_as_effective_service' => 1,
                'nursing_minutes_per_day' => $nursingMin, 'nursing_max_months' => $nursingMonths, 'legal_reference' => 'À confirmer', 'to_confirm' => 1]);
        }
        foreach ([(int) date('Y'), (int) date('Y') + 1] as $year) {
            foreach ($this->holidays($year) as $date => $name) {
                $this->put('public_holidays', ['organization_id' => null, 'holiday_date' => $date, 'name' => $name, 'year' => $year, 'worked_premium_percent' => 100,
                    'source_decree' => 'À confirmer — décret annuel', 'to_confirm' => 1]);
            }
        }

        // --- Tableau du préavis (groupe × ancienneté)
        foreach (['resignation', 'dismissal'] as $appliesTo) {
            foreach (SimulateursSeeder::GRID as $group => $days) {
                foreach (SimulateursSeeder::BANDS as $idx => [$min, $max]) {
                    $this->put('notice_periods', ['organization_id' => null, 'applies_to' => $appliesTo, 'group_number' => $group, 'seniority_min_months' => $min, 'seniority_max_months' => $max,
                        'notice_days' => $days[$idx], 'legal_reference' => 'Décret n° 2007-009 — tableau à confirmer', 'to_confirm' => 1]);
                }
            }
        }

        // --- Bibliothèque juridique : coquilles à alimenter depuis les sources officielles
        $code = $this->put('legal_sources', ['code' => 'CODE_TRAVAIL', 'title' => 'Code du travail (loi n° 2024-014)', 'source_type' => 'law', 'reference' => 'Loi n° 2024-014 — à vérifier sur la source officielle', 'is_current' => 1]);
        $this->put('legal_texts', ['source_id' => $code, 'title' => 'Code du travail — texte à importer', 'version_label' => 'à importer']);
        $this->put('legal_sources', ['code' => 'DECRET_PREAVIS', 'title' => 'Décret n° 2007-009 (préavis)', 'source_type' => 'decree', 'reference' => 'À confirmer', 'is_current' => 1]);
        $this->put('legal_sources', ['code' => 'DECRET_CLASSIFICATION', 'title' => 'Décret de classification des emplois', 'source_type' => 'decree', 'reference' => 'À confirmer', 'is_current' => 1]);

        // --- Organisation et administrateur
        $orgName = trim((string) env('lexora.organizationName', '')) ?: 'Mon entreprise';
        $orgId = $this->put('organizations', ['name' => $orgName, 'collective_agreement_id' => $agreement, 'is_active' => 1]);
        $this->put('leave_policies', ['organization_id' => $orgId, 'insufficient_balance_action' => 'refuse', 'max_advance_days' => 0, 'auto_split_paid_unpaid' => 1, 'requires_manager_approval' => 1, 'notice_days_before_request' => 0]);
        $this->put('work_calendars', ['organization_id' => $orgId, 'name' => 'Calendrier standard', 'rest_days' => json_encode([0]), 'hours_per_day' => 8, 'hours_per_week' => 40, 'is_default' => 1]);

        $email = strtolower(trim((string) env('lexora.adminEmail', ''))) ?: 'admin@lexora.local';
        $password = (string) env('lexora.adminPassword', '');
        $generated = false;
        if (strlen($password) < 12) {
            $password = bin2hex(random_bytes(8));
            $generated = true;
        }
        $adminId = $this->put('users', ['name' => 'Administrateur', 'email' => $email, 'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'locale' => 'fr', 'is_active' => 1]);
        $this->put('user_roles', ['user_id' => $adminId, 'role_id' => $roleIds['admin'], 'organization_id' => null], 'created');
        $this->put('organization_users', ['organization_id' => $orgId, 'user_id' => $adminId, 'position_title' => 'Administrateur', 'is_active' => 1]);

        CLI::write("Base initialisée. Organisation : {$orgName}", 'green');
        CLI::write("Compte administrateur : {$email}" . ($generated ? " / mot de passe généré : {$password} (à noter puis à changer)" : ' (mot de passe défini dans .env)'), 'yellow');
    }
}
