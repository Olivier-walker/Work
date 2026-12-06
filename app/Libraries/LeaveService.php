<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class LeaveService
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * Rest-day values use PHP's weekday convention: Sunday = 0, Saturday = 6.
     *
     * @return array{days:int, holidays:int, rest_days:int}
     */
    public static function businessDayStats(string $start, string $end, array $restDays, array $holidays): array
    {
        $first = self::date($start);
        $last = self::date($end);
        if ($first > $last) {
            throw new \InvalidArgumentException('La date de début doit précéder la date de fin.');
        }

        $rest = array_fill_keys(array_map('intval', $restDays), true);
        $holidaySet = array_fill_keys($holidays, true);
        $days = 0;
        $holidayCount = 0;
        $restCount = 0;

        for ($date = $first; $date <= $last; $date = $date->modify('+1 day')) {
            $dateString = $date->format('Y-m-d');
            $isRest = isset($rest[(int) $date->format('w')]);
            $isHoliday = isset($holidaySet[$dateString]);
            if ($isRest) {
                $restCount++;
            }
            if ($isHoliday) {
                $holidayCount++;
            }
            if (! $isRest && ! $isHoliday) {
                $days++;
            }
        }

        return ['days' => $days, 'holidays' => $holidayCount, 'rest_days' => $restCount];
    }

    /**
     * Calculates the accrued entitlement from the effective-dated rules.
     *
     * @return array<string, mixed>
     */
    public function balance(int $employeeId, int $organizationId, ?string $asOf = null): array
    {
        $employee = $this->db->table('employees')
            ->where('id', $employeeId)
            ->where('organization_id', $organizationId)
            ->get()->getRowArray();
        if (! $employee) {
            throw new \InvalidArgumentException('Employé introuvable dans cette organisation.');
        }

        $today = self::date($asOf ?? date('Y-m-d'));
        $hireDate = self::date($employee['hire_date']);
        $effectiveRules = $this->effectiveRules($organizationId);
        $currentRule = self::selectEffectiveRule($effectiveRules, $organizationId, $today->format('Y-m-d'));
        $months = self::completedMonths($hireDate, $today);
        $accrued = 0.0;
        $provisional = ! $currentRule || (bool) ($currentRule['to_confirm'] ?? false);

        for ($month = 1; $month <= $months; $month++) {
            $accrualDate = self::anniversary($hireDate, $month)->format('Y-m-d');
            $rule = self::selectEffectiveRule($effectiveRules, $organizationId, $accrualDate);
            if ($rule) {
                $accrued += (float) $rule['accrual_days_per_month'];
                $provisional = $provisional || (bool) $rule['to_confirm'];
            } else {
                $provisional = true;
            }
        }

        $minimumMonths = (int) ($currentRule['min_months_before_right'] ?? 12);
        $opensOn = self::anniversary($hireDate, max(0, $minimumMonths))->format('Y-m-d');
        $confirmation = $this->db->table('leave_confirmations')
            ->select('status, confirmed_at')
            ->where('employee_id', $employeeId)
            ->where('status', 'confirmed')
            ->orderBy('confirmed_at', 'DESC')
            ->get()->getRowArray();
        $confirmationDate = $confirmation['confirmed_at'] ?? null;
        // Règle souple (à confirmer juridiquement) : le droit s'ouvre dès que la confirmation signée existe et que la date d'ouverture est atteinte.
        // Une confirmation signée après la date d'ouverture est signalée « tardive » mais ne bloque plus le salarié.
        $confirmed = $confirmationDate !== null;
        $confirmedLate = $confirmed && substr($confirmationDate, 0, 10) > $opensOn;
        $rightOpen = $currentRule !== null && $today->format('Y-m-d') >= $opensOn && $confirmed;

        $balanceRow = $this->db->table('leave_balances')
            ->where('employee_id', $employeeId)
            ->where('period_year', (int) $today->format('Y'))
            ->get()->getRowArray();
        $adjustments = (float) ($balanceRow['adjustments'] ?? 0);
        $carriedOver = (float) ($balanceRow['carried_over'] ?? 0);
        if ($currentRule && $currentRule['max_carryover_days'] !== null) {
            $carriedOver = min($carriedOver, (float) $currentRule['max_carryover_days']);
        }

        $used = $this->db->table('leave_requests lr')
            ->selectSum('lr.days_paid', 'days')
            ->join('leave_types lt', 'lt.id = lr.leave_type_id')
            ->where('lr.employee_id', $employeeId)
            ->where('lr.organization_id', $organizationId)
            ->where('lt.deducts_balance', 1)
            ->whereIn('lr.status', ['pending', 'approved', 'taken'])
            ->get()->getRowArray();
        $reserved = (float) ($used['days'] ?? 0);
        $calculated = $accrued + $adjustments + $carriedOver - $reserved;
        $byType = ['paid' => 0.0, 'unpaid' => 0.0, 'special' => 0.0, 'advance' => 0.0];
        $segments = $this->db->table('leave_request_segments s')
            ->select('s.segment_type, SUM(s.working_days) AS days')
            ->join('leave_requests lr', 'lr.id = s.leave_request_id')
            ->where('lr.employee_id', $employeeId)->where('lr.organization_id', $organizationId)
            ->whereIn('lr.status', ['pending', 'approved', 'taken'])
            ->groupBy('s.segment_type')->get()->getResultArray();
        foreach ($segments as $segment) {
            $byType[$segment['segment_type']] = round((float) $segment['days'], 2);
        }

        return [
            'days_by_type' => $byType,
            'employee' => $employee,
            'accrued' => round($accrued, 2),
            'used_and_reserved' => round($reserved, 2),
            'adjustments' => round($adjustments, 2),
            'carried_over' => round($carriedOver, 2),
            'recorded_advance' => (float) ($balanceRow['advance'] ?? 0),
            'balance' => round($calculated, 2),
            'available' => $rightOpen ? max(0, round($calculated, 2)) : 0.0,
            'months_of_service' => $months,
            'minimum_months' => $minimumMonths,
            'right_opens_on' => $opensOn,
            'right_open' => $rightOpen,
            'confirmation_status' => $confirmed ? ($confirmedLate ? 'confirmed_late' : 'confirmed') : 'missing',
            'to_confirm' => $provisional,
            'effective_rule' => $currentRule,
        ];
    }

    /**
     * Soldes de tous les salariés actifs de l'organisation (vue RH / manager).
     *
     * @return list<array<string,mixed>>
     */
    public function organizationBalances(int $organizationId): array
    {
        $employees = $this->db->table('employees')->where('organization_id', $organizationId)
            ->where('status', 'active')->orderBy('last_name')->orderBy('first_name')->get()->getResultArray();
        $rows = [];
        foreach ($employees as $employee) {
            try {
                $balance = $this->balance((int) $employee['id'], $organizationId);
            } catch (\Throwable) {
                continue;
            }
            $rows[] = ['employee' => $employee] + $balance;
        }

        return $rows;
    }

    /**
     * Create a request and its paid/unpaid/special segments atomically.
     *
     * @return int inserted request id
     */
    public function submit(
        int $employeeId,
        int $organizationId,
        int $userId,
        int $leaveTypeId,
        string $startDate,
        string $endDate,
        ?string $reason,
        ?string $exceptionalReason
    ): int {
        $start = self::date($startDate);
        $end = self::date($endDate);
        if ($start > $end || $start < self::date(date('Y-m-d'))) {
            throw new \InvalidArgumentException('Choisissez une période valide, à partir d’aujourd’hui.');
        }
        if ($start->diff($end)->days > 365) {
            throw new \InvalidArgumentException('La période demandée ne peut pas dépasser 366 jours.');
        }

        $this->db->transBegin();
        try {
            $employee = $this->db->query(
                'SELECT * FROM employees WHERE id = ? AND organization_id = ? FOR UPDATE',
                [$employeeId, $organizationId]
            )->getRowArray();
            if (! $employee) {
                throw new \InvalidArgumentException('Employé introuvable dans cette organisation.');
            }
            if ($startDate < $employee['hire_date']) {
                throw new \InvalidArgumentException('La demande ne peut pas précéder la date d’embauche.');
            }

            $type = $this->db->table('leave_types')->where('id', $leaveTypeId)->get()->getRowArray();
            if (! $type) {
                throw new \InvalidArgumentException('Le type de congé sélectionné est invalide.');
            }
            if ($type['code'] === 'EXCEPTIONAL' && trim((string) $exceptionalReason) === '') {
                throw new \InvalidArgumentException('Le motif de la permission exceptionnelle est obligatoire.');
            }

            $policy = $this->policy($organizationId);
            if ($start->diff(self::date(date('Y-m-d')))->days < (int) $policy['notice_days_before_request']) {
                throw new \InvalidArgumentException('Le délai de prévenance configuré par l’organisation n’est pas respecté.');
            }

            $calendar = $this->calendarData($organizationId);
            $stats = self::businessDayStats(
                $startDate,
                $endDate,
                $calendar['rest_days'],
                array_keys($calendar['holidays'])
            );
            $requestedDays = $stats['days'];
            if ($requestedDays < 1) {
                throw new \InvalidArgumentException('La période ne contient aucun jour ouvré selon le calendrier configuré.');
            }
            if ($type['max_days_per_event'] !== null && $requestedDays > (float) $type['max_days_per_event']) {
                throw new \InvalidArgumentException('La durée dépasse le maximum configuré pour ce type de congé.');
            }

            $overlap = $this->db->table('leave_requests')
                ->where('employee_id', $employeeId)
                ->where('organization_id', $organizationId)
                ->whereIn('status', ['pending', 'approved', 'taken'])
                ->where('start_date <=', $endDate)
                ->where('end_date >=', $startDate)
                ->countAllResults();
            if ($overlap > 0) {
                throw new \InvalidArgumentException('Une demande active existe déjà sur tout ou partie de cette période.');
            }

            $paidDays = 0.0;
            $unpaidDays = 0.0;
            $advanceDays = 0.0;
            $typeIsPaid = (bool) $type['is_paid'];
            $deductsBalance = (bool) $type['deducts_balance'];
            $isSpecial = (bool) $type['is_special'];

            if ($isSpecial && ! $deductsBalance) {
                $paidDays = $typeIsPaid ? $requestedDays : 0.0;
                $unpaidDays = $typeIsPaid ? 0.0 : $requestedDays;
            } elseif (! $typeIsPaid) {
                $unpaidDays = $requestedDays;
            } elseif ($deductsBalance) {
                $balance = $this->balance($employeeId, $organizationId);
                // Requests are expressed as whole business days; any fractional
                // balance remains visible but cannot be allocated to a full day.
                $available = (float) floor(max(0, $balance['available']) + 0.000001);
                if ($available >= $requestedDays) {
                    $paidDays = $requestedDays;
                } else {
                    switch ($policy['insufficient_balance_action']) {
                        case 'unpaid':
                            if ((int) $policy['auto_split_paid_unpaid']) {
                                $paidDays = min($requestedDays, $available);
                                $unpaidDays = $requestedDays - $paidDays;
                            } else {
                                $unpaidDays = $requestedDays;
                            }
                            break;
                        case 'advance':
                            $advanceDays = min(
                                max(0, $requestedDays - $available),
                                (float) floor((float) $policy['max_advance_days'] + 0.000001)
                            );
                            if ($available + $advanceDays + 0.0001 < $requestedDays) {
                                throw new \InvalidArgumentException('Le solde est insuffisant et la limite d’avance configurée est dépassée.');
                            }
                            $paidDays = $requestedDays;
                            break;
                        case 'refuse':
                        default:
                            throw new \InvalidArgumentException('Le solde disponible est insuffisant pour cette demande.');
                    }
                }
            } else {
                $paidDays = $requestedDays;
            }

            $status = (int) $policy['requires_manager_approval'] ? 'pending' : 'approved';
            $now = date('Y-m-d H:i:s');
            $requestData = [
                'organization_id' => $organizationId,
                'employee_id' => $employeeId,
                'leave_type_id' => $leaveTypeId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'requested_days' => $requestedDays,
                'days_paid' => $paidDays,
                'days_unpaid' => $unpaidDays,
                'reason' => $reason,
                'is_exceptional_permission' => $type['code'] === 'EXCEPTIONAL' ? 1 : 0,
                'exceptional_reason' => $type['code'] === 'EXCEPTIONAL' ? $exceptionalReason : null,
                'status' => $status,
                'decided_by' => $status === 'approved' ? $userId : null,
                'decided_at' => $status === 'approved' ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $this->db->table('leave_requests')->insert($requestData);
            $requestId = (int) $this->db->insertID();

            $allocations = [];
            if ($isSpecial && ! $deductsBalance) {
                $allocations[] = ['kind' => 'special', 'days' => $requestedDays];
            } else {
                if ($paidDays - $advanceDays > 0) {
                    $allocations[] = ['kind' => 'paid', 'days' => $paidDays - $advanceDays];
                }
                if ($advanceDays > 0) {
                    $allocations[] = ['kind' => 'advance', 'days' => $advanceDays];
                }
                if ($unpaidDays > 0) {
                    $allocations[] = ['kind' => 'unpaid', 'days' => $unpaidDays];
                }
            }
            $this->insertSegments($requestId, $startDate, $endDate, $allocations, $calendar);
            if ($status === 'approved') {
                $this->recordAttendance($requestId, $employeeId, $startDate, $endDate, $calendar);
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('La demande n’a pas pu être enregistrée.');
            }
            $this->db->transCommit();

            return $requestId;
        } catch (\Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }

    public function decide(int $requestId, int $organizationId, int $userId, string $decision, ?string $comment): array
    {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new \InvalidArgumentException('La décision doit être une approbation ou un refus.');
        }
        $this->db->transBegin();
        try {
            $request = $this->db->query(
                'SELECT * FROM leave_requests WHERE id = ? AND organization_id = ? FOR UPDATE',
                [$requestId, $organizationId]
            )->getRowArray();
            if (! $request || $request['status'] !== 'pending') {
                throw new \InvalidArgumentException('Cette demande est introuvable ou n’est plus en attente.');
            }
            if ((int) $request['employee_id'] === $this->employeeIdForUser($userId, $organizationId)) {
                throw new \InvalidArgumentException('Vous ne pouvez pas décider votre propre demande.');
            }
            if ($decision === 'rejected' && trim((string) $comment) === '') {
                throw new \InvalidArgumentException('Un motif est obligatoire pour refuser une demande.');
            }

            $this->db->table('leave_requests')->where('id', $requestId)->update([
                'status' => $decision,
                'decided_by' => $userId,
                'decided_at' => date('Y-m-d H:i:s'),
                'decision_comment' => $comment,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if ($decision === 'approved') {
                $this->recordAttendance(
                    $requestId,
                    (int) $request['employee_id'],
                    $request['start_date'],
                    $request['end_date'],
                    $this->calendarData($organizationId)
                );
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('La décision n’a pas pu être enregistrée.');
            }
            $this->db->transCommit();

            return $request;
        } catch (\Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }

    public function cancel(int $requestId, int $organizationId, int $userId): array
    {
        $this->db->transBegin();
        try {
            $request = $this->db->query(
                'SELECT lr.* FROM leave_requests lr JOIN employees e ON e.id = lr.employee_id
                 WHERE lr.id = ? AND lr.organization_id = ? AND e.organization_id = ? FOR UPDATE',
                [$requestId, $organizationId, $organizationId]
            )->getRowArray();
            if (! $request || ! in_array($request['status'], ['pending', 'approved'], true)) {
                throw new \InvalidArgumentException('Cette demande ne peut plus être annulée.');
            }
            $actorEmployeeId = $this->employeeIdForUser($userId, $organizationId);
            $canManage = (bool) $this->db->table('user_roles ur')
                ->join('role_permissions rp', 'rp.role_id = ur.role_id')
                ->join('permissions p', 'p.id = rp.permission_id')
                ->where('ur.user_id', $userId)
                ->groupStart()->where('ur.organization_id', $organizationId)->orWhere('ur.organization_id', null)->groupEnd()
                ->where('p.code', 'leaves.approve')
                ->countAllResults();
            if ((int) $request['employee_id'] !== $actorEmployeeId && ! $canManage) {
                throw new \InvalidArgumentException('Vous ne pouvez annuler que vos propres demandes.');
            }
            if ($request['status'] === 'approved' && $request['start_date'] <= date('Y-m-d')) {
                throw new \InvalidArgumentException('Une demande approuvée ne peut être annulée que si son début est futur.');
            }

            $this->db->table('attendance_records')
                ->where('leave_request_id', $requestId)
                ->where('status', 'leave')
                ->delete();
            $this->db->table('leave_requests')->where('id', $requestId)->update([
                'status' => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('La demande n’a pas pu être annulée.');
            }
            $this->db->transCommit();

            return $request;
        } catch (\Throwable $error) {
            $this->db->transRollback();
            throw $error;
        }
    }

    /** @return array<string, mixed>|null */
    public function effectiveRule(int $organizationId, string $date): ?array
    {
        return self::selectEffectiveRule($this->effectiveRules($organizationId), $organizationId, $date);
    }

    /** @return array<int, array<string, mixed>> */
    private function effectiveRules(int $organizationId): array
    {
        return $this->db->table('leave_rules')
            ->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()
            ->orderBy('effective_from', 'DESC')
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();
    }

    /** @param array<int, array<string, mixed>> $rules */
    private static function selectEffectiveRule(array $rules, int $organizationId, string $date): ?array
    {
        $eligible = array_filter($rules, static function (array $rule) use ($date): bool {
            return $rule['effective_from'] <= $date
                && ($rule['effective_to'] === null || $rule['effective_to'] >= $date);
        });
        usort($eligible, static function (array $a, array $b) use ($organizationId): int {
            $aSpecific = (int) $a['organization_id'] === $organizationId;
            $bSpecific = (int) $b['organization_id'] === $organizationId;
            if ($aSpecific !== $bSpecific) {
                return $aSpecific ? -1 : 1;
            }
            $byDate = strcmp($b['effective_from'], $a['effective_from']);
            return $byDate !== 0 ? $byDate : (int) $b['id'] <=> (int) $a['id'];
        });
        return $eligible[0] ?? null;
    }

    /** @return array<string, mixed> */
    public function policy(int $organizationId): array
    {
        return $this->db->table('leave_policies')->where('organization_id', $organizationId)->get()->getRowArray()
            ?? [
                'insufficient_balance_action' => 'refuse',
                'max_advance_days' => 0,
                'auto_split_paid_unpaid' => 1,
                'requires_manager_approval' => 1,
                'notice_days_before_request' => 0,
            ];
    }

    /** @return array{rest_days:array<int>,holidays:array<string,string>} */
    public function calendarData(int $organizationId): array
    {
        $calendar = $this->db->table('work_calendars')->where('organization_id', $organizationId)
            ->orderBy('is_default', 'DESC')->get()->getRowArray();
        $decoded = json_decode((string) ($calendar['rest_days'] ?? '[0]'), true);
        $restDays = is_array($decoded) ? array_values(array_unique(array_filter(
            array_map('intval', $decoded),
            static fn (int $day): bool => $day >= 0 && $day <= 6
        ))) : [0];
        $rows = $this->db->table('public_holidays')
            ->groupStart()->where('organization_id', $organizationId)->orWhere('organization_id', null)->groupEnd()
            ->where('archived_at', null)
            ->get()->getResultArray();
        $holidays = [];
        foreach ($rows as $row) {
            $holidays[$row['holiday_date']] = $row['name'];
        }

        return ['rest_days' => $restDays, 'holidays' => $holidays];
    }

    private function insertSegments(int $requestId, string $start, string $end, array $allocations, array $calendar): void
    {
        $workDates = [];
        for ($date = self::date($start); $date <= self::date($end); $date = $date->modify('+1 day')) {
            $dateString = $date->format('Y-m-d');
            if (in_array((int) $date->format('w'), $calendar['rest_days'], true) || isset($calendar['holidays'][$dateString])) {
                continue;
            }
            $workDates[] = $dateString;
        }

        $offset = 0;
        foreach ($allocations as $allocation) {
            $count = (int) round((float) $allocation['days']);
            if ($count < 1) {
                continue;
            }
            $allocatedDates = array_slice($workDates, $offset, $count);
            $offset += $count;
            if ($allocatedDates === []) {
                continue;
            }
            $this->db->table('leave_request_segments')->insert([
                'leave_request_id' => $requestId,
                'segment_type' => $allocation['kind'],
                'start_date' => $allocatedDates[0],
                'end_date' => $allocatedDates[count($allocatedDates) - 1],
                'working_days' => count($allocatedDates),
                'excluded_holidays' => self::businessDayStats(
                    $allocatedDates[0],
                    $allocatedDates[count($allocatedDates) - 1],
                    [],
                    array_keys($calendar['holidays'])
                )['holidays'],
                'excluded_rest_days' => self::businessDayStats(
                    $allocatedDates[0],
                    $allocatedDates[count($allocatedDates) - 1],
                    $calendar['rest_days'],
                    []
                )['rest_days'],
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function recordAttendance(int $requestId, int $employeeId, string $start, string $end, array $calendar): void
    {
        for ($date = self::date($start); $date <= self::date($end); $date = $date->modify('+1 day')) {
            $day = $date->format('Y-m-d');
            if (in_array((int) $date->format('w'), $calendar['rest_days'], true) || isset($calendar['holidays'][$day])) {
                continue;
            }
            $exists = $this->db->table('attendance_records')
                ->where('employee_id', $employeeId)->where('work_date', $day)->countAllResults();
            if (! $exists) {
                $this->db->table('attendance_records')->insert([
                    'employee_id' => $employeeId,
                    'work_date' => $day,
                    'status' => 'leave',
                    'leave_request_id' => $requestId,
                    'notes' => 'Généré depuis la demande de congé approuvée.',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    private function employeeIdForUser(int $userId, int $organizationId): int
    {
        $row = $this->db->table('employees')->select('id')->where('user_id', $userId)
            ->where('organization_id', $organizationId)->get()->getRowArray();
        return (int) ($row['id'] ?? 0);
    }

    private static function completedMonths(DateTimeImmutable $hireDate, DateTimeImmutable $asOf): int
    {
        if ($hireDate > $asOf) {
            return 0;
        }
        $months = ((int) $asOf->format('Y') - (int) $hireDate->format('Y')) * 12
            + (int) $asOf->format('n') - (int) $hireDate->format('n');
        if (self::anniversary($hireDate, $months) > $asOf) {
            $months--;
        }
        return max(0, $months);
    }

    private static function anniversary(DateTimeImmutable $hireDate, int $months): DateTimeImmutable
    {
        $monthIndex = ((int) $hireDate->format('Y')) * 12 + (int) $hireDate->format('n') - 1 + $months;
        $year = intdiv($monthIndex, 12);
        $month = $monthIndex % 12 + 1;
        $lastDay = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->modify('last day of this month')->format('j');
        return $hireDate->setDate($year, $month, min((int) $hireDate->format('j'), $lastDay));
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (! $date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Date invalide.');
        }
        return $date;
    }
}
