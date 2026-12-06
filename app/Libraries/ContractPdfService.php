<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

class ContractPdfService
{
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function generateContract(int $contractId, int $versionId, int $organizationId, int $userId): int
    {
        $contract = $this->db->table('contracts c')
            ->select('c.*, e.first_name, e.last_name, e.matricule, e.hire_date, e.email, e.address, ct.label AS contract_type_label')
            ->join('employees e', 'e.id = c.employee_id')
            ->join('contract_types ct', 'ct.id = c.contract_type_id')
            ->where('c.id', $contractId)->where('c.organization_id', $organizationId)
            ->get()->getRowArray();
        $version = $this->db->table('contract_versions')
            ->where('id', $versionId)->where('contract_id', $contractId)->get()->getRowArray();
        if (! $contract || ! $version) {
            throw new \InvalidArgumentException('Le contrat ou sa version est introuvable dans l’organisation active.');
        }
        if (! empty($version['pdf_document_id'])) {
            return (int) $version['pdf_document_id'];
        }

        $terms = (new EmployeeContractService($this->db))
            ->contractTermsAtDate($contractId, $organizationId, $contract['start_date']);
        $clauses = $this->db->table('contract_clauses')->where('contract_version_id', $versionId)
            ->orderBy('position')->orderBy('id')->get()->getResultArray();
        $html = $this->documentHtml(
            'Contrat de travail',
            $contract['reference'] . ' — version ' . $version['version_number'],
            [
                'Modèle' => $version['template_code'] ?? 'Modèle interne',
                'Employé' => $contract['first_name'] . ' ' . $contract['last_name'],
                'Matricule' => $contract['matricule'],
                'Date d’embauche' => $contract['hire_date'] ?? '',
                'E-mail' => $contract['email'] ?? '',
                'Adresse' => $contract['address'] ?? '',
                'Type de contrat' => $contract['contract_type_label'],
                'Période' => $contract['start_date'] . ' au ' . ($contract['end_date'] ?: 'terme non précisé'),
                'Poste' => $terms['job_title'] ?? 'Non renseigné',
                'Catégorie / groupe' => ($terms['category_label'] ?? 'Non renseignée') . ' / ' . ($terms['group_label'] ?? 'Non renseigné'),
                'Salaire de base' => number_format((float) $terms['base_salary'], 2, ',', ' ') . ' ' . $contract['salary_currency'],
                'Heures hebdomadaires' => $contract['weekly_hours'],
            ],
            (string) ($version['content'] ?? ''),
            $clauses,
            (string) ($contract['first_name'] . ' ' . $contract['last_name'])
        );
        $documentId = $this->savePdf(
            $organizationId,
            $userId,
            (int) $contract['employee_id'],
            $contractId,
            'Contrat ' . $contract['reference'] . ' — version ' . $version['version_number'],
            'contract',
            'contract-version',
            $html
        );
        if (! $this->db->table('contract_versions')->where('id', $versionId)->where('contract_id', $contractId)
            ->update(['pdf_document_id' => $documentId, 'updated_at' => date('Y-m-d H:i:s')])) {
            throw new RuntimeException('Le PDF a été créé, mais son lien avec la version du contrat n’a pas pu être enregistré.');
        }
        return $documentId;
    }

