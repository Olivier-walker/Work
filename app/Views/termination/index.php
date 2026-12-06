<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php $leaveResult = session()->getFlashdata('leave_simulation'); $noticeResult = session()->getFlashdata('notice_simulation'); ?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <div><h1 class="h3 section-title mb-1">Simulateurs et fin de contrat</h1><p class="muted mb-0">Les résultats de préavis dépendent exclusivement des règles configurées par votre organisation.</p></div>
</div>
<div class="alert alert-warning"><strong>Information :</strong> les règles marquées « à confirmer » restent des estimations. Aucun délai légal n’est ajouté par défaut.</div>
<?php if ($canSimulate): ?>
<div class="row g-3">
    <div class="col-xl-6">
        <section class="panel p-4 h-100">
            <h2 class="h5">Simuler un solde de congés</h2>
            <form method="post" action="<?= site_url('simulations/solde-conges') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-8"><label class="form-label" for="leave_employee">Employé</label>
                    <select class="form-select" name="employee_id" id="leave_employee" required>
                        <option value="">Choisir…</option>
                        <?php foreach ($employees as $employee): ?><option value="<?= esc($employee['id']) ?>"><?= esc($employee['matricule'] . ' — ' . $employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach ?>
                    </select>
                </div>
                <div class="col-md-4"><label class="form-label" for="leave_date">À la date du</label><input class="form-control" type="date" id="leave_date" name="as_of" value="<?= esc(date('Y-m-d')) ?>" required></div>
                <div class="col-12"><button class="btn btn-primary">Calculer le solde</button></div>
            </form>
            <?php if (is_array($leaveResult)): ?>
                <hr><h3 class="h6">Résultat — <?= esc($leaveResult['employee']['matricule']) ?></h3>
                <div class="row g-2">
                    <?php foreach (['accrued'=>'Acquis','used_and_reserved'=>'Pris / réservé','adjustments'=>'Ajustements','carried_over'=>'Reporté','balance'=>'Solde calculé','available'=>'Disponible'] as $key=>$label): ?>
                    <div class="col-6 col-lg-4"><div class="border rounded p-2"><div class="small muted"><?= esc($label) ?></div><strong><?= esc(number_format((float) $leaveResult[$key], 2, ',', ' ')) ?> j</strong></div></div>
                    <?php endforeach ?>
                </div>
                <p class="small mt-2 mb-0"><?= $leaveResult['right_open'] ? '<span class="text-success">Droit ouvert</span>' : '<span class="text-warning-emphasis">Droit non confirmé/ouvert</span>' ?> · ouverture théorique configurée : <?= esc($leaveResult['right_opens_on']) ?> · avance enregistrée : <?= esc(number_format((float) $leaveResult['recorded_advance'], 2, ',', ' ')) ?> j</p>
                <?php if (! empty($leaveResult['to_confirm'])): ?><p class="alert alert-warning mt-3 mb-0">Au moins une règle de congé utilisée est « à confirmer » : ce résultat est une estimation.</p><?php endif ?>
            <?php endif ?>
        </section>
    </div>
    <div class="col-xl-6">
        <section class="panel p-4 h-100">
            <h2 class="h5">Simuler le préavis de démission</h2>
            <form method="post" action="<?= site_url('simulations/preavis') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-md-7"><label class="form-label" for="notice_employee">Employé</label>
                    <select class="form-select" name="employee_id" id="notice_employee" required>
                        <option value="">Choisir…</option>
                        <?php foreach ($employees as $employee): ?><option value="<?= esc($employee['id']) ?>"><?= esc($employee['matricule'] . ' — ' . $employee['first_name'] . ' ' . $employee['last_name']) ?></option><?php endforeach ?>
                    </select>
                </div>
                <div class="col-md-5"><label class="form-label" for="notice_date">Lettre reçue le</label><input class="form-control" type="date" id="notice_date" name="letter_received_on" value="<?= esc(date('Y-m-d')) ?>" required></div>
                <div class="col-md-6"><label class="form-label" for="employer_group">Groupe employeur (facultatif)</label><select class="form-select" name="employer_group_number" id="employer_group"><option value="">Classification à la date de réception</option><?php for ($group=1; $group<=5; $group++): ?><option value="<?= $group ?>">Groupe <?= $group ?></option><?php endfor ?></select></div>
                <div class="col-md-6"><label class="form-label" for="employee_group">Groupe revendiqué par l’employé (litige)</label><select class="form-select" name="employee_group_number" id="employee_group"><option value="">Aucun désaccord</option><?php for ($group=1; $group<=5; $group++): ?><option value="<?= $group ?>">Groupe <?= $group ?></option><?php endfor ?></select></div>
                <div class="col-12"><button class="btn btn-primary">Calculer les scénarios</button></div>
            </form>
            <?php if (is_array($noticeResult)): ?>
                <hr><p><strong>Ancienneté :</strong> <?= esc($noticeResult['seniority_months']) ?> mois · <strong>Groupe appliqué :</strong> <?= esc($noticeResult['resolved_group']['group_number']) ?> (<?= esc($noticeResult['group_status']) ?>)</p>
                <p class="small muted"><?= esc($noticeResult['notice_disclaimer']) ?></p>
                <div class="row g-2">
                    <?php foreach ($noticeResult['scenarios'] as $name=>$scenario): ?><div class="col-md-6"><div class="border rounded p-3 h-100">
                        <strong><?= esc($name === 'employer' ? 'Scénario employeur' : ($name === 'employee' ? 'Scénario employé' : 'Scénario de référence')) ?> — groupe <?= esc($scenario['group_number']) ?></strong>
                        <div><?= $scenario['notice_days'] === null ? 'Aucun délai configuré' : esc($scenario['notice_days'] . ' jours') ?></div>
                        <div>Fin indicative : <?= $scenario['notice_end_date'] ? esc($scenario['notice_end_date']) : 'non calculée' ?></div>
                        <span class="badge <?= $scenario['to_confirm'] ? 'text-bg-warning' : 'text-bg-success' ?>"><?= esc($scenario['label']) ?></span>
                        <?php if ($scenario['legal_reference']): ?><div class="small mt-2">Référence configurée : <?= esc($scenario['legal_reference']) ?></div><?php endif ?>
                    </div></div><?php endforeach ?>
                </div>
            <?php endif ?>
        </section>
    </div>
</div>
<?php endif ?>

<?php if (! empty($myDocuments)): ?>
<section class="panel p-3 mb-4">
    <h2 class="h5">Documents de fin de contrat à signer</h2>
    <?php foreach ($myDocuments as $doc): ?>
    <div class="d-flex align-items-center gap-2 border-bottom py-2"><span class="flex-grow-1"><?= esc($doc['title'] ?: $doc['doc_type']) ?></span>
        <?= view('partials/signature_form', ['action' => site_url('fins-contrat/documents/' . $doc['id'] . '/signature/employee'), 'label' => 'Signer', 'btnClass' => 'btn-success']) ?></div>
    <?php endforeach ?>
</section>
<?php endif ?>
<?php if ($canManageTerminations): ?>
<section class="panel p-4 mt-4">
    <h2 class="h5">Enregistrer une lettre de démission reçue</h2>
    <form method="post" action="<?= site_url('fins-contrat') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-5"><label class="form-label" for="termination_employee">Employé</label><select class="form-select" name="employee_id" id="termination_employee" required><option value="">Choisir…</option><?php foreach ($employees as $employee): ?><option value="<?= esc($employee['id']) ?>" <?= (int) ($employee['active_contracts'] ?? 1) === 0 ? 'disabled' : '' ?>><?= esc($employee['matricule'] . ' — ' . $employee['first_name'] . ' ' . $employee['last_name']) ?><?= (int) ($employee['active_contracts'] ?? 1) === 0 ? ' (contrat non actif)' : '' ?></option><?php endforeach ?></select></div>
        <div class="col-md-3"><label class="form-label" for="termination_received">Date de réception de la lettre</label><input class="form-control" type="date" name="letter_received_on" id="termination_received" max="<?= esc(date('Y-m-d')) ?>" required></div>
        <div class="col-md-2"><label class="form-label" for="term_employer_group">Groupe employeur</label><select class="form-select" name="employer_group_number" id="term_employer_group"><option value="">Courant</option><?php for ($group=1; $group<=5; $group++): ?><option value="<?= $group ?>"><?= $group ?></option><?php endfor ?></select></div>
        <div class="col-md-2"><label class="form-label" for="term_employee_group">Groupe contesté</label><select class="form-select" name="employee_group_number" id="term_employee_group"><option value="">Aucun</option><?php for ($group=1; $group<=5; $group++): ?><option value="<?= $group ?>"><?= $group ?></option><?php endfor ?></select></div>
        <div class="col-md-3"><label class="form-label" for="letter_doc">ID document reçu (facultatif)</label><input class="form-control" type="number" min="1" name="letter_document_id" id="letter_doc"></div>
        <div class="col-12"><button class="btn btn-primary">Créer le dossier</button><span class="small muted ms-2">Un désaccord ouvre aussi un dossier de classification pour les deux scénarios.</span></div>
    </form>
</section>

<section class="panel p-4 mt-4">
    <h2 class="h5">Dossiers de fin de contrat</h2>
    <?php if (!$terminations): ?><p class="muted mb-0">Aucun dossier enregistré dans cette organisation.</p><?php else: ?>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Employé / contrat</th><th>Lettre reçue</th><th>Groupe / préavis</th><th>Statut</th><th>Documents et soldes</th></tr></thead><tbody>
    <?php foreach ($terminations as $termination): ?><tr>
        <td><?= esc($termination['matricule'] . ' — ' . $termination['first_name'] . ' ' . $termination['last_name']) ?><div class="small muted"><?= esc($termination['reference']) ?></div></td>
        <td><?= esc($termination['letter_received_on'] ?? '—') ?><div class="small muted">Fin estimée : <?= esc($termination['last_working_day'] ?? 'non calculée') ?></div></td>
        <td><?= $termination['group_id_used'] ? esc($termination['group_status']) : '—' ?><div class="small"><?= $termination['notice_days'] === null ? ($termination['is_contested'] ? 'Deux scénarios — voir soldes' : 'Aucun délai configuré') : esc($termination['notice_days'] . ' jours') ?></div>
            <?php if ($termination['is_contested']): ?><div class="small text-warning-emphasis">Contestation : employeur <?= esc($termination['notice_days_employer'] ?? 'non configuré') ?> j / employé <?= esc($termination['notice_days_employee'] ?? 'non configuré') ?> j</div>
                <?php foreach (['employer'=>'Employeur','employee'=>'Employé'] as $scenario=>$label): ?><?php if (!empty($termination['notice_estimates'][$scenario]['to_confirm'])): ?><div class="small text-warning-emphasis"><?= esc($label) ?> : <?= empty($termination['notice_estimates'][$scenario]['configured']) ? 'aucune règle de préavis configurée' : 'ESTIMATION — règle « à confirmer »' ?></div><?php endif ?><?php endforeach ?>
            <?php elseif (!empty($termination['notice_estimates']['standard']['to_confirm'])): ?><div class="small text-warning-emphasis"><?= empty($termination['notice_estimates']['standard']['configured']) ? 'Aucune règle de préavis configurée' : 'ESTIMATION — règle « à confirmer »' ?></div><?php endif ?>
        </td>
        <td><span class="badge text-bg-secondary"><?= esc(['draft'=>'Brouillon (préavis non calculable)','notice_running'=>'Préavis en cours','contested'=>'Groupe contesté','settled'=>'Préavis terminé — documents à signer','closed'=>'Clôturé','cancelled'=>'Annulé'][$termination['status']] ?? $termination['status']) ?></span><div class="small muted">Statut automatique</div>
            <?php if (! empty($termination['dispute']) && $termination['dispute']['status'] === 'decided'): ?>
                <div class="small mt-1">Décision officielle : <strong><?= esc($termination['dispute']['decision_group_label']) ?></strong> (<?= esc($termination['dispute']['decision_reference']) ?>)</div>
                <?php if (! empty($termination['recalculation_ready'])): ?>
                <form method="post" action="<?= site_url('fins-contrat/' . $termination['id'] . '/recalcul') ?>" class="mt-1" onsubmit="return confirm('Recalculer le préavis avec le groupe décidé ? Les valeurs d’avant la décision restent consultables.')"><?= csrf_field() ?><button class="btn btn-sm btn-warning">Recalculer le préavis</button></form>
                <?php elseif ($termination['decision_group_id']): ?>
                <div class="small text-success">Préavis recalculé après la décision.<?php if ($termination['notice_days_employer'] !== null || $termination['notice_days_employee'] !== null): ?> Avant : employeur <?= esc($termination['notice_days_employer'] ?? '—') ?> j / salarié <?= esc($termination['notice_days_employee'] ?? '—') ?> j.<?php endif ?></div>
                <?php endif ?>
            <?php endif ?>
            <?php if ($canSign && ! in_array($termination['status'], ['closed', 'cancelled'], true)): ?><form method="post" action="<?= site_url('fins-contrat/' . $termination['id'] . '/statut') ?>" class="mt-2" onsubmit="return confirm('Annuler ce dossier de fin de contrat ?')"><?= csrf_field() ?><input type="hidden" name="status" value="cancelled"><button class="btn btn-sm btn-outline-danger">Annuler le dossier</button></form><?php endif ?>
        </td>
        <td>
            <?php foreach ($termination['documents'] as $document): $done = $document['signed_roles'] ?? []; ?><div class="small border-bottom py-1">
                <?= esc($document['doc_type']) ?> · <strong><?= ['draft'=>'Brouillon','awaiting_signature'=>'À signer','signed'=>'Signé'][$document['status']] ?? esc($document['status']) ?></strong><?= $document['title'] ? ' · ' . esc($document['title']) : ' · (original non associé)' ?>
                <?php if ($document['status'] === 'draft' && $document['document_id']): ?>
                    <form class="d-inline" method="post" action="<?= site_url('fins-contrat/documents/' . $document['id'] . '/demande-signature') ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary py-0">Demander la signature</button></form>
                <?php elseif ($document['status'] === 'awaiting_signature'): ?>
                    Employeur : <?= in_array('employer', $done, true) ? 'signé' : 'en attente' ?> · Salarié : <?= in_array('employee', $done, true) ? 'signé' : 'en attente' ?>
                    <?php if ($canSign && ! in_array('employer', $done, true)): ?>
                    <?= view('partials/signature_form', ['action' => site_url('fins-contrat/documents/' . $document['id'] . '/signature/employer'), 'label' => 'Signer (employeur)', 'btnClass' => 'btn-success']) ?>
                    <?php endif ?>
                <?php endif ?>
            <?php foreach ($document['signatures'] ?? [] as $sig): ?><?= view('partials/signature_card', ['sig' => $sig]) ?><?php endforeach ?>
            </div><?php endforeach ?>
            <?php foreach ($termination['settlements'] as $settlement): ?><details class="small mt-1"><summary><?= esc($settlement['scenario']) ?> · net <?= esc(number_format((float)$settlement['total_net'], 2, ',', ' ')) ?> <?= esc($termination['salary_currency'] ?: '') ?> (<?= esc($settlement['status']) ?>)</summary>
                <?php foreach ($settlement['lines'] as $line): ?><div><?= esc($line['label']) ?> — <?= esc(number_format((float)$line['amount'], 2, ',', ' ')) ?> <?= esc($termination['salary_currency'] ?: '') ?><?= $line['is_deduction'] ? ' (déduction)' : '' ?></div><?php endforeach ?>
            </details><?php endforeach ?>
            <details class="mt-2"><summary class="small">Ajouter / recalculer un solde détaillé</summary>
                <form method="post" action="<?= site_url('fins-contrat/' . $termination['id'] . '/solde-tout-compte') ?>" class="mt-2">
                    <?= csrf_field() ?><label class="form-label small">Scénario</label><select class="form-select form-select-sm mb-2" name="scenario" required><?php foreach ((int)$termination['is_contested'] ? ['employer'=>'Employeur','employee'=>'Employé'] : ['standard'=>'Standard'] as $key=>$label): ?><option value="<?= esc($key) ?>"><?= esc($label) ?></option><?php endforeach ?></select>
                    <?php for ($i=0; $i<3; $i++): ?><div class="border rounded p-2 mb-2">
                        <label class="form-label small">Ligne <?= $i+1 ?></label><input class="form-control form-control-sm mb-1" name="lines[<?= $i ?>][label]" maxlength="190" placeholder="Libellé" <?= $i===0?'required':'' ?>>
                        <div class="row g-1"><div class="col-5"><select class="form-select form-select-sm" name="lines[<?= $i ?>][line_type]"><?php foreach (['salary_due'=>'Salaire dû','notice_indemnity'=>'Indemnité de préavis','leave_payout'=>'Congés','bonus'=>'Prime','deduction'=>'Déduction','other'=>'Autre'] as $key=>$label): ?><option value="<?= esc($key) ?>"><?= esc($label) ?></option><?php endforeach ?></select></div><div class="col-3"><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="lines[<?= $i ?>][quantity]" placeholder="Qté" value="<?= $i===0?'1':'' ?>" <?= $i===0?'required':'' ?>></div><div class="col-4"><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="lines[<?= $i ?>][unit_amount]" placeholder="Montant unitaire" value="<?= $i===0?'0':'' ?>" <?= $i===0?'required':'' ?>></div></div>
                    </div><?php endfor ?><button class="btn btn-sm btn-outline-primary">Enregistrer le brouillon</button>
                </form>
            </details>
            <details class="mt-2"><summary class="small">Ajouter un document au dossier</summary><form method="post" action="<?= site_url('fins-contrat/' . $termination['id'] . '/documents') ?>" class="row g-1 mt-2"><?= csrf_field() ?><div class="col-5"><select class="form-select form-select-sm" name="doc_type"><?php foreach (['resignation_letter'=>'Lettre de démission','work_certificate'=>'Certificat de travail','settlement_receipt'=>'Reçu','settlement_statement'=>'Décompte','other'=>'Autre'] as $key=>$label): ?><option value="<?= esc($key) ?>"><?= esc($label) ?></option><?php endforeach ?></select></div><div class="col-5"><select class="form-select form-select-sm" name="document_id" aria-label="Document original du coffre-fort"><option value="">Original (coffre-fort)…</option><?php foreach ($termination['vault_documents'] as $vault): ?><option value="<?= (int) $vault['id'] ?>"><?= esc($vault['title']) ?></option><?php endforeach ?></select></div><div class="col-2"><button class="btn btn-sm btn-outline-primary">+</button></div></form><p class="small muted mb-0 mt-1">Choisissez le document original déjà déposé dans le coffre-fort, puis demandez la signature des deux parties.</p></details>
        </td>
    </tr><?php endforeach ?>
    </tbody></table></div>
    <?php endif ?>
</section>
<?php endif ?>
<?= $this->endSection() ?>
