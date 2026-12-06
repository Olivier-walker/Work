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

<div class="panel p-3 mt-4" id="jours-feries">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h2 class="h5 mb-0">Jours fériés <?= (int) $holidayYear ?></h2>
        <form method="get" class="d-flex gap-2 align-items-center">
            <label class="small muted" for="annee">Année</label>
            <input class="form-control form-control-sm" style="width:6rem" type="number" id="annee" name="annee" min="2000" max="2100" value="<?= (int) $holidayYear ?>">
            <button class="btn btn-sm btn-outline-secondary" type="submit">Afficher</button>
        </form>
    </div>
    <?php if ((int) $nextYearCount === 0): ?>
    <div class="alert alert-warning py-2">Aucun jour férié n’est chargé pour <?= (int) $nextYear ?>. Chargez-les avant la fin de l’année : sinon les congés posés sur cette période seront comptés sans les jours fériés.</div>
    <?php endif ?>

    <h3 class="h6 mt-3">Charger les jours fériés d’une année (import)</h3>
    <form method="post" action="<?= site_url('conges/parametres/jours-feries/import') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-2"><label class="form-label" for="import_year">Année</label><input class="form-control" type="number" id="import_year" name="import_year" min="2000" max="2100" value="<?= old('import_year', (int) $nextYear) ?>" required></div>
        <div class="col-md-5"><label class="form-label" for="import_source">Source officielle <span class="text-danger">*</span></label><input class="form-control" id="import_source" name="import_source" maxlength="190" value="<?= esc(old('import_source')) ?>" placeholder="Ex. : décret ou arrêté fixant les jours fériés" required></div>
        <div class="col-md-5"><label class="form-label" for="import_reference">Référence ou lien (facultatif)</label><input class="form-control" id="import_reference" name="import_reference" maxlength="255" value="<?= esc(old('import_reference')) ?>"></div>
        <div class="col-12"><label class="form-label" for="import_lines">Une ligne par jour : date ; libellé</label>
            <textarea class="form-control font-monospace" id="import_lines" name="import_lines" rows="6" placeholder="2027-01-01 ; Jour de l’An&#10;29/03/2027 ; Commémoration de 1947" required><?= esc(old('import_lines')) ?></textarea>
            <div class="form-text">Dates au format AAAA-MM-JJ ou JJ/MM/AAAA, toutes dans l’année choisie. Si une ligne est invalide, rien n’est importé. Les dates déjà présentes sont ignorées (pas de doublon). Les jours importés sont « à confirmer » tant qu’une personne habilitée ne les a pas confirmés.</div></div>
        <div class="col-12"><button class="btn btn-primary" type="submit"><i class="bi bi-upload me-1"></i>Importer</button></div>
    </form>

    <h3 class="h6 mt-4">Ajouter un jour férié isolé</h3>
    <form method="post" action="<?= site_url('conges/parametres/jours-feries') ?>" class="row g-3 align-items-end">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label" for="holiday_date">Date</label><input class="form-control" type="date" id="holiday_date" name="holiday_date" required></div>
        <div class="col-md-4"><label class="form-label" for="holiday_name">Libellé</label><input class="form-control" id="holiday_name" name="holiday_name" maxlength="150" required></div>
        <div class="col-md-4"><label class="form-label" for="source_decree">Décret / source</label><input class="form-control" id="source_decree" name="source_decree" maxlength="190"></div>
        <div class="col-md-1"><button class="btn btn-primary w-100" type="submit" aria-label="Ajouter le jour férié"><i class="bi bi-plus-lg"></i></button></div>
    </form>

    <?php if ($holidays): ?>
    <div class="table-responsive mt-4"><table class="table table-sm align-middle"><thead><tr><th>Date</th><th>Libellé</th><th>Source</th><th>État</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($holidays as $holiday): $own = (int) $holiday['organization_id'] > 0; $archived = $holiday['archived_at'] !== null; ?>
        <tr class="<?= $archived ? 'text-muted' : '' ?>">
            <td><?= esc(date('d/m/Y', strtotime($holiday['holiday_date']))) ?></td>
            <td><?= $archived ? '<s>' . esc($holiday['name']) . '</s>' : esc($holiday['name']) ?></td>
            <td><?= esc($holiday['source_decree'] ?: '—') ?></td>
            <td>
                <?php if ($archived): ?>Archivé<?php if ($holiday['archive_reason']): ?> <span class="small">(<?= esc($holiday['archive_reason']) ?>)</span><?php endif ?>
                <?php else: ?><?= $holiday['to_confirm'] ? '<span class="badge text-bg-warning">À confirmer</span>' : '<span class="badge text-bg-success">Confirmé</span>' ?><?php endif ?>
            </td>
            <td>
            <?php if (! $own): ?>Global
            <?php elseif ($archived): ?>
                <form class="d-inline" method="post" action="<?= site_url('conges/parametres/jours-feries/' . $holiday['id'] . '/restaurer') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Restaurer</button></form>
            <?php else: ?>
                <?php if ($holiday['to_confirm']): ?>
                <form class="d-inline" method="post" action="<?= site_url('conges/parametres/jours-feries/' . $holiday['id'] . '/confirmer') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-success" type="submit">Confirmer</button></form>
                <?php endif ?>
                <details class="d-inline-block ms-1"><summary class="btn btn-sm btn-outline-secondary">Corriger</summary>
                    <form class="mt-2" method="post" action="<?= site_url('conges/parametres/jours-feries/' . $holiday['id'] . '/corriger') ?>"><?= csrf_field() ?>
                        <input class="form-control form-control-sm mb-1" name="holiday_name" maxlength="150" value="<?= esc($holiday['name']) ?>" required aria-label="Libellé">
                        <input class="form-control form-control-sm mb-1" name="source_decree" maxlength="190" value="<?= esc($holiday['source_decree']) ?>" placeholder="Source" aria-label="Source">
                        <button class="btn btn-sm btn-primary" type="submit">Enregistrer</button></form></details>
                <details class="d-inline-block ms-1"><summary class="btn btn-sm btn-outline-danger">Archiver</summary>
                    <form class="mt-2" method="post" action="<?= site_url('conges/parametres/jours-feries/' . $holiday['id'] . '/archiver') ?>"><?= csrf_field() ?>
                        <input class="form-control form-control-sm mb-1" name="archive_reason" maxlength="255" placeholder="Motif (obligatoire)" required aria-label="Motif d’archivage">
                        <button class="btn btn-sm btn-danger" type="submit">Archiver</button></form></details>
            <?php endif ?>
            </td>
        </tr>
        <?php endforeach ?>
    </tbody></table></div>
    <p class="small muted">Les jours archivés ne comptent plus dans les calculs de congés mais restent consultables. Pour corriger une date : archiver l’ancienne, puis ajouter la bonne.</p>
    <?php else: ?>
    <p class="muted mt-3 mb-0">Aucun jour férié enregistré pour <?= (int) $holidayYear ?>.</p>
    <?php endif ?>

    <?php if ($holidayImports): ?>
    <h3 class="h6 mt-4">Historique des imports</h3>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Année</th><th>Source</th><th>Importés</th><th>Ignorés</th></tr></thead><tbody>
        <?php foreach ($holidayImports as $import): ?>
        <tr><td><?= esc(date('d/m/Y H:i', strtotime($import['created_at']))) ?></td><td><?= (int) $import['year'] ?></td><td><?= esc($import['source_label']) ?><?= $import['source_reference'] ? ' — ' . esc($import['source_reference']) : '' ?></td><td><?= (int) $import['created_count'] ?></td><td><?= (int) $import['skipped_count'] ?></td></tr>
        <?php endforeach ?>
    </tbody></table></div>
    <?php endif ?>
</div>
<?= $this->endSection() ?>
