<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Signature visible : nom du signataire et signature dessinée (image PNG) conservés avec l'empreinte technique.
 */
class SignatureVisible extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('electronic_signatures', [
            'signer_name' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
            'signature_image' => ['type' => 'MEDIUMTEXT', 'null' => true],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('electronic_signatures', ['signer_name', 'signature_image']);
    }
}
