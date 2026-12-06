<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<h2 class="section-title mb-4"><?= esc($title) ?></h2>
<div class="panel p-4 mb-4">
    <h5>Créer un compte utilisateur</h5>
    <form method="post" action="<?= site_url('utilisateurs') ?>" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-3"><label class="form-label">Nom complet</label><input class="form-control" name="name" maxlength="150" required></div>
        <div class="col-md-3"><label class="form-label">E-mail</label><input class="form-control" type="email" name="email" maxlength="190" required></div>
        <div class="col-md-3"><label class="form-label">Mot de passe temporaire (12 à 128 caractères)</label><input class="form-control" type="password" name="password" minlength="12" maxlength="128" required autocomplete="new-password"></div>
        <div class="col-md-2"><label class="form-label">Rôle</label><select class="form-select" name="role_id" required><?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>"><?= esc($role['label']) ?></option><?php endforeach ?></select></div>
        <div class="col-md-1 d-flex align-items-end"><button class="btn btn-primary">Créer</button></div>
    </form>
</div>
<div class="panel p-3 mb-4"><h5>Comptes de l’organisation active</h5><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nom</th><th>E-mail</th><th>Rôle(s)</th><th>État</th><th>Modifier</th></tr></thead><tbody>
<?php foreach ($users as $user): ?><tr><td><?= esc($user['name']) ?></td><td><?= esc($user['email']) ?></td><td><?= esc($user['role_labels']) ?></td><td><?= $user['is_active'] ? 'Actif' : 'Désactivé' ?></td><td><details><summary class="btn btn-sm btn-outline-primary">Modifier</summary><form method="post" action="<?= site_url('utilisateurs') ?>" class="row g-2 mt-2"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>"><div class="col-md-4"><input class="form-control" name="name" value="<?= esc($user['name']) ?>" required></div><div class="col-md-4"><input class="form-control" type="email" name="email" value="<?= esc($user['email']) ?>" required></div><div class="col-md-3"><input class="form-control" type="password" name="password" maxlength="128" placeholder="Nouveau mot de passe facultatif" autocomplete="new-password"></div><div class="col-md-4"><select class="form-select" name="role_id" required><?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>" <?= (int) $user['role_id'] === (int) $role['id'] ? 'selected' : '' ?>><?= esc($role['label']) ?></option><?php endforeach ?></select></div><div class="col-md-3 form-check ms-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= $user['is_active'] ? 'checked' : '' ?>><label class="form-check-label">Compte actif</label></div><div class="col-12"><button class="btn btn-primary btn-sm">Enregistrer</button></div></form></details></td></tr><?php endforeach ?>
<?php if (!$users): ?><tr><td colspan="5" class="text-center muted">Aucun utilisateur.</td></tr><?php endif ?>
</tbody></table></div></div>

<h4 class="section-title mt-4">Permissions des rôles</h4>
<div class="alert alert-warning">Les permissions sont définies au niveau du rôle et s’appliquent à tous les comptes qui le portent, dans toutes les organisations. Évitez de modifier les droits d’administration sans conserver un compte administrateur fonctionnel.</div>
<div class="row g-3">
<?php foreach ($roles as $role): ?><div class="col-xl-6"><div class="panel p-4 h-100"><h5><?= esc($role['label']) ?></h5><p class="muted small"><?= esc($role['description']) ?></p><form method="post" action="<?= site_url('utilisateurs/roles/' . (int) $role['id'] . '/permissions') ?>"><?= csrf_field() ?><div class="row g-2"><?php foreach ($permissions as $permission): ?><div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="permission_ids[]" value="<?= (int) $permission['id'] ?>" <?= in_array((int) $permission['id'], $grants[(int) $role['id']] ?? [], true) ? 'checked' : '' ?>><span class="form-check-label"><?= esc($permission['label']) ?><small class="d-block muted"><?= esc($permission['code']) ?></small></span></label></div><?php endforeach ?></div><button class="btn btn-sm btn-outline-primary mt-3">Enregistrer les permissions</button></form></div></div><?php endforeach ?>
</div>
<?= $this->endSection() ?>