    public function generateAmendment(int $amendmentId, int $organizationId, int $userId): int
    {
        $amendment = $this->db->table('contract_amendments a')
            ->select('a.*, c.id AS contract_id, c.organization_id, c.employee_id, c.reference, c.salary_currency, e.first_name, e.last_name, e.matricule')
            ->join('contracts c', 'c.id = a.contract_id')
            ->join('employees e', 'e.id = c.employee_id')
            ->where('a.id', $amendmentId)->where('c.organization_id', $organizationId)
            ->get()->getRowArray();
        if (! $amendment) {
            throw new \InvalidArgumentException('Avenant introuvable dans l’organisation active.');
        }
        if (! empty($amendment['document_id'])) {
            return (int) $amendment['document_id'];
        }

        $oldValues = json_decode((string) $amendment['old_values'], true) ?: [];
        $newValues = json_decode((string) $amendment['new_values'], true) ?: [];
        $html = $this->documentHtml(
            'Avenant au contrat de travail',
            $amendment['reference'] . ' — avenant n°' . $amendment['amendment_number'],
            [
                'Employé' => $amendment['first_name'] . ' ' . $amendment['last_name'],
                'Matricule' => $amendment['matricule'],
                'Date d’effet déclarée' => $amendment['effective_date'],
                'Motif' => $amendment['reason'] ?? '',
                'Poste avant / après' => ($oldValues['job_title'] ?? '—') . ' / ' . ($newValues['job_title'] ?? '—'),
                'Salaire avant / après' => number_format((float) ($oldValues['salary'] ?? 0), 2, ',', ' ')
                    . ' / ' . number_format((float) ($newValues['salary'] ?? 0), 2, ',', ' ') . ' ' . $amendment['salary_currency'],
                'Catégorie avant / après' => ($oldValues['category_id'] ?? '—') . ' / ' . ($newValues['category_id'] ?? '—'),
                'Groupe avant / après' => ($oldValues['group_id'] ?? '—') . ' / ' . ($newValues['group_id'] ?? '—'),
            ],
            '',
            [],
            $amendment['first_name'] . ' ' . $amendment['last_name']
        );
        $documentId = $this->savePdf(
            $organizationId,
            $userId,
            (int) $amendment['employee_id'],
            (int) $amendment['contract_id'],
            'Avenant ' . $amendment['reference'] . ' n°' . $amendment['amendment_number'],
            'amendment',
            'contract-amendment',
            $html
        );
        if (! $this->db->table('contract_amendments')->where('id', $amendmentId)
            ->update(['document_id' => $documentId, 'updated_at' => date('Y-m-d H:i:s')])) {
            throw new RuntimeException('Le PDF a été créé, mais son lien avec l’avenant n’a pas pu être enregistré.');
        }
        return $documentId;
    }

    private function savePdf(
        int $organizationId,
        int $userId,
        int $employeeId,
        int $contractId,
        string $title,
        string $documentType,
        string $sourceModule,
        string $html
    ): int {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        return (new PrivateDocumentService($this->db))->store(
            $organizationId,
            $userId,
            $employeeId,
            $contractId,
            $title,
            $documentType,
            $sourceModule,
            'application/pdf',
            $pdf->output()
        );
    }

    private function documentHtml(string $title, string $reference, array $fields, string $content, array $clauses, string $employeeName): string
    {
        $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fieldRows = '';
        foreach ($fields as $label => $value) {
            $fieldRows .= '<tr><th>' . $escape($label) . '</th><td>' . nl2br($escape($value)) . '</td></tr>';
        }
        $clauseSections = '';
        foreach ($clauses as $clause) {
            $clauseSections .= '<section><h3>' . $escape($clause['title']) . '</h3><p>' . nl2br($escape($clause['body'])) . '</p></section>';
        }
        $contentSection = $content === '' ? '' : '<section><h2>Texte contractuel</h2><p>' . nl2br($escape($content)) . '</p></section>';

        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>
            body{font-family:"DejaVu Sans",sans-serif;font-size:10pt;color:#1f2937;line-height:1.45}
            h1{font-size:19pt;color:#173b67;margin-bottom:4px}h2{font-size:13pt;margin-top:24px}
            h3{font-size:11pt;margin-bottom:5px}p{white-space:normal}
            .reference{color:#566579;margin-bottom:20px}table{width:100%;border-collapse:collapse}
            th,td{border:1px solid #d5dce5;padding:7px;text-align:left;vertical-align:top}
            th{width:28%;background:#f2f5f9}section{page-break-inside:avoid}
            .notice{margin-top:24px;padding:10px;border:1px solid #e6c46a;background:#fff9e6;font-size:9pt}
            .signatures{margin-top:32px;display:flex;justify-content:space-between}
            </style></head><body><h1>' . $escape($title) . '</h1><div class="reference">' . $escape($reference) . '</div>
            <table>' . $fieldRows . '</table>' . $contentSection . $clauseSections . '
            <div class="notice">Document généré à partir des informations enregistrées dans LEXORA. Les parties habilitées doivent vérifier le modèle, les données et les clauses avant signature. Le présent PDF et les signatures horodatées ne constituent pas une garantie de validité juridique.</div>
            <div class="signatures"><div>Employeur — date / signature</div><div>' . $escape($employeeName) . ' — date / signature</div></div>
            </body></html>';
    }
}
