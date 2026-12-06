<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$statusLabels = [
    'pending' => 'En attente',
    'approved' => 'Approuvée',
    'rejected' => 'Refusée',
    'cancelled' => 'Annulée',
    'taken' => 'Prise',
    'draft' => 'Brouillon',
];
$weekdays = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
$restLabels = array_map(static fn ($day) => $weekdays[(int) $day] ?? '', $calendar['rest_days']);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 section-title mb-1">Congés et absences</h1>
        <div class="muted">Demandes, solde, jours fériés et règles configurées pour l’organisation.</div>
    </div>
    <?php if ($canSettings): ?>
        <a class="btn btn-outline-primary" href="<?= site_url('conges/parametres') ?>"><i class="bi bi-gear me-1"></i>Paramètres</a>
    <?php endif ?>
</div>

<?php if ($balance): ?>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3"><div class="stat h-100"><div class="muted">Solde calculé</div><div class="value"><?= esc(number_format($balance['balance'], 2, ',', ' ')) ?> j</div><small>Avant nouvelles réservations</small></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat h-100"><div class="muted">Disponible</div><div class="value"><?= esc(number_format($balance['available'], 2, ',', ' ')) ?> j</div><small><?= $balance['right_open'] ? 'Droit ouvert' : 'Droit non ouvert' ?></small></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat h-100"><div class="muted">Acquis calculé</div><div class="value"><?= esc(number_format($balance['accrued'], 2, ',', ' ')) ?> j</div><small><?= esc((string) $balance['months_of_service']) ?> mois complets</small></div></div>
    <div class="col-sm-6 col-xl-3"><div class="stat h-100"><div class="muted">Ouverture estimée</div><div class="value fs-4"><?= esc(date('d/m/Y', strtotime($balance['right_opens_on']))) ?></div><small>Confirmation signée : <?= $balance['confirmation_status'] === 'confirmed' ? 'confirmée à temps' : ($balance['confirmation_status'] === 'late' ? 'enregistrée après l’ouverture' : 'manquante') ?></small></div></div>
</div>
<div class="panel p-3 mb-4">
    <h2 class="h6 mb-2">Détail de mes jours (demandes en attente, approuvées ou prises)</h2>
    <div class="row g-2 text-center">
        <div class="col-6 col-md-3"><div class="muted small">Congés payés</div><strong><?= esc(number_format($balance['days_by_type']['paid'], 2, ',', ' ')) ?> j</strong></div>
        <div class="col-6 col-md-3"><div class="muted small">Sans solde</div><strong><?= esc(number_format($balance['days_by_type']['unpaid'], 2, ',', ' ')) ?> j</strong></div>
        <div class="col-6 col-md-3"><div class="muted small">Anticipés</div><strong><?= esc(number_format($balance['days_by_type']['advance'], 2, ',', ' ')) ?> j</strong></div>
        <div class="col-6 col-md-3"><div class="muted small">Spéciaux</div><strong><?= esc(number_format($balance['days_by_type']['special'], 2, ',', ' ')) ?> j</strong></div>
    </div>
</div>
<?php if ($balance['to_confirm']): ?>
    <div class="alert alert-warning"><strong>Règle provisoire à confirmer.</strong> Le droit et le solde affichés reposent sur les règles actuellement enregistrées, qui ne constituent pas une interprétation juridique.</div>
<?php endif ?>
<?php if (! $balance['right_open']): ?>
    <div class="alert alert-info">Le solde calculé n’est pas disponible pour les demandes de congé payé avant la date d’ouverture du droit et la confirmation signée enregistrée.</div>
<?php endif ?>
<?php endif ?>

