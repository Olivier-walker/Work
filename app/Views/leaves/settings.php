<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$weekdays = [0 => 'Dimanche', 1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi'];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h1 class="h3 section-title mb-1">Paramètres des congés</h1><p class="muted mb-0">Les modifications s’appliquent à l’organisation sélectionnée.</p></div>
    <a class="btn btn-outline-secondary" href="<?= site_url('conges') ?>"><i class="bi bi-arrow-left me-1"></i>Retour aux congés</a>
</div>
<div class="alert alert-warning">Les politiques, jours fériés et règles juridiques de ce projet sont des paramètres opérationnels ou provisoires. Vérifiez les textes applicables avant de les utiliser comme règle juridique.</div>

<div class="row g-4">
    <div class="col-xl-6">
        <div class="panel p-3 h-100">
            <h2 class="h5">Politique de l’organisation</h2>
            <form method="post" action="<?= site_url('conges/parametres/politique') ?>">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="insufficient_balance_action">Solde insuffisant</label>
                    <select class="form-select" id="insufficient_balance_action" name="insufficient_balance_action" required>
                        <option value="refuse" <?= $policy['insufficient_balance_action'] === 'refuse' ? 'selected' : '' ?>>Refuser</option>
                        <option value="advance" <?= $policy['insufficient_balance_action'] === 'advance' ? 'selected' : '' ?>>Autoriser une avance limitée</option>
                        <option value="unpaid" <?= $policy['insufficient_balance_action'] === 'unpaid' ? 'selected' : '' ?>>Sans solde</option>
                    </select>
                </div>
                <div class="mb-3"><label class="form-label" for="max_advance_days">Plafond d’avance (jours)</label><input class="form-control" type="number" id="max_advance_days" name="max_advance_days" min="0" max="365" step="0.5" value="<?= esc((string) $policy['max_advance_days']) ?>" required></div>
                <div class="mb-3"><label class="form-label" for="notice_days_before_request">Prévenance minimale (jours calendaires)</label><input class="form-control" type="number" id="notice_days_before_request" name="notice_days_before_request" min="0" max="365" step="1" value="<?= esc((string) $policy['notice_days_before_request']) ?>" required></div>
                <div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="auto_split_paid_unpaid" name="auto_split_paid_unpaid" value="1" <?= $policy['auto_split_paid_unpaid'] ? 'checked' : '' ?>><label class="form-check-label" for="auto_split_paid_unpaid">Découper automatiquement la demande entre jours payés et sans solde</label></div>
                <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="requires_manager_approval" name="requires_manager_approval" value="1" <?= $policy['requires_manager_approval'] ? 'checked' : '' ?>><label class="form-check-label" for="requires_manager_approval">Exiger une validation responsable</label></div>
                <button class="btn btn-primary" type="submit">Enregistrer la politique</button>
            </form>
        </div>
    </div>
    <div class="col-xl-6">
        <div class="panel p-3 h-100">
            <h2 class="h5">Calendrier de travail</h2>
            <form method="post" action="<?= site_url('conges/parametres/calendrier') ?>">
                <?= csrf_field() ?>
                <div class="mb-3"><label class="form-label" for="name">Nom du calendrier</label><input class="form-control" id="name" name="name" maxlength="120" value="<?= esc($calendar['name'] ?? 'Calendrier standard') ?>" required></div>
                <fieldset class="mb-3"><legend class="fs-6">Jours de repos hebdomadaires</legend>
                    <div class="d-flex flex-wrap gap-3">
                    <?php foreach ($weekdays as $number => $label): ?>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="rest_days[]" id="rest_<?= esc((string) $number) ?>" value="<?= esc((string) $number) ?>" <?= in_array($number, array_map('intval', $restDays), true) ? 'checked' : '' ?>><label class="form-check-label" for="rest_<?= esc((string) $number) ?>"><?= esc($label) ?></label></div>
                    <?php endforeach ?>
                    </div>
                </fieldset>
                <button class="btn btn-primary" type="submit">Enregistrer le calendrier</button>
            </form>
        </div>
    </div>
</div>

<div class="panel p-3 mt-4">
    <h2 class="h5">Ajouter un jour férié</h2>
    <form method="post" action="<?= site_url('conges/parametres/jours-feries') ?>" class="row g-3 align-items-end">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label" for="holiday_date">Date</label><input class="form-control" type="date" id="holiday_date" name="holiday_date" required></div>
        <div class="col-md-4"><label class="form-label" for="holiday_name">Libellé</label><input class="form-control" id="holiday_name" name="holiday_name" maxlength="150" required></div>
        <div class="col-md-4"><label class="form-label" for="source_decree">Décret / source</label><input class="form-control" id="source_decree" name="source_decree" maxlength="190"></div>
        <div class="col-md-1"><button class="btn btn-primary w-100" type="submit" aria-label="Ajouter le jour férié"><i class="bi bi-plus-lg"></i></button></div>
    </form>
    <p class="small muted mt-2 mb-0">Un jour férié nouvellement saisi est marqué « à confirmer ». Les enregistrements généraux sont consultés avec ceux de l’organisation.</p>
    <?php if ($holidays): ?>
    <div class="table-responsive mt-3"><table class="table table-sm align-middle"><thead><tr><th>Date</th><th>Libellé</th><th>Source</th><th>État</th><th>Action</th></tr></thead><tbody>
        <?php foreach ($holidays as $holiday): ?>
        <tr><td><?= esc(date('d/m/Y', strtotime($holiday['holiday_date']))) ?></td><td><?= esc($holiday['name']) ?></td><td><?= esc($holiday['source_decree'] ?: '—') ?></td><td><?= $holiday['to_confirm'] ? 'À confirmer' : 'Confirmé' ?></td><td><?php if ((int) $holiday['organization_id'] > 0): ?><form method="post" action="<?= site_url('conges/parametres/jours-feries/' . $holiday['id'] . '/supprimer') ?>" onsubmit="return confirm('Supprimer ce jour férié ?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button></form><?php else: ?>Global<?php endif ?></td></tr>
        <?php endforeach ?>
    </tbody></table></div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
