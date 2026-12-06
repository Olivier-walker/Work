<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$statusLabels = ['estimated' => 'Estimé', 'validated' => 'Validé', 'confirmed' => 'Confirmé'];
$currentGroup = $context['group'] ?? [];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div><h2 class="section-title mb-1"><?= esc($employee['first_name'] . ' ' . $employee['last_name']) ?></h2><div class="muted small"><?= esc($employee['matricule']) ?> · <?= esc($employee['job_title'] ?? 'Poste non renseigné') ?></div></div>
    <a class="btn btn-outline-secondary" href="<?= site_url('employes') ?>">Retour à la liste</a>
</div>
<div class="row g-3 mb-4">
    <div class="col-lg-3"><div class="stat h-100"><div class="muted small">Date d’embauche</div><div class="fw-semibold"><?= esc($employee['hire_date']) ?></div><div class="small"><?= (int) $context['tenure_months'] ?> mois d’ancienneté au <?= esc($context['as_of']) ?></div></div></div>
    <div class="col-lg-3"><div class="stat h-100"><div class="muted small">Contrat en vigueur</div><div class="fw-semibold"><?= esc($context['contract_type'] ?? 'Non renseigné') ?></div><div class="small"><?= esc($context['contract']['reference'] ?? '—') ?></div></div></div>
    <div class="col-lg-3"><div class="stat h-100"><div class="muted small">Salaire effectif</div><div class="fw-semibold"><?= $context['salary'] ? number_format((float) $context['salary']['base_salary'], 0, ',', ' ') . ' MGA' : 'Non renseigné' ?></div><div class="small"><?= esc($context['salary']['effective_date'] ?? '') ?></div></div></div>
    <div class="col-lg-3"><div class="stat h-100"><div class="muted small">Classification au <?= esc($context['as_of']) ?></div><div class="fw-semibold"><?= esc(($currentGroup['category_label'] ?? 'Sans catégorie') . ' · ' . ($currentGroup['group_label'] ?? 'Sans groupe')) ?></div><div class="small"><?= esc($statusLabels[$currentGroup['status'] ?? 'estimated'] ?? 'Estimé') ?></div></div></div>
</div>