<?php if (! empty($organizationBalances)): ?>
<div class="panel p-3 mb-4">
    <h2 class="h5">Soldes des salariés</h2>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Salarié</th><th>Acquis</th><th>Payés</th><th>Sans solde</th><th>Anticipés</th><th>Spéciaux</th><th>Solde</th><th>Droit</th></tr></thead><tbody>
    <?php foreach ($organizationBalances as $b): $e = $b['employee']; ?>
        <tr>
            <td><?= esc($e['first_name'] . ' ' . $e['last_name']) ?><br><small class="muted"><?= esc($e['matricule']) ?></small></td>
            <td><?= esc(number_format($b['accrued'], 2, ',', ' ')) ?></td>
            <td><?= esc(number_format($b['days_by_type']['paid'], 2, ',', ' ')) ?></td>
            <td><?= esc(number_format($b['days_by_type']['unpaid'], 2, ',', ' ')) ?></td>
            <td><?= esc(number_format($b['days_by_type']['advance'], 2, ',', ' ')) ?></td>
            <td><?= esc(number_format($b['days_by_type']['special'], 2, ',', ' ')) ?></td>
            <td><strong><?= esc(number_format($b['balance'], 2, ',', ' ')) ?></strong></td>
            <td><?php if ($b['right_open']): ?><span class="badge text-bg-success">Ouvert</span><?php elseif ($b['right_opens_on'] <= date('Y-m-d')): ?><span class="badge text-bg-warning">Confirmation signée manquante</span><?php else: ?><span class="badge text-bg-secondary">Ouvre le <?= esc(date('d/m/Y', strtotime($b['right_opens_on']))) ?></span><?php endif ?></td>
        </tr>
    <?php endforeach ?>
    </tbody></table></div>
    <p class="small muted mt-2 mb-0">Valeurs calculées à partir des règles enregistrées, à confirmer juridiquement tant qu'elles sont marquées provisoires.</p>
</div>
<?php endif ?>

<div class="row g-4 mb-4">
    <?php if ($employee && $canRequest): ?>
    <div class="col-xl-5">
        <div class="panel p-3 h-100">
            <h2 class="h5">Nouvelle demande</h2>
            <p class="small muted">Employé : <?= esc($employee['first_name'] . ' ' . $employee['last_name']) ?> · <?= esc($employee['matricule']) ?></p>
            <form method="post" action="<?= site_url('conges') ?>">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="leave_type_id">Type de congé</label>
                    <select class="form-select" id="leave_type_id" name="leave_type_id" required>
                        <option value="">Choisir…</option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= esc((string) $type['id']) ?>"><?= esc($type['label']) ?><?= $type['is_special'] ? ' — spécial' : '' ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="row g-2">
                    <div class="col"><label class="form-label" for="start_date">Début</label><input class="form-control" type="date" id="start_date" name="start_date" min="<?= esc(date('Y-m-d')) ?>" required></div>
                    <div class="col"><label class="form-label" for="end_date">Fin</label><input class="form-control" type="date" id="end_date" name="end_date" min="<?= esc(date('Y-m-d')) ?>" required></div>
                </div>
                <div class="mt-3"><label class="form-label" for="reason">Motif ou précisions</label><textarea class="form-control" id="reason" name="reason" rows="2" maxlength="5000"></textarea></div>
                <div class="mt-3"><label class="form-label" for="exceptional_reason">Motif de permission exceptionnelle</label><input class="form-control" id="exceptional_reason" name="exceptional_reason" maxlength="190"></div>
                <button class="btn btn-primary mt-3" type="submit"><i class="bi bi-send me-1"></i>Soumettre</button>
            </form>
        </div>
    </div>
    <?php endif ?>
    <div class="<?= $employee && $canRequest ? 'col-xl-7' : 'col-12' ?>">
        <div class="panel p-3 h-100">
            <h2 class="h5">Calendrier configuré</h2>
            <div class="small mb-2">Jours de repos : <?= esc(implode(', ', $restLabels)) ?></div>
            <?php if ($holidays): ?>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr><th>Date</th><th>Jour férié</th><th>Validation</th></tr></thead><tbody>
                <?php foreach ($holidays as $holiday): ?>
                    <tr><td><?= esc(date('d/m/Y', strtotime($holiday['holiday_date']))) ?></td><td><?= esc($holiday['name']) ?></td><td><?= $holiday['to_confirm'] ? '<span class="badge text-bg-warning">À confirmer</span>' : '<span class="badge text-bg-success">Confirmé</span>' ?></td></tr>
                <?php endforeach ?>
                </tbody></table></div>
            <?php else: ?><p class="muted mb-0">Aucun jour férié à venir n’est enregistré.</p><?php endif ?>
        </div>
    </div>
