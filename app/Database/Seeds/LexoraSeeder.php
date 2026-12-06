<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Classe de base des seeders Lexora Work : petites aides communes.
 * (abstraite : ne se lance pas directement)
 */
abstract class LexoraSeeder extends Seeder
{
    protected const ORG1 = 'Entreprise Démo SARL';
    protected const ORG2 = 'Société Test SA';

    /** Mot de passe de tous les comptes de test. */
    protected const DEMO_PASSWORD = 'Lexora@2026';

    protected function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /**
     * Insère une ligne et renvoie son id.
     * $ts : 'both' (created_at + updated_at), 'created' (created_at seul) ou null (aucun).
     */
    protected function put(string $table, array $row, ?string $ts = 'both'): int
    {
        if ($ts === 'both') {
            $row += ['created_at' => $this->now(), 'updated_at' => $this->now()];
        } elseif ($ts === 'created') {
            $row += ['created_at' => $this->now()];
        }
        $this->db->table($table)->insert($row);

        return (int) $this->db->insertID();
    }

    protected function one(string $table, array $where): object
    {
        $row = $this->db->table($table)->where($where)->get()->getRow();
        if ($row === null) {
            throw new \RuntimeException("Seeder : ligne introuvable dans {$table} (" . json_encode($where) . '). Lancez d\'abord les seeders précédents.');
        }

        return $row;
    }

    protected function orgId(string $name): int
    {
        return (int) $this->one('organizations', ['name' => $name])->id;
    }

    protected function empId(string $matricule, string $org = self::ORG1): int
    {
        return (int) $this->one('employees', ['organization_id' => $this->orgId($org), 'matricule' => $matricule])->id;
    }

    protected function userId(string $email): int
    {
        return (int) $this->one('users', ['email' => $email])->id;
    }

    protected function roleId(string $code): int
    {
        return (int) $this->one('roles', ['code' => $code])->id;
    }

    protected function categoryId(string $code): int
    {
        return (int) $this->one('professional_categories', ['code' => $code])->id;
    }

    /** id de la ligne category_groups pour (catégorie, numéro de groupe 1..5). */
    protected function groupId(string $categoryCode, int $groupNumber): int
    {
        return (int) $this->one('category_groups', ['category_id' => $this->categoryId($categoryCode), 'group_number' => $groupNumber])->id;
    }

    protected function groupNumber(int $groupId): int
    {
        return (int) $this->one('category_groups', ['id' => $groupId])->group_number;
    }

    protected function fingerprint(string $seed): string
    {
        return hash('sha256', $seed);
    }

    protected function monthsBetween(string $from, string $to): int
    {
        $diff = (new \DateTime($from))->diff(new \DateTime($to));

        return $diff->y * 12 + $diff->m;
    }

    /** Jours fériés d'une année : dates fixes + jours mobiles liés à Pâques (à confirmer par le décret annuel). */
    protected function holidays(int $year): array
    {
        $fixed = ["{$year}-01-01" => 'Jour de l\'An', "{$year}-03-29" => 'Commémoration de 1947', "{$year}-05-01" => 'Fête du Travail',
                  "{$year}-06-26" => 'Fête de l\'Indépendance', "{$year}-08-15" => 'Assomption', "{$year}-11-01" => 'Toussaint', "{$year}-12-25" => 'Noël'];

        // Pâques (algorithme de Meeus / Jones / Butcher)
        $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100;
        $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
        $easter = new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day));

        foreach (['+1 day' => 'Lundi de Pâques', '+39 days' => 'Ascension', '+50 days' => 'Lundi de Pentecôte'] as $offset => $name) {
            $date = (clone $easter)->modify($offset)->format('Y-m-d');
            $fixed[$date] ??= $name; // évite le doublon si la date tombe sur un férié fixe
        }
        ksort($fixed);

        return $fixed;
    }
}
