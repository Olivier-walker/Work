<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= esc($title ?? 'LEXORA WORK') ?> · LEXORA WORK</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--ink:#263442;--navy:#14263d;--muted:#737b82;--line:rgba(20,38,61,.11);--gold:#b69a69;--paper:#f8f7f3;--shadow:0 18px 55px rgba(20,38,61,.15)}
*{box-sizing:border-box}
body{min-height:100vh;margin:0;padding:18px;color:var(--ink);font-family:Inter,"Segoe UI",Arial,sans-serif;background:linear-gradient(120deg,rgba(12,27,44,.82),rgba(20,38,61,.64)),url("https://images.unsplash.com/photo-1497366811353-6870744d04b2?auto=format&fit=crop&w=2400&q=85") center/cover fixed}
.app-shell{display:grid;grid-template-columns:255px minmax(0,1fr);max-width:1540px;min-height:calc(100vh - 36px);margin:auto;overflow:hidden;border:1px solid rgba(255,255,255,.55);border-radius:24px;background:rgba(255,255,255,.22);box-shadow:0 25px 80px #0004;backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px)}
.sidebar{position:relative;width:auto;min-height:100%;padding:23px 16px;overflow-y:auto;background:rgba(20,38,61,.97);color:#fff}
.brand{font-weight:850;letter-spacing:.1em;color:#fff}.brand i{color:#d8c29b}
.sidebar>small,.sidebar nav>small{color:#9da4b0;font-size:.62rem;font-weight:800;letter-spacing:.14em}
.nav-link{margin:2px 0;padding:10px 12px;border-radius:10px;color:#c9c5bd;font-size:.82rem;font-weight:600;transition:background .18s,color .18s}
.nav-link i{color:#d8c29b}
.nav-link:hover,.nav-link.active{background:var(--gold);color:#fff}
.main{width:100%;max-width:none;min-width:0;margin:0;padding:0 26px 28px;background:rgba(248,247,243,.94)}
.topbar{position:sticky;top:0;z-index:5;min-height:75px;margin:0 -26px 24px;padding:14px 26px;border:0;border-bottom:1px solid var(--line);border-radius:0;background:rgba(248,247,243,.94);backdrop-filter:blur(12px)}
.panel,.stat{border:1px solid #e9e5dd;border-radius:15px;background:#fff;box-shadow:0 5px 18px #25334a08}
.stat{padding:18px}.stat .value{font-size:1.8rem;font-weight:750}
.muted{color:var(--muted)}.table thead th{background:#f3efe7;color:#737b82;font-size:.75rem;letter-spacing:.05em;text-transform:uppercase}
.btn-primary{border-color:var(--gold);background:var(--gold)}.btn-primary:hover,.btn-primary:focus{border-color:#9c8050;background:#9c8050}
.btn-outline-primary{border-color:var(--gold);color:#8b7147}.btn-outline-primary:hover{border-color:var(--gold);background:var(--gold);color:#fff}
.form-control,.form-select{border-color:#dfdbd2;padding:.65rem .8rem}.form-control:focus,.form-select:focus{border-color:#c8ae7e;box-shadow:0 0 0 .2rem rgba(182,154,105,.18)}
.section-title{font-weight:750}.sidebar small{color:#9da4b0}.mobile-brand{display:none}
@media(max-width:900px){body{padding:10px}.app-shell{grid-template-columns:220px minmax(0,1fr);min-height:calc(100vh - 20px);border-radius:18px}.sidebar{width:auto;min-height:100%;padding:18px 12px}.sidebar .nav{display:flex;flex-wrap:wrap}.main{margin:0;padding:0 16px 20px}.topbar{margin:0 -16px 20px;padding:14px 16px}}
@media(max-width:680px){body{padding:0;background:#14263d}.app-shell{display:flex;flex-direction:column;min-height:100vh;border:0;border-radius:0}.sidebar{position:relative;width:100%;min-height:auto;max-height:42vh;padding:12px;overflow:auto}.sidebar .brand{padding:6px 10px 12px!important}.sidebar nav{display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr));gap:2px}.sidebar nav>small{grid-column:1/-1;margin-top:8px!important}.nav-link{margin:0;padding:8px;font-size:.75rem}.main{padding:0 13px 18px}.topbar{min-height:62px;margin:0 -13px 18px;padding:10px 13px}.topbar>div:last-child{white-space:nowrap}}
</style></head>
<body>
<div class="app-shell">
<aside class="sidebar p-3">
 <div class="brand fs-5 px-2 py-3"><i class="bi bi-shield-check me-2"></i>LEXORA WORK</div>
 <small class="px-3">ESPACE DE GESTION</small>
 <?php
 // Menu selon les droits : un salarié simple ne voit que son espace personnel.
 $menu = [];
 try {
     $nav = new \App\Libraries\WorkspaceContext();
     $myId = $nav->employeeId();
     $isStaff = $nav->can('employees.view') || $nav->can('contracts.view') || $nav->can('users.manage');
     $has = static fn (string ...$p): bool => array_reduce($p, static fn ($c, $x) => $c || $nav->can($x), false);
     if (! $isStaff && $myId) {
         $menu = [
             ['', [['Mon tableau de bord', 'tableau-de-bord']]],
             ['MON ESPACE', [['Mon dossier', 'employes/' . $myId], ['Mon contrat et mes avenants', 'contrats'], ['Mes congés', 'conges'], ['Mes documents', 'coffre-fort']]],
             ['OUTILS', [['Simulateurs', 'simulations'], ['Bibliothèque juridique', 'bibliotheque-juridique'], ['Apprentissage', 'apprentissage'], ['Notifications', 'notifications']]],
         ];
     } else {
         $menu = [
             ['', [['Tableau de bord', 'tableau-de-bord']]],
             ['RESSOURCES HUMAINES', [
                 $has('employees.view') ? ['Employés', 'employes'] : null,
                 $has('contracts.view') ? ['Contrats', 'contrats'] : null,
                 $has('leaves.request', 'leaves.approve') ? ['Congés et absences', 'conges'] : null,
                 $has('terminations.manage') ? ['Embauche / Fin de contrat', 'fins-contrat'] : null,
             ]],
             ['JURIDIQUE & DOCUMENTS', [
                 $has('legal.library.view') ? ['Bibliothèque juridique', 'bibliotheque-juridique'] : null,
                 $has('vault.view') ? ['Coffre-fort documentaire', 'coffre-fort'] : null,
                 $has('disputes.manage') ? ['Dossiers juridiques', 'litiges'] : null,
                 $has('employees.view') ? ['Chronologie', 'evenements'] : null,
             ]],
             ['PILOTAGE', [
                 $has('simulators.use') ? ['Simulateurs', 'simulations'] : null,
                 $has('employees.view', 'disputes.manage') ? ['Conformité', 'conformite'] : null,
                 ['Apprentissage', 'apprentissage'],
                 ['Notifications', 'notifications'],
                 $has('users.manage') ? ['Organisations', 'organisations'] : null,
                 $has('users.manage') ? ['Utilisateurs et rôles', 'utilisateurs'] : null,
                 $has('leaves.settings') ? ['Paramètres congés', 'conges/parametres'] : null,
                 $has('audit.view', 'users.manage') ? ['Journal d’audit', 'journal-audit'] : null,
             ]],
         ];
     }
 } catch (\Throwable $e) {
     $menu = [['', [['Tableau de bord', 'tableau-de-bord']]]];
 }
 ?>
 <nav class="nav flex-column mt-2">
 <?php foreach ($menu as [$group, $items]): $items = array_values(array_filter($items)); if (! $items) continue; ?>
 <?php if ($group !== ''): ?><small class="px-3 mt-3"><?= esc($group) ?></small><?php endif ?>
 <?php foreach ($items as [$label, $path]): ?>
 <a class="nav-link" href="<?= site_url($path) ?>"><i class="bi bi-chevron-right me-2"></i><?= esc($label) ?></a>
 <?php endforeach ?>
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
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
