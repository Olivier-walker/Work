# LEXORA WORK — installation et fonctionnalités

## Installation
1. Décompresser l'archive et entrer dans le dossier `WORK`.
2. Copier `.env.example` vers `.env`, puis configurer les paramètres MySQL.
3. Créer une base `lexora_work` en MySQL 8 avec `utf8mb4`.
4. Installer les dépendances Composer du projet.
5. Exécuter `php spark migrate`.
6. Pour charger les données de démonstration sur une base vide uniquement : `php spark db:seed DatabaseSeeder`.
7. Lancer `php spark serve --host 127.0.0.1 --port 8080`, puis ouvrir `http://127.0.0.1:8080`.

Pour lancer les tests unitaires existants : `composer test`. Les tests d'intégration des parcours RH/salarié restent à compléter.

## Parcours livrés
- **Employés et contrats** : fiches salariés, embauche, checklist d'intégration configurable avec historique, versions et clauses figées par PDF, contrats/avenants PDF privés et signatures horodatées liées au document et à son empreinte, historique salarial et classification à une date.
- **Congés** : calcul du solde, demandes, approbation/refus, annulation, calendrier, jours fériés et règles configurables. Après approbation, une confirmation est présentée au salarié pour signature.
- **Fins de contrat et simulateurs** : simulations de solde de congés et de préavis, scénarios employeur/salarié en cas de contestation, dossier de démission, pièces privées et documents de fin de contrat avec parcours de signature employeur/salarié.
- **Espace salarié** : un responsable RH peut créer un compte salarié depuis la fiche employé ; le compte est lié explicitement à cette fiche, reçoit le rôle salarié et impose le changement du mot de passe provisoire à la première connexion. Le salarié peut suivre ses demandes, demander une promotion ou une démission, contester une notification employeur enregistrée, joindre des pièces justificatives et soumettre une suggestion de classification. Les RH/juristes traitent les demandes selon leurs permissions ; aucun contrat ni licenciement n'est modifié ou jugé automatiquement.
- **Modules juridiques et organisationnels** : bibliothèque juridique, chronologie, litiges, conciliation et décision de classification, conformité, notifications, apprentissage, journal d'audit, coffre-fort documentaire, organisations et gestion des accès.
- Les routes applicatives sont authentifiées et les opérations sensibles contrôlent les permissions de l'organisation active. Les documents privés ne sont pas stockés dans `public/`.

## Comptes de démonstration
Les seeders définissent le mot de passe de démonstration `Lexora@2026`. Comptes disponibles notamment : `rh@lexora.test`, `juriste@lexora.test` et `admin@lexora.test`. Changez ou supprimez ces identifiants avant tout déploiement exposé.

## Limites à valider avant production
- Les règles juridiques et les valeurs seedées marquées `to_confirm` restent provisoires et doivent être validées par un juriste à Madagascar. Les estimations ne constituent pas un avis juridique.
- Le montant des heures supplémentaires et les montants du solde de tout compte ne sont pas calculés à partir de règles légales : le solde de tout compte est saisi manuellement et enregistré comme brouillon.
- Les invitations et réinitialisations par e-mail ne sont pas disponibles : les RH créent le mot de passe provisoire et doivent le transmettre par un canal sécurisé. La contestation d’un licenciement est proposée uniquement si une notification employeur active a été enregistrée comme préavis en cours.
- Les confirmations de congé signées concernent les demandes approuvées ; le parcours distinct de confirmation préalable à l'ouverture des droits reste à spécifier.
- Les PDF générés et les signatures horodatées avec empreinte assurent une traçabilité technique, mais ne garantissent pas la validité juridique : faire confirmer le modèle et la valeur probante par un spécialiste.
- Les scénarios d'autorisation, d'isolation entre organisations et les parcours complets doivent encore être couverts par des tests d'intégration. La suite actuelle contient des tests unitaires ciblés ; `vendor/bin/phpunit` signale aussi l'absence de pilote de couverture.
- Vérifiez les permissions et comptes de démonstration, utilisez HTTPS, configurez les sauvegardes et testez les migrations sur une base de préproduction avant la mise en service.
