<?php

namespace App\Controllers;

use App\Libraries\WorkspaceContext;

class Vault extends BaseController
{
    public function index()
    {
        $context = new WorkspaceContext();
        if (! $context->can('vault.view')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }

        $documentQuery = $context->db()->table('documents d')
            ->select('d.id, d.title, d.doc_type, d.status, d.mime_type, d.file_size, d.created_at, d.employee_id, e.matricule, e.first_name, e.last_name')
            ->join('employees e', 'e.id = d.employee_id', 'left')
            ->where('d.organization_id', $context->organizationId())
            ->orderBy('d.created_at', 'DESC')->limit(200);
        $selfService = ! $context->hasAnyRole(['admin', 'rh', 'manager', 'juriste']);
        if ($selfService) {
            $documentQuery->where('d.employee_id', $context->employeeId() ?? 0);
        }
        $documents = $documentQuery->get()->getResultArray();
        $employees = $context->db()->table('employees')->select('id, matricule, first_name, last_name')
            ->where('organization_id', $context->organizationId())->orderBy('last_name')->get()->getResultArray();
        $folders = $context->db()->table('document_folders')->select('id, name, employee_id')
            ->where('organization_id', $context->organizationId())->orderBy('name')->get()->getResultArray();

        return view('vault/index', [
            'title' => 'Coffre-fort documentaire',
            'documents' => $documents,
            'employees' => $employees,
            'folders' => $folders,
            'canManage' => $context->can('vault.manage'),
        ]);
    }

    public function upload()
    {
        $context = new WorkspaceContext();
        if (! $context->can('vault.manage')) {
            return redirect()->to('/coffre-fort')->with('error', 'Vous ne disposez pas des droits nécessaires pour déposer un document.');
        }

        if (! $this->validate([
            'title' => 'required|max_length[190]',
            'doc_type' => 'required|max_length[50]',
            'employee_id' => 'permit_empty|is_natural_no_zero',
            'document' => 'uploaded[document]|max_size[document,15360]',
        ])) {
            return redirect()->back()->withInput()->with('error', implode(' ', $this->validator->getErrors()));
        }

        $upload = $this->request->getFile('document');
        if (! $upload || ! $upload->isValid()) {
            return redirect()->back()->with('error', 'Le fichier transmis est invalide.');
        }
        $allowedMimeTypes = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
        ];
        $mime = (string) $upload->getMimeType();
        $extension = strtolower((string) $upload->getExtension());
        if (! isset($allowedMimeTypes[$mime]) || $allowedMimeTypes[$mime] !== $extension) {
            return redirect()->back()->with('error', 'Formats autorisés : PDF, JPEG et PNG.');
        }

        $employeeId = $this->request->getPost('employee_id');
        $employeeId = $employeeId ? (int) $employeeId : null;
        if ($employeeId && ! $context->db()->table('employees')->where('id', $employeeId)
            ->where('organization_id', $context->organizationId())->countAllResults()) {
            return redirect()->back()->withInput()->with('error', 'Employé introuvable dans l’organisation active.');
        }

        $folder = 'private_documents/' . $context->organizationId();
        $absoluteFolder = WRITEPATH . $folder;
        if (! is_dir($absoluteFolder) && ! mkdir($absoluteFolder, 0750, true) && ! is_dir($absoluteFolder)) {
            return redirect()->back()->with('error', 'Le répertoire privé de documents ne peut pas être créé.');
        }
        $storedName = $upload->getRandomName();
        $upload->move($absoluteFolder, $storedName);
        $absolutePath = $absoluteFolder . DIRECTORY_SEPARATOR . $storedName;
        $relativePath = $folder . '/' . $storedName;
        $size = (int) filesize($absolutePath);
        $hash = hash_file('sha256', $absolutePath);
        $now = date('Y-m-d H:i:s');

