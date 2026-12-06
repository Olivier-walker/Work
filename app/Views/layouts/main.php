<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title ?? 'LEXORA WORK') ?> · LEXORA WORK</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--ink:#17243b;--muted:#718096;--line:#e8edf4;--brand:#344f86;--bg:#f5f7fb}
body{background:var(--bg);color:var(--ink);font-family:Inter,system-ui,sans-serif}.sidebar{width:258px;min-height:100vh;background:#17243b;color:#dbe5f7;position:fixed;inset:0 auto 0 0;overflow-y:auto}.brand{font-weight:800;letter-spacing:.08em;color:#fff}.nav-link{color:#b9c7dd;border-radius:9px;margin:2px 10px;padding:10px 12px}.nav-link:hover,.nav-link.active{background:#2a3d60;color:#fff}.main{margin-left:258px;padding:28px;max-width:1600px}.topbar{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 18px;margin-bottom:24px}.panel,.stat{background:#fff;border:1px solid var(--line);border-radius:14px}.stat{padding:18px}.stat .value{font-size:1.8rem;font-weight:750}.muted{color:var(--muted)}.table thead th{font-size:.78rem;text-transform:uppercase;letter-spacing:.05em;color:#718096;background:#f8fafd}.btn-primary{background:var(--brand);border-color:var(--brand)}.form-control,.form-select{border-color:#dce3ed;padding:.65rem .8rem}.section-title{font-weight:750}.sidebar small{color:#8798b4}.mobile-brand{display:none}
@media(max-width:900px){.sidebar{position:static;width:100%;min-height:auto}.sidebar .nav{display:flex;flex-wrap:wrap}.main{margin-left:0;padding:16px}.sidebar .brand{padding:12px 18px}}
</style></head>
<body>
<aside class="sidebar p-3">
 <div class="brand fs-5 px-2 py-3"><i class="bi bi-shield-check me-2"></i>LEXORA WORK</div>
 <small class="px-3">ESPACE DE GESTION</small>
 <nav class="nav flex-column mt-2">
 <a class="nav-link" href="<?= site_url('tableau-de-bord') ?>"><i class="bi bi-grid me-2"></i>Tableau de bord</a>
 <small class="px-3 mt-3">RESSOURCES HUMAINES</small>
 <?php foreach (['employes'=>'Employés','contrats'=>'Contrats','avenants'=>'Avenants','conges'=>'Congés et absences','presences'=>'Présences','fins-contrat'=>'Embauche / Fin de contrat','classifications'=>'Classifications'] as $s=>$l): ?>
 <?php $paths = ['employes'=>'employes','contrats'=>'contrats','avenants'=>'contrats','conges'=>'conges','presences'=>'conges','fins-contrat'=>'fins-contrat','classifications'=>'employes']; ?>
 <a class="nav-link" href="<?= site_url($paths[$s]) ?>"><i class="bi bi-chevron-right me-2"></i><?= esc($l) ?></a>
 <?php endforeach ?>
 <small class="px-3 mt-3">JURIDIQUE & DOCUMENTS</small>
 <?php foreach (['bibliotheque-juridique'=>'Bibliothèque juridique','articles-juridiques'=>'Articles juridiques','documents'=>'Coffre-fort documentaire','dossiers'=>'Dossiers juridiques','evenements'=>'Chronologie'] as $s=>$l): ?>
 <?php $paths = ['bibliotheque-juridique'=>'bibliotheque-juridique','articles-juridiques'=>'bibliotheque-juridique','documents'=>'coffre-fort','dossiers'=>'litiges','evenements'=>'evenements']; ?>
 <a class="nav-link" href="<?= site_url($paths[$s]) ?>"><i class="bi bi-chevron-right me-2"></i><?= esc($l) ?></a>
 <?php endforeach ?>
 <small class="px-3 mt-3">PILOTAGE</small>
 <?php foreach (['simulations'=>'Simulateurs','conformite'=>'Conformité','apprentissage'=>'Apprentissage','notifications'=>'Notifications','organisations'=>'Organisations','utilisateurs'=>'Utilisateurs et rôles','roles'=>'Rôles','parametres-conges'=>'Paramètres congés','journal-audit'=>'Journal d’audit'] as $s=>$l): ?>
 <?php $paths = ['simulations'=>'simulations','conformite'=>'conformite','apprentissage'=>'apprentissage','notifications'=>'notifications','organisations'=>'organisations','utilisateurs'=>'utilisateurs','roles'=>'utilisateurs','parametres-conges'=>'conges/parametres','journal-audit'=>'journal-audit']; ?>
 <a class="nav-link" href="<?= site_url($paths[$s]) ?>"><i class="bi bi-chevron-right me-2"></i><?= esc($l) ?></a>
 <?php endforeach ?>
 </nav>
 <div class="mt-4 px-2 small"><?= esc(session()->get('user_name') ?? '') ?><br><form method="post" action="<?= site_url('deconnexion') ?>"><?= csrf_field() ?><button class="btn btn-link text-light p-0 small">Se déconnecter</button></form></div>
</aside>
<main class="main">
 <div class="topbar d-flex justify-content-between align-items-center"><div><span class="muted small">PLATEFORME RH & JURIDIQUE</span><div class="fw-semibold"><?= esc($title ?? 'Espace de travail') ?></div></div><div class="small muted"><?= date('d/m/Y') ?></div></div>
 <?php if ($msg=session()->getFlashdata('success')): ?><div class="alert alert-success"><?= esc($msg) ?></div><?php endif ?>
 <?php if ($msg=session()->getFlashdata('error')): ?><div class="alert alert-danger"><?= esc($msg) ?></div><?php endif ?>
 <?= $this->renderSection('content') ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
