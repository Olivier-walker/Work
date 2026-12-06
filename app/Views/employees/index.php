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
        <?php if ($canHire): ?>
        <div class="col-12"><hr class="my-1"><h4 class="h6 mt-2 mb-0">Embauche et contrat <span class="muted fw-normal">(facultatif : à remplir pour créer le contrat tout de suite)</span></h4>
            <div class="small muted">Le type de contrat, la catégorie, le groupe et le salaire sont fixés ici. Tout changement ultérieur passe par un avenant signé des deux parties. Le contrat commence à la date d’embauche.</div></div>
        <div class="col-md-3"><label class="form-label">Type de contrat</label><select class="form-select" name="contract_type_id" id="contract_type_id"><option value="">— Pas de contrat maintenant —</option><?php foreach ($contractTypes as $type): ?><option value="<?= (int) $type['id'] ?>" data-fixed="<?= (int) $type['is_fixed_term'] ?>"><?= esc($type['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Catégorie</label><select class="form-select" name="category_id" id="category_id"><option value="">—</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Groupe (1 à 5)</label><select class="form-select" name="group_id" id="group_id"><option value="">—</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>" data-category="<?= (int) $group['category_id'] ?>">Groupe <?= (int) $group['group_number'] ?> — <?= esc($group['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Salaire de base (MGA)</label><input type="number" step="0.01" min="0" class="form-control" name="base_salary" id="base_salary"></div>
        <div class="col-md-2"><label class="form-label">Heures / semaine</label><input type="number" step="0.01" min="0.01" max="168" class="form-control" name="weekly_hours" value="40"></div>
        <div class="col-md-2"><label class="form-label">Fin du contrat (CDD)</label><input type="date" class="form-control" name="end_date"></div>
        <div class="col-md-2"><label class="form-label">Fin d’essai</label><input type="date" class="form-control" name="trial_end_date"></div>
        <div class="col-md-3"><label class="form-label">Référence du contrat</label><input class="form-control" name="reference" maxlength="60" placeholder="Auto : CT-année-matricule"></div>
        <script>
        (function () {
            var type = document.getElementById('contract_type_id'), cat = document.getElementById('category_id'),
                grp = document.getElementById('group_id'), sal = document.getElementById('base_salary');
            function sync() {
                var hasContract = type.value !== '';
                sal.required = hasContract;
                Array.prototype.forEach.call(grp.options, function (o) {
                    if (!o.value) return;
                    var show = !cat.value || o.getAttribute('data-category') === cat.value;
                    o.hidden = !show; o.disabled = !show;
                    if (!show && o.selected) grp.value = '';
                });
            }
            type.addEventListener('change', sync); cat.addEventListener('change', sync); sync();
        })();
        </script>
        <?php endif ?>
        <div class="col-12"><button class="btn btn-primary">Créer la fiche<?= $canHire ? ' (et le contrat si renseigné)' : '' ?></button></div>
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
<?= view('contracts/term_script') ?>
<?= $this->endSection() ?>
