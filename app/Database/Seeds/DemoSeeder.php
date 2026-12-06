<?php

namespace App\Database\Seeds;

/**
 * Données de DÉMONSTRATION (fausses entreprises, employés, contrats, congés, litiges).
 *   php spark db:seed DemoSeeder
 * Alternative à DatabaseSeeder (données réelles) : ne jamais lancer les deux sur la même base.
 * L'ordre compte (clés étrangères) : ne pas le modifier.
 */
class DemoSeeder extends LexoraSeeder
{
    public function run(): void
    {
        // Socle commun (figé)
        $this->call('SocleSeeder');
        $this->call('EmployeesSeeder');
        $this->call('ContractsSeeder');

        // Part de Tsiory
        $this->call('CongesSeeder');
        $this->call('SimulateursSeeder');
        $this->call('FinContratSeeder');

        // Part d'Olivier
        $this->call('LitigesSeeder');
        $this->call('ModulesRestantsSeeder');
    }
}