</div>

<?php
$confLabels = ['pending' => ['En attente de signatures', 'warning'], 'signed_employee' => ['Signée par le salarié', 'info'], 'signed_employer' => ['Signée par l’employeur', 'info'], 'confirmed' => ['Confirmée', 'success'], 'refused' => ['Refusée', 'secondary']];
?>
<div class="panel p-3 mb-4">
    <h2 class="h5">Confirmation signée de l’ouverture du droit au congé</h2>
    <p class="small muted">Avant l’ouverture du droit (après 12 mois de service effectif), l’employeur et le salarié signent tous deux une confirmation. Le droit n’est ouvert dans le solde que lorsque les deux signatures sont enregistrées. La valeur juridique de la signature électronique est à confirmer.</p>
    <?php if ($canApprove && $employeesWithoutConfirmation): ?>
    <form method="post" action="<?= site_url('conges/confirmations') ?>" class="row g-2 mb-3"><?= csrf_field() ?>
        <div class="col-md-6"><select class="form-select" name="employee_id" required><option value="">Demander une confirmation pour…</option><?php foreach ($employeesWithoutConfirmation as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['matricule'] . ' — ' . $e['first_name'] . ' ' . $e['last_name'] . ' (embauche ' . date('d/m/Y', strtotime($e['hire_date'])) . ')') ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><button class="btn btn-primary">Demander</button></div>
    </form>
    <?php endif ?>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>Salarié</th><th>Ouverture du droit</th><th>État</th><th>Signatures</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($confirmations as $c): $label = $confLabels[$c['status']] ?? [$c['status'], 'secondary']; $open = ! in_array($c['status'], ['confirmed', 'refused'], true); ?>
            <tr>
                <td><?= esc($c['first_name'] . ' ' . $c['last_name']) ?><br><small class="muted"><?= esc($c['matricule']) ?></small></td>
                <td><?= esc(date('d/m/Y', strtotime($c['right_opens_on']))) ?></td>
                <td><span class="badge text-bg-<?= esc($label[1]) ?>"><?= esc($label[0]) ?></span><?php if ($c['is_late']): ?> <span class="badge text-bg-danger">En retard</span><?php endif ?></td>
                <td class="small"><?php foreach ($c['signatures'] as $sig): ?><?= view('partials/signature_card', ['sig' => $sig]) ?><?php endforeach ?><?php if (! $c['signatures']): ?>—<?php endif ?></td>
                <td class="text-nowrap">
                    <?php if ($open): ?>
                        <?php if ($canApprove && ! in_array('employer', $c['signed_roles'], true) && (int) $c['employee_user_id'] !== (int) $currentUserId): ?>
                            <?= view('partials/signature_form', ['action' => site_url('conges/confirmations/' . (int) $c['id'] . '/signature/employer'), 'label' => 'Signer (employeur)', 'btnClass' => 'btn-outline-primary']) ?>
                        <?php endif ?>
                        <?php if ((int) $c['employee_user_id'] === (int) $currentUserId && ! in_array('employee', $c['signed_roles'], true)): ?>
                            <?= view('partials/signature_form', ['action' => site_url('conges/confirmations/' . (int) $c['id'] . '/signature/employee'), 'label' => 'Signer (salarié)', 'btnClass' => 'btn-primary']) ?>
                        <?php endif ?>
                        <?php if ($canApprove || (int) $c['employee_user_id'] === (int) $currentUserId): ?>
                            <form method="post" action="<?= site_url('conges/confirmations/' . (int) $c['id'] . '/refus') ?>" class="d-inline" onsubmit="return confirm('Refuser cette confirmation ?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary">Refuser</button></form>
                        <?php endif ?>
                    <?php endif ?>
                </td>
            </tr>
        <?php endforeach ?>
        <?php if (! $confirmations): ?><tr><td colspan="5" class="text-center muted">Aucune confirmation.</td></tr><?php endif ?>
    </tbody></table></div>
