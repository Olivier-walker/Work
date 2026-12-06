# LEXORA WORK — installation et fonctionnalités

## Installation
1. Décompresser l'archive et entrer dans le dossier `WORK`.
2. Copier `.env.example` vers `.env`, puis configurer les paramètres MySQL.
3. Créer une base `lexora_work` en MySQL 8 avec `utf8mb4`.
4. Installer les dépendances Composer du projet.
5. Exécuter `php spark migrate`.
6. Pour charger les données de démonstration sur une base vide uniquement : `php spark db:seed DatabaseSeeder`.
7. Lancer `php spark serve --host 127.0.0.1 --port 8080`, puis ouvrir `http://127.0.0.1:8080`.

## Parcours livrés
- **Employés et contrats** : fiches salariés, embauche avec contrat brouillon, versions, clauses, avenants, signatures horodatées, historique salarial, classification à une date et demandes d'heures supplémentaires.
- **Congés** : calcul du solde, demandes, approbation/refus, annulation, calendrier, jours fériés et règles configurables.
- **Fins de contrat et simulateurs** : simulations de solde de congés et de préavis, scénarios employeur/salarié en cas de contestation, dossier de démission, pièces et solde de tout compte en brouillon.
- **Modules juridiques et organisationnels** : bibliothèque juridique, chronologie, litiges, conciliation et décision de classification, conformité, notifications, apprentissage, journal d'audit, coffre-fort documentaire, organisations et gestion des accès.
- Les routes applicatives sont authentifiées et les opérations sensibles contrôlent les permissions de l'organisation active. Les documents privés ne sont pas stockés dans `public/`.

## Comptes de démonstration
Les seeders définissent le mot de passe de démonstration `Lexora@2026`. Comptes disponibles notamment : `rh@lexora.test`, `juriste@lexora.test` et `admin@lexora.test`. Changez ou supprimez ces identifiants avant tout déploiement exposé.

## Limites à valider avant production
- Les règles juridiques et les valeurs seedées marquées `to_confirm` restent provisoires et doivent être validées par un juriste à Madagascar. Les estimations ne constituent pas un avis juridique.
- Le montant des heures supplémentaires et les montants du solde de tout compte ne sont pas calculés à partir de règles légales : le solde de tout compte est saisi manuellement et enregistré comme brouillon.
- La signature de fin de contrat et les exports PDF ne sont pas disponibles. Les signatures de contrats/avenants horodatées et hachées ne prétendent pas établir, à elles seules, leur suffisance juridique.
- Le schéma ne fournit pas de checklist d'intégration à l'embauche.
- Vérifiez les permissions et comptes de démonstration, utilisez HTTPS, configurez les sauvegardes et testez les migrations sur une base de préproduction avant la mise en service.
