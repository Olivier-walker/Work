<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$employee = $overview['employee'];
$group = $overview['group'] ?? [];
$statusLabels = ['estimated' => 'Estimé', 'validated' => 'Validé', 'confirmed' => 'Confirmé'];
$leaveStatus = ['draft' => 'Brouillon', 'pending' => 'En attente', 'approved' => 'Acceptée', 'rejected' => 'Refusée', 'cancelled' => 'Annulée', 'taken' => 'Prise'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div><h2 class="section-title mb-1">Bonjour <?= esc($employee['first_name']) ?></h2><div class="muted">Votre espace personnel · <?= esc($employee['job_title'] ?? 'Poste non renseigné') ?><?= $employee['department'] ? ' · ' . esc($employee['department']) : '' ?></div></div>
    <a class="btn btn-primary" href="<?= site_url('conges') ?>"><i class="bi bi-calendar-plus me-1"></i>Demander un congé</a>
</div>

<?php if ($pendingSignatures): ?>
<div class="alert alert-warning">
    <strong>À signer :</strong>
    <ul class="mb-0 mt-1">
        <?php foreach ($pendingSignatures as $item): ?><li><?= esc($item['label']) ?> — <a href="<?= site_url('contrats/' . (int) $item['contract_id']) ?>">ouvrir le contrat pour signer</a></li><?php endforeach ?>
    </ul>
</div>
<?php endif ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="stat h-100"><div class="muted small">Solde de congés</div><div class="value"><?= esc(rtrim(rtrim(number_format((float) $balance['balance'], 2, ',', ' '), '0'), ',')) ?> j</div>
        <div class="small <?= $balance['right_open'] ? 'text-success' : 'muted' ?>"><?= $balance['right_open'] ? 'Droit ouvert' : 'Droit au congé à partir du ' . esc($balance['right_opens_on']) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="stat h-100"><div class="muted small">Ancienneté</div><div class="value"><?= (int) $overview['tenure_months'] ?> mois</div><div class="small muted">Embauché le <?= esc($overview['hire_date']) ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="stat h-100"><div class="muted small">Catégorie / groupe</div><div class="fw-semibold mt-2"><?= esc(($group['category_label'] ?? 'Non renseignée') . ' · ' . ($group['group_label'] ?? '—')) ?></div><div class="small muted"><?= esc($statusLabels[$group['status'] ?? 'estimated'] ?? 'Estimé') ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="stat h-100"><div class="muted small">Contrat en vigueur</div><div class="fw-semibold mt-2"><?= esc($overview['contract_type'] ?? 'Aucun contrat actif') ?></div>
        <?php if (! empty($overview['contract'])): ?><a class="small" href="<?= site_url('contrats/' . (int) $overview['contract']['id']) ?>"><?= esc($overview['contract']['reference']) ?> · voir contrat et avenants</a><?php endif ?></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-7"><div class="panel p-3 h-100">
        <div class="d-flex justify-content-between align-items-center mb-3"><h5 class="mb-0">Mes dernières demandes de congé</h5><a class="small" href="<?= site_url('conges') ?>">Tout voir</a></div>
        <?php if (! $leaves): ?><p class="muted mb-0">Aucune demande pour le moment.</p><?php else: ?>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Type</th><th>Du</th><th>Au</th><th>Jours</th><th>Statut</th></tr></thead><tbody>
        <?php foreach ($leaves as $leave): ?><tr><td><?= esc($leave['leave_type_label']) ?></td><td><?= esc($leave['start_date']) ?></td><td><?= esc($leave['end_date']) ?></td><td><?= esc($leave['requested_days']) ?></td><td><span class="badge text-bg-light"><?= esc($leaveStatus[$leave['status']] ?? $leave['status']) ?></span></td></tr><?php endforeach ?>
        </tbody></table></div>
        <?php endif ?>
    </div></div>
    <div class="col-lg-5"><div class="panel p-3 h-100">
        <h5 class="mb-3">Notifications non lues</h5>
        <?php if (! $notifications): ?><p class="muted">Rien de nouveau.</p><?php else: ?>
        <?php foreach ($notifications as $n): ?><div class="border-bottom pb-2 mb-2"><div class="fw-semibold small"><?= esc($n['title']) ?></div><div class="small muted"><?= esc($n['message']) ?></div></div><?php endforeach ?>
        <?php endif ?>
        <div class="d-grid gap-2 mt-3">
            <a class="btn btn-light text-start" href="<?= site_url('employes/' . (int) $employeeId) ?>"><i class="bi bi-person me-2"></i>Mon dossier</a>
            <a class="btn btn-light text-start" href="<?= site_url('coffre-fort') ?>"><i class="bi bi-folder2 me-2"></i>Mes documents (<?= (int) $documents ?>)</a>
            <a class="btn btn-light text-start" href="<?= site_url('simulations') ?>"><i class="bi bi-calculator me-2"></i>Simulateurs</a>
        </div>
    </div></div>
</div>
<?php if ($balance['to_confirm']): ?><div class="alert alert-warning mt-4 small">Le solde affiché suit une règle de congés encore <strong>à confirmer</strong> : il est indicatif.</div><?php endif ?>
<?= $this->endSection() ?>