        $context->db()->transStart();
        $context->db()->table('documents')->insert([
            'organization_id' => $context->organizationId(),
            'employee_id' => $employeeId,
            'uploaded_by' => $context->userId(),
            'doc_type' => trim((string) $this->request->getPost('doc_type')),
            'title' => trim((string) $this->request->getPost('title')),
            'file_path' => $relativePath,
            'mime_type' => $mime,
            'file_size' => $size,
            'sha256' => $hash,
            'source_module' => 'coffre-fort',
            'status' => 'final',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $documentId = (int) $context->db()->insertID();
        $context->db()->table('document_versions')->insert([
            'document_id' => $documentId,
            'version_number' => 1,
            'file_path' => $relativePath,
            'sha256' => $hash,
            'file_size' => $size,
            'uploaded_by' => $context->userId(),
            'comment' => 'Version initiale',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $context->db()->table('document_access_logs')->insert([
            'document_id' => $documentId,
            'user_id' => $context->userId(),
            'action' => 'view',
            'ip_address' => service('request')->getIPAddress(),
            'created_at' => $now,
        ]);
        $context->db()->transComplete();

        if (! $context->db()->transStatus()) {
            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }
            return redirect()->back()->with('error', 'Le document n’a pas pu être enregistré.');
        }
        $context->audit('document.uploaded', 'documents', $documentId, null, ['title' => $this->request->getPost('title')]);

        return redirect()->to('/coffre-fort')->with('success', 'Document ajouté au coffre-fort privé.');
    }

    public function uploadVersion(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('vault.manage')) {
            return redirect()->to('/coffre-fort')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $document = $context->db()->table('documents')->where('id', $id)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $document) {
            return redirect()->to('/coffre-fort')->with('error', 'Document introuvable dans l’organisation active.');
        }
        if (! $this->validate([
            'document' => 'uploaded[document]|max_size[document,15360]',
            'comment' => 'permit_empty|max_length[190]',
        ])) {
            return redirect()->back()->with('error', implode(' ', $this->validator->getErrors()));
        }
        $upload = $this->request->getFile('document');
        if (! $upload || ! $upload->isValid()) {
            return redirect()->back()->with('error', 'Le fichier transmis est invalide.');
        }
        $allowedMimeTypes = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
        $mime = (string) $upload->getMimeType();
        $extension = strtolower((string) $upload->getExtension());
        if (! isset($allowedMimeTypes[$mime]) || $allowedMimeTypes[$mime] !== $extension) {
            return redirect()->back()->with('error', 'Formats autorisés : PDF, JPEG et PNG.');
        }

        $folder = 'private_documents/' . $context->organizationId();
        $absoluteFolder = WRITEPATH . $folder;
        if (! is_dir($absoluteFolder) && ! mkdir($absoluteFolder, 0750, true) && ! is_dir($absoluteFolder)) {
            return redirect()->back()->with('error', 'Le répertoire privé de documents ne peut pas être créé.');
        }
        $storedName = $upload->getRandomName();
        $upload->move($absoluteFolder, $storedName);
        $absolutePath = $absoluteFolder . DIRECTORY_SEPARATOR . $storedName;
        $relativePath = $folder . '/' . $storedName;
        $lastVersion = $context->db()->table('document_versions')->selectMax('version_number')
            ->where('document_id', $id)->get()->getRowArray();
        $versionNumber = (int) ($lastVersion['version_number'] ?? 0) + 1;
        $size = (int) filesize($absolutePath);
        $hash = hash_file('sha256', $absolutePath);
        $now = date('Y-m-d H:i:s');

        $context->db()->transStart();
        $context->db()->table('document_versions')->insert([
            'document_id' => $id,
            'version_number' => $versionNumber,
            'file_path' => $relativePath,
            'sha256' => $hash,
            'file_size' => $size,
            'uploaded_by' => $context->userId(),
            'comment' => $this->request->getPost('comment') ?: 'Nouvelle version',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $context->db()->table('documents')->where('id', $id)->update([
            'file_path' => $relativePath,
            'mime_type' => $mime,
            'file_size' => $size,
            'sha256' => $hash,
            'updated_at' => $now,
        ]);
        $context->db()->transComplete();
        if (! $context->db()->transStatus()) {
            if (is_file($absolutePath)) unlink($absolutePath);
            return redirect()->to('/coffre-fort')->with('error', 'La nouvelle version n’a pas pu être enregistrée.');
        }
        $context->audit('document.version_uploaded', 'documents', $id, null, ['version_number' => $versionNumber]);
        return redirect()->to('/coffre-fort')->with('success', 'Nouvelle version déposée.');
    }

    public function download(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('vault.view') && ! $context->can('contracts.view')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $document = $context->db()->table('documents')->where('id', $id)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        $isOwnDocument = $document && $context->employeeId()
            && (int) $document['employee_id'] === $context->employeeId();
        $isContractDocument = $document && ! empty($document['contract_id']) && $context->can('contracts.view');
        if (! $context->can('vault.view') && ! $isOwnDocument && ! $isContractDocument) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Ce document n’est pas accessible à votre compte.');
        }
        if ($document && ! $context->hasAnyRole(['admin', 'rh', 'manager', 'juriste'])
            && (int) $document['employee_id'] !== (int) ($context->employeeId() ?? 0)) {
            return redirect()->to('/coffre-fort')->with('error', 'Ce document n’est pas accessible à votre compte.');
        }
        if (! $document || empty($document['file_path'])) {
            return redirect()->to('/coffre-fort')->with('error', 'Document introuvable ou sans fichier.');
        }

        $base = realpath(WRITEPATH . 'private_documents/' . $context->organizationId());
        $path = realpath(WRITEPATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $document['file_path']));
        if (! $base || ! $path || ! is_file($path) || ! str_starts_with($path, $base . DIRECTORY_SEPARATOR)) {
            return redirect()->to('/coffre-fort')->with('error', 'Le fichier privé est absent ou son chemin est invalide.');
        }

        $context->db()->table('document_access_logs')->insert([
            'document_id' => $id,
            'user_id' => $context->userId(),
            'action' => 'download',
            'ip_address' => service('request')->getIPAddress(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $context->audit('document.downloaded', 'documents', $id);

        return $this->response->download($path, null)->setFileName(basename($path))
            ->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
