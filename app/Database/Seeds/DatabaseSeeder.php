<?php

namespace App\Database\Seeds;

/**
 * Jeu de données identique chez Tsiory et Olivier.
 *   php spark db:seed DatabaseSeeder
 * L'ordre compte (clés étrangères) : ne pas le modifier.
 */
class DatabaseSeeder extends LexoraSeeder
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
