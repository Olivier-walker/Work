<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center gap-2 mb-4">
    <div><h2 class="section-title mb-1">Employés</h2><div class="muted small">Dossiers de l’organisation active</div></div>
</div>
<?php if ($canManage): ?>
<div class="panel p-3 mb-4">
    <h3 class="h5 mb-3">Créer une fiche salarié</h3>
    <form method="post" action="<?= site_url('employes') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-2"><label class="form-label">Matricule</label><input class="form-control" name="matricule" maxlength="30" required></div>
        <div class="col-md-2"><label class="form-label">Prénom</label><input class="form-control" name="first_name" maxlength="100" required></div>
        <div class="col-md-2"><label class="form-label">Nom</label><input class="form-control" name="last_name" maxlength="100" required></div>
        <div class="col-md-3"><label class="form-label">E-mail</label><input type="email" class="form-control" name="email" maxlength="190"></div>
        <div class="col-md-3"><label class="form-label">Téléphone</label><input class="form-control" name="phone" maxlength="40"></div>
        <div class="col-md-3"><label class="form-label">Poste</label><input class="form-control" name="job_title" maxlength="150"></div>
        <div class="col-md-3"><label class="form-label">Service</label><input class="form-control" name="department" maxlength="120"></div>
        <div class="col-md-3"><label class="form-label">Date d’embauche</label><input type="date" class="form-control" name="hire_date" required></div>
        <div class="col-md-3"><label class="form-label">Statut</label><select class="form-select" name="status"><option value="active">Actif</option><option value="on_leave">En congé</option><option value="resigned">Démissionné</option><option value="terminated">Fin de contrat</option></select></div>
        <div class="col-12"><button class="btn btn-primary">Créer la fiche</button></div>
    </form>
</div>
<?php endif ?>
<div class="panel p-3">
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Matricule</th><th>Nom</th><th>Poste</th><th>Service</th><th>Embauche</th><th>Statut</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($employees as $employee): ?>
            <tr>
                <td><?= esc($employee['matricule']) ?></td>
                <td><?= esc($employee['first_name'] . ' ' . $employee['last_name']) ?></td>
                <td><?= esc($employee['job_title'] ?? '—') ?></td>
                <td><?= esc($employee['department'] ?? '—') ?></td>
                <td><?= esc($employee['hire_date']) ?></td>
                <td><?= esc($employee['status']) ?></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= site_url('employes/' . (int) $employee['id']) ?>">Ouvrir le dossier</a></td>
            </tr>
        <?php endforeach ?>
        <?php if (! $employees): ?><tr><td colspan="7" class="text-center muted py-5">Aucun dossier salarié trouvé.</td></tr><?php endif ?>
        </tbody>
    </table></div>
</div>
<?= $this->endSection() ?>
