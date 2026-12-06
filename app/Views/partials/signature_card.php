<?php
/** Affichage d'une signature : image dessinée, nom, rôle, date ; empreintes techniques repliées. Variable : $sig. */
$roles = ['employer' => 'Employeur', 'employee' => 'Salarié', 'witness' => 'Témoin', 'legal_advisor' => 'Conseil juridique'];
$image = (string) ($sig['signature_image'] ?? '');
$validImage = str_starts_with($image, 'data:image/png;base64,');
?>
<div class="border rounded p-2 me-2 mb-2 d-inline-block align-top bg-white" style="min-width:230px;max-width:300px">
    <div class="small muted"><?= esc($roles[$sig['signer_role']] ?? $sig['signer_role']) ?></div>
    <?php if ($validImage): ?>
        <img src="<?= esc($image, 'attr') ?>" alt="Signature de <?= esc($sig['signer_name'] ?? '', 'attr') ?>" style="max-width:100%;height:80px;object-fit:contain" class="d-block">
    <?php else: ?>
        <div class="text-center py-3 fst-italic"><?= esc($sig['signer_name'] ?? 'Signature enregistrée') ?></div>
    <?php endif ?>
    <div class="border-top pt-1 small"><strong><?= esc($sig['signer_name'] ?? '—') ?></strong><br>Signé le <?= esc(date('d/m/Y à H:i', strtotime($sig['signed_at']))) ?></div>
    <details class="small"><summary class="muted">Empreintes techniques</summary>
        <div>Contenu : <code style="word-break:break-all"><?= esc($sig['document_hash'] ?? '—') ?></code></div>
        <div>Signature : <code style="word-break:break-all"><?= esc($sig['signature_hash']) ?></code></div>
    </details>
</div>
