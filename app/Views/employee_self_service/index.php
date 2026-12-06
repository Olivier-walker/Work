<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h2 class="section-title mb-1">Mon espace salarié</h2>
        <div class="muted small"><?= esc($employee['first_name'] . ' ' . $employee['last_name']) ?> · <?= esc($employee['matricule']) ?> · <?= esc($employee['job_title'] ?? 'Poste non renseigné') ?></div>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary" href="<?= site_url('conges') ?>">Mes congés</a>
        <a class="btn btn-outline-secondary" href="<?= site_url('employes/' . (int) $employee['id']) ?>">Mon dossier</a>
    </div>
</div>

<div class="alert alert-info">
    Vos demandes sont transmises aux personnes autorisées de votre organisation. Elles ne modifient pas automatiquement votre contrat et ne constituent pas une décision juridique.
</div>

<div class="row g-3 mb-4">
    <div class="col-xl-4">
        <div class="panel p-4 h-100">
            <h3 class="h5">Demander une promotion</h3>
            <p class="muted small">Présentez votre demande. Toute modification du poste ou de la rémunération nécessite ensuite le traitement RH et, le cas échéant, un avenant.</p>
            <form method="post" action="<?= site_url('mon-espace/demandes') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="request_type" value="promotion">
                <label class="form-label" for="promotion_date">Date souhaitée (facultatif)</label>
                <input class="form-control mb-3" id="promotion_date" type="date" name="effective_date" value="<?= esc(old('effective_date')) ?>">
                <label class="form-label" for="promotion_details">Motif et poste souhaité</label>
                <textarea class="form-control mb-3" id="promotion_details" name="details" rows="4" maxlength="5000" required><?= esc(old('details')) ?></textarea>
                <button class="btn btn-primary">Envoyer la demande</button>
            </form>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel p-4 h-100">
            <h3 class="h5">Demander une démission</h3>
            <p class="muted small">Il s’agit d’une demande à traiter par les RH. Cette saisie ne crée pas automatiquement une fin de contrat et ne calcule aucun préavis.</p>
            <form method="post" action="<?= site_url('mon-espace/demandes') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="request_type" value="resignation">
                <label class="form-label" for="resignation_date">Date de départ souhaitée</label>
                <input class="form-control mb-3" id="resignation_date" type="date" name="effective_date" value="<?= esc(old('effective_date')) ?>" required>
                <label class="form-label" for="resignation_details">Informations complémentaires</label>
                <textarea class="form-control mb-3" id="resignation_details" name="details" rows="4" maxlength="5000" required><?= esc(old('details')) ?></textarea>
                <button class="btn btn-primary">Envoyer la demande</button>
            </form>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="panel p-4 h-100">
            <h3 class="h5">Contester un licenciement</h3>
            <p class="muted small">Cette démarche concerne uniquement un licenciement décidé par l’employeur et déjà enregistré avec une notification active. Elle ouvre un dossier à examiner, sans préjuger de son issue.</p>
            <?php if ($dismissals): ?>
                <form method="post" action="<?= site_url('mon-espace/demandes') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_type" value="dismissal_contest">
                    <label class="form-label" for="termination_id">Décision notifiée</label>
                    <select class="form-select mb-3" id="termination_id" name="termination_id" required>
                        <option value="">Choisir une décision</option>
                        <?php foreach ($dismissals as $dismissal): ?>
                            <option value="<?= (int) $dismissal['id'] ?>">Notification du <?= esc($dismissal['letter_received_on']) ?><?= $dismissal['notice_end_date'] ? ' · fin prévue ' . esc($dismissal['notice_end_date']) : '' ?></option>
                        <?php endforeach ?>
                    </select>
                    <label class="form-label" for="dismissal_details">Motifs de la contestation</label>
                    <textarea class="form-control mb-3" id="dismissal_details" name="details" rows="4" maxlength="5000" required><?= esc(old('details')) ?></textarea>
                    <button class="btn btn-primary">Enregistrer la contestation</button>
                </form>
            <?php else: ?>
                <div class="alert alert-secondary mb-0">Aucune notification de licenciement active n’est disponible dans votre dossier pour le moment.</div>
            <?php endif ?>
        </div>
    </div>
</div>

