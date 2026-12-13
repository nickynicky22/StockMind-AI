# Phase 3 — Livrables

**Projet :** StockMind AI
**Date :** 13 décembre 2026
**Périmètre :** application, frontend, backend, API, base de données,
authentification, fonctionnalités métier, administration, documentation
technique et code versionné.

## Tableau de contrôle

| Livrable | Preuve | État |
| --- | --- | --- |
| Application fonctionnelle | `public/index.php`, serveur PHP, 141 tests E2E, 12 contrôles de socle | Présent |
| Frontend | 63 écrans, 47 vues, composants et assets dans `app/views/` et `public/assets/` | Présent |
| Backend | `app/Core/`, `app/Modules/`, `app/Services/`, amorçage `bootstrap/` | Présent |
| API | 240 routes `/api`, dont 226 protégées par une permission | Présent |
| Base de données | 66 tables, 3 vues, 136 clés étrangères, migrations versionnées | Présent |
| Authentification | connexion, déconnexion, sessions, réinitialisation, RBAC, inscription contrôlée | Présent |
| Fonctionnalités métier | stock, achats, ventes, WMS, inventaire, analytique, IA, exports | Présent |
| Administration | utilisateurs, rôles, audit, sécurité, santé, événements, paramètres | Présent |
| Documentation technique | `README.md` et `docs/phase-3-developpement/01` à `07` | Présent |
| Code versionné | dépôt Git, branche `main`, commit de la phase 3.6 | Présent |

## Détail des preuves

### Application et frontend

- Point d'entrée unique : `public/index.php`.
- Routes de page déclarées dans `app/routes.php`.
- 63 écrans métier contrôlés par `php cli/screens.php` : 63/63 en 200 pour
  ADMIN, 63/63 en 401 sans session, 47 refus 403 par rôle.
- Interface responsive, thème, composants et états de chargement documentés
  dans `02-frontend.md`.

### Backend et API

- Contrôleurs minces, services métier, validation, réponses normalisées.
- 240 routes API, dont 226 avec permission RBAC.
- Authentification par session, cookie sûr, CSRF et verrouillage anti force
  brute.
- Documentation d'API servie par `GET /api/docs`.

### Base de données

- Schéma : `database/schema.sql`.
- Migrations : baseline, index composites, fichiers documentaires.
- Base à jour : 66 tables, 3 vues, 136 clés étrangères, 317 index.
- Sauvegarde et restauration vérifiées par `php cli/backup.php`.

### Authentification et comptes

- Connexion et déconnexion : `POST /api/auth/login`, `POST /api/auth/logout`.
- Profil : `PUT /api/auth/profile`.
- Réinitialisation : jeton à usage unique et e-mail transactionnel.
- Inscription administrée : `POST /api/admin/users`.
- Inscription libre optionnelle : `/register`, désactivée par défaut, compte
  inactif sans rôle.

### Fonctionnalités métier

- Stock et traçabilité.
- Achats, réceptions et score fournisseurs.
- Ventes, livraisons et retours.
- Inventaires et WMS.
- Analytique, prévisions, anomalies, simulations et copilote IA.
- Détail et preuves : `05-fonctionnalites-metier.md`.

### Administration

- `/users`, `/roles`, `/audit`, `/security`, `/health`, `/events`, `/settings`.
- Permissions existantes réutilisées, actions sensibles auditées et protégées
  par CSRF.
- Détail : `06-transversal.md` § 3.6.7.

### Documentation technique

| Fichier | Contenu |
| --- | --- |
| `README.md` | présentation, installation, structure, commandes |
| `01-environnement.md` | outils, configuration, Git, environnements |
| `02-frontend.md` | structure, composants, pages, interactions, responsive |
| `03-backend.md` | amorçage, modules, API, validation, erreurs, permissions |
| `04-database.md` | schéma, relations, contraintes, migrations, index |
| `05-fonctionnalites-metier.md` | parcours métier et intégration globale |
| `06-transversal.md` | authentification, comptes, notifications, fichiers, erreurs, logs, administration |
| `07-livrables.md` | ce tableau de contrôle |

### Code versionné

Le dépôt est initialisé sur la branche `main`. Les changements de la phase 3.6
sont ajoutés dans un commit dédié. Les commits suivent un message court à
l'impératif. Le dépôt distant existe, mais aucun envoi (`git push`) n'est
effectué sans demande explicite.

## Limites connues

- Le serveur de staging n'est pas provisionné.
- Les fichiers sont stockés localement, sans réplication multi-serveurs.
- Les notifications e-mail dépendent du pilote configuré.
- La revue visuelle dans un navigateur réel reste à faire pour les nouveaux
  écrans de profil, d'inscription et de fichiers joints.