</div>

<div class="panel p-3 mb-4">
    <h2 class="h5">Demandes de congé</h2>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Employé</th><th>Type</th><th>Période</th><th>Jours</th><th>Payé / sans solde</th><th>Statut</th><th>Motif / décision</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><?= esc($request['first_name'] . ' ' . $request['last_name']) ?><br><small class="muted"><?= esc($request['matricule']) ?></small></td>
                    <td><?= esc($request['leave_type_label']) ?></td>
                    <td><?= esc(date('d/m/Y', strtotime($request['start_date']))) ?> – <?= esc(date('d/m/Y', strtotime($request['end_date']))) ?></td>
                    <td><?= esc(number_format((float) $request['requested_days'], 2, ',', ' ')) ?></td>
                    <td><?= esc(number_format((float) $request['days_paid'], 2, ',', ' ')) ?> / <?= esc(number_format((float) $request['days_unpaid'], 2, ',', ' ')) ?></td>
                    <td><span class="badge text-bg-<?= $request['status'] === 'approved' || $request['status'] === 'taken' ? 'success' : ($request['status'] === 'pending' ? 'warning' : 'secondary') ?>"><?= esc($statusLabels[$request['status']] ?? $request['status']) ?></span></td>
                    <td><?= esc($request['exceptional_reason'] ?: $request['reason'] ?: '—') ?><?php if ($request['decision_comment']): ?><br><small class="muted"><?= esc($request['decision_comment']) ?></small><?php endif ?></td>
                    <td class="text-nowrap">
                        <?php if ($canApprove && $request['status'] === 'pending' && (int) $request['employee_id'] !== (int) $employeeId): ?>
                            <form method="post" action="<?= site_url('conges/' . $request['id'] . '/decision') ?>" class="d-inline">
                                <?= csrf_field() ?><input type="hidden" name="decision" value="approved"><button class="btn btn-sm btn-success" type="submit">Approuver</button>
                            </form>
                            <form method="post" action="<?= site_url('conges/' . $request['id'] . '/decision') ?>" class="mt-1">
                                <?= csrf_field() ?><input type="hidden" name="decision" value="rejected"><input class="form-control form-control-sm mb-1" name="decision_comment" maxlength="5000" placeholder="Motif du refus" required><button class="btn btn-sm btn-outline-danger" type="submit">Refuser</button>
                            </form>
                        <?php endif ?>
                        <?php if (($request['status'] === 'pending' && (int) $request['employee_id'] === (int) $employeeId) || ($canApprove && in_array($request['status'], ['pending', 'approved'], true) && $request['start_date'] > date('Y-m-d'))): ?>
                            <form method="post" action="<?= site_url('conges/' . $request['id'] . '/annuler') ?>" class="mt-1" onsubmit="return confirm('Annuler cette demande ?')">
                                <?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Annuler</button>
                            </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            <?php if (! $requests): ?><tr><td colspan="8" class="text-center muted">Aucune demande enregistrée.</td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6"><div class="panel p-3 h-100">
        <h2 class="h5">Règles d’acquisition</h2>
        <?php if ($rules): ?><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Application</th><th>Acquisition / mois</th><th>Ouverture</th><th>État</th></tr></thead><tbody>
            <?php foreach ($rules as $rule): ?><tr><td><?= esc(date('d/m/Y', strtotime($rule['effective_from']))) ?><?php if ($rule['effective_to']): ?> – <?= esc(date('d/m/Y', strtotime($rule['effective_to']))) ?><?php endif ?></td><td><?= esc((string) $rule['accrual_days_per_month']) ?> j</td><td><?= esc((string) $rule['min_months_before_right']) ?> mois</td><td><?= $rule['to_confirm'] ? 'À confirmer' : 'Confirmée' ?></td></tr><?php endforeach ?>
        </tbody></table></div><?php else: ?><p class="muted">Aucune règle applicable configurée.</p><?php endif ?>
        <p class="small muted mb-0">Les valeurs affichées proviennent des règles effectives; leur validité juridique doit être vérifiée.</p>
    </div></div>
    <div class="col-lg-6"><div class="panel p-3 h-100">
        <h2 class="h5">Congés spéciaux — règles enregistrées</h2>
        <?php if ($specialRules): ?><ul class="list-group list-group-flush">
            <?php foreach ($specialRules as $rule): ?><li class="list-group-item px-0">
                <strong><?= esc($rule['label']) ?></strong> <span class="badge text-bg-<?= $rule['to_confirm'] ? 'warning' : 'success' ?>"><?= $rule['to_confirm'] ? 'À confirmer' : 'Confirmé' ?></span><br>
                <small class="muted"><?= esc($rule['type_label']) ?>
                    <?php if ($rule['weeks_before_birth'] !== null || $rule['weeks_after_birth'] !== null): ?> · avant/après naissance : <?= esc((string) $rule['weeks_before_birth']) ?>/<?= esc((string) $rule['weeks_after_birth']) ?> sem.<?php endif ?>
                    <?php if ($rule['total_days'] !== null): ?> · <?= esc((string) $rule['total_days']) ?> jours<?php endif ?>
                    · CNaPS <?= esc((string) $rule['cnaps_share_percent']) ?>% / employeur <?= esc((string) $rule['employer_share_percent']) ?>%
                    <?php if ($rule['nursing_minutes_per_day'] !== null): ?> · <?= esc((string) $rule['nursing_minutes_per_day']) ?> min/j pendant <?= esc((string) $rule['nursing_max_months']) ?> mois<?php endif ?>
                    · <?= $rule['counts_as_effective_service'] ? 'assimilé au service effectif' : 'non assimilé au service effectif' ?>
                    <?php if ($rule['legal_reference']): ?> · Référence : <?= esc($rule['legal_reference']) ?><?php endif ?>
                </small>
            </li><?php endforeach ?>
        </ul><?php else: ?><p class="muted">Aucune règle de congé spécial enregistrée.</p><?php endif ?>
    </div></div>
