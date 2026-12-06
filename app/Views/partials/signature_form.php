<?php
/**
 * Formulaire de signature manuscrite.
 * Variables : $action (URL), $label (texte du bouton), $hidden (champs cachés facultatifs), $btnClass (facultatif).
 */
$hidden = $hidden ?? [];
$btnClass = $btnClass ?? 'btn-outline-primary';
$signerName = \App\Libraries\SignatureImage::currentUserName();
static $scriptAdded = false;
?>
<details class="d-inline-block sig-details">
    <summary class="btn btn-sm <?= esc($btnClass, 'attr') ?>"><?= esc($label) ?></summary>
    <form method="post" action="<?= esc($action, 'attr') ?>" class="sig-form border rounded p-3 mt-2 bg-light" style="max-width:640px">
        <?= csrf_field() ?>
        <input type="hidden" name="acknowledgement" value="yes">
        <?php foreach ($hidden as $key => $value): ?><input type="hidden" name="<?= esc($key, 'attr') ?>" value="<?= esc((string) $value, 'attr') ?>"><?php endforeach ?>
        <label class="form-label small mb-1">Nom du signataire</label>
        <input class="form-control form-control-sm mb-2" name="signature_name" maxlength="190" value="<?= esc($signerName, 'attr') ?>" required>
        <label class="form-label small mb-1">Dessinez votre signature (souris ou doigt)</label>
        <canvas class="sig-canvas border rounded bg-white w-100" width="600" height="200" style="touch-action:none;cursor:crosshair"></canvas>
        <input type="hidden" name="signature_image" value="">
        <div class="d-flex gap-2 mt-2">
            <button type="button" class="btn btn-sm btn-outline-secondary sig-clear">Effacer</button>
            <button type="submit" class="btn btn-sm btn-success sig-submit" disabled>Valider ma signature</button>
        </div>
        <p class="small muted mb-0 mt-2">En validant, vous confirmez signer ce document. La signature, votre nom, la date et l’heure sont enregistrés.</p>
    </form>
</details>
<?php if (! $scriptAdded): $scriptAdded = true; ?>
<script>
(function () {
    var drawing = null;
    function pos(canvas, e) {
        var r = canvas.getBoundingClientRect();
        return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
    }
    document.addEventListener('pointerdown', function (e) {
        var c = e.target.closest && e.target.closest('canvas.sig-canvas');
        if (!c) return;
        e.preventDefault();
        c.setPointerCapture(e.pointerId);
        var ctx = c.getContext('2d'), p = pos(c, e);
        ctx.lineWidth = 3; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#111';
        ctx.beginPath(); ctx.moveTo(p.x, p.y); ctx.lineTo(p.x + 0.1, p.y + 0.1); ctx.stroke();
        drawing = c;
    });
    document.addEventListener('pointermove', function (e) {
        if (!drawing) return;
        var ctx = drawing.getContext('2d'), p = pos(drawing, e);
        ctx.lineTo(p.x, p.y); ctx.stroke();
    });
    function end() {
        if (!drawing) return;
        var form = drawing.closest('form');
        form.querySelector('input[name="signature_image"]').value = drawing.toDataURL('image/png');
        form.querySelector('.sig-submit').disabled = false;
        drawing = null;
    }
    document.addEventListener('pointerup', end);
    document.addEventListener('pointercancel', end);
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('.sig-clear');
        if (!b) return;
        var form = b.closest('form'), c = form.querySelector('canvas');
        c.getContext('2d').clearRect(0, 0, c.width, c.height);
        form.querySelector('input[name="signature_image"]').value = '';
        form.querySelector('.sig-submit').disabled = true;
    });
})();
</script>
<?php endif ?>
