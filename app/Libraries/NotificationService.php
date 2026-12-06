<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

class NotificationService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    public function notify(
        int $userId,
        string $type,
        string $message,
        ?int $organizationId = null,
        ?string $title = null,
        ?string $link = null,
        ?string $relatedType = null,
        ?int $relatedId = null
    ): ?int {
        if ($userId < 1 || trim($type) === '' || strlen($type) > 100 || trim($message) === '') {
            throw new \InvalidArgumentException('Le destinataire, le type et le message de notification sont obligatoires.');
        }
        if (! $this->db->table('users')->where('id', $userId)->countAllResults()) {
            throw new \InvalidArgumentException('Le destinataire de la notification est introuvable.');
        }
        if ($organizationId !== null && ! $this->db->table('organization_users')->where('user_id', $userId)
            ->where('organization_id', $organizationId)->where('is_active', 1)->countAllResults()) {
            throw new \InvalidArgumentException('Le destinataire n’appartient pas à cette organisation.');
        }

        $preference = $this->db->table('notification_preferences')
            ->where('user_id', $userId)->where('notification_type', $type)->get()->getRowArray();
        if ($preference && ! (int) $preference['internal_enabled']) {
            return null;
        }

        $this->db->table('notifications')->insert([
            'organization_id' => $organizationId,
            'user_id' => $userId,
            'type' => trim($type),
            'title' => $title === null ? null : mb_substr(trim($title), 0, 190),
            'message' => trim($message),
            'link' => $link === null ? null : mb_substr(trim($link), 0, 255),
            'source_module' => $relatedType === null ? null : mb_substr(trim($relatedType), 0, 50),
            'related_type' => $relatedType === null ? null : mb_substr(trim($relatedType), 0, 50),
            'related_id' => $relatedId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return (int) $this->db->insertID();
    }
}
