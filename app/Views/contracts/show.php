<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$signatureRoles = array_column($contract['signatures'], 'signer_role');
$currentVersionPdfReady = false;
foreach ($contract['versions'] as $version) {
    if ((int) $version['id'] === (int) $contract['current_version_id']) {
        $currentVersionPdfReady = ! empty($version['pdf_document_id']);
        break;
    }
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div><h2 class="section-title mb-1"><?= esc($contract['reference']) ?></h2><div class="muted small"><?= esc($contract['first_name'] . ' ' . $contract['last_name'] . ' · ' . $contract['contract_type_label']) ?></div></div>
    <a class="btn btn-outline-secondary" href="<?= site_url('contrats') ?>">Retour à la liste</a>
</div>
<div class="panel p-3 mb-4">
    <div class="row g-3">
        <div class="col-md-3"><div class="muted small">Statut</div><strong><?= esc($contract['status']) ?></strong></div>
        <div class="col-md-3"><div class="muted small">Période</div><strong><?= esc($contract['start_date'] . ' — ' . ($contract['end_date'] ?: 'indéterminée')) ?></strong></div>
        <div class="col-md-3"><div class="muted small">Poste</div><strong><?= esc($contract['job_title'] ?? '—') ?></strong></div>
        <div class="col-md-3"><div class="muted small">Salaire</div><strong><?= number_format((float) $contract['base_salary'], 0, ',', ' ') ?> <?= esc($contract['salary_currency']) ?></strong></div>
        <div class="col-md-3"><div class="muted small">Catégorie / groupe</div><strong><?= esc(($contract['category_label'] ?? '—') . ' / ' . ($contract['group_label'] ?? '—')) ?></strong></div>
        <div class="col-md-3"><div class="muted small">Heures hebdomadaires</div><strong><?= esc($contract['weekly_hours']) ?></strong></div>
    </div>
</div>

<div class="panel p-3 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><h3 class="h5 mb-0">Signatures du contrat</h3><span class="badge text-bg-light"><?= count(array_unique($signatureRoles)) ?>/2 parties</span></div>
    <p class="small muted mt-2">Les horodatages et empreintes servent à tracer les données enregistrées. Ils ne constituent pas une affirmation de validité ou de suffisance juridique de la signature électronique.</p>
    <div class="d-flex flex-wrap gap-2">
        <?php foreach (['employer'=>'Employeur','employee'=>'Salarié'] as $party=>$label): ?>
            <?php $signed = in_array($party, $signatureRoles, true); ?>
            <span class="badge <?= $signed ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= esc($label . ($signed ? ' — signé' : ' — en attente')) ?></span>
            <?php if (! $signed && $currentVersionPdfReady && (($party === 'employer' && $canSignAsEmployer) || ($party === 'employee' && $canSignAsEmployee))): ?>
                <form method="post" action="<?= site_url('contrats/' . (int) $contract['id'] . '/signature/' . $party) ?>"><?= csrf_field() ?><input type="hidden" name="acknowledgement" value="yes"><button class="btn btn-sm btn-outline-primary">Signer comme <?= esc($label) ?></button></form>
            <?php endif ?>
        <?php endforeach ?>
        <?php if (! $currentVersionPdfReady): ?><p class="small text-warning mb-0">Les signatures seront ouvertes après génération du PDF de la version courante par une personne habilitée.</p><?php endif ?>
    </div>
    <?php if ($contract['signatures']): ?><div class="table-responsive mt-3"><table class="table table-sm"><thead><tr><th>Partie</th><th>Date / heure</th><th>Empreinte du contenu</th><th>Empreinte de signature</th></tr></thead><tbody>
        <?php foreach ($contract['signatures'] as $signature): ?><tr><td><?= esc($signature['signer_role']) ?></td><td><?= esc($signature['signed_at']) ?></td><td><code><?= esc($signature['document_hash'] ?? '—') ?></code></td><td><code><?= esc($signature['signature_hash']) ?></code></td></tr><?php endforeach ?>
    </tbody></table></div><?php endif ?>
</div>

<div class="panel p-3 mb-4">
    <h3 class="h5">Versions et clauses</h3>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Version</th><th>Créée le</th><th>Résumé</th><th>Courante</th><th>Document PDF</th></tr></thead><tbody>
        <?php foreach ($contract['versions'] as $version): ?><tr><td><?= (int) $version['version_number'] ?></td><td><?= esc($version['created_at'] ?? '') ?></td><td><?= esc($version['change_summary'] ?? '—') ?></td><td><?= (int) $version['is_current'] ? 'Oui' : 'Non' ?></td><td><?php if (! empty($version['pdf_document_id']) || $canManage): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('contrats/' . (int) $contract['id'] . '/versions/' . (int) $version['id'] . '/pdf') ?>"><?= ! empty($version['pdf_document_id']) ? 'Télécharger' : 'Générer le PDF' ?></a><?php else: ?>Non généré<?php endif ?></td></tr><?php endforeach ?>
        <?php if (!$contract['versions']): ?><tr><td colspan="5" class="muted">Aucune version enregistrée.</td></tr><?php endif ?>
    </tbody></table></div>
    <?php if ($contract['clauses']): ?><div class="mt-3"><?php foreach ($contract['clauses'] as $clause): ?><article class="border rounded p-3 mb-2"><h4 class="h6"><?= esc($clause['title']) ?><?= (int) $clause['is_mandatory'] ? ' · obligatoire' : '' ?></h4><div class="small"><?= nl2br(esc($clause['body'])) ?></div><?php if ($clause['legal_reference']): ?><div class="muted small mt-1"><?= esc($clause['legal_reference']) ?></div><?php endif ?></article><?php endforeach ?></div><?php endif ?>
    <?php if ($canManage): ?>
        <details class="mt-3"><summary class="text-primary">Créer une nouvelle version</summary><form method="post" action="<?= site_url('contrats/' . (int) $contract['id'] . '/versions') ?>" class="mt-2"><?= csrf_field() ?><label class="form-label">Contenu</label><textarea class="form-control mb-2" name="content" rows="5" required></textarea><label class="form-label">Résumé des changements</label><input class="form-control mb-2" name="change_summary" maxlength="5000"><button class="btn btn-primary">Enregistrer une version</button></form></details>
        <?php if ($contract['versions'] && $currentVersionPdfReady): ?>
            <p class="small muted mt-3 mb-0">La version courante est figée par son PDF. Créez une nouvelle version avant d’ajouter ou de modifier des clauses.</p>
        <?php elseif ($contract['versions']): $currentVersion = (int) $contract['current_version_id']; ?>
            <details class="mt-3"><summary class="text-primary">Ajouter une clause à la version courante</summary><form method="post" action="<?= site_url('contrats/' . (int) $contract['id'] . '/versions/' . $currentVersion . '/clauses') ?>" class="row g-2 mt-2"><?= csrf_field() ?>
                <div class="col-md-3"><input class="form-control" name="title" placeholder="Titre" maxlength="190" required></div>
                <div class="col-md-2"><input class="form-control" name="clause_code" placeholder="Code"></div>
                <div class="col-md-2"><input class="form-control" name="legal_reference" placeholder="Référence légale"></div>
                <div class="col-md-2"><input type="number" class="form-control" name="position" placeholder="Position" value="0"></div>
                <div class="col-md-2"><select class="form-select" name="is_mandatory"><option value="0">Optionnelle</option><option value="1">Obligatoire</option></select></div>
                <div class="col-md-10"><textarea class="form-control" name="body" placeholder="Texte de la clause" required></textarea></div>
                <div class="col-md-2"><button class="btn btn-primary">Ajouter</button></div>
            </form></details>
        <?php endif ?>
    <?php endif ?>
</div>

<div class="panel p-3 mb-4">
    <h3 class="h5">Avenants</h3>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>N°</th><th>Effet</th><th>Changement</th><th>Motif</th><th>Statut</th><th>Signatures</th><th>Document PDF</th></tr></thead><tbody>
        <?php foreach ($contract['amendments'] as $amendment): $parties = array_column($amendment['signatures'] ?? [], 'party'); ?>
            <tr><td><?= (int) $amendment['amendment_number'] ?></td><td><?= esc($amendment['effective_date']) ?></td><td><?= esc($amendment['change_type']) ?></td><td><?= esc($amendment['reason'] ?? '') ?></td><td><?= esc($amendment['status']) ?></td><td><?= esc(implode(', ', $parties) ?: '—') ?></td><td><?php if (! empty($amendment['document_id']) || $canManage): ?><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('contrats/avenants/' . (int) $amendment['id'] . '/pdf') ?>"><?= ! empty($amendment['document_id']) ? 'Télécharger' : 'Générer le PDF' ?></a><?php else: ?>Non généré<?php endif ?></td></tr>
            <?php if ($amendment['status'] !== 'signed' && $amendment['status'] !== 'cancelled'): ?>
                <tr><td colspan="7"><div class="d-flex gap-2">
                    <?php if (empty($amendment['document_id'])): ?><p class="small text-warning mb-0">Générez le PDF de l’avenant avant les signatures.</p><?php endif ?>
                    <?php if (! empty($amendment['document_id']) && $canSignAsEmployer && ! in_array('employer', $parties, true)): ?><form method="post" action="<?= site_url('contrats/avenants/' . (int) $amendment['id'] . '/signature/employer') ?>"><?= csrf_field() ?><input type="hidden" name="contract_id" value="<?= (int) $contract['id'] ?>"><input type="hidden" name="acknowledgement" value="yes"><button class="btn btn-sm btn-outline-primary">Signer comme employeur</button></form><?php endif ?>
                    <?php if (! empty($amendment['document_id']) && $canSignAsEmployee && ! in_array('employee', $parties, true)): ?><form method="post" action="<?= site_url('contrats/avenants/' . (int) $amendment['id'] . '/signature/employee') ?>"><?= csrf_field() ?><input type="hidden" name="contract_id" value="<?= (int) $contract['id'] ?>"><input type="hidden" name="acknowledgement" value="yes"><button class="btn btn-sm btn-outline-primary">Signer comme salarié</button></form><?php endif ?>
                </div></td></tr>
            <?php endif ?>
        <?php endforeach ?>
        <?php if (! $contract['amendments']): ?><tr><td colspan="7" class="muted">Aucun avenant.</td></tr><?php endif ?>
    </tbody></table></div>
    <?php if ($canManage): ?>
    <details class="mt-3"><summary class="text-primary">Créer un avenant</summary><form method="post" action="<?= site_url('contrats/' . (int) $contract['id'] . '/avenants') ?>" class="row g-3 mt-1"><?= csrf_field() ?>
        <div class="col-md-2"><label class="form-label">Type</label><select class="form-select" name="change_type"><option value="multiple">Multiple</option><option value="position">Poste</option><option value="salary">Salaire</option><option value="group">Groupe</option><option value="other">Autre</option></select></div>
        <div class="col-md-2"><label class="form-label">Date d’effet</label><input type="date" class="form-control" name="effective_date" required></div>
        <div class="col-md-2"><label class="form-label">Nouveau poste</label><input class="form-control" name="new_job_title" maxlength="150"></div>
        <div class="col-md-2"><label class="form-label">Nouveau salaire</label><input type="number" min="0" step="0.01" class="form-control" name="new_salary"></div>
        <div class="col-md-2"><label class="form-label">Catégorie</label><select class="form-select" name="new_category_id"><option value="">Inchangée</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-2"><label class="form-label">Groupe</label><select class="form-select" name="new_group_id"><option value="">Inchangé</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>"><?= esc('Groupe ' . $group['group_number'] . ' — ' . $group['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-10"><label class="form-label">Motif</label><textarea class="form-control" name="reason" required></textarea></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary">Créer l’avenant</button></div>
    </form></details>
    <?php endif ?>
    <p class="small muted mt-3 mb-0">La validation des deux parties crée une trace horodatée et une empreinte de hachage. L’applicabilité juridique doit être confirmée séparément.</p>
</div>
<?= $this->endSection() ?>