<div class="panel p-3 mb-4">
    <h3 class="h5">Checklist d’intégration</h3>
    <p class="small muted">Les éléments sont définis par les RH selon les exigences internes applicables ; aucun document n’est présenté ici comme une obligation légale par défaut.</p>
    <?php if ($canManageContracts): ?>
    <details class="mb-3"><summary class="text-primary">Ajouter un élément attendu</summary>
        <form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/checklist') ?>" class="row g-2 mt-1">
            <?= csrf_field() ?>
            <div class="col-md-4"><label class="form-label">Élément</label><input class="form-control" name="title" maxlength="190" required></div>
            <div class="col-md-4"><label class="form-label">Description</label><input class="form-control" name="description" maxlength="5000"></div>
            <div class="col-md-2"><label class="form-label">Date cible</label><input class="form-control" type="date" name="due_date"></div>
            <div class="col-md-2"><label class="form-label">Obligatoire en interne ?</label><select class="form-select" name="is_required"><option value="0">Non / à confirmer</option><option value="1">Oui</option></select></div>
            <div class="col-md-4"><label class="form-label">Responsable</label><select class="form-select" name="assigned_to"><option value="">Non attribué</option><?php foreach ($organizationUsers as $user): ?><option value="<?= (int) $user['id'] ?>"><?= esc($user['name']) ?></option><?php endforeach ?></select></div>
            <div class="col-md-4"><label class="form-label">Contrat lié</label><select class="form-select" name="contract_id"><option value="">Aucun</option><?php foreach ($employee['contracts'] as $contract): ?><option value="<?= (int) $contract['id'] ?>"><?= esc($contract['reference']) ?></option><?php endforeach ?></select></div>
            <div class="col-md-4"><label class="form-label">Pièce déjà déposée</label><select class="form-select" name="document_id"><option value="">Aucune</option><?php foreach ($employeeDocuments as $document): ?><option value="<?= (int) $document['id'] ?>"><?= esc($document['title']) ?></option><?php endforeach ?></select></div>
            <div class="col-12"><button class="btn btn-primary btn-sm">Ajouter à la checklist</button></div>
        </form>
    </details>
    <?php endif ?>
    <?php if ($employee['checklist']): ?>
        <?php foreach ($employee['checklist'] as $entry): ?>
            <details class="border rounded p-3 mb-2">
                <summary><?= esc($entry['title']) ?> · <?= esc($entry['status']) ?><?= (int) $entry['is_required'] ? ' · requis en interne' : '' ?><?= $entry['due_date'] ? ' · échéance ' . esc($entry['due_date']) : '' ?></summary>
                <div class="small muted mt-2"><?= nl2br(esc($entry['description'] ?? '')) ?><?= ! empty($entry['document_title']) ? '<br>Pièce : ' . esc($entry['document_title']) : '' ?><?= ! empty($entry['assigned_name']) ? '<br>Responsable : ' . esc($entry['assigned_name']) : '' ?></div>
                <?php if ($canManageContracts): ?>
                    <form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/checklist/' . (int) $entry['id']) ?>" class="row g-2 mt-2">
                        <?= csrf_field() ?>
                        <div class="col-md-3"><label class="form-label small">Élément</label><input class="form-control form-control-sm" name="title" value="<?= esc($entry['title']) ?>" maxlength="190" required></div>
                        <div class="col-md-3"><label class="form-label small">Description</label><input class="form-control form-control-sm" name="description" value="<?= esc($entry['description'] ?? '') ?>" maxlength="5000"></div>
                        <div class="col-md-2"><label class="form-label small">État</label><select class="form-select form-select-sm" name="status"><?php foreach (['pending'=>'En attente','in_progress'=>'En cours','submitted'=>'Soumis','verified'=>'Vérifié par RH','waived'=>'Écarté / non requis'] as $key=>$label): ?><option value="<?= esc($key) ?>" <?= $entry['status'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach ?></select></div>
                        <div class="col-md-2"><label class="form-label small">Date cible</label><input class="form-control form-control-sm" type="date" name="due_date" value="<?= esc($entry['due_date'] ?? '') ?>"></div>
                        <div class="col-md-2"><label class="form-label small">Requis en interne</label><select class="form-select form-select-sm" name="is_required"><option value="0" <?= ! (int) $entry['is_required'] ? 'selected' : '' ?>>Non</option><option value="1" <?= (int) $entry['is_required'] ? 'selected' : '' ?>>Oui</option></select></div>
                        <div class="col-md-4"><label class="form-label small">Responsable</label><select class="form-select form-select-sm" name="assigned_to"><option value="">Non attribué</option><?php foreach ($organizationUsers as $user): ?><option value="<?= (int) $user['id'] ?>" <?= (int) $entry['assigned_to'] === (int) $user['id'] ? 'selected' : '' ?>><?= esc($user['name']) ?></option><?php endforeach ?></select></div>
                        <div class="col-md-4"><label class="form-label small">Contrat lié</label><select class="form-select form-select-sm" name="contract_id"><option value="">Aucun</option><?php foreach ($employee['contracts'] as $contract): ?><option value="<?= (int) $contract['id'] ?>" <?= (int) $entry['contract_id'] === (int) $contract['id'] ? 'selected' : '' ?>><?= esc($contract['reference']) ?></option><?php endforeach ?></select></div>
                        <div class="col-md-4"><label class="form-label small">Pièce liée</label><select class="form-select form-select-sm" name="document_id"><option value="">Aucune</option><?php foreach ($employeeDocuments as $document): ?><option value="<?= (int) $document['id'] ?>" <?= (int) $entry['document_id'] === (int) $document['id'] ? 'selected' : '' ?>><?= esc($document['title']) ?></option><?php endforeach ?></select></div>
                        <div class="col-md-9"><label class="form-label small">Note d’historique</label><input class="form-control form-control-sm" name="comment" maxlength="2000"></div>
                        <div class="col-md-3 d-flex align-items-end"><button class="btn btn-sm btn-outline-primary">Enregistrer</button></div>
                    </form>
                <?php endif ?>
                <?php $entryHistory = array_filter($employee['checklist_history'], static fn (array $history): bool => (int) $history['entry_id'] === (int) $entry['id']); ?>
                <?php if ($entryHistory): ?><div class="small mt-3"><strong>Historique</strong><?php foreach ($entryHistory as $history): ?><div class="muted"><?= esc($history['created_at']) ?> · <?= esc($history['changed_by_name']) ?> · <?= esc($history['old_status'] ?? 'création') ?> → <?= esc($history['new_status']) ?><?= $history['comment'] ? ' · ' . esc($history['comment']) : '' ?></div><?php endforeach ?></div><?php endif ?>
            </details>
        <?php endforeach ?>
    <?php else: ?><div class="muted small">Aucun élément de checklist n’a encore été défini pour ce dossier.</div><?php endif ?>
</div>

<div class="panel p-3 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3"><h3 class="h5 mb-0">Profil salarié</h3><span class="badge text-bg-light"><?= esc($employee['status']) ?></span></div>
    <div class="row g-3 small">
        <div class="col-md-3"><strong>E-mail</strong><br><?= esc($employee['email'] ?? '—') ?></div>
        <div class="col-md-3"><strong>Téléphone</strong><br><?= esc($employee['phone'] ?? '—') ?></div>
        <div class="col-md-3"><strong>Date de naissance</strong><br><?= esc($employee['birth_date'] ?? '—') ?></div>
        <div class="col-md-3"><strong>Responsable</strong><br><?= esc(trim(($employee['manager_first_name'] ?? '') . ' ' . ($employee['manager_last_name'] ?? '')) ?: '—') ?></div>
        <div class="col-md-6"><strong>Adresse</strong><br><?= nl2br(esc($employee['address'] ?? '—')) ?></div>
        <div class="col-md-3"><strong>Service</strong><br><?= esc($employee['department'] ?? '—') ?></div>
        <div class="col-md-3"><strong>Poste</strong><br><?= esc($employee['job_title'] ?? '—') ?></div>
    </div>
    <?php if ($canManage): ?>
    <div class="border-top mt-3 pt-3">
        <strong>Accès salarié</strong>
        <?php if ($linkedUser): ?>
            <div class="small mt-1">Compte lié : <?= esc($linkedUser['email']) ?> · <?= $linkedUser['is_active'] ? 'actif' : 'désactivé' ?></div>
        <?php else: ?>
            <p class="small muted mt-1 mb-2">Créez un accès salarié propre à cette fiche. Aucun compte existant ne sera associé automatiquement par adresse e-mail.</p>
            <form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/compte') ?>" class="row g-2 align-items-end">
                <?= csrf_field() ?>
                <div class="col-md-4"><label class="form-label" for="account_email">E-mail de connexion</label><input class="form-control" id="account_email" type="email" name="account_email" value="<?= esc($employee['email'] ?? '') ?>" maxlength="190" required></div>
                <div class="col-md-4"><label class="form-label" for="temporary_password">Mot de passe provisoire (12 à 128 caractères)</label><input class="form-control" id="temporary_password" type="password" name="temporary_password" minlength="12" maxlength="128" autocomplete="new-password" required></div>
                <div class="col-md-4"><button class="btn btn-primary">Créer le compte salarié</button></div>
                <div class="col-12 small muted">Le salarié devra remplacer ce mot de passe à sa première connexion. Transmettez-le par un canal sécurisé ; aucun e-mail n’est envoyé automatiquement.</div>
            </form>
        <?php endif ?>
    </div>
    <?php endif ?>
    <?php if ($canManage): ?>
    <details class="mt-3"><summary class="text-primary">Modifier le profil</summary>
        <form method="post" action="<?= site_url('employes/' . (int) $employee['id']) ?>" class="row g-3 mt-1">
            <?= csrf_field() ?>
            <?php foreach (['first_name'=>'Prénom','last_name'=>'Nom','email'=>'E-mail','phone'=>'Téléphone','birth_date'=>'Date de naissance','job_title'=>'Poste','department'=>'Service'] as $field=>$label): ?>
                <div class="col-md-3"><label class="form-label"><?= esc($label) ?></label><input class="form-control" name="<?= esc($field) ?>" value="<?= esc($employee[$field] ?? '') ?>" <?= $field === 'email' ? 'type="email"' : ($field === 'birth_date' ? 'type="date"' : '') ?>></div>
            <?php endforeach ?>
            <div class="col-md-6"><label class="form-label">Adresse</label><textarea class="form-control" name="address"><?= esc($employee['address'] ?? '') ?></textarea></div>
            <div class="col-md-3"><label class="form-label">Date d’embauche</label><input type="date" class="form-control" name="hire_date" value="<?= esc($employee['hire_date']) ?>" required></div>
            <div class="col-md-3"><label class="form-label">Statut</label><select class="form-select" name="status"><?php foreach (['active'=>'Actif','on_leave'=>'En congé','resigned'=>'Démissionné','terminated'=>'Fin de contrat'] as $key=>$label): ?><option value="<?= esc($key) ?>" <?= $employee['status'] === $key ? 'selected' : '' ?>><?= esc($label) ?></option><?php endforeach ?></select></div>
            <div class="col-12"><button class="btn btn-primary">Enregistrer le profil</button></div>
        </form>
    </details>
    <?php endif ?>
</div>

<div class="panel p-3 mb-4">
    <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center"><h3 class="h5 mb-0">Classification effective à une date</h3><form method="get" action="<?= site_url('employes/' . (int) $employee['id'] . '/groupe') ?>" class="d-flex gap-2"><input type="date" class="form-control form-control-sm" name="date" value="<?= esc($context['as_of']) ?>" required><button class="btn btn-sm btn-outline-primary">Consulter</button></form></div>
    <p class="small muted mt-2 mb-0">Le statut est conservé tel que saisi (estimé, validé ou confirmé). Une classification historique est prioritaire ; en son absence, le groupe du contrat est présenté comme estimé.</p>
    <?php if ($canManageContracts): ?>
    <details class="mt-3"><summary class="text-primary">Ajouter un changement de catégorie / groupe</summary>
        <form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/classification') ?>" class="row g-3 mt-1">
            <?= csrf_field() ?>
            <div class="col-md-3"><label class="form-label">Catégorie</label><select class="form-select" name="category_id" required><option value="">Choisir</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
            <div class="col-md-3"><label class="form-label">Groupe</label><select class="form-select" name="group_id" required><option value="">Choisir</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>"><?= esc('Groupe ' . $group['group_number'] . ' — ' . $group['label']) ?></option><?php endforeach ?></select></div>
            <div class="col-md-2"><label class="form-label">Date d’effet</label><input type="date" class="form-control" name="effective_date" required></div>
            <div class="col-md-2"><label class="form-label">Statut</label><select class="form-select" name="status"><option value="estimated">Estimé</option><option value="validated">Validé</option><option value="confirmed">Confirmé</option></select></div>
            <div class="col-md-2"><label class="form-label">Origine</label><input class="form-control" value="Embauche / saisie RH" disabled><input type="hidden" name="source" value="hiring"></div>
            <div class="col-md-3"><label class="form-label">Contrat (facultatif)</label><select class="form-select" name="contract_id"><option value="">—</option><?php foreach ($employee['contracts'] as $contract): ?><option value="<?= (int) $contract['id'] ?>"><?= esc($contract['reference']) ?></option><?php endforeach ?></select></div>
            <div class="col-md-6 small muted align-self-end">Les suggestions salarié se font dans « Mon espace ». Elles ne sont effectives qu’après revue et validation RH explicite.</div>
            <div class="col-12"><button class="btn btn-primary">Ajouter à l’historique</button></div>
        </form>
    </details>
    <?php endif ?>
    <div class="table-responsive mt-3"><table class="table table-sm"><thead><tr><th>Effet</th><th>Catégorie</th><th>Groupe</th><th>Statut</th><th>Origine</th></tr></thead><tbody>
        <?php foreach ($employee['classifications'] as $classification): ?><tr><td><?= esc($classification['effective_date']) ?></td><td><?= esc($classification['category_label']) ?></td><td><?= esc($classification['group_label']) ?></td><td><?= esc($statusLabels[$classification['status']] ?? $classification['status']) ?></td><td><?= esc($classification['source']) ?></td></tr><?php endforeach ?>
        <?php if (! $employee['classifications']): ?><tr><td colspan="5" class="muted">Aucun historique de classification.</td></tr><?php endif ?>
    </tbody></table></div>
</div>

<?php if ($canManageContracts): ?>
<div class="panel p-3 mb-4">
    <h3 class="h5">Embauche / nouveau contrat</h3>
    <p class="small muted">La création enregistre un contrat brouillon, une version initiale, l’historique salarial et une classification estimée. Le schéma disponible ne prévoit pas de liste de contrôle d’intégration.</p>
    <form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/embauche') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label">Type de contrat</label><select class="form-select" name="contract_type_id" required><option value="">Choisir</option><?php foreach ($contractTypes as $type): ?><option value="<?= (int) $type['id'] ?>"><?= esc($type['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Référence</label><input class="form-control" name="reference" maxlength="60" required></div>
        <div class="col-md-2"><label class="form-label">Début</label><input type="date" class="form-control" name="start_date" value="<?= esc($employee['hire_date']) ?>" required></div>
        <div class="col-md-2"><label class="form-label">Fin</label><input type="date" class="form-control" name="end_date"></div>
        <div class="col-md-2"><label class="form-label">Fin d’essai</label><input type="date" class="form-control" name="trial_end_date"></div>
        <div class="col-md-3"><label class="form-label">Poste</label><input class="form-control" name="job_title" value="<?= esc($employee['job_title'] ?? '') ?>"></div>
        <div class="col-md-3"><label class="form-label">Catégorie</label><select class="form-select" name="category_id"><option value="">—</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>"><?= esc($category['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Groupe</label><select class="form-select" name="group_id"><option value="">—</option><?php foreach ($groups as $group): ?><option value="<?= (int) $group['id'] ?>"><?= esc('Groupe ' . $group['group_number'] . ' — ' . $group['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label">Salaire de base (MGA)</label><input type="number" step="0.01" min="0" class="form-control" name="base_salary" required></div>
        <div class="col-md-3"><label class="form-label">Heures hebdomadaires</label><input type="number" step="0.01" min="0.01" max="168" class="form-control" name="weekly_hours" value="40"></div>
        <div class="col-12"><label class="form-label">Texte initial du contrat (facultatif)</label><textarea class="form-control" name="version_content" rows="3"></textarea></div>
        <div class="col-12"><button class="btn btn-primary">Créer le dossier d’embauche</button></div>
    </form>
</div>
<?php endif ?>

<div class="panel p-3 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-2"><h3 class="h5 mb-0">Contrats</h3></div>
    <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Référence</th><th>Type</th><th>Période</th><th>Statut</th><th></th></tr></thead><tbody>
        <?php foreach ($employee['contracts'] as $contract): ?><tr><td><?= esc($contract['reference']) ?></td><td><?= esc($contract['contract_type_label']) ?></td><td><?= esc($contract['start_date'] . ' — ' . ($contract['end_date'] ?: 'indéterminée')) ?></td><td><?= esc($contract['status']) ?></td><td><a href="<?= site_url('contrats/' . (int) $contract['id']) ?>">Détails</a></td></tr><?php endforeach ?>
        <?php if (! $employee['contracts']): ?><tr><td colspan="5" class="muted">Aucun contrat.</td></tr><?php endif ?>
    </tbody></table></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="panel p-3 h-100"><h3 class="h5">Historique salarial</h3>
        <?php if ($canManageContracts): ?><form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/salaires') ?>" class="row g-2 mb-3"><?= csrf_field() ?>
            <div class="col-md-4"><input type="number" step="0.01" min="0" class="form-control" name="base_salary" placeholder="Salaire de base" required></div>
            <div class="col-md-3"><input type="number" step="0.01" min="0" class="form-control" name="allowances" placeholder="Indemnités"></div>
            <div class="col-md-3"><input type="date" class="form-control" name="effective_date" required></div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary">Ajouter</button></div>
            <div class="col-md-8"><input class="form-control" name="reason" maxlength="190" placeholder="Motif" required></div>
            <div class="col-md-4"><select class="form-select" name="contract_id"><option value="">Sans contrat</option><?php foreach ($employee['contracts'] as $contract): ?><option value="<?= (int) $contract['id'] ?>"><?= esc($contract['reference']) ?></option><?php endforeach ?></select></div>
        </form><?php endif ?>
        <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Effet</th><th>Base</th><th>Indemnités</th><th>Fin</th><th>Motif</th></tr></thead><tbody>
            <?php foreach ($employee['salaries'] as $salary): ?><tr><td><?= esc($salary['effective_date']) ?></td><td><?= number_format((float) $salary['base_salary'], 0, ',', ' ') ?> MGA</td><td><?= number_format((float) $salary['allowances'], 0, ',', ' ') ?></td><td><?= esc($salary['end_date'] ?? '—') ?></td><td><?= esc($salary['reason'] ?? '') ?></td></tr><?php endforeach ?>
            <?php if (! $employee['salaries']): ?><tr><td colspan="5" class="muted">Aucun salaire historisé.</td></tr><?php endif ?>
        </tbody></table></div>
    </div></div>
    <div class="col-lg-6"><div class="panel p-3 h-100"><h3 class="h5">Heures supplémentaires</h3>
        <?php if ($canSign): ?><form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/heures-supplementaires') ?>" class="row g-2 mb-3"><?= csrf_field() ?>
            <div class="col-md-4"><input type="date" class="form-control" name="work_date" required></div>
            <div class="col-md-3"><input type="number" step="0.01" min="0.01" max="24" class="form-control" name="hours" placeholder="Heures" required></div>
            <div class="col-md-5"><select class="form-select" name="overtime_type"><option value="overtime">Heures sup.</option><option value="night">Nuit</option><option value="sunday">Dimanche</option><option value="holiday">Jour férié</option></select></div>
            <div class="col-md-4"><input type="number" step="0.01" min="0" max="1000" class="form-control" name="rate_percent" placeholder="Majoration (%)"></div>
            <div class="col-md-6"><input class="form-control" name="notes" placeholder="Commentaire"></div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary">Soumettre</button></div>
        </form><?php endif ?>
        <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Heures</th><th>Type</th><th>Statut / décision</th></tr></thead><tbody>
        <?php foreach ($employee['overtime'] as $record): ?><tr><td><?= esc($record['work_date']) ?></td><td><?= esc($record['hours']) ?></td><td><?= esc($record['overtime_type']) ?></td><td>
            <?= esc($record['status']) ?>
            <?php if ($canApproveOvertime && $record['status'] === 'pending'): ?>
                <?php foreach (['approved'=>'Approuver','rejected'=>'Refuser'] as $decision=>$label): ?><form method="post" action="<?= site_url('employes/' . (int) $employee['id'] . '/heures-supplementaires/' . (int) $record['id'] . '/decision') ?>" class="d-inline"><?= csrf_field() ?><input type="hidden" name="decision" value="<?= esc($decision) ?>"><button class="btn btn-sm btn-outline-<?= $decision === 'approved' ? 'success' : 'danger' ?>"><?= esc($label) ?></button></form><?php endforeach ?>
            <?php endif ?>
        </td></tr><?php endforeach ?>
        <?php if (! $employee['overtime']): ?><tr><td colspan="4" class="muted">Aucune demande.</td></tr><?php endif ?>
        </tbody></table></div>
    </div></div>
</div>
<?= $this->endSection() ?>
