<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-4"><div><h2 class="section-title mb-1">Coffre-fort documentaire</h2><div class="muted">Les fichiers sont stockés hors du répertoire public et accessibles après contrôle de session.</div></div></div>

<?php if ($canManage): ?>
<div class="panel p-4 mb-4">
    <h5>Déposer un document privé</h5>
    <form method="post" action="<?= site_url('coffre-fort/deposer') ?>" enctype="multipart/form-data" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-4"><label class="form-label">Titre</label><input class="form-control" name="title" maxlength="190" required></div>
        <div class="col-md-3"><label class="form-label">Type de document</label><input class="form-control" name="doc_type" maxlength="50" required placeholder="contrat, avenant, pièce…"></div>
        <div class="col-md-3"><label class="form-label">Employé (facultatif)</label><select class="form-select" name="employee_id"><option value="">Aucun</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"><?= esc($employee['matricule'] . ' — ' . $employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-2"><label class="form-label">Fichier (max. 15 Mo)</label><input class="form-control" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required></div>
        <div class="col-12"><button class="btn btn-primary">Déposer le fichier</button></div>
    </form>
</div>
<?php endif ?>

<div class="panel p-3 mb-4"><h5>Dossiers</h5><div class="d-flex flex-wrap gap-2"><?php foreach ($folders as $folder): ?><span class="badge text-bg-light border"><?= esc($folder['name']) ?></span><?php endforeach ?><?php if (!$folders): ?><span class="muted">Aucun dossier configuré.</span><?php endif ?></div></div>

<div class="panel p-3"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Titre</th><th>Type</th><th>Employé</th><th>Format / taille</th><th>Statut</th><th>Date</th><th></th></tr></thead><tbody>
<?php foreach ($documents as $document): ?><tr><td><?= esc($document['title']) ?></td><td><?= esc($document['doc_type']) ?></td><td><?= esc(trim(($document['matricule'] ?? '') . ' ' . ($document['first_name'] ?? '') . ' ' . ($document['last_name'] ?? ''))) ?></td><td><?= esc($document['mime_type']) ?> · <?= $document['file_size'] ? number_format((int) $document['file_size'] / 1024, 1, ',', ' ') . ' Ko' : '—' ?></td><td><?= esc($document['status']) ?></td><td><?= esc($document['created_at']) ?></td><td class="text-nowrap"><?php if ($document['mime_type']): ?><a class="btn btn-sm btn-outline-primary" href="<?= site_url('coffre-fort/' . (int) $document['id'] . '/telecharger') ?>">Télécharger</a><?php else: ?><span class="muted">Sans fichier</span><?php endif ?><?php if ($canManage): ?><details class="mt-1"><summary class="btn btn-sm btn-outline-secondary">Version</summary><form method="post" action="<?= site_url('coffre-fort/' . (int) $document['id'] . '/version') ?>" enctype="multipart/form-data" class="mt-2"><?= csrf_field() ?><input class="form-control form-control-sm mb-1" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required><input class="form-control form-control-sm mb-1" name="comment" maxlength="190" placeholder="Commentaire"><button class="btn btn-sm btn-primary">Déposer</button></form></details><?php endif ?></td></tr><?php endforeach ?>
<?php if (!$documents): ?><tr><td colspan="7" class="text-center muted py-5">Aucun document enregistré.</td></tr><?php endif ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
