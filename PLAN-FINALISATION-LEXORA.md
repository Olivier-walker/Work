# LEXORA WORK — travaux restant à développer

Ce document liste les travaux nécessaires pour terminer et valider le projet à partir de la répartition des tâches LEXORA WORK et de l'état actuel du code. Les éléments marqués « à vérifier » nécessitent une recette ou une décision métier avant d'être considérés comme terminés.

## État général

Les principaux écrans et parcours sont présents : employés, contrats et avenants, congés, simulations, fins de contrat, bibliothèque juridique, coffre-fort, litiges, chronologie, conformité, apprentissage, notifications, organisations et accès.

Le projet n'est toutefois pas encore prêt à être déclaré complet ni à être utilisé en production : certaines fonctions prévues dans la répartition ne sont pas raccordées bout en bout, des règles légales restent provisoires et la couverture de tests est insuffisante.

La migration `2026-12-06-100800` a été appliquée à la base de développement/test autorisée. Les 11 tests PHPUnit existants passent (16 assertions) ; les tests d'intégration des nouveaux parcours restent à ajouter.

## Priorité 0 — Bloquants avant une mise en production

- [ ] **Valider les règles juridiques avec un juriste à Madagascar.** Confirmer les règles marquées `to_confirm`, notamment l'ouverture des droits aux congés et son délai, le repos dominical, le traitement des jours fériés travaillés, les congés maternité/paternité/allaitement, les préavis, la classification et les protections relatives à la rupture du contrat. Conserver la référence et la date de validation.
- [ ] **Valider les calculs de congés spéciaux.** Vérifier les durées, les parts employeur/CNaPS et l'assimilation au service effectif ; ajouter des tests de recette pour chaque cas validé.
- [ ] **Décider et mettre en œuvre les règles de rémunération manquantes.** Le montant des heures supplémentaires et les montants du solde de tout compte ne sont pas calculés à partir de règles confirmées. Ne pas activer de calcul automatique sans barème et validation métier.
- [ ] **Effectuer une revue de sécurité avant exposition.** Tester les permissions et l'isolation entre organisations sur chaque lecture et écriture, les téléchargements privés, la validation des fichiers, les formulaires CSRF, la gestion de session et les opérations sensibles.
- [ ] **Préparer et vérifier le déploiement.** Configurer HTTPS, secrets hors dépôt, sauvegardes et restauration, journaux, environnement de production et procédure de mise à jour des migrations. Remplacer les comptes et mots de passe de démonstration.

## Priorité 1 — Compléter les parcours métier prévus

### Congés et calendrier — Tsiory

- [ ] Ajouter le parcours distinct de **confirmation signée avant l'ouverture du droit** : la confirmation du congé approuvé est signée par le salarié, mais le mécanisme préalable à l'ouverture des droits, avec signatures des parties et refus/expiration, reste à définir.
- [ ] Relier cette confirmation à l'application de la règle d'ouverture des droits, après validation juridique.
- [ ] Finaliser le chargement annuel des jours fériés à partir d'une source officielle : import, prévention des doublons, correction/archivage et traçabilité de la source. L'écran actuel permet la gestion du calendrier, mais le processus officiel annuel doit être assuré.
- [ ] Vérifier les règles des congés exceptionnels et spéciaux, ainsi que l'affichage des soldes payés, sans solde et anticipés, pour les différents profils.

### Contrats, employés et embauche — Olivier

- [x] Ajouter une **checklist d'intégration à l'embauche** configurable : pièces attendues, état, responsable, échéance, pièce liée et historique. Aucun modèle réglementaire par défaut n'est inventé.
- [x] Produire les contrats et avenants en **PDF** avec données salarié, modèle/version, clauses, coffre-fort privé et téléchargement contrôlé. Le PDF est figé avant signature ; une version déjà PDFisée ne peut plus recevoir de clause.
- [x] Relier les signatures du contrat et de l'avenant à l'identifiant du PDF et à son empreinte ; couvrir également les confirmations de congé approuvé (signature salarié) et les documents de fin de contrat (employeur et salarié). La valeur juridique reste à confirmer par un spécialiste.
- [x] Calculer la classification effective à partir des avenants signés par les deux parties et dont la date d'effet est atteinte ; les décisions de litige et suggestions validées suivent des flux dédiés. Les tests de scénarios restent à ajouter.
- [x] Intégrer le questionnaire de suggestion de groupe au portail salarié avec validation finale par une personne habilitée.
- [x] Créer explicitement un compte salarié depuis sa fiche, sans associer automatiquement un compte existant par e-mail, et imposer le changement du mot de passe provisoire.
- [x] Ajouter l'espace salarié pour le suivi des demandes de promotion, démission et contestation d'un licenciement employeur déjà notifié ; les RH/juristes disposent d'une file de traitement auditée et notifiée.
- [x] Ajouter les pièces justificatives privées aux demandes salarié, avec contrôle du dossier et de l'organisation. Les scénarios d'autorisation, d'isolation, de contestation et de première connexion restent à couvrir par des tests d'intégration.

