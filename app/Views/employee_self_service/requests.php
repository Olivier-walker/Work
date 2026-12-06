<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div><h2 class="section-title mb-1">Demandes des salariés</h2><div class="muted small">Suivi des demandes de l’organisation active</div></div>
    <a class="btn btn-outline-secondary" href="<?= site_url('mon-espace') ?>">Mon espace salarié</a>
</div>
<div class="alert alert-info">Une demande traitée est marquée comme prise en compte dans le suivi. Cet écran ne modifie pas un contrat et ne statue pas sur la validité juridique d’un licenciement.</div>
<?php if ($canReviewSuggestions): ?>
<div class="panel p-3 mb-4">
    <h3 class="h5">Suggestions de classification à examiner</h3>
    <p class="small muted">La suggestion du salarié n’est jamais appliquée automatiquement. Seule l’acceptation par une personne habilitée crée une classification validée, avec une date d’effet explicite.</p>
    <?php if ($suggestions): ?>
        <?php foreach ($suggestions as $suggestion): ?>
            <div class="border rounded p-3 mb-3">
                <div class="fw-semibold"><?= esc($suggestion['first_name'] . ' ' . $suggestion['last_name'] . ' · ' . $suggestion['matricule']) ?> — <?= esc($suggestion['status']) ?></div>
                <div class="small mt-1">Expérience : <?= esc($suggestion['experience_years'] ?? 'non renseignée') ?> an(s)</div>
                <div class="small"><strong>Responsabilités :</strong> <?= nl2br(esc($suggestion['responsibilities'])) ?></div>
                <div class="small"><strong>Compétences :</strong> <?= nl2br(esc($suggestion['skills'] ?: '—')) ?></div>
                <div class="small"><strong>Formations :</strong> <?= nl2br(esc($suggestion['training'] ?: '—')) ?></div>
                <div class="small"><strong>Proposition du salarié :</strong> <?= esc($suggestion['proposed_category_label'] . ' / groupe ' . $suggestion['proposed_group_number'] . ' — ' . $suggestion['proposed_group_label']) ?></div>
                <form method="post" action="<?= site_url('demandes-salaries/suggestions/' . (int) $suggestion['id'] . '/decision') ?>" class="row g-2 mt-2">
                    <?= csrf_field() ?>
                    <div class="col-md-2"><label class="form-label small">Décision</label><select class="form-select form-select-sm" name="status"><option value="in_review">En examen</option><option value="accepted">Valider la classification</option><option value="rejected">Refuser</option></select></div>
                    <div class="col-md-3"><label class="form-label small">Catégorie retenue (si validée)</label><select class="form-select form-select-sm" name="category_id"><option value="">Choisir</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
                    <div class="col-md-3"><label class="form-label small">Groupe retenu (si validée)</label><select class="form-select form-select-sm" name="group_id"><option value="">Choisir</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>"><?= esc($group['group_number'] . ' — ' . $group['label']) ?></option><?php endforeach ?></select></div>
                    <div class="col-md-2"><label class="form-label small">Date d’effet</label><input class="form-control form-control-sm" type="date" name="effective_date" value="<?= esc(date('Y-m-d')) ?>"></div>
                    <div class="col-md-2"><label class="form-label small">Commentaire / motif</label><input class="form-control form-control-sm" name="review_comment" maxlength="5000"></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary">Enregistrer la revue</button></div>
                </form>
            </div>
        <?php endforeach ?>
    <?php else: ?><div class="muted small">Aucune suggestion en attente.</div><?php endif ?>
</div>
<?php endif ?>
<div class="panel p-3">
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Date</th><th>Salarié</th><th>Demande</th><th>Détails</th><th>État / réponse</th><th>Dossier lié</th><th>Traitement</th></tr></thead>
            <tbody>
            <?php foreach ($requests as $request): ?>
                <?php
                    $canManage = $request['request_type'] === 'dismissal_contest' ? $canManageDisputes : $canManageEmployees;
                    $isOpen = in_array($request['status'], ['pending', 'in_review'], true);
                ?>
                <tr>
                    <td><?= esc(date('d/m/Y H:i', strtotime($request['created_at']))) ?></td>
                    <td><?= esc($request['first_name'] . ' ' . $request['last_name']) ?><div class="small muted"><?= esc($request['matricule']) ?></div></td>
                    <td><?= esc($requestLabels[$request['request_type']] ?? $request['request_type']) ?><?php if ($request['effective_date']): ?><div class="small muted">Date souhaitée : <?= esc($request['effective_date']) ?></div><?php endif ?></td>
                    <td><?= nl2br(esc($request['details'])) ?><?php foreach ($requestAttachments[(int) $request['id']] ?? [] as $attachment): ?><div class="small mt-2"><a href="<?= site_url('coffre-fort/' . (int) $attachment['document_id'] . '/telecharger') ?>"><?= esc($attachment['title']) ?></a></div><?php endforeach ?></td>
                    <td><?= esc($statusLabels[$request['status']] ?? $request['status']) ?><?php if (! empty($request['decision_comment'])): ?><div class="small muted mt-1"><?= nl2br(esc($request['decision_comment'])) ?></div><?php endif ?><?php if (! empty($request['reviewer_name'])): ?><div class="small muted">Par <?= esc($request['reviewer_name']) ?></div><?php endif ?></td>
                    <td><?= esc($request['case_number'] ?? '—') ?></td>
                    <td>
                        <?php if ($canManage && $isOpen && (int) $request['requested_by'] !== $userId): ?>
                            <form method="post" action="<?= site_url('demandes-salaries/' . (int) $request['id'] . '/decision') ?>" class="d-grid gap-2">
                                <?= csrf_field() ?>
                                <select class="form-select form-select-sm" name="status" required>
                                    <option value="in_review">Mettre en examen</option>
                                    <option value="processed">Marquer prise en compte</option>
                                    <?php if ($request['request_type'] !== 'dismissal_contest'): ?><option value="rejected">Refuser la demande</option><?php endif ?>
                                </select>
                                <textarea class="form-control form-control-sm" name="decision_comment" rows="2" maxlength="5000" placeholder="Commentaire (obligatoire pour clôturer)"></textarea>
                                <button class="btn btn-sm btn-primary">Enregistrer le suivi</button>
                            </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            <?php if (! $requests): ?><tr><td colspan="7" class="text-center muted py-5">Aucune demande salarié à afficher.</td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
