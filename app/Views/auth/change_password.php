<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="panel p-4">
            <h2 class="section-title h4">Remplacer le mot de passe provisoire</h2>
            <p class="muted">Pour protéger votre compte, vous devez définir votre propre mot de passe avant d’accéder à l’application.</p>
            <form method="post" action="<?= site_url('changer-mot-de-passe') ?>" class="row g-3">
                <?= csrf_field() ?>
                <div class="col-12">
                    <label class="form-label" for="current_password">Mot de passe provisoire</label>
                    <input class="form-control" id="current_password" type="password" name="current_password" autocomplete="current-password" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="password">Nouveau mot de passe (12 à 128 caractères)</label>
                    <input class="form-control" id="password" type="password" name="password" minlength="12" maxlength="128" autocomplete="new-password" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="password_confirmation">Confirmer le nouveau mot de passe</label>
                    <input class="form-control" id="password_confirmation" type="password" name="password_confirmation" minlength="12" maxlength="128" autocomplete="new-password" required>
                </div>
                <div class="col-12"><button class="btn btn-primary">Enregistrer le nouveau mot de passe</button></div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
