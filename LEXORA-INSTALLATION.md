# LEXORA WORK — installation et fonctionnalités

## Installation
1. Décompresser l'archive et entrer dans le dossier `WORK`.
2. Copier `.env.example` vers `.env`, puis configurer les paramètres MySQL.
3. Créer une base `lexora_work` en MySQL 8 avec `utf8mb4`.
4. Installer les dépendances Composer du projet.
5. Exécuter `php spark migrate`.
6. Initialiser la base avec des **données réelles** (sans aucune donnée de test) : `php spark db:seed DatabaseSeeder`. Il crée les rôles, permissions, groupes 1 à 5, types de congé, règle de congés, préavis, jours fériés, une organisation et un administrateur. Réglages facultatifs dans `.env` : `lexora.organizationName`, `lexora.adminEmail`, `lexora.adminPassword` (12 caractères min. ; sinon un mot de passe est généré et affiché).
   Pour des **données de démonstration** à la place : `php spark db:seed DemoSeeder` (ne jamais lancer les deux sur la même base).
7. Lancer `php spark serve --host 127.0.0.1 --port 8080`, puis ouvrir `http://127.0.0.1:8080`.

## Parcours livrés
- **Employés et contrats** : fiches salariés, embauche avec contrat brouillon, versions, clauses, avenants, signatures horodatées, historique salarial, classification à une date et demandes d'heures supplémentaires.
- **Congés** : calcul du solde, demandes, approbation/refus, annulation, calendrier, jours fériés et règles configurables.
- **Fins de contrat et simulateurs** : simulations de solde de congés et de préavis, scénarios employeur/salarié en cas de contestation, dossier de démission, pièces et solde de tout compte en brouillon.
- **Modules juridiques et organisationnels** : bibliothèque juridique, chronologie, litiges, conciliation et décision de classification, conformité, notifications, apprentissage, journal d'audit, coffre-fort documentaire, organisations et gestion des accès.
- Les routes applicatives sont authentifiées et les opérations sensibles contrôlent les permissions de l'organisation active. Les documents privés ne sont pas stockés dans `public/`.

## Comptes de démonstration (DemoSeeder uniquement)
Les seeders définissent le mot de passe de démonstration `Lexora@2026`. Comptes disponibles notamment : `rh@lexora.test`, `juriste@lexora.test` et `admin@lexora.test`. Changez ou supprimez ces identifiants avant tout déploiement exposé.

## Limites à valider avant production
- Les règles juridiques et les valeurs seedées marquées `to_confirm` restent provisoires et doivent être validées par un juriste à Madagascar. Les estimations ne constituent pas un avis juridique.
- Le montant des heures supplémentaires et les montants du solde de tout compte ne sont pas calculés à partir de règles légales : le solde de tout compte est saisi manuellement et enregistré comme brouillon.
- La signature de fin de contrat et les exports PDF ne sont pas disponibles. Les signatures de contrats/avenants horodatées et hachées ne prétendent pas établir, à elles seules, leur suffisance juridique.
- Le schéma ne fournit pas de checklist d'intégration à l'embauche.
- Vérifiez les permissions et comptes de démonstration, utilisez HTTPS, configurez les sauvegardes et testez les migrations sur une base de préproduction avant la mise en service.

## Espace salarié et avenants
- Un salarié se connecte avec un compte lié à sa fiche : depuis la fiche employé, « Créer l’accès de connexion ». Il voit alors son propre tableau de bord (solde de congés, groupe, contrat, demandes, éléments à signer) et un menu réduit.
- Les avenants n’ont pas d’entrée de menu : ils se consultent et se créent depuis le contrat (« Avenants de ce contrat »). Un changement de poste, de salaire ou de groupe passe uniquement par un avenant signé des deux parties.
