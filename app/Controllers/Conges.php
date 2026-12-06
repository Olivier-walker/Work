<?php

namespace App\Controllers;

use App\Libraries\LeaveConfirmationService;
use App\Libraries\LeaveService;
use App\Libraries\NotificationService;
use App\Libraries\WorkspaceContext;
use CodeIgniter\HTTP\RedirectResponse;

class Conges extends BaseController
{
    public function index()
    {
        $context = new WorkspaceContext();
        \App\Libraries\StatusSync::run($context);
        if (! $context->can('leaves.request') && ! $context->can('leaves.approve')) {
            return redirect()->to('/tableau-de-bord')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }

        $db = $context->db();
        $service = new LeaveService($db);
        $employeeId = $context->employeeId();
        $canApprove = $context->can('leaves.approve');
        $employee = $employeeId
            ? $db->table('employees')->where('id', $employeeId)->where('organization_id', $context->organizationId())->get()->getRowArray()
            : null;
        $balance = $employee ? $service->balance($employeeId, $context->organizationId()) : null;

        $query = $db->table('leave_requests lr')
            ->select('lr.*, lt.label AS leave_type_label, lt.code AS leave_type_code, e.first_name, e.last_name, e.matricule')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id')
            ->join('employees e', 'e.id = lr.employee_id')
            ->where('lr.organization_id', $context->organizationId())
            ->orderBy('lr.created_at', 'DESC')->orderBy('lr.id', 'DESC');
        if (! $canApprove) {
            $query->where('lr.employee_id', $employeeId ?? 0);
        }
        $requests = $query->get()->getResultArray();
        $types = $db->table('leave_types')->orderBy('is_special')->orderBy('label')->get()->getResultArray();
        $rules = $db->table('leave_rules')
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd()
            ->orderBy('effective_from', 'DESC')->get()->getResultArray();
        $specialRules = $db->table('special_leave_rules sr')
            ->select('sr.*, lt.label AS type_label')
            ->join('leave_types lt', 'lt.id = sr.leave_type_id')
            ->orderBy('sr.label')->get()->getResultArray();
        $calendar = $service->calendarData($context->organizationId());
        $holidays = $db->table('public_holidays')
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd()
            ->where('holiday_date >=', date('Y-m-d'))
            ->where('archived_at', null)
            ->orderBy('holiday_date')->limit(30)->get()->getResultArray();
        $attendanceQuery = $db->table('attendance_records ar')
            ->select('ar.*, e.first_name, e.last_name, e.matricule')
            ->join('employees e', 'e.id = ar.employee_id')
            ->where('e.organization_id', $context->organizationId())
            ->orderBy('ar.work_date', 'DESC')->limit(30);
        if (! $canApprove) {
            $attendanceQuery->where('ar.employee_id', $employeeId ?? 0);
        }
        $attendance = $attendanceQuery->get()->getResultArray();

        $confirmationService = new LeaveConfirmationService($db);
        $confirmations = $confirmationService->list($context->organizationId(), $canApprove ? null : ($employeeId ?? 0));
        $employeesWithoutConfirmation = $canApprove ? $confirmationService->employeesWithoutConfirmation($context->organizationId()) : [];

        return view('leaves/index', [
            'title' => 'Congés et absences',
            'confirmations' => $confirmations,
            'employeesWithoutConfirmation' => $employeesWithoutConfirmation,
            'currentUserId' => $context->userId(),
            'requests' => $requests,
            'types' => $types,
            'employee' => $employee,
            'employeeId' => $employeeId,
            'balance' => $balance,
            'organizationBalances' => $canApprove ? $service->organizationBalances($context->organizationId()) : [],
            'canRequest' => $context->can('leaves.request'),
            'canApprove' => $canApprove,
            'canSettings' => $context->can('leaves.settings'),
            'rules' => $rules,
            'specialRules' => $specialRules,
            'calendar' => $calendar,
            'holidays' => $holidays,
            'attendance' => $attendance,
            'policy' => $service->policy($context->organizationId()),
        ]);
    }