<div class="panel p-3 mb-4">
    <h3 class="h5">Suggestion de groupe / classification</h3>
    <p class="small muted">Le questionnaire recueille votre expérience, vos responsabilités et vos compétences. Votre proposition reste indicative : une personne RH habilitée choisit la classification retenue et sa date d’effet.</p>
    <form method="post" action="<?= site_url('mon-espace/suggestion-classification') ?>" class="row g-2">
        <?= csrf_field() ?>
        <div class="col-md-2"><label class="form-label">Années d’expérience</label><input class="form-control" type="number" min="0" max="80" step="0.5" name="experience_years"></div>
        <div class="col-md-5"><label class="form-label">Responsabilités principales</label><textarea class="form-control" name="responsibilities" maxlength="5000" rows="2" required></textarea></div>
        <div class="col-md-5"><label class="form-label">Compétences / savoir-faire</label><textarea class="form-control" name="skills" maxlength="5000" rows="2"></textarea></div>
        <div class="col-md-5"><label class="form-label">Formations / qualifications utiles</label><textarea class="form-control" name="training" maxlength="5000" rows="2"></textarea></div>
        <div class="col-md-3"><label class="form-label">Catégorie suggérée</label><select class="form-select" name="proposed_category_id" required><option value="">Choisir</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Groupe suggéré</label><select class="form-select" name="proposed_group_id" required><option value="">Choisir</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>"><?= esc($group['group_number'] . ' — ' . $group['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary">Envoyer</button></div>
    </form>
    <?php if ($suggestions): ?><div class="table-responsive mt-3"><table class="table table-sm"><thead><tr><th>Date</th><th>Catégorie / groupe proposé</th><th>État</th><th>Réponse RH</th></tr></thead><tbody>
        <?php foreach ($suggestions as $suggestion): ?><tr><td><?= esc($suggestion['created_at']) ?></td><td><?= esc($suggestion['proposed_category_label'] . ' / groupe ' . $suggestion['proposed_group_number'] . ' — ' . $suggestion['proposed_group_label']) ?></td><td><?= esc($suggestion['status']) ?></td><td><?= nl2br(esc($suggestion['review_comment'] ?? '—')) ?></td></tr><?php endforeach ?>
    </tbody></table></div><?php endif ?>
</div>

<?php if ($terminations): ?>
<div class="panel p-3 mb-4">
    <h3 class="h5">Documents de fin de contrat à signer</h3>
    <p class="small muted">La signature consigne une date et une empreinte du document. Sa valeur juridique n’est pas garantie par l’application.</p>
    <?php foreach ($terminations as $document): ?><div class="border rounded p-3 mb-2">
        <div class="d-flex flex-wrap justify-content-between gap-2"><div><?= esc($document['title'] ?: $document['doc_type']) ?> · Employeur : <?= $document['employer_signed_at'] ? 'signé' : 'en attente' ?> · Vous : <?= $document['employee_signed_at'] ? 'signé' : 'en attente' ?></div><a class="btn btn-sm btn-outline-secondary" href="<?= site_url('coffre-fort/' . (int) $document['document_id'] . '/telecharger') ?>">Télécharger</a></div>
        <?php if (! $document['employee_signed_at']): ?><form method="post" action="<?= site_url('fins-contrat/documents/' . (int) $document['id'] . '/signature/employee') ?>" class="mt-2"><?= csrf_field() ?><input type="hidden" name="acknowledgement" value="yes"><button class="btn btn-sm btn-primary">Signer comme salarié</button></form><?php endif ?>
    </div><?php endforeach ?>
</div>
<?php endif ?>

<div class="panel p-3">
    <h3 class="h5 mb-3">Mes demandes et leur suivi</h3>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Date</th><th>Demande</th><th>État</th><th>Informations / réponse</th><th>Dossier</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($requests as $request): ?>
                <tr>
                    <td><?= esc(date('d/m/Y H:i', strtotime($request['created_at']))) ?></td>
                    <td><?= esc($requestLabels[$request['request_type']] ?? $request['request_type']) ?></td>
                    <td><?= esc($statusLabels[$request['status']] ?? $request['status']) ?></td>
                    <td><?= ! empty($request['effective_date']) ? 'Date souhaitée : ' . esc($request['effective_date']) . '<br>' : '' ?><?= nl2br(esc($request['details'])) ?><?php if (! empty($request['decision_comment'])): ?><div class="small muted mt-2"><strong>Réponse :</strong> <?= nl2br(esc($request['decision_comment'])) ?></div><?php endif ?>
                        <?php foreach ($requestAttachments[(int) $request['id']] ?? [] as $attachment): ?><div class="small mt-2"><a href="<?= site_url('coffre-fort/' . (int) $attachment['document_id'] . '/telecharger') ?>"><?= esc($attachment['title']) ?></a></div><?php endforeach ?>
                        <?php if (in_array($request['status'], ['pending', 'in_review'], true)): ?><form method="post" enctype="multipart/form-data" action="<?= site_url('mon-espace/demandes/' . (int) $request['id'] . '/pieces') ?>" class="d-flex gap-2 mt-2"><?= csrf_field() ?><input class="form-control form-control-sm" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png" required><button class="btn btn-sm btn-outline-primary">Ajouter une pièce</button></form><?php endif ?>
                    </td>
                    <td><?= esc($request['case_number'] ?? '—') ?></td>
                    <td class="text-end">
                        <?php if ($request['status'] === 'pending' && $request['request_type'] !== 'dismissal_contest'): ?>
                            <form method="post" action="<?= site_url('mon-espace/demandes/' . (int) $request['id'] . '/annuler') ?>" onsubmit="return confirm('Retirer cette demande ?')">
                                <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Retirer</button>
                            </form>
                        <?php endif ?>
                    </td>
                </tr>
            <?php endforeach ?>
            <?php if (! $requests): ?><tr><td colspan="6" class="text-center muted py-4">Vous n’avez pas encore envoyé de demande.</td></tr><?php endif ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
