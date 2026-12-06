<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */
$routes->get('/', 'Home::index');

// Routes Étudiant
$routes->get('/etudiant', 'Etudiant::index');


// LEXORA WORK — routes applicatives
$routes->get('connexion', 'Auth::login');
$routes->post('connexion', 'Auth::attempt');
$routes->post('deconnexion', 'Auth::logout');

$routes->group('', ['filter' => 'auth'], static function ($routes) {
    $routes->get('changer-mot-de-passe', 'Auth::changePassword');
    $routes->post('changer-mot-de-passe', 'Auth::savePassword');
    $routes->get('/', 'Dashboard::index');
    $routes->get('tableau-de-bord', 'Dashboard::index');
    $routes->get('employes', 'EmployeeContracts::employees');
    $routes->post('employes', 'EmployeeContracts::saveEmployee');
    $routes->get('employes/(:num)', 'EmployeeContracts::employee/$1');
    $routes->post('employes/(:num)', 'EmployeeContracts::updateEmployee/$1');
    $routes->post('employes/(:num)/compte', 'EmployeeContracts::createEmployeeAccount/$1');
    $routes->post('employes/(:num)/embauche', 'EmployeeContracts::onboard/$1');
    $routes->post('employes/(:num)/classification', 'EmployeeContracts::classification/$1');
    $routes->post('employes/(:num)/checklist', 'EmployeeContracts::addChecklistEntry/$1');
    $routes->post('employes/(:num)/checklist/(:num)', 'EmployeeContracts::updateChecklistEntry/$1/$2');
    $routes->get('employes/(:num)/groupe', 'EmployeeContracts::groupAtDate/$1');
    $routes->post('employes/(:num)/salaires', 'EmployeeContracts::salary/$1');
    $routes->post('employes/(:num)/heures-supplementaires', 'EmployeeContracts::overtime/$1');
    $routes->post('employes/(:num)/heures-supplementaires/(:num)/decision', 'EmployeeContracts::overtimeDecision/$1/$2');
    $routes->get('contrats', 'EmployeeContracts::contracts');
    $routes->post('contrats', 'EmployeeContracts::createContract');
    $routes->get('contrats/(:num)', 'EmployeeContracts::contract/$1');
    $routes->post('contrats/(:num)/versions', 'EmployeeContracts::createVersion/$1');
    $routes->post('contrats/(:num)/versions/(:num)/clauses', 'EmployeeContracts::addClause/$1/$2');
    $routes->get('contrats/(:num)/versions/(:num)/pdf', 'EmployeeContracts::contractPdf/$1/$2');
    $routes->post('contrats/(:num)/avenants', 'EmployeeContracts::createAmendment/$1');
    $routes->get('contrats/avenants/(:num)/pdf', 'EmployeeContracts::amendmentPdf/$1');
    $routes->post('contrats/(:num)/signature/(:segment)', 'EmployeeContracts::sign/$1/contract/$2');
    $routes->post('contrats/avenants/(:num)/signature/(:segment)', 'EmployeeContracts::sign/$1/amendment/$2');
    $routes->get('fins-contrat', 'TerminationWorkflow::index');
    $routes->get('simulations', 'TerminationWorkflow::index');
    $routes->post('simulations/solde-conges', 'TerminationWorkflow::simulateLeaveBalance');
    $routes->post('simulations/preavis', 'TerminationWorkflow::simulateNotice');
    $routes->post('fins-contrat', 'TerminationWorkflow::create');
    $routes->post('fins-contrat/(:num)/solde-tout-compte', 'TerminationWorkflow::saveSettlement/$1');
    $routes->post('fins-contrat/(:num)/documents', 'TerminationWorkflow::addDocument/$1');
    $routes->post('fins-contrat/documents/(:num)/signature/(:segment)', 'TerminationWorkflow::signDocument/$1/$2');
    $routes->post('fins-contrat/(:num)/statut', 'TerminationWorkflow::updateStatus/$1');
    $routes->get('conges', 'Conges::index');
    $routes->post('conges', 'Conges::submit');
    $routes->post('conges/(:num)/decision', 'Conges::decide/$1');
    $routes->post('conges/confirmations/(:num)/signature', 'Conges::signConfirmation/$1');
    $routes->post('conges/(:num)/annuler', 'Conges::cancel/$1');
    $routes->get('conges/parametres', 'Conges::settings');
    $routes->post('conges/parametres/politique', 'Conges::savePolicy');
    $routes->post('conges/parametres/calendrier', 'Conges::saveCalendar');
    $routes->post('conges/parametres/jours-feries', 'Conges::saveHoliday');
    $routes->post('conges/parametres/jours-feries/(:num)/supprimer', 'Conges::deleteHoliday/$1');
    $routes->get('mon-espace', 'EmployeeSelfService::index');
    $routes->post('mon-espace/demandes', 'EmployeeSelfService::submit');
    $routes->post('mon-espace/demandes/(:num)/annuler', 'EmployeeSelfService::withdraw/$1');
    $routes->post('mon-espace/demandes/(:num)/pieces', 'EmployeeSelfService::uploadAttachment/$1');
    $routes->post('mon-espace/suggestion-classification', 'EmployeeSelfService::submitClassificationSuggestion');
    $routes->post('demandes-salaries/suggestions/(:num)/decision', 'EmployeeSelfService::reviewClassificationSuggestion/$1');
    $routes->get('demandes-salaries', 'EmployeeSelfService::requests');
    $routes->post('demandes-salaries/(:num)/decision', 'EmployeeSelfService::decide/$1');
    $routes->get('organisations', 'AccessManagement::organizations');
    $routes->post('organisations', 'AccessManagement::saveOrganization');
    $routes->post('organisations/(:num)/activer', 'AccessManagement::switchOrganization/$1');
    $routes->get('utilisateurs', 'AccessManagement::index');
    $routes->post('utilisateurs', 'AccessManagement::saveUser');
    $routes->post('utilisateurs/roles/(:num)/permissions', 'AccessManagement::saveRolePermissions/$1');
    $routes->get('bibliotheque-juridique', 'OlivierModules::legal');
    $routes->post('bibliotheque-juridique', 'OlivierModules::saveArticle');
    $routes->post('bibliotheque-juridique/sources', 'OlivierModules::saveLegalSource');
    $routes->post('bibliotheque-juridique/textes', 'OlivierModules::saveLegalText');
    $routes->get('evenements', 'OlivierModules::timeline');
    $routes->post('evenements', 'OlivierModules::saveEvent');
    $routes->get('litiges', 'OlivierModules::disputes');
    $routes->post('litiges', 'OlivierModules::createCase');
    $routes->post('litiges/classification', 'OlivierModules::openClassificationDispute');
    $routes->post('litiges/classification/(:num)/decision', 'OlivierModules::decideClassificationDispute/$1');
    $routes->post('litiges/(:num)/statut', 'OlivierModules::changeCaseStatus/$1');
    $routes->get('conformite', 'OlivierModules::compliance');
    $routes->get('notifications', 'OlivierModules::notifications');
    $routes->post('notifications/preferences', 'OlivierModules::savePreferences');
    $routes->post('notifications/(:num)/lue', 'OlivierModules::markNotification/$1');
    $routes->get('apprentissage', 'OlivierModules::learning');
    $routes->post('apprentissage', 'OlivierModules::submitQuiz');
    $routes->get('journal-audit', 'OlivierModules::audit');
    $routes->get('coffre-fort', 'Vault::index');
    $routes->post('coffre-fort/deposer', 'Vault::upload');
    $routes->post('coffre-fort/(:num)/version', 'Vault::uploadVersion/$1');
    $routes->get('coffre-fort/(:num)/telecharger', 'Vault::download/$1');
    $routes->get('modules/(:segment)', 'Module::index/$1');
    $routes->get('modules/(:segment)/nouveau', 'Module::create/$1');
    $routes->post('modules/(:segment)', 'Module::store/$1');
    $routes->get('modules/(:segment)/(:num)/modifier', 'Module::edit/$1/$2');
    $routes->post('modules/(:segment)/(:num)', 'Module::update/$1/$2');
    $routes->post('modules/(:segment)/(:num)/supprimer', 'Module::delete/$1/$2');
});
