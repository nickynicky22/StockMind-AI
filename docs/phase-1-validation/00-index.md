# Phase 1 — Idée et validation

**Projet :** StockMind AI
**Date :** 11 décembre 2026
**Statut global :** livrables rédigés ; validation terrain **non réalisée** (entretiens et pilote à faire, voir `09-plan-de-validation.md`).

## But de ce dossier

Ce dossier formalise la phase « Idée et validation » : pourquoi le produit
existe, pour qui, face à qui, avec quelles fonctionnalités, à quel coût et
selon quel calendrier.

Le produit est déjà construit (phases techniques 1 à 5 terminées, voir
`docs/STATE.md`). Ce dossier ne réécrit donc pas l'histoire : il **documente le
cadrage réel** du produit livré et il isole ce qui reste à prouver sur le
terrain. Les phases techniques du `README.md` (base de données, backend, IA,
frontend, qualité, modèles Python) sont distinctes de la phase « Idée et
validation » décrite ici.

## Livrables et fichiers

| Livrable demandé | Fichier | État |
| --- | --- | --- |
| Document de présentation de l'idée | `01-idee-et-probleme.md` | Rédigé |
| Analyse des utilisateurs | `02-analyse-utilisateurs.md` | Rédigé sur hypothèses ; entretiens à faire |
| Étude de marché | `03-etude-de-marche.md` | Rédigé, sources publiques citées |
| Proposition de valeur et objectifs | `04-proposition-de-valeur.md` | Rédigé |
| Liste des fonctionnalités et MVP | `05-fonctionnalites-et-mvp.md` | Rédigé, aligné sur le code livré |
| Définition du MVP et priorités | `05-fonctionnalites-et-mvp.md` | Rédigé |
| Analyse de faisabilité | `06-faisabilite.md` | Rédigé |
| Modèle économique | `07-modele-economique.md` | Rédigé (hypothèses à tester) |
| Coûts et délais | `08-couts-et-delais.md` | Estimations, hypothèses explicites |
| Validation de l'idée | `09-plan-de-validation.md` | Protocole prêt ; exécution à faire |

## Ce qui est prouvé et ce qui ne l'est pas

**Prouvé techniquement (vérifié le 11/12/2026) :**
- diagnostic du socle : 12/12 ; PHP 8.3.28, MySQL 8.4.7, 63 tables, 129 permissions ;
- tests PHPUnit : 87 tests, 220 assertions, tous OK ;
- 7 suites de tests documentées dans `docs/TEST-RESULTS.md` ;
- 63 écrans, 232 routes API, 7 rôles.

**Non prouvé à ce jour :**
- l'existence d'un besoin solvable chez des clients réels (aucun entretien
  utilisateur n'a été mené dans le cadre de ce dossier) ;
- la disposition à payer ;
- la supériorité perçue face à Odoo, Sage ou un WMS spécialisé ;
- la charge réelle de support en production.

Ces points sont traités dans `09-plan-de-validation.md`. Tant qu'ils ne sont
pas mesurés, l'idée reste **validée techniquement, pas validée commercialement**.
