<?php

namespace App\Database\Seeds;

/**
 * Seeder par défaut : données de référence uniquement, SANS donnée de test.
 *   php spark db:seed DatabaseSeeder
 * Pour les données de démonstration : php spark db:seed DemoSeeder
 */
class DatabaseSeeder extends LexoraSeeder
{
    public function run(): void
    {
        $this->call('ReferenceSeeder');
    }
}