### Fin de contrat et simulateurs — Tsiory

- [x] Compléter la signature employeur/salarié des documents de fin de contrat et exiger un document privé lié avant la demande de signature.
- [ ] Définir les lignes, règles et validations du solde de tout compte après confirmation juridique/comptable ; préserver le statut brouillon tant qu'il n'est pas validé.
- [ ] Définir les transitions autorisées entre statuts de fin de contrat et les rôles habilités à les effectuer.
- [ ] Lorsqu'une décision officielle change la classification, vérifier et permettre le recalcul explicite des simulations et dossiers concernés, sans écraser silencieusement les résultats historiques.
- [ ] Ajouter les scénarios de recette pour les préavis sans règle, les règles « à confirmer », les groupes contestés et les données de classification manquantes.

### Services d'échange et intégration

- [ ] Définir des contrats d'interface stables et documentés pour les six services de la répartition : `getGroupAtDate`, `getEmployeeContext`, `requestSignature`, `openDispute`, `getBalance` et `notify`.
- [ ] `getEmployeeContext`, `getGroupAtDate`, `getBalance` et `notify` ont des implémentations dans les services/contrôleurs actuels : ajouter des tests d'intégration croisés et confirmer les formats, erreurs et limites d'organisation.
- [x] Le service de signature couvre contrats, avenants, confirmations de congé approuvé et documents de fin de contrat ; les contrats/avenants sont liés à leur PDF et à son empreinte.
- [ ] Vérifier que l'ouverture d'un désaccord et l'enregistrement de sa décision sont cohérents entre litige, classification effective, simulations, préavis et notifications.
- [ ] Remplacer tout appel direct entre modules qui contourne ces contrats par le service partagé convenu, lorsque nécessaire.

## Priorité 2 — Recette, qualité et finition produit

- [ ] Mettre en place une base de test dédiée et reproductible ; exécuter migrations et seeders sur cette base uniquement.
- [ ] Ajouter des tests unitaires et d'intégration pour les règles métier principales, les erreurs, les changements d'organisation et les autorisations.
- [ ] Écrire une recette complète par rôle (administrateur, RH, juriste, manager, salarié), incluant refus d'accès et accès croisé interdit entre organisations.
- [ ] Tester les parcours bout en bout : embauche → contrat → signature → avenant → classification → congé → simulation → contestation → fin de contrat.
- [ ] Ajouter des tests d'intégration ciblés. La commande `composer test` exécute la suite actuelle sans couverture (aucun pilote de couverture disponible) ; les vérifications syntaxiques seules ne remplacent pas cette suite.
- [ ] Vérifier tous les liens de navigation, formulaires, retours d'erreur, états vides, écrans mobiles et cohérence visuelle avec la maquette.
- [ ] Compléter la recherche et les filtres si une recherche globale réelle est attendue ; ne pas présenter une action de démonstration comme un traitement persistant.
- [ ] Mettre à jour [LIVRAISON-LEXORA.md](./LIVRAISON-LEXORA.md) et [LEXORA-INSTALLATION.md](./LEXORA-INSTALLATION.md) après la recette, avec les fonctionnalités effectivement testées et les limites restantes.

## Critères de fin de projet

Le projet pourra être considéré comme terminé lorsque :

1. chaque exigence de la répartition est reliée à un écran, une règle métier et un test de recette ;
2. les six services partagés ont des contrats documentés et des tests croisés réussis ;
3. les règles juridiques affichées comme applicables sont validées et sourcées, ou clairement présentées comme estimations ;
4. les rôles ne peuvent accéder qu'aux actions et données autorisées de leur organisation ;
5. les parcours critiques passent la recette sur une base de test propre ;
6. le déploiement, les sauvegardes, la restauration et la procédure de support sont vérifiés.

## Hors périmètre à confirmer

L'inscription publique, la réinitialisation de mot de passe par e-mail, les notifications e-mail/SMS, les exports autres que PDF et toute fonction d'intelligence artificielle ne sont pas considérés comme promis par la répartition fournie. Les ajouter uniquement après validation explicite du périmètre.
