<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center gap-2 mb-4"><div><h2 class="section-title mb-1">Contrats</h2><div class="muted small">Contrats et avenants de l’organisation active</div></div></div>
<?php if ($canManage): ?>
<div class="panel p-3 mb-4">
    <h3 class="h5 mb-3">Créer un contrat</h3>
    <form method="post" action="<?= site_url('contrats') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label">Employé</label><select class="form-select" name="employee_id" required><option value="">Choisir</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= esc($employee['matricule'] . ' — ' . $employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Type de contrat</label><select class="form-select" name="contract_type_id" required><option value="">Choisir</option><?php foreach ($types as $type): ?><option value="<?= (int) $type['id'] ?>" data-fixed="<?= (int) $type['is_fixed_term'] ?>"><?= esc($type['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Référence</label><input class="form-control" name="reference" maxlength="60" required></div>
        <div class="col-md-3"><label class="form-label">Poste</label><input class="form-control" name="job_title" maxlength="150"></div>
        <div class="col-md-2"><label class="form-label">Début</label><input type="date" class="form-control" name="start_date" required></div>
        <div class="col-md-2"><label class="form-label">Fin du contrat (CDD)</label><input type="date" class="form-control" name="end_date"></div>
        <div class="col-md-2"><label class="form-label">Fin d’essai</label><input type="date" class="form-control" name="trial_end_date"></div>
        <div class="col-md-2"><label class="form-label">Salaire (MGA)</label><input type="number" step="0.01" min="0" class="form-control" name="base_salary" required></div>
        <div class="col-md-2"><label class="form-label">Heures / semaine</label><input type="number" step="0.01" min="0.01" max="168" class="form-control" name="weekly_hours" value="40"></div>
        <div class="col-md-3"><label class="form-label">Catégorie</label><select class="form-select" name="category_id"><option value="">—</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Groupe</label><select class="form-select" name="group_id"><option value="">—</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>"><?= esc('Groupe ' . $group['group_number'] . ' — ' . $group['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-12"><label class="form-label">Texte du contrat (facultatif)</label><textarea class="form-control" name="version_content" rows="2"></textarea></div>
        <div class="col-12"><button class="btn btn-primary">Créer en brouillon</button></div>
    </form>
</div>
<?php endif ?>
<div class="panel p-3"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Référence</th><th>Employé</th><th>Type</th><th>Période</th><th>Salaire</th><th>Statut</th><th></th></tr></thead><tbody>
    <?php foreach ($contracts as $contract): ?><tr>
        <td><?= esc($contract['reference']) ?></td>
        <td><?= esc($contract['matricule'] . ' — ' . $contract['first_name'] . ' ' . $contract['last_name']) ?></td>
        <td><?= esc($contract['contract_type_label']) ?></td>
        <td><?= esc($contract['start_date'] . ' — ' . ($contract['end_date'] ?: 'indéterminée')) ?></td>
        <td><?= number_format((float) $contract['base_salary'], 0, ',', ' ') ?> <?= esc($contract['salary_currency']) ?></td>
        <td><?= esc($contract['status']) ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= site_url('contrats/' . (int) $contract['id']) ?>">Ouvrir</a></td>
    </tr><?php endforeach ?>
    <?php if (! $contracts): ?><tr><td colspan="7" class="text-center muted py-5">Aucun contrat.</td></tr><?php endif ?>
    </tbody>
</table></div></div>
<?= view('contracts/term_script') ?>
<?= $this->endSection() ?>
