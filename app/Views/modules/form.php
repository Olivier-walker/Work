<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="mb-4"><a class="text-decoration-none" href="<?= site_url('modules/'.$slug) ?>"><i class="bi bi-arrow-left"></i> Retour</a><h2 class="section-title mt-2"><?= empty($row)?'Nouvel enregistrement':'Modifier l’enregistrement' ?></h2><div class="muted"><?= esc($label) ?></div></div>
<form method="post" action="<?= esc($action) ?>" class="panel p-4"><?= csrf_field() ?><div class="row g-3">
<?php foreach($fields as $field): $name=$field['name']; $type=$field['type']; $value=old($name, $row[$name]??''); $inputType=(str_contains($type,'date')?'date':(str_contains($type,'int')||str_contains($type,'decimal')||str_contains($type,'float')?'number':(str_contains($type,'text')?'textarea':'text'))); ?>
<div class="col-md-6"><label class="form-label"><?= esc(ucfirst(str_replace('_',' ',$name))) ?></label>
<?php if($inputType==='textarea'): ?><textarea class="form-control" name="<?= esc($name) ?>" rows="3"><?= esc((string)$value) ?></textarea>
<?php else: ?><input class="form-control" name="<?= esc($name) ?>" type="<?= esc($inputType) ?>" value="<?= esc((string)$value) ?>" <?= $inputType==='number'?'step="any"':'' ?>><?php endif ?>
</div><?php endforeach ?>
</div><div class="d-flex justify-content-end gap-2 mt-4"><a class="btn btn-light" href="<?= site_url('modules/'.$slug) ?>">Annuler</a><button class="btn btn-primary">Enregistrer</button></div></form>
<div class="alert alert-info small mt-3">Formulaire générique basé sur la structure SQL existante. Les identifiants de relations doivent correspondre à des enregistrements existants. Les fichiers privés et mots de passe ne sont pas éditables depuis ce formulaire.</div>
<?= $this->endSection() ?>
