<?php

namespace App\Libraries;

use CodeIgniter\HTTP\IncomingRequest;

/**
 * Signature manuscrite numérique : nom saisi + dessin (PNG) envoyé par le navigateur.
 * Le dessin est contrôlé côté serveur (format PNG, taille, non vide) avant enregistrement.
 */
class SignatureImage
{
    private const MAX_DATA_LENGTH = 400000;
    private const MAX_WIDTH = 1400;
    private const MAX_HEIGHT = 700;

    /** @return array{name:string,image:string} */
    public static function fromRequest(IncomingRequest $request): array
    {
        $rawName = $request->getPost('signature_name');
        $rawImage = $request->getPost('signature_image');
        if (! is_scalar($rawName) || ! is_scalar($rawImage)) {
            throw new \InvalidArgumentException('La signature envoyée n’est pas valide.');
        }
        $name = trim((string) $rawName);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 190) {
            throw new \InvalidArgumentException('Indiquez votre nom complet (2 à 190 caractères) pour signer.');
        }
        $data = (string) $rawImage;
        if ($data === '' || ! preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $data, $m)) {
            throw new \InvalidArgumentException('Dessinez votre signature dans le cadre avant de signer.');
        }
        if (strlen($data) > self::MAX_DATA_LENGTH) {
            throw new \InvalidArgumentException('La signature dessinée est trop volumineuse.');
        }
        $binary = base64_decode($m[1], true);
        $info = $binary === false ? false : @getimagesizefromstring($binary);
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > self::MAX_WIDTH || $info[1] > self::MAX_HEIGHT || $info[0] < 50 || $info[1] < 20) {
            throw new \InvalidArgumentException('La signature dessinée n’est pas une image valide.');
        }
        if (function_exists('imagecreatefromstring') && ! self::hasInk($binary, $info[0], $info[1])) {
            throw new \InvalidArgumentException('Le cadre de signature est vide : dessinez votre signature.');
        }

        return ['name' => $name, 'image' => $data];
    }

    public static function currentUserName(): string
    {
        try {
            $context = new WorkspaceContext();
            $row = $context->db()->table('users')->select('name')->where('id', $context->userId())->get()->getRowArray();

            return (string) ($row['name'] ?? '');
        } catch (\Throwable) {
            return '';
        }
    }

    private static function hasInk(string $binary, int $width, int $height): bool
    {
        $image = @imagecreatefromstring($binary);
        if ($image === false) {
            return false;
        }
        for ($y = 0; $y < $height; $y += 3) {
            for ($x = 0; $x < $width; $x += 3) {
                $color = imagecolorat($image, $x, $y);
                if ((($color >> 24) & 0x7F) < 100) {
                    return true;
                }
            }
        }

        return false;
    }
}
