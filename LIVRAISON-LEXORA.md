# Livraison LEXORA WORK

Cette archive est la base `WORK` fournie, enrichie avec une première couche applicative utilisable :
- connexion / déconnexion avec mot de passe hashé ;
- filtre de session sur les routes de l'espace de travail ;
- tableau de bord alimenté par les tables existantes ;
- navigation vers les modules et CRUD générique construit à partir du schéma SQL ;
- guide d'installation.

Les migrations et seeders déjà présents dans la base ont été conservés. Le CRUD est volontairement générique : il permet de consulter et administrer les tables, mais ne constitue pas encore tous les workflows métier spécifiques du cahier des charges. Voir `LEXORA-INSTALLATION.md` avant le lancement.

## Comptes de démonstration (DemoSeeder)
Mot de passe : `Lexora@2026`
- admin@lexora.test
- rh@lexora.test
- juriste@lexora.test
- manager@lexora.test

Ces comptes sont créés uniquement après `php spark migrate` puis `php spark db:seed DemoSeeder`. Pour une base réelle, utiliser `php spark db:seed DatabaseSeeder` (voir LEXORA-INSTALLATION.md).