</div>
    <div class="small muted mt-3">
        Politique appliquée en cas de solde insuffisant : <?= esc($policy['insufficient_balance_action']) ?>;
        prévenance configurée : <?= esc((string) $policy['notice_days_before_request']) ?> jour(s).
        <?= $policy['requires_manager_approval'] ? 'Validation requise.' : 'Approbation non requise par cette configuration.' ?>
    </div>
    <div class="panel p-3 mt-4">
        <h2 class="h5">Présences récentes</h2>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Date</th><?php if ($canApprove): ?><th>Employé</th><?php endif ?><th>Statut</th><th>Heures</th><th>Notes</th></tr></thead>
            <tbody>
            <?php foreach ($attendance as $record): ?>
                <tr><td><?= esc(date('d/m/Y', strtotime($record['work_date']))) ?></td><?php if ($canApprove): ?><td><?= esc($record['first_name'] . ' ' . $record['last_name']) ?> · <?= esc($record['matricule']) ?></td><?php endif ?><td><?= esc(str_replace('_', ' ', $record['status'])) ?></td><td><?= esc((string) ($record['worked_hours'] ?? '—')) ?></td><td><?= esc($record['notes'] ?? '—') ?></td></tr>
            <?php endforeach ?>
            <?php if (! $attendance): ?><tr><td colspan="<?= $canApprove ? '5' : '4' ?>" class="text-center muted">Aucune présence enregistrée.</td></tr><?php endif ?>
            </tbody>
        </table></div>
    </div>
    <?= $this->endSection() ?>