    public function submit()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.request')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        $employeeId = $context->employeeId();
        if (! $employeeId) {
            return $this->failure('Aucun dossier salarié n’est lié à votre compte.');
        }
        if ($this->hasNonScalarPost(['leave_type_id', 'start_date', 'end_date', 'reason', 'exceptional_reason'])) {
            return $this->failure('Les données envoyées ne sont pas valides.', true);
        }
        $rules = [
            'leave_type_id' => 'required|is_natural_no_zero',
            'start_date' => 'required|valid_date[Y-m-d]',
            'end_date' => 'required|valid_date[Y-m-d]',
            'reason' => 'permit_empty|max_length[5000]',
            'exceptional_reason' => 'permit_empty|max_length[190]',
        ];
        if (! $this->validate($rules)) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true);
        }

        try {
            $id = (new LeaveService($context->db()))->submit(
                $employeeId,
                $context->organizationId(),
                $context->userId(),
                (int) $this->request->getPost('leave_type_id'),
                trim((string) $this->request->getPost('start_date')),
                trim((string) $this->request->getPost('end_date')),
                $this->nullablePost('reason'),
                $this->nullablePost('exceptional_reason')
            );
            $context->audit('leave.request.created', 'leave_requests', $id);
            $this->notifyApprovers($context, $id);
            return redirect()->to('/conges')->with('success', 'Demande de congé enregistrée.');
        } catch (\Throwable $error) {
            log_message('error', 'Leave request failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error instanceof \InvalidArgumentException
                ? $error->getMessage()
                : 'La demande n’a pas pu être enregistrée. Réessayez ou contactez votre administrateur.');
        }
    }

    public function requestConfirmation()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.approve')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost(['employee_id']) || ! $this->validate(['employee_id' => 'required|is_natural_no_zero'])) {
            return $this->failure('Sélectionnez un salarié.', true);
        }
        try {
            $id = (new LeaveConfirmationService($context->db()))->request((int) $this->request->getPost('employee_id'), $context->organizationId(), $context->userId());
            $context->audit('leave.confirmation.requested', 'leave_confirmations', $id);
            return redirect()->to('/conges')->with('success', 'Confirmation demandée : le salarié et l’employeur doivent la signer.');
        } catch (\InvalidArgumentException $error) {
            return $this->failure($error->getMessage());
        }
    }

    public function signConfirmation(int $id, string $party)
    {
        $context = new WorkspaceContext();
        if ($party === 'employer' && ! $context->can('leaves.approve')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        try {
            $visible = \App\Libraries\SignatureImage::fromRequest($this->request);
            $status = (new LeaveConfirmationService($context->db()))->sign(
                $id, $party, $context->organizationId(), $context->userId(),
                $this->request->getIPAddress(), (string) $this->request->getUserAgent()->getAgentString(),
                $visible['name'], $visible['image']
            );
            $context->audit('leave.confirmation.signed.' . $party, 'leave_confirmations', $id);
            return redirect()->to('/conges')->with('success', $status === 'confirmed'
                ? 'Les deux parties ont signé : l’ouverture du droit au congé est confirmée.'
                : 'Signature enregistrée. En attente de l’autre partie.');
        } catch (\InvalidArgumentException $error) {
            return $this->failure($error->getMessage());
        }
    }

    public function refuseConfirmation(int $id)
    {
        $context = new WorkspaceContext();
        $service = new LeaveConfirmationService($context->db());
        try {
            $own = false;
            foreach ($service->list($context->organizationId(), $context->employeeId() ?? 0) as $row) {
                $own = $own || (int) $row['id'] === $id;
            }
            if (! $own && ! $context->can('leaves.approve')) {
                return $this->failure('Vous ne disposez pas des droits nécessaires.');
            }
            $service->refuse($id, $context->organizationId(), $context->userId());
            $context->audit('leave.confirmation.refused', 'leave_confirmations', $id);
            return redirect()->to('/conges')->with('success', 'Confirmation refusée.');
        } catch (\InvalidArgumentException $error) {
            return $this->failure($error->getMessage());
        }
    }

    public function decide(int $id)
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.approve')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost(['decision', 'decision_comment'])) {
            return $this->failure('Les données envoyées ne sont pas valides.', true);
        }
        if (! $this->validate([
            'decision' => 'required|in_list[approved,rejected]',
            'decision_comment' => 'permit_empty|max_length[5000]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true);
        }
        try {
            $decision = (string) $this->request->getPost('decision');
            $request = (new LeaveService($context->db()))->decide(
                $id,
                $context->organizationId(),
                $context->userId(),
                $decision,
                $this->nullablePost('decision_comment')
            );
            $context->audit('leave.request.' . $decision, 'leave_requests', $id, ['status' => 'pending'], ['status' => $decision]);
            $this->notifyEmployee($context, (int) $request['employee_id'], $id, $decision);
            return redirect()->to('/conges')->with('success', $decision === 'approved' ? 'Demande approuvée.' : 'Demande refusée.');
        } catch (\Throwable $error) {
            log_message('error', 'Leave decision failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error instanceof \InvalidArgumentException
                ? $error->getMessage()
                : 'La décision n’a pas pu être enregistrée. Réessayez ou contactez votre administrateur.');
        }
    }

    public function cancel(int $id)
    {
        $context = new WorkspaceContext();
        try {
            $request = (new LeaveService($context->db()))->cancel($id, $context->organizationId(), $context->userId());
            $context->audit('leave.request.cancelled', 'leave_requests', $id, ['status' => $request['status']], ['status' => 'cancelled']);
            if ($request['status'] === 'approved') {
                $this->notifyEmployee($context, (int) $request['employee_id'], $id, 'cancelled');
            }
            return redirect()->to('/conges')->with('success', 'Demande annulée.');
        } catch (\Throwable $error) {
            log_message('error', 'Leave cancellation failed: {message}', ['message' => $error->getMessage()]);
            return $this->failure($error instanceof \InvalidArgumentException
                ? $error->getMessage()
                : 'La demande n’a pas pu être annulée. Réessayez ou contactez votre administrateur.');
        }
    }

    public function settings()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.settings')) {
            return redirect()->to('/conges')->with('error', 'Vous ne disposez pas des droits nécessaires.');
        }
        $db = $context->db();
        $calendar = $db->table('work_calendars')->where('organization_id', $context->organizationId())
            ->orderBy('is_default', 'DESC')->get()->getRowArray();
        $year = (int) $this->request->getGet('annee');
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }
        $holidays = $db->table('public_holidays')
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd()
            ->where('year', $year)
            ->orderBy('holiday_date')->get()->getResultArray();
        $imports = $db->table('holiday_imports')->where('organization_id', $context->organizationId())
            ->orderBy('id', 'DESC')->limit(15)->get()->getResultArray();
        $nextYear = (int) date('Y') + 1;
        $nextYearCount = $db->table('public_holidays')
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd()
            ->where('year', $nextYear)->where('archived_at', null)->countAllResults();

        return view('leaves/settings', [
            'title' => 'Paramètres des congés',
            'policy' => (new LeaveService($db))->policy($context->organizationId()),
            'calendar' => $calendar,
            'restDays' => json_decode((string) ($calendar['rest_days'] ?? '[0]'), true) ?: [0],
            'holidays' => $holidays,
            'holidayYear' => $year,
            'holidayImports' => $imports,
            'nextYear' => $nextYear,
            'nextYearCount' => $nextYearCount,
        ]);
    }

    public function savePolicy()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.settings')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost([
            'insufficient_balance_action', 'max_advance_days', 'notice_days_before_request',
            'auto_split_paid_unpaid', 'requires_manager_approval',
        ])) {
            return $this->failure('Les données envoyées ne sont pas valides.', true);
        }
        if (! $this->validate([
            'insufficient_balance_action' => 'required|in_list[refuse,advance,unpaid]',
            'max_advance_days' => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[365]',
            'notice_days_before_request' => 'required|is_natural|less_than_equal_to[365]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true);
        }
        foreach (['auto_split_paid_unpaid', 'requires_manager_approval'] as $checkbox) {
            $value = $this->request->getPost($checkbox);
            if ($value !== null && $value !== '1') {
                return $this->failure('Valeur de politique invalide.', true);
            }
        }

        $db = $context->db();
        $data = [
            'insufficient_balance_action' => (string) $this->request->getPost('insufficient_balance_action'),
            'max_advance_days' => (float) $this->request->getPost('max_advance_days'),
            'auto_split_paid_unpaid' => $this->request->getPost('auto_split_paid_unpaid') === '1' ? 1 : 0,
            'requires_manager_approval' => $this->request->getPost('requires_manager_approval') === '1' ? 1 : 0,
            'notice_days_before_request' => (int) $this->request->getPost('notice_days_before_request'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $existing = $db->table('leave_policies')->where('organization_id', $context->organizationId())->get()->getRowArray();
        if ($existing) {
            $db->table('leave_policies')->where('organization_id', $context->organizationId())->update($data);
        } else {
            $data['organization_id'] = $context->organizationId();
            $data['created_at'] = date('Y-m-d H:i:s');
            $db->table('leave_policies')->insert($data);
        }
        $context->audit('leave.policy.updated', 'leave_policies', (int) ($existing['id'] ?? $db->insertID()));
        return redirect()->to('/conges/parametres')->with('success', 'Politique de congés enregistrée.');
    }

    public function saveCalendar()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.settings')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost(['name'])) {
            return $this->failure('Les données envoyées ne sont pas valides.', true);
        }
        $name = trim((string) $this->request->getPost('name'));
        $restDays = $this->request->getPost('rest_days');
        if ($name === '' || mb_strlen($name) > 120 || ! is_array($restDays) || $restDays === []) {
            return $this->failure('Indiquez un nom de calendrier et au moins un jour de repos.', true);
        }
        if (array_filter($restDays, static fn ($day): bool => ! is_scalar($day) || ! preg_match('/^[0-6]$/', (string) $day)) !== []) {
            return $this->failure('Les jours de repos doivent être compris entre 0 et 6.', true);
        }
        $restDays = array_values(array_unique(array_map('intval', $restDays)));

        $db = $context->db();
        $calendar = $db->table('work_calendars')->where('organization_id', $context->organizationId())
            ->orderBy('is_default', 'DESC')->get()->getRowArray();
        $data = [
            'name' => $name,
            'rest_days' => json_encode($restDays, JSON_THROW_ON_ERROR),
            'is_default' => 1,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($calendar) {
            $db->table('work_calendars')->where('id', $calendar['id'])->update($data);
        } else {
            $data['organization_id'] = $context->organizationId();
            $data['hours_per_day'] = 8;
            $data['hours_per_week'] = 40;
            $data['created_at'] = date('Y-m-d H:i:s');
            $db->table('work_calendars')->insert($data);
        }
        $context->audit('leave.calendar.updated', 'work_calendars', (int) ($calendar['id'] ?? $db->insertID()));
        return redirect()->to('/conges/parametres')->with('success', 'Calendrier enregistré.');
    }

    public function saveHoliday()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.settings')) {
            return $this->failure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost(['holiday_date', 'holiday_name', 'source_decree'])) {
            return $this->failure('Les données envoyées ne sont pas valides.', true);
        }
        if (! $this->validate([
            'holiday_date' => 'required|valid_date[Y-m-d]',
            'holiday_name' => 'required|max_length[150]',
            'source_decree' => 'permit_empty|max_length[190]',
        ])) {
            return $this->failure(implode(' ', $this->validator->getErrors()), true);
        }
        $date = trim((string) $this->request->getPost('holiday_date'));
        $db = $context->db();
        $duplicate = $db->table('public_holidays')
            ->where('holiday_date', $date)
            ->groupStart()->where('organization_id', $context->organizationId())->orWhere('organization_id', null)->groupEnd()
            ->countAllResults();
        if ($duplicate) {
            return $this->failure('Un jour férié est déjà enregistré pour cette date (éventuellement archivé : restaurez-le).', true);
        }
        $db->table('public_holidays')->insert([
            'organization_id' => $context->organizationId(),
            'holiday_date' => $date,
            'name' => trim((string) $this->request->getPost('holiday_name')),
            'year' => (int) substr($date, 0, 4),
            'source_decree' => $this->nullablePost('source_decree'),
            'to_confirm' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $context->audit('leave.holiday.created', 'public_holidays', (int) $db->insertID());
        return redirect()->to('/conges/parametres')->with('success', 'Jour férié enregistré comme provisoire, à confirmer.');
    }

    /** Une ligne = « date ; libellé » (AAAA-MM-JJ ou JJ/MM/AAAA). Tout le lot est refusé si une ligne est invalide. */
    public function importHolidays()
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.settings')) {
            return $this->settingsFailure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost(['import_year', 'import_source', 'import_reference', 'import_lines'])) {
            return $this->settingsFailure('Les données envoyées ne sont pas valides.', true);
        }
        if (! $this->validate([
            'import_year' => 'required|is_natural_no_zero|greater_than_equal_to[2000]|less_than_equal_to[2100]',
            'import_source' => 'required|max_length[190]',
            'import_reference' => 'permit_empty|max_length[255]',
            'import_lines' => 'required|max_length[8000]',
        ])) {
            return $this->settingsFailure(implode(' ', $this->validator->getErrors()), true);
        }
        $year = (int) $this->request->getPost('import_year');
        $rows = [];
        $errors = [];
        $lines = preg_split('/\r\n|\r|\n/', (string) $this->request->getPost('import_lines')) ?: [];
        foreach ($lines as $number => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s*[;\t]\s*/', $line, 2);
            $rawDate = trim((string) ($parts[0] ?? ''));
            $label = trim((string) ($parts[1] ?? ''));
            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $rawDate, $m)) {
                $rawDate = $m[3] . '-' . $m[2] . '-' . $m[1];
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $rawDate);
            if (! $date || $date->format('Y-m-d') !== $rawDate) {
                $errors[] = 'Ligne ' . ($number + 1) . ' : date invalide.';
            } elseif ((int) $date->format('Y') !== $year) {
                $errors[] = 'Ligne ' . ($number + 1) . ' : la date n’est pas dans l’année ' . $year . '.';
            } elseif ($label === '' || mb_strlen($label) > 150) {
                $errors[] = 'Ligne ' . ($number + 1) . ' : libellé manquant ou trop long.';
            } elseif (isset($rows[$rawDate])) {
                $errors[] = 'Ligne ' . ($number + 1) . ' : date en double dans la liste.';
            } else {
                $rows[$rawDate] = $label;
            }
        }
        if ($errors) {
            return $this->settingsFailure(implode(' ', array_slice($errors, 0, 5)) . ' Aucun jour férié n’a été importé.', true, $year);
        }
        if (! $rows) {
            return $this->settingsFailure('La liste est vide.', true, $year);
        }
        $db = $context->db();
        $orgId = $context->organizationId();
        $now = date('Y-m-d H:i:s');
        $created = 0;
        $skipped = [];
        $db->transStart();
        $db->table('holiday_imports')->insert([
            'organization_id' => $orgId,
            'year' => $year,
            'source_label' => trim((string) $this->request->getPost('import_source')),
            'source_reference' => $this->nullablePost('import_reference'),
            'imported_by' => $context->userId(),
            'created_at' => $now,
        ]);
        $batchId = (int) $db->insertID();
        foreach ($rows as $date => $label) {
            $exists = $db->table('public_holidays')->where('holiday_date', $date)
                ->groupStart()->where('organization_id', $orgId)->orWhere('organization_id', null)->groupEnd()
                ->countAllResults();
            if ($exists) {
                $skipped[] = $date;
                continue;
            }
            $db->table('public_holidays')->insert([
                'organization_id' => $orgId,
                'holiday_date' => $date,
                'name' => $label,
                'year' => $year,
                'source_decree' => trim((string) $this->request->getPost('import_source')),
                'to_confirm' => 1,
                'import_batch_id' => $batchId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $created++;
        }
        $db->table('holiday_imports')->where('id', $batchId)->update(['created_count' => $created, 'skipped_count' => count($skipped)]);
        $db->transComplete();
        if (! $db->transStatus()) {
            return $this->settingsFailure('L’import a échoué ; rien n’a été enregistré.', true, $year);
        }
        $context->audit('leave.holiday.imported', 'holiday_imports', $batchId, null, ['year' => $year, 'created' => $created, 'skipped' => $skipped]);
        $message = $created . ' jour(s) férié(s) importé(s) pour ' . $year . ', à confirmer.';
        if ($skipped) {
            $message .= ' Déjà présents et ignorés : ' . implode(', ', array_map(static fn ($d) => date('d/m', strtotime($d)), $skipped)) . '.';
        }

        return redirect()->to('/conges/parametres?annee=' . $year)->with('success', $message);
    }

    public function confirmHoliday(int $id)
    {
        return $this->changeHoliday($id, 'confirm');
    }

    public function archiveHoliday(int $id)
    {
        return $this->changeHoliday($id, 'archive');
    }

    public function restoreHoliday(int $id)
    {
        return $this->changeHoliday($id, 'restore');
    }

    /** Correction du libellé ou de la source ; la date ne se corrige pas (archiver puis ajouter la bonne date). */
    public function correctHoliday(int $id)
    {
        return $this->changeHoliday($id, 'correct');
    }

    private function changeHoliday(int $id, string $action)
    {
        $context = new WorkspaceContext();
        if (! $context->can('leaves.settings')) {
            return $this->settingsFailure('Vous ne disposez pas des droits nécessaires.');
        }
        if ($this->hasNonScalarPost(['holiday_name', 'source_decree', 'archive_reason'])) {
            return $this->settingsFailure('Les données envoyées ne sont pas valides.');
        }
        $db = $context->db();
        $holiday = $db->table('public_holidays')->where('id', $id)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (! $holiday) {
            return $this->settingsFailure('Ce jour férié n’existe pas dans l’organisation sélectionnée (les jours généraux ne sont pas modifiables ici).');
        }
        $year = (int) $holiday['year'];
        $now = date('Y-m-d H:i:s');
        $update = ['updated_at' => $now];
        if ($action === 'confirm') {
            if ($holiday['archived_at'] !== null) {
                return $this->settingsFailure('Restaurez ce jour férié avant de le confirmer.', false, $year);
            }
            if (! trim((string) $holiday['source_decree'])) {
                return $this->settingsFailure('Indiquez la source (décret ou texte officiel) avant de confirmer.', false, $year);
            }
            $update += ['to_confirm' => 0, 'confirmed_at' => $now, 'confirmed_by' => $context->userId()];
            $message = 'Jour férié confirmé.';
        } elseif ($action === 'archive') {
            $reason = $this->nullablePost('archive_reason');
            if ($reason === null || mb_strlen($reason) > 255) {
                return $this->settingsFailure('Indiquez le motif d’archivage (255 caractères maximum).', false, $year);
            }
            $update += ['archived_at' => $now, 'archived_by' => $context->userId(), 'archive_reason' => $reason];
            $message = 'Jour férié archivé : il n’est plus pris en compte dans les calculs de congés, mais reste consultable.';
        } elseif ($action === 'restore') {
            $update += ['archived_at' => null, 'archived_by' => null, 'archive_reason' => null, 'to_confirm' => 1, 'confirmed_at' => null, 'confirmed_by' => null];
            $message = 'Jour férié restauré, à confirmer de nouveau.';
        } else {
            $name = $this->nullablePost('holiday_name');
            if ($name === null || mb_strlen($name) > 150) {
                return $this->settingsFailure('Le libellé est obligatoire (150 caractères maximum).', false, $year);
            }
            $source = $this->nullablePost('source_decree');
            if ($source !== null && mb_strlen($source) > 190) {
                return $this->settingsFailure('La source est trop longue.', false, $year);
            }
            $update += ['name' => $name, 'source_decree' => $source, 'to_confirm' => 1, 'confirmed_at' => null, 'confirmed_by' => null];
            $message = 'Jour férié corrigé ; il repasse « à confirmer ».';
        }
        $db->table('public_holidays')->where('id', $id)->where('organization_id', $context->organizationId())->update($update);
        $context->audit('leave.holiday.' . $action, 'public_holidays', $id, $holiday, $update);

        return redirect()->to('/conges/parametres?annee=' . $year)->with('success', $message);
    }

    private function settingsFailure(string $message, bool $withInput = false, ?int $year = null): RedirectResponse
    {
        $response = redirect()->to('/conges/parametres' . ($year ? '?annee=' . $year : ''))->with('error', $message);
        return $withInput ? $response->withInput() : $response;
    }

    private function notifyApprovers(WorkspaceContext $context, int $requestId): void
    {
        $db = $context->db();
        $request = $db->table('leave_requests lr')
            ->select('lr.status, e.first_name, e.last_name')
            ->join('employees e', 'e.id = lr.employee_id')
            ->where('lr.id', $requestId)->get()->getRowArray();
        if (! $request || $request['status'] !== 'pending') {
            return;
        }
        $recipients = $db->table('user_roles ur')
            ->select('DISTINCT ur.user_id', false)
            ->join('role_permissions rp', 'rp.role_id = ur.role_id')
            ->join('permissions p', 'p.id = rp.permission_id')
            ->join('organization_users ou', 'ou.user_id = ur.user_id')
            ->where('ou.organization_id', $context->organizationId())
            ->where('ou.is_active', 1)
            ->groupStart()->where('ur.organization_id', $context->organizationId())->orWhere('ur.organization_id', null)->groupEnd()
            ->where('p.code', 'leaves.approve')->get()->getResultArray();
        foreach ($recipients as $recipient) {
            if ((int) $recipient['user_id'] === $context->userId()) {
                continue;
            }
            $this->notify((int) $recipient['user_id'], 'leave.request_pending',
                $request['first_name'] . ' ' . $request['last_name'] . ' a soumis une demande de congé.',
                $context->organizationId(), 'Demande de congé à traiter', '/conges', $requestId);
        }
    }

    private function notifyEmployee(WorkspaceContext $context, int $employeeId, int $requestId, string $event): void
    {
        $employee = $context->db()->table('employees')->where('id', $employeeId)
            ->where('organization_id', $context->organizationId())->get()->getRowArray();
        if (empty($employee['user_id'])) {
            return;
        }
        $labels = [
            'approved' => ['leave.request_approved', 'Demande de congé approuvée', 'Votre demande de congé a été approuvée.'],
            'rejected' => ['leave.request_rejected', 'Demande de congé refusée', 'Votre demande de congé a été refusée.'],
            'cancelled' => ['leave.request_cancelled', 'Congé annulé', 'Une demande de congé approuvée a été annulée.'],
        ];
        if (! isset($labels[$event])) {
            return;
        }
        [$type, $title, $message] = $labels[$event];
        $this->notify((int) $employee['user_id'], $type, $message, $context->organizationId(), $title, '/conges', $requestId);
    }

    private function notify(int $userId, string $type, string $message, int $organizationId, string $title, string $link, int $relatedId): void
    {
        try {
            (new NotificationService())->notify(
                $userId,
                $type,
                $message,
                $organizationId,
                $title,
                $link,
                'leave_request',
                $relatedId
            );
        } catch (\Throwable $error) {
            log_message('warning', 'Leave notification failed: {message}', ['message' => $error->getMessage()]);
        }
    }

    private function nullablePost(string $name): ?string
    {
        $raw = $this->request->getPost($name);
        if (! is_scalar($raw)) {
            return null;
        }
        $value = trim((string) $raw);
        return $value === '' ? null : $value;
    }

    private function hasNonScalarPost(array $names): bool
    {
        foreach ($names as $name) {
            $value = $this->request->getPost($name);
            if ($value !== null && ! is_scalar($value)) {
                return true;
            }
        }
        return false;
    }

    private function failure(string $message, bool $withInput = false): RedirectResponse
    {
        $response = redirect()->to('/conges')->with('error', $message);
        return $withInput ? $response->withInput() : $response;
    }
}
