<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class PrivateDocumentService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function store(
        int $organizationId,
        int $userId,
        ?int $employeeId,
        ?int $contractId,
        string $title,
        string $documentType,
        string $sourceModule,
        string $mimeType,
        string $contents
    ): int {
        $extensions = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];
        if (! isset($extensions[$mimeType]) || $contents === '') {
            throw new \InvalidArgumentException('Le type ou le contenu du document est invalide.');
        }
        if ($employeeId && ! $this->db->table('employees')->where('id', $employeeId)
            ->where('organization_id', $organizationId)->countAllResults()) {
            throw new \InvalidArgumentException('Le salarié ne relève pas de l’organisation active.');
        }
        if ($contractId && ! $this->db->table('contracts')->where('id', $contractId)
            ->where('organization_id', $organizationId)->countAllResults()) {
            throw new \InvalidArgumentException('Le contrat ne relève pas de l’organisation active.');
        }

        $folder = 'private_documents/' . $organizationId;
        $absoluteFolder = WRITEPATH . $folder;
        if (! is_dir($absoluteFolder) && ! mkdir($absoluteFolder, 0750, true) && ! is_dir($absoluteFolder)) {
            throw new RuntimeException('Le répertoire privé de documents ne peut pas être créé.');
        }
        $storedName = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
        $absolutePath = $absoluteFolder . DIRECTORY_SEPARATOR . $storedName;
        if (file_put_contents($absolutePath, $contents, LOCK_EX) === false) {
            throw new RuntimeException('Le fichier privé ne peut pas être écrit.');
        }
        chmod($absolutePath, 0640);

        $relativePath = $folder . '/' . $storedName;
        $size = (int) filesize($absolutePath);
        $hash = hash_file('sha256', $absolutePath);
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $this->db->table('documents')->insert([
                'organization_id' => $organizationId,
                'employee_id' => $employeeId,
                'contract_id' => $contractId,
                'uploaded_by' => $userId,
                'doc_type' => $documentType,
                'title' => $title,
                'file_path' => $relativePath,
                'mime_type' => $mimeType,
                'file_size' => $size,
                'sha256' => $hash,
                'source_module' => $sourceModule,
                'status' => 'final',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $documentId = (int) $this->db->insertID();
            $this->db->table('document_versions')->insert([
                'document_id' => $documentId,
                'version_number' => 1,
                'file_path' => $relativePath,
                'sha256' => $hash,
                'file_size' => $size,
                'uploaded_by' => $userId,
                'comment' => 'Version initiale',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->db->table('document_access_logs')->insert([
                'document_id' => $documentId,
                'user_id' => $userId,
                'action' => 'view',
                'created_at' => $now,
            ]);
            if (! $this->db->transStatus()) {
                throw new RuntimeException('Les métadonnées du document n’ont pas pu être enregistrées.');
            }
            $this->db->transCommit();
            return $documentId;
        } catch (\Throwable $error) {
            $this->db->transRollback();
            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }
            throw $error;
        }
    }
}
