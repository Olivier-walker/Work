<?php

namespace App\Controllers;

use App\Libraries\TerminationWorkflowService;
use App\Libraries\WorkspaceContext;
use InvalidArgumentException;
use Throwable;

class TerminationWorkflow extends BaseController
{
    public function index()
    {
        $context = new WorkspaceContext();
        \App\Libraries\StatusSync::run($context);
        $canManageTerminations = $context->can('terminations.manage');
        $canSimulate = $context->can('simulators.use');
        if (! $canManageTerminations && ! $canSimulate) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        try {
            $service = new TerminationWorkflowService($context);
            $employees = ($canManageTerminations || $canSimulate) ? $service->employees() : [];
            if ($canSimulate && ! $canManageTerminations && ! $context->can('employees.view')) {
                $employeeId = $context->employeeId();
                $employees = array_values(array_filter(
                    $employees,
                    static fn (array $employee): bool => (int) $employee['id'] === $employeeId
                ));
            }
            return view('termination/index', [
                'title' => 'Simulateurs et fin de contrat',
                'employees' => $employees,
                'terminations' => $canManageTerminations ? $service->terminations() : [],
                'canManageTerminations' => $canManageTerminations,
                'canSimulate' => $canSimulate,
                'canSign' => $context->can('contracts.sign'),
                'currentEmployeeId' => $context->employeeId(),
                'myDocuments' => $context->employeeId() ? $service->documentsToSignFor((int) $context->employeeId()) : [],
            ]);
        } catch (Throwable $exception) {
            log_message('error', 'Termination workflow page failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->to('/tableau-de-bord')->with('error', 'La page ne peut pas être chargée pour le moment.');
        }
    }

    public function simulateLeaveBalance()
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('simulators.use')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $employeeId = $this->simulationEmployeeId($context);
            $service = new TerminationWorkflowService($context);
            $result = $service->simulateLeaveBalance(
                $employeeId,
                $this->postString('as_of')
            );
            return redirect()->back()->with('success', 'Simulation de congés enregistrée.')
                ->with('leave_simulation', $result);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Leave balance simulation failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->back()->withInput()->with('error', 'La simulation n’a pas pu être calculée.');
        }
    }

    public function simulateNotice()
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('simulators.use')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $employeeId = $this->simulationEmployeeId($context);
            $service = new TerminationWorkflowService($context);
            $result = $service->simulateNotice(
                $employeeId,
                $this->postString('letter_received_on'),
                'resignation',
                $this->nullableInt($this->request->getPost('employer_group_number')),
                $this->nullableInt($this->request->getPost('employee_group_number'))
            );
            return redirect()->back()->with('success', 'Simulation de préavis enregistrée.')
                ->with('notice_simulation', $result);
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Notice simulation failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->back()->withInput()->with('error', 'La simulation n’a pas pu être calculée.');
        }
    }

    public function create()
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('terminations.manage')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $service = new TerminationWorkflowService($context);
            $id = $service->createTermination($this->request->getPost());
            return redirect()->to('/fins-contrat')->with('success', 'Dossier de démission #' . $id . ' créé.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Termination creation failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->back()->withInput()->with('error', 'Le dossier de fin de contrat n’a pas pu être créé.');
        }
    }

    public function saveSettlement(int $terminationId)
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('terminations.manage')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $service = new TerminationWorkflowService($context);
            $scenario = $this->postString('scenario');
            $lines = $this->request->getPost('lines');
            if (! is_array($lines)) {
                throw new InvalidArgumentException('Les lignes de calcul sont requises.');
            }
            $service->saveSettlement($terminationId, $scenario, $lines);
            return redirect()->to('/fins-contrat')->with('success', 'Solde de tout compte enregistré en brouillon.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Settlement save failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->back()->withInput()->with('error', 'Le solde de tout compte n’a pas pu être enregistré.');
        }
    }

    public function addDocument(int $terminationId)
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('terminations.manage')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $service = new TerminationWorkflowService($context);
            $service->addDocument($terminationId, $this->request->getPost());
            return redirect()->to('/fins-contrat')->with('success', 'Document ajouté au dossier.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Termination document save failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->back()->withInput()->with('error', 'Le document n’a pas pu être ajouté.');
        }
    }

    public function updateStatus(int $terminationId)
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('terminations.manage')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $service = new TerminationWorkflowService($context);
            $service->updateStatus($terminationId, $this->postString('status'), $context->can('contracts.sign'));
            return redirect()->to('/fins-contrat')->with('success', 'Statut mis à jour.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Termination status update failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->back()->withInput()->with('error', 'Le statut n’a pas pu être mis à jour.');
        }
    }

    public function recalculate(int $terminationId)
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('terminations.manage')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            $result = (new TerminationWorkflowService($context))->recalculateAfterDecision($terminationId);
            return redirect()->to('/fins-contrat')->with('success', 'Préavis recalculé avec le groupe décidé (' . $result['group_label'] . ') : '
                . $result['notice_days'] . ' jours, fin le ' . date('d/m/Y', strtotime($result['notice_end_date']))
                . ($result['to_confirm'] ? ' — estimation, règle à confirmer.' : '.') . ' Les valeurs d’avant la décision restent consultables.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->to('/fins-contrat')->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Termination recalculation failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->to('/fins-contrat')->with('error', 'Le recalcul a échoué.');
        }
    }

    public function requestSignature(int $termDocId)
    {
        try {
            $context = new WorkspaceContext();
            if (! $context->can('terminations.manage')) {
                return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
            }
            (new TerminationWorkflowService($context))->requestDocumentSignature($termDocId);
            return redirect()->to('/fins-contrat')->with('success', 'Signature demandée aux deux parties.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->to('/fins-contrat')->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Termination signature request failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->to('/fins-contrat')->with('error', 'La demande de signature a échoué.');
        }
    }

    public function signDocument(int $termDocId, string $party)
    {
        try {
            $context = new WorkspaceContext();
            if ($party === 'employer' && ! ($context->can('terminations.manage') && $context->can('contracts.sign'))) {
                return redirect()->to('/fins-contrat')->with('error', 'Vous ne disposez pas des droits nécessaires pour signer au nom de l’employeur.');
            }
            if ($party === 'employee' && $context->employeeId() === null) {
                return redirect()->to('/fins-contrat')->with('error', 'Seul le salarié concerné peut signer en tant que salarié.');
            }
            if (! $this->validate(['acknowledgement' => 'required|in_list[yes]'])) {
                return redirect()->to('/fins-contrat')->with('error', 'Confirmez votre intention de signer.');
            }
            $visible = \App\Libraries\SignatureImage::fromRequest($this->request);
            $status = (new TerminationWorkflowService($context))->signDocument(
                $termDocId, $party, $context->userId(), service('request')->getIPAddress(),
                substr((string) service('request')->getUserAgent(), 0, 255), $visible['name'], $visible['image']
            );
            return redirect()->to('/fins-contrat')->with('success', $status === 'signed'
                ? 'Document signé par les deux parties.' : 'Signature enregistrée ; en attente de l’autre partie.');
        } catch (InvalidArgumentException $exception) {
            return redirect()->to('/fins-contrat')->with('error', $exception->getMessage());
        } catch (Throwable $exception) {
            log_message('error', 'Termination document signature failed: {message}', ['message' => $exception->getMessage()]);
            return redirect()->to('/fins-contrat')->with('error', 'La signature a échoué.');
        }
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_scalar($value)) {
            throw new InvalidArgumentException('Numéro de groupe invalide.');
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < 1) {
            throw new InvalidArgumentException('Numéro de groupe invalide.');
        }

        return (int) $number;
    }

    private function simulationEmployeeId(WorkspaceContext $context): int
    {
        $rawEmployeeId = $this->request->getPost('employee_id');
        $employeeId = is_scalar($rawEmployeeId) ? filter_var($rawEmployeeId, FILTER_VALIDATE_INT) : false;
        if ($employeeId === false || $employeeId < 1) {
            throw new InvalidArgumentException('Employé invalide.');
        }
        if (! $context->can('employees.view') && $context->employeeId() !== (int) $employeeId) {
            throw new InvalidArgumentException('Vous ne pouvez consulter que vos propres simulations.');
        }

        return (int) $employeeId;
    }

    private function postString(string $name): string
    {
        $value = $this->request->getPost($name);
        if (! is_scalar($value)) {
            throw new InvalidArgumentException('Données envoyées invalides.');
        }

        return trim((string) $value);
    }
}
