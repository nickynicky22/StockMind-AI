# Phase 2 — Conception

**Projet :** StockMind AI
**Date :** 11 décembre 2026
**Statut :** livrables rédigés. Les maquettes et le prototype s'appuient sur le
produit existant et sur le système de design déjà livré.

## But de ce dossier

Transformer l'idée validée en plan détaillé : besoin, acteurs, parcours,
interfaces, architecture, base de données, API, règles métier, sécurité, tests
et planning.

Le produit est déjà développé. Ce dossier décrit donc **ce qui est réellement
construit**, puis isole les choix de conception et ce qui reste ouvert. Il ne
remplace pas la documentation d'exploitation (`README.md`, `docs/GUIDE.md`).

## Livrables et fichiers

| Livrable demandé | Fichier |
| --- | --- |
| Cahier des charges | `01-cahier-des-charges.md` |
| User Stories | `02-user-stories.md` |
| Matrice des rôles et permissions | `03-roles-et-permissions.md` |
| Parcours utilisateurs | `04-parcours-utilisateurs.md` |
| Arborescence | `05-arborescence.md` |
| Wireframes | `06-wireframes.md` + `wireframes/*.svg` |
| Maquettes UI/UX | `07-maquettes-ui-ux.md` |
| Prototype | `08-prototype.md` |
| Architecture technique | `09-architecture-technique.md` |
| Choix des technologies (2.11) | `10-choix-technologiques.md` |
| Schéma de base de données | `11-schema-base-de-donnees.md` |
| Documentation API | `12-api.md` |
| Règles métier | `13-regles-metier.md` |
| Plan de sécurité préliminaire | `14-plan-securite.md` |
| Plan de tests | `15-plan-de-tests.md` |
| Planning de développement | `16-planning-developpement.md` |

## Chiffres de référence (mesurés le 11/12/2026)

| Élément | Valeur |
| --- | --- |
| Routes déclarées | 303 (182 GET, 79 POST, 22 PUT, 20 DELETE) |
| Routes sous `/api` | 232 |
| Écrans HTML | 63 |
| Tables | 63 |
| Vues analytiques | 3 |
| Permissions | 129, réparties en 26 modules |
| Rôles | 7 |
| Contrôles de sécurité | 37 |
| Tests PHPUnit | 87 tests, 220 assertions |

Ces chiffres sont mesurés sur le routeur. Certains documents antérieurs citent
222 routes : cette valeur est dépassée. Le `README.md` et `docs/INTERFACE.md`
sont alignés sur 232 routes API.

## Ce qui reste ouvert

- Revue visuelle sur un poste réel (polices, lecteur d'écran).
- Modèles d'IA Python (phase 6).
- Application mobile native.
- Connecteurs e-commerce et EDI.
- Multilingue de l'interface.
